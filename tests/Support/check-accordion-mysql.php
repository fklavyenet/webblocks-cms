<?php

/** Disposable database only. Never reads a host .env or accepts an existing database. */
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\Foundation\Application;
use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Models\BlockType;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Support\Appearance\BlockStyleCatalog;
use WebBlocks\Cms\Support\Blocks\AccordionSchema;
use WebBlocks\Cms\WebBlocksCmsServiceProvider;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$database = 'wbcms_accordion_'.bin2hex(random_bytes(6));
$host = getenv('CMS_ACCORDION_TEST_HOST') ?: '127.0.0.1';
$port = getenv('CMS_ACCORDION_TEST_PORT') ?: '3306';
$user = getenv('CMS_ACCORDION_TEST_USER') ?: 'root';
$password = getenv('CMS_ACCORDION_TEST_PASSWORD') ?: '';
$pdo = new PDO('mysql:host='.$host.';port='.$port, $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$version = $pdo->query('SELECT VERSION()')->fetchColumn();
$root = sys_get_temp_dir().'/'.$database;
$created = false;
try {
  $pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
  $created = true;
  mkdir($root.'/storage', 0700, true);
  mkdir($root.'/public', 0700, true);
  $app = Application::create(options: ['load_environment_variables' => false, 'enabled_package_discoveries' => false]);
  $app->useStoragePath($root.'/storage');
  $app->usePublicPath($root.'/public');
  config([
    'database.default' => 'accordion',
    'database.connections.accordion' => ['driver' => 'mysql', 'host' => $host, 'port' => $port, 'database' => $database, 'username' => $user, 'password' => $password, 'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'strict' => true],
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
  $assert(BlockType::whereIn('slug', ['accordion', 'accordion-item'])->count() === 2, 'Fresh catalog missing.');
  foreach (['wbcms_block_navigation_settings', 'wbcms_snapshot_block_navigation_settings'] as $name) {
    $assert(Schema::hasColumns($name, ['single_open', 'single_open_kind', 'single_open_text']), 'Fresh typed settings missing.');
    Schema::table($name, fn (Blueprint $table) => $table->dropColumn(['single_open', 'single_open_kind', 'single_open_text']));
  }
  $type = BlockType::where('slug', 'accordion')->sole();
  $propertyIds = DB::table('wbcms_style_properties')->whereIn('block_type_id', BlockType::whereIn('slug', ['accordion', 'accordion-item'])->pluck('id'))->pluck('id');
  DB::table('wbcms_style_contexts')->whereIn('property_id', $propertyIds)->delete();
  DB::table('wbcms_style_properties')->whereIn('id', $propertyIds)->delete();
  $type->update(['status' => 'draft', 'is_container' => false]);
  $site = Site::create(['name' => 'Preserved studio', 'handle' => 'preserved-studio']);
  $page = Page::create(['site_id' => $site->id, 'slug' => 'preserved-contact', 'status' => 'draft']);
  $block = Block::create(['page_id' => $page->id, 'type' => 'accordion', 'block_type_id' => $type->id, 'status' => 'published', 'title' => 'Preserved heading']);
  (require dirname(__DIR__, 2).'/database/migrations/updates/2026_12_17_170000_add_accordion_blocks.php')->up();
  $assert($type->fresh()->status === 'published' && $type->fresh()->is_container, 'Upgrade did not promote the existing catalog identity.');
  $assert(app(BlockStyleCatalog::class)->fields($type->id)->isNotEmpty(), 'Upgrade did not register native appearance fields.');
  $assert($block->fresh()->title === 'Preserved heading' && $block->fresh()->block_type_id === $type->id, 'Upgrade changed existing content.');
  $block->settings = ['single_open' => false];
  $block->save();
  $assert($block->fresh()->setting('single_open') === false, 'Typed false did not persist.');
  $before = DB::table('wbcms_block_navigation_settings')->get()->toArray();
  $snapshotTable = 'wbcms_snapshot_block_navigation_settings';
  Schema::table($snapshotTable, fn (Blueprint $table) => $table->dropColumn(['single_open_kind', 'single_open_text']));
  $fail = true;
  DB::connection()->beforeExecuting(function ($sql) use (&$fail): void {
    if ($fail && str_starts_with(strtolower($sql), 'alter table `wbcms_snapshot_block_navigation_settings`')) {
      $fail = false;
      throw new RuntimeException('Synthetic partial-DDL failure');
    }
  });
  try {
    AccordionSchema::ensure();
    throw new LogicException('Expected synthetic DDL failure.');
  } catch (RuntimeException $error) {
    $assert($error->getMessage() === 'Synthetic partial-DDL failure', 'Unexpected migration failure.');
  }
  AccordionSchema::ensure();
  AccordionSchema::ensure();
  $assert(Schema::hasColumns($snapshotTable, ['single_open', 'single_open_kind', 'single_open_text']), 'Partial-DDL retry did not finish.');
  $assert($before == DB::table('wbcms_block_navigation_settings')->get()->toArray(), 'Retry changed authored settings.');
  $assert($site->fresh()->name === 'Preserved studio', 'Retry changed unrelated data.');
  $document = DB::table('wbcms_setting_documents')->where('block_id', $block->id)->value('id');
  $block->delete();
  $assert(! DB::table('wbcms_block_navigation_settings')->where('document_id', $document)->exists(), 'Setting owner cascade failed.');
  echo 'PASS '.$version.'; fresh install, additive upgrade, preserved content/catalog identity, typed false, partial-DDL retry, repeat execution and setting-owner cascade.'.PHP_EOL;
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
  fwrite(STDERR, $failure->getMessage().PHP_EOL);
  exit(1);
}
