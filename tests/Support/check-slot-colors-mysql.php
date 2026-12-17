<?php

/** Disposable database only. Never accepts an existing database name. */
use Illuminate\Database\QueryException;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\Foundation\Application;
use WebBlocks\Cms\Actions\Sites\SaveSiteAppearance;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\PageSlot;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Models\SlotType;
use WebBlocks\Cms\Support\Appearance\BlockStyles;
use WebBlocks\Cms\Support\Appearance\SlotColorSchema;
use WebBlocks\Cms\WebBlocksCmsServiceProvider;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$database = 'wbcms_slot_colors_'.bin2hex(random_bytes(6));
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
    if (! str_ends_with($path, '_create_site_slot_colors.php')) {
      (require $path)->up();
    }
  }
  $site = Site::query()->create(['name' => 'Slot migration fixture', 'handle' => 'slot-migration-fixture', 'brand_accent' => '#123456']);
  $slot = SlotType::query()->firstOrCreate(['slug' => 'custom-band'], ['name' => 'Custom band', 'status' => 'published']);
  $page = Page::query()->create(['site_id' => $site->id, 'slug' => 'fixture', 'status' => 'draft']);
  PageSlot::query()->create(['page_id' => $page->id, 'slot_type_id' => $slot->id]);
  (require dirname(__DIR__, 2).'/database/migrations/updates/2026_12_17_120000_create_site_slot_colors.php')->up();
  $styles = app(BlockStyles::class);
  app(SaveSiteAppearance::class)->execute($site, [], 0, $styles->dependencies($site), null, [$slot->id => ['all' => ['background' => '#123456', 'text' => '#ffffff']]]);
  $table = SlotColorSchema::TABLE;
  $before = DB::table($table)->get()->toArray();
  DB::statement('ALTER TABLE '.$table.' DROP FOREIGN KEY slot_color_type_fk');
  DB::statement('CREATE INDEX slot_test_site_idx ON '.$table.' (site_id)');
  DB::statement('ALTER TABLE '.$table.' DROP INDEX slot_color_scope_uq');
  SlotColorSchema::ensure();
  SlotColorSchema::ensure();
  $assert($before == DB::table($table)->get()->toArray(), 'Partial-DDL retry changed saved colours.');
  $assert(collect(Schema::getForeignKeys($table))->contains(fn ($key) => $key['columns'] === ['slot_type_id']), 'Partial-DDL retry did not restore the slot foreign key.');
  $assert(collect(Schema::getIndexes($table))->contains(fn ($index) => $index['unique'] && $index['columns'] === ['site_id', 'slot_type_id', 'mode']), 'Partial-DDL retry did not restore uniqueness.');
  try {
    $duplicate = (array) $before[0];
    unset($duplicate['id']);
    DB::table($table)->insert($duplicate);
    throw new LogicException('Duplicate scope was accepted.');
  } catch (QueryException) {
  }
  try {
    SlotColorSchema::rollbackUnused();
    throw new LogicException('Rollback erased saved colours.');
  } catch (RuntimeException $error) {
    $assert(str_contains($error->getMessage(), 'saved data'), 'Unexpected rollback error.');
  }
  (require dirname(__DIR__, 2).'/database/migrations/fresh/2026_12_17_120000_create_site_slot_colors.php')->up();
  $assert($before == DB::table($table)->get()->toArray(), 'Fresh entry was not repeatable.');
  $assert(Site::find($site->id)->brand_accent === '#123456', 'Upgrade altered existing site values.');
  DB::table('wbcms_slot_types')->where('id', $slot->id)->delete();
  $assert(DB::table($table)->count() === 0, 'Slot deletion did not cascade.');
  $slot = SlotType::query()->create(['name' => 'Cascade fixture', 'slug' => 'cascade-fixture', 'status' => 'published']);
  DB::table($table)->insert(['site_id' => $site->id, 'slot_type_id' => $slot->id, 'mode' => 'dark', 'background' => '#000000', 'revision' => 1]);
  DB::table('wbcms_sites')->where('id', $site->id)->delete();
  $assert(DB::table($table)->count() === 0, 'Site deletion did not cascade.');
  SlotColorSchema::rollbackUnused();
  $assert(! Schema::hasTable($table), 'Unused schema did not roll back.');
  SlotColorSchema::ensure();
  $assert(Schema::hasTable($table), 'Fresh install after empty rollback failed.');
  echo 'PASS '.$version.'; fresh/upgrade entry, partial-FK/unique-key retry, colour preservation, uniqueness, site/slot cascades and guarded/empty rollback.'.PHP_EOL;
} finally {
  if ($created) {
    $pdo->exec('DROP DATABASE `'.$database.'`');
  }
  if (is_dir($root)) {
    (new Filesystem)->deleteDirectory($root);
  }
}
