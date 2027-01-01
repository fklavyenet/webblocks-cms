<?php

/** Exclusively created disposable database; never accepts a database name. */
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\Foundation\Application;
use WebBlocks\Cms\Http\Controllers\Admin\CmsApiTokenController;
use WebBlocks\Cms\Http\Controllers\Admin\SiteController;
use WebBlocks\Cms\Http\Controllers\InternalContentApi\InternalNativeManagementController;
use WebBlocks\Cms\Http\Requests\Admin\SiteDeleteRequest;
use WebBlocks\Cms\Models\CmsApiToken;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Support\Jobs\PluginJobs;
use WebBlocks\Cms\Support\Sites\SiteDeleteService;
use WebBlocks\Cms\WebBlocksCmsServiceProvider;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$socket = getenv('CMS_REMOVAL_SOCKET');
if (! $socket || ! str_starts_with($socket, '/') || ! file_exists($socket) || str_contains($socket, ';')) {
  throw new RuntimeException('Supply a disposable MySQL socket.');
}
$user = getenv('CMS_REMOVAL_USER') ?: 'root';
$password = getenv('CMS_REMOVAL_PASSWORD') ?: '';
$pdo = new PDO('mysql:unix_socket='.$socket, $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$version = $pdo->query('SELECT VERSION()')->fetchColumn();
if (! str_starts_with($version, '8.0.')) {
  throw new RuntimeException('MySQL 8.0 required.');
}
$database = 'wbcms_removal_'.bin2hex(random_bytes(6));
$upgrade = in_array('--upgrade', $argv, true);
$created = false;
try {
  $pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
  $created = true;
  $app = Application::create(options: ['load_environment_variables' => false, 'enabled_package_discoveries' => false]);
  config([
    'database.default' => 'removal_probe',
    'database.connections.removal_probe' => ['driver' => 'mysql', 'host' => 'localhost', 'unix_socket' => $socket, 'database' => $database, 'username' => $user, 'password' => $password, 'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'strict' => true],
    'webblocks-plugins.install.root' => sys_get_temp_dir().'/'.$database,
    'cache.default' => 'array', 'webblocks-cms.routes.admin' => true, 'webblocks-cms.routes.public' => false,
    'webblocks-cms.migrations.load' => false, 'webblocks-cms.install.load_routes' => false,
  ]);
  $app->register(WebBlocksCmsServiceProvider::class);
  $app->boot();
  $check = static function (bool $ok, string $message): void {
    if (! $ok) {
      throw new RuntimeException($message);
    }
  };
  $file = '2027_01_01_090000_track_plugin_removal.php';
  foreach (glob(dirname(__DIR__, 2).'/database/migrations/fresh/*.php') as $path) {
    if (! $upgrade || basename($path) !== $file) {
      (require $path)->up();
    }
  }
  $update = require dirname(__DIR__, 2).'/database/migrations/updates/'.$file;
  if ($upgrade) {
    DB::table('wbcms_plugin_lifecycles')->insert(['root_hash' => hash('sha256', config('webblocks-plugins.install.root')),
      'handle' => 'previous', 'version' => '', 'disabled_at' => now()->toIso8601String()]);
    DB::table('wbcms_job_settings')->insert(['job_key' => 'sample:task', 'automatic' => true]);
    // Stop after the first DDL, before the foreign key is installed.
    Schema::create('wbcms_plugin_block_owners', function ($t): void {
      $t->unsignedBigInteger('block_type_id')->primary();
      $t->string('plugin_handle');
      $t->string('plugin_version');
      $t->string('block_handle');
    });
    $update->up();
    $check(PluginJobs::current('previous') === '', 'Previously disabled plugin admitted work.');
    $check((bool) DB::table('wbcms_job_settings')->where('job_key', 'sample:task')->value('automatic'), 'Lost preference.');
  }
  $check(Schema::hasColumn('wbcms_job_runs', 'plugin_generation'), 'Missing generation.');
  $check(count(Schema::getForeignKeys('wbcms_plugin_block_owners')) === 1, 'Missing owner constraint.');
  $update->up();
  PluginJobs::retire('sample');
  PluginJobs::enable('sample');
  $check((bool) PluginJobs::current('sample'), 'Generation not renewed.');
  if ($upgrade) {
    $check(DB::table('wbcms_plugin_job_history')->where('automatic', true)->exists(), 'Lost history.');
  }

  Site::create(['name' => 'Primary', 'handle' => 'primary', 'is_primary' => true]);
  $site = Site::create(['name' => 'Example', 'handle' => 'example']);
  $token = CmsApiToken::create(['name' => 'Example', 'token_hash' => hash('sha256', random_bytes(32)), 'token_preview' => 'fixture']);
  $delete = app(SiteDeleteService::class);
  $admin = app(SiteController::class);
  $api = app(InternalNativeManagementController::class);
  foreach (['webblocks_memberships_members', 'webblocks_memberships_memberships',
    'webblocks_memberships_billing_plans', 'webblocks_memberships_packages', 'webblocks_memberships_subscriptions',
    'webblocks_redirect_manager_redirects', 'webblocks_commerce_connections'] as $table) {
    Schema::create($table, function ($t) use ($table): void {
      $t->id();
      $t->foreignId('site_id')->constrained('wbcms_sites')->restrictOnDelete();
      if ($table === 'webblocks_commerce_connections') {
        $t->foreignId('cms_api_token_id')->nullable()->constrained('wbcms_cms_api_tokens')->restrictOnDelete();
      }
    });
    DB::table($table)->insert(['site_id' => $site->id]);
    $panel = $admin->deleteConfirm($site)->getData()['report'];
    $preview = $api->siteDeletion($site, $delete)->getData(true);
    $check(count($panel->blockers) === 1 && $preview['blockers'] === $panel->blockers, 'Missing blocker '.$table);
    request()->attributes->set('cms_native_management', true);
    $response = $admin->destroy(new SiteDeleteRequest, $site);
    $check($response->getStatusCode() === 409 && $response->getData(true)['blockers'] === $panel->blockers, 'API conflict missing.');
    request()->attributes->remove('cms_native_management');
    $check(! $delete->delete($site)->deleted && $site->fresh() !== null, 'Site lost.');
    DB::table($table)->where('site_id', $site->id)->delete();
  }
  DB::table('webblocks_commerce_connections')->insert(['site_id' => $site->id, 'cms_api_token_id' => $token->id]);
  $controller = app(CmsApiTokenController::class);
  request()->headers->set('Accept', 'application/json');
  $response = $controller->destroy($token);
  $check($response->getStatusCode() === 409 && str_contains($response->getContent(), 'webblocks-commerce'), 'Missing token blocker.');
  request()->headers->remove('Accept');
  $check($controller->destroy($token)->isRedirect() && $token->fresh() !== null, 'Token lost.');
  $controller->revoke($token);
  $check($token->fresh()->isRevoked(), 'Revocation blocked.');
  $other = Site::create(['name' => 'Test', 'handle' => 'test']);
  $page = Page::create(['site_id' => $other->id, 'status' => 'draft']);
  foreach (['herne_hosting_catalog_checks', 'herne_hosting_catalog_connections', 'herne_hosting_catalog_panels',
    'webblocks_quiztem_pages', 'webblocks_commerce_carts', 'webblocks_commerce_orders', 'webblocks_commerce_products'] as $table) {
    Schema::create($table, function ($t) use ($table): void {
      $t->id();
      if (str_starts_with($table, 'webblocks_commerce')) {
        $t->foreignId('site_id')->nullable()->constrained('wbcms_sites')->nullOnDelete();
      } else {
        $t->foreignId('site_id')->constrained('wbcms_sites')->cascadeOnDelete();
      }
      if ($table === 'webblocks_quiztem_pages') {
        $t->foreignId('page_id')->constrained('wbcms_pages')->cascadeOnDelete();
      }
      if ($table === 'webblocks_commerce_products') {
        $t->foreignId('image_media_id')->nullable()->constrained('wbcms_media')->nullOnDelete();
      }
    });
    DB::table($table)->insert(['site_id' => $other->id] + ($table === 'webblocks_quiztem_pages' ? ['page_id' => $page->id] : []));
  }
  Schema::create('webblocks_commerce_product_translations', function ($t): void {
    $t->id();
    $t->foreignId('locale_id')->constrained('wbcms_locales')->cascadeOnDelete();
  });
  $report = $delete->inspect($other);
  $check($report->canDelete && count($report->warnings) === 9, 'Incorrect cascade or detach warnings.');
  $check($delete->delete($other)->deleted, 'Unrelated site blocked.');
  $check(! DB::table('webblocks_quiztem_pages')->exists() && DB::table('webblocks_commerce_carts')->whereNull('site_id')->exists(),
    'Unexpected database action.');
  echo 'PASS MySQL '.$version.' '.($upgrade ? 'upgrade + partial DDL retry' : 'fresh').' + repeat + 18 FK checks + revoke'.PHP_EOL;
} finally {
  if ($created) {
    $pdo->exec('DROP DATABASE '.$database);
  }
}
