<?php

/** Exclusively created disposable database; never accepts a database name. */
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\Foundation\Application;
use WebBlocks\Cms\Actions\Seo\ManageSeoAudit;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\SeoAudit;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Queries\SeoAuditRepairsQuery;
use WebBlocks\Cms\Queries\SiteSeoAuditQuery;
use WebBlocks\Cms\Support\Seo\SeoAuditScopeSchema;
use WebBlocks\Cms\Support\Seo\SeoSourceVersion;
use WebBlocks\Cms\Support\WebBlocks;
use WebBlocks\Cms\WebBlocksCmsServiceProvider;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$database = 'wbcms_seo_review_'.bin2hex(random_bytes(6));
$socket = getenv('CMS_SEO_TEST_SOCKET') ?: '';
$host = getenv('CMS_SEO_TEST_HOST') ?: '127.0.0.1';
$port = getenv('CMS_SEO_TEST_PORT') ?: '3306';
$user = getenv('CMS_SEO_TEST_USER') ?: 'root';
$password = getenv('CMS_SEO_TEST_PASSWORD') ?: '';
$pdo = new PDO($socket !== '' ? 'mysql:unix_socket='.$socket : 'mysql:host='.$host.';port='.$port, $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$version = $pdo->query('SELECT VERSION()')->fetchColumn();
if (str_contains($version, 'MariaDB') && ! in_array('--allow-mariadb', $argv, true)) {
  throw new RuntimeException('MySQL required; --allow-mariadb explicitly selects compatibility verification.');
}
$created = false;
try {
  $pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
  $created = true;
  $app = Application::create(options: ['load_environment_variables' => false, 'enabled_package_discoveries' => false]);
  config([
    'database.default' => 'seo_probe',
    'database.connections.seo_probe' => ['driver' => 'mysql', 'host' => $host, 'port' => $port, 'unix_socket' => $socket, 'database' => $database, 'username' => $user, 'password' => $password, 'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'strict' => true],
    'cache.default' => 'array', 'webblocks-cms.routes.admin' => true, 'webblocks-cms.routes.public' => false,
    'webblocks-cms.migrations.load' => false, 'webblocks-cms.install.load_routes' => false,
  ]);
  $app->register(WebBlocksCmsServiceProvider::class);
  $app->boot();
  foreach (glob(dirname(__DIR__, 2).'/database/migrations/fresh/*.php') as $path) {
    (require $path)->up();
  }
  $assert = static function (bool $ok, string $message): void {
    if (! $ok) {
      throw new RuntimeException($message);
    }
  };
  $assert(Schema::hasColumns('wbcms_seo_audits', ['content_scope', 'comparison_audit_id']), 'Fresh scope columns missing.');
  $en = Locale::create(['code' => 'en', 'name' => 'English', 'is_enabled' => true, 'is_default' => true]);
  $site = Site::create(['name' => 'Synthetic audit', 'handle' => 'synthetic-audit']);
  $site->locales()->sync([$en->id => ['is_enabled' => true]]);
  $one = Page::create(['site_id' => $site->id, 'title' => 'One', 'slug' => 'one', 'status' => 'published']);
  $two = Page::create(['site_id' => $site->id, 'title' => 'Two', 'slug' => 'two', 'status' => 'published']);
  $old = SeoAudit::create(['site_id' => $site->id, 'source_version' => 'preserved', 'cms_version' => WebBlocks::VERSION]);
  Schema::table('wbcms_seo_audits', fn ($table) => $table->dropColumn(['content_scope', 'comparison_audit_id']));
  $migration = require dirname(__DIR__, 2).'/database/migrations/updates/2026_12_25_120000_add_seo_audit_scope.php';
  $migration->up();
  $assert($old->fresh()->content_scope === 'all', 'Legacy scope was relabelled.');
  $old->refresh()->update(['content_scope' => 'preparation']);
  Schema::table('wbcms_seo_audits', fn ($table) => $table->dropColumn('comparison_audit_id'));
  $migration->up();
  SeoAuditScopeSchema::ensure();
  $assert($old->fresh()->content_scope === 'preparation' && $old->fresh()->source_version === 'preserved', 'Partial-DDL retry rewrote evidence.');
  $audit = app(ManageSeoAudit::class)->start($site);
  $assert($audit->content_scope === 'published', 'New default scope is not published.');
  DB::table('wbcms_seo_audit_locales')->where('audit_id', $old->id)->delete();
  DB::table('wbcms_seo_audit_locales')->insert(['audit_id' => $old->id, 'locale' => 'en']);
  foreach ([$old, $audit] as $run) {
    foreach ([$one, $two] as $page) {
      $rowId = DB::table('wbcms_seo_audit_pages')->insertGetId(['audit_id' => $run->id, 'page_id' => $page->id, 'locale' => 'en', 'page_status' => 'published', 'state' => 'complete']);
      // One shared source at two different DOM paths; URL case stays distinct.
      foreach (['/Missing', '/missing'] as $href) {
        DB::table('wbcms_seo_audit_links')->insert(['audit_id' => $run->id, 'audit_page_id' => $rowId, 'block_id' => 999, 'text' => 'Synthetic link', 'href' => $href, 'state' => 'missing_page', 'location' => '/page/'.$page->id]);
      }
    }
  }
  $old->update(['content_scope' => 'published', 'state' => 'complete', 'phase' => 'finished', 'source_version' => app(SeoSourceVersion::class)->current()]);
  $audit->update(['comparison_audit_id' => $old->id, 'state' => 'complete', 'phase' => 'finished']);
  $query = app(SiteSeoAuditQuery::class);
  $report = $query->run($site, ['topic' => 'missing_page']);
  $assert($report['sources']->total() === 2, 'Source grouping lost URL case or failed to combine shared uses.');
  $assert((int) $report['sources']->first()->pages_count === 2, 'Shared affected-page count is wrong.');
  $assert($report['comparison']['eligible'], 'Matching complete comparison rejected.');
  DB::table('wbcms_seo_audit_links')->where('audit_id', $audit->id)->whereRaw('BINARY href = ?', ['/Missing'])->delete();
  $compared = $query->run($site, ['topic' => 'missing_page']);
  $assert($compared['sources']->where('verification', 'absent')->count() === 1, 'Verified absence or binary identity failed.');
  $source = $compared['sources']->first();
  $uses = $query->run($site, ['topic' => 'missing_page', 'source' => $source->source]);
  $assert($uses['affected_pages']->total() === 2, 'Affected content projection failed.');
  $repairPage = DB::table('wbcms_seo_audit_pages')->where('audit_id', $audit->id)->where('page_id', $one->id)->first();
  DB::table('wbcms_seo_audit_findings')->insert(['audit_id' => $audit->id, 'audit_page_id' => $repairPage->id, 'category' => 'editorial', 'code' => 'description_missing']);
  DB::table('wbcms_seo_audit_findings')->insert(['audit_id' => $audit->id, 'audit_page_id' => $repairPage->id, 'category' => 'not_checked', 'code' => 'application_content']);
  $repairs = $query->run($site, [], repairsOnly: true);
  $assert($repairs['sources']->total() === 1 && $repairs['sources']->first()->topic === 'description_missing', 'Repair filtering or strict grouped projection failed.');
  $assert($repairs['sources']->first()->action !== null && $repairs['links'] === null, 'Panel repair link or raw-inventory suppression failed.');
  $summary = app(SeoAuditRepairsQuery::class)->run($audit, ['topic' => 'description_missing'], 'en');
  $assert((int) $summary['repair_topic']->pages_count === 1 && (int) $summary['repair_topic']->variants === 1, 'Summary counts disagree with current valid evidence.');
  $assert($summary['repair_pages']->total() === 1 && $summary['repair_pages']->first()->action !== null, 'Strict SQL detail grouping or editor lookup failed.');
  $audit->delete();
  $assert(DB::table('wbcms_seo_audit_pages')->where('audit_id', $audit->id)->count() === 0 && DB::table('wbcms_seo_audit_links')->where('audit_id', $audit->id)->count() === 0, 'Evidence FK cascades failed.');
  echo 'PASS '.$version.'; fresh/upgrade, partial-DDL retry, preserved historical scope, published default, strict SQL grouping/comparison, case-sensitive URL identity, affected-content pagination and FK cascades.'.PHP_EOL;
} catch (Throwable $failure) {
  fwrite(STDERR, $failure->getMessage().PHP_EOL);
  $failed = true;
} finally {
  if ($created) {
    $pdo->exec('DROP DATABASE `'.$database.'`');
  }
}
exit(isset($failed) ? 1 : 0);
