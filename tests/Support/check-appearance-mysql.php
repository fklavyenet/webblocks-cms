<?php

/** Disposable database only. Never accepts an existing database name. */
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\Foundation\Application;
use WebBlocks\Cms\Actions\Sites\SaveSiteBlockStyles;
use WebBlocks\Cms\Models\BlockType;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Support\Appearance\AppearanceSchema;
use WebBlocks\Cms\Support\Appearance\BlockStyleCatalog;
use WebBlocks\Cms\Support\Appearance\BlockStyles;
use WebBlocks\Cms\Support\Blocks\CoreBlockTypeCatalogSyncer;
use WebBlocks\Cms\WebBlocksCmsServiceProvider;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$database = 'wbcms_appearance_'.bin2hex(random_bytes(6));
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
  // Actual pre-feature fresh migrations, then the additive update path.
  foreach (glob(dirname(__DIR__, 2).'/database/migrations/fresh/*.php') as $path) {
    if (! str_ends_with($path, '_create_site_block_styles.php')) {
      (require $path)->up();
    }
  }
  app(CoreBlockTypeCatalogSyncer::class)->sync();
  $site = Site::query()->create(['name' => 'Migration fixture', 'handle' => 'appearance-fixture', 'brand_accent' => '#123456']);
  (require dirname(__DIR__, 2).'/database/migrations/updates/2026_12_15_090000_create_site_block_styles.php')->up();
  $assert(Site::find($site->id)->brand_accent === '#123456', 'Upgrade altered existing site values.');
  $type = BlockType::query()->where('slug', 'card')->firstOrFail();
  $field = app(BlockStyleCatalog::class)->fields($type->id)->first(fn ($r) => $r->property_key === 'root.padding' && $r->mode === 'all' && $r->state === 'normal');
  $styles = app(BlockStyles::class);
  app(SaveSiteBlockStyles::class)->execute($site, $type, [$field->context_id => '0'], 0, $styles->dependencies($site), null);
  $before = DB::table('wbcms_site_style_values')->get()->toArray();
  DB::statement('ALTER TABLE wbcms_site_style_values DROP FOREIGN KEY sty_value_ctx_fk');
  DB::statement('CREATE INDEX sty_test_site_idx ON wbcms_site_style_values (site_id)');
  DB::statement('ALTER TABLE wbcms_site_style_values DROP INDEX sty_value_key_uq');
  DB::statement('CREATE INDEX sty_test_state_idx ON wbcms_site_style_state (site_id)');
  DB::statement('ALTER TABLE wbcms_site_style_state DROP PRIMARY KEY');
  AppearanceSchema::ensure();
  AppearanceSchema::ensure();
  $assert($before == DB::table('wbcms_site_style_values')->get()->toArray(), 'Retry changed saved values.');
  $assert(collect(Schema::getForeignKeys('wbcms_site_style_values'))->contains(fn ($key) => $key['columns'] === ['context_id']), 'Partial-DDL retry did not repair the foreign key.');
  $assert(collect(Schema::getIndexes('wbcms_site_style_values'))->contains(fn ($index) => $index['unique'] && $index['columns'] === ['site_id', 'context_id']), 'Partial-DDL retry did not repair the unique key.');
  $assert(collect(Schema::getIndexes('wbcms_site_style_state'))->contains(fn ($index) => $index['primary']), 'Partial-DDL retry did not repair the primary key.');
  $assert(str_contains($styles->css($site), 'padding:0px'), 'Typed zero did not survive.');
  // Re-run the shipped fresh feature entry against the complete schema too.
  (require dirname(__DIR__, 2).'/database/migrations/fresh/2026_12_15_090000_create_site_block_styles.php')->up();
  $assert($before == DB::table('wbcms_site_style_values')->get()->toArray(), 'Fresh entry was not safely repeatable.');
  try {
    AppearanceSchema::rollbackUnused();
    throw new LogicException('Rollback erased saved data.');
  } catch (RuntimeException $error) {
    $assert(str_contains($error->getMessage(), 'saved data'), 'Unexpected rollback error.');
  }
  $assert($before == DB::table('wbcms_site_style_values')->get()->toArray(), 'Guarded rollback changed saved values.');
  foreach (['site_style_values', 'site_style_state', 'site_style_events'] as $table) {
    DB::table('wbcms_'.$table)->delete();
  }
  AppearanceSchema::rollbackUnused();
  $assert(! Schema::hasTable('wbcms_style_properties'), 'Unused schema did not roll back.');
  AppearanceSchema::ensure();
  $assert(Schema::hasTable('wbcms_style_properties'), 'Fresh retry after empty rollback failed.');
  echo 'PASS '.$version.'; additive upgrade, fresh entry, typed zero, saved-value preservation partial-FK/unique/primary-key retry and guarded/empty rollback.'.PHP_EOL;
} finally {
  if ($created) {
    $pdo->exec('DROP DATABASE `'.$database.'`');
  }
  if (is_dir($root)) {
    (new Filesystem)->deleteDirectory($root);
  }
}
