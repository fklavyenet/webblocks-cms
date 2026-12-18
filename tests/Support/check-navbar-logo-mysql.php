<?php

/** Disposable database only. Never accepts an existing database name. */
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\Foundation\Application;
use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Models\BlockType;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Support\Blocks\CoreBlockTypeCatalogSyncer;
use WebBlocks\Cms\Support\Blocks\NavbarLogoSchema;
use WebBlocks\Cms\WebBlocksCmsServiceProvider;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$database = 'wbcms_navbar_logo_'.bin2hex(random_bytes(6));
$socket = getenv('CMS_APPEARANCE_TEST_SOCKET') ?: '';
$host = getenv('CMS_APPEARANCE_TEST_HOST') ?: '127.0.0.1';
$port = getenv('CMS_APPEARANCE_TEST_PORT') ?: '3306';
$user = getenv('CMS_APPEARANCE_TEST_USER') ?: 'root';
$password = getenv('CMS_APPEARANCE_TEST_PASSWORD') ?: '';
$pdo = new PDO($socket !== '' ? 'mysql:unix_socket='.$socket : 'mysql:host='.$host.';port='.$port, $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$version = $pdo->query('SELECT VERSION()')->fetchColumn();
if (! str_starts_with($version, '8.') && ! in_array('--allow-mariadb', $argv, true)) {
  throw new RuntimeException('MySQL 8 required; available engine: '.$version.'. --allow-mariadb runs additional compatibility checks only.');
}
$root = sys_get_temp_dir().'/'.$database;
$created = false;
try {
  $pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
  $created = true;
  mkdir($root.'/public', 0700, true);
  mkdir($root.'/storage', 0700, true);
  $app = Application::create(options: ['load_environment_variables' => false, 'enabled_package_discoveries' => false]);
  $app->useStoragePath($root.'/storage');
  $app->usePublicPath($root.'/public');
  config([
    'database.default' => 'appearance',
    'database.connections.appearance' => ['driver' => 'mysql', 'host' => $host, 'port' => $port, 'unix_socket' => $socket, 'database' => $database, 'username' => $user, 'password' => $password, 'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'strict' => true],
    'cache.default' => 'array', 'webblocks-cms.routes.admin' => false, 'webblocks-cms.routes.public' => false,
    'webblocks-cms.migrations.load' => false, 'webblocks-cms.install.load_routes' => false,
  ]);
  $app->register(WebBlocksCmsServiceProvider::class);
  $app->boot();
  $assert = function (bool $ok, string $message): void {
    if (! $ok) {
      throw new RuntimeException($message);
    }
  };
  foreach (glob(dirname(__DIR__, 2).'/database/migrations/fresh/*.php') as $path) {
    (require $path)->up();
  }
  app(CoreBlockTypeCatalogSyncer::class)->sync();
  NavbarLogoSchema::ensure();
  $columns = [];
  foreach (['logo_width', 'logo_mobile_width', 'logo_position'] as $name) {
    array_push($columns, $name, $name.'_kind', $name.'_text');
  }
  foreach (['wbcms_block_navigation_settings', 'wbcms_snapshot_block_navigation_settings'] as $table) {
    $assert(Schema::hasColumns($table, $columns), 'Fresh logo columns missing.');
    Schema::table($table, fn ($blueprint) => $blueprint->dropColumn($columns));
  }
  $site = Site::create(['name' => 'Preserved studio', 'handle' => 'preserved-studio']);
  $page = Page::create(['site_id' => $site->id, 'slug' => 'preserved-page', 'status' => 'draft']);
  $type = BlockType::where('slug', 'navbar-brand')->sole();
  $block = Block::create(['page_id' => $page->id, 'type' => $type->slug, 'block_type_id' => $type->id, 'status' => 'published', 'title' => 'Preserved brand', 'settings' => ['url' => '/studio']]);
  (require dirname(__DIR__, 2).'/database/migrations/updates/2026_12_18_130000_add_navbar_logo_widths.php')->up();
  $assert($block->fresh()->setting('url') === '/studio', 'Upgrade changed existing settings.');
  $block->settings = ['url' => '/studio', 'logo_width' => 610, 'logo_mobile_width' => 140, 'logo_position' => 'right'];
  $block->save();
  $assert($block->fresh()->setting('logo_width') === 610 && $block->fresh()->setting('logo_mobile_width') === 140, 'Typed widths did not persist.');
  $assert($block->fresh()->setting('logo_position') === 'right', 'Typed position did not persist.');
  $before = DB::table('wbcms_block_navigation_settings')->get()->toArray();
  $snapshotTable = 'wbcms_snapshot_block_navigation_settings';
  Schema::table($snapshotTable, fn ($blueprint) => $blueprint->dropColumn(['logo_position_kind', 'logo_position_text']));
  $fail = true;
  DB::connection()->beforeExecuting(function ($sql) use (&$fail): void {
    if ($fail && str_contains(strtolower($sql), 'alter table `wbcms_snapshot_block_navigation_settings`') && str_contains($sql, 'logo_position_text')) {
      $fail = false;
      throw new RuntimeException('Synthetic logo partial-DDL failure');
    }
  });
  try {
    NavbarLogoSchema::ensure();
    throw new LogicException('Expected synthetic DDL failure.');
  } catch (RuntimeException $error) {
    $assert($error->getMessage() === 'Synthetic logo partial-DDL failure', 'Unexpected migration failure.');
  }
  $assert(Schema::hasColumn($snapshotTable, 'logo_position_kind') && ! Schema::hasColumn($snapshotTable, 'logo_position_text'), 'DDL test did not preserve the earlier committed column.');
  NavbarLogoSchema::ensure();
  NavbarLogoSchema::ensure();
  $assert(Schema::hasColumns($snapshotTable, $columns), 'Retry did not finish logo schema.');
  $assert($before == DB::table('wbcms_block_navigation_settings')->get()->toArray(), 'Retry changed authored settings.');
  $assert($site->fresh()->name === 'Preserved studio', 'Retry changed unrelated data.');
  $document = DB::table('wbcms_setting_documents')->where('block_id', $block->id)->value('id');
  $block->delete();
  $assert(! DB::table('wbcms_block_navigation_settings')->where('document_id', $document)->exists(), 'Setting owner cascade failed.');
  echo 'PASS '.$version.'; fresh installation, additive upgrade, typed widths/position, preserved settings, committed partial-DDL retry, repeat execution and owner cascade.'.PHP_EOL;
} catch (Throwable $error) {
  $failure = $error;
} finally {
  if ($created) {
    $pdo->exec('DROP DATABASE `'.$database.'`');
  }
  if (is_dir($root)) {
    (new Filesystem)->deleteDirectory($root);
  }
}
if (isset($failure)) {
  throw $failure;
}
