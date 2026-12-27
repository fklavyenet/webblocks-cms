<?php

declare(strict_types=1);

/** Disposable native SQL projection check; never selects an existing host database. */
use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Orchestra\Testbench\Foundation\Application;
use WebBlocks\Cms\Support\Plugins\InstalledPluginRepository;
use WebBlocks\Cms\WebBlocksCmsServiceProvider;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$database = 'wbcms_boot_reads_'.bin2hex(random_bytes(6));
$socket = getenv('CMS_PUBLIC_READ_TEST_SOCKET') ?: '';
$host = getenv('CMS_PUBLIC_READ_TEST_HOST') ?: '127.0.0.1';
$port = getenv('CMS_PUBLIC_READ_TEST_PORT') ?: '3306';
$user = getenv('CMS_PUBLIC_READ_TEST_USER') ?: 'root';
$password = getenv('CMS_PUBLIC_READ_TEST_PASSWORD') ?: '';
$pdo = new PDO($socket !== '' ? 'mysql:unix_socket='.$socket : 'mysql:host='.$host.';port='.$port, $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$version = $pdo->query('SELECT VERSION()')->fetchColumn();
if (str_contains($version, 'MariaDB') && ! in_array('--allow-mariadb', $argv, true)) {
  throw new RuntimeException('MySQL required; --allow-mariadb adds compatibility coverage only.');
}
$root = sys_get_temp_dir().'/'.$database;
$created = false;
try {
  $pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
  $created = true;
  mkdir($root.'/storage', 0700, true);
  $app = Application::create(options: ['load_environment_variables' => false, 'enabled_package_discoveries' => false]);
  $app->useStoragePath($root.'/storage');
  config([
    'database.default' => 'boot-reads', 'database.connections.boot-reads' => [
      'driver' => 'mysql', 'host' => $host, 'port' => $port, 'unix_socket' => $socket,
      'database' => $database, 'username' => $user, 'password' => $password,
      'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'strict' => true, 'prefix' => 'fixture_',
    ],
    'webblocks-cms.routes.admin' => false, 'webblocks-cms.routes.public' => false,
    'webblocks-cms.migrations.load' => false, 'webblocks-cms.install.load_routes' => false,
    'webblocks-plugins.install.root' => $root,
  ]);
  $app->register(WebBlocksCmsServiceProvider::class);
  $app->boot();
  $assert = function (bool $ok, string $message): void {
    if (! $ok) {
      throw new RuntimeException($message);
    }
  };
  $connection = DB::connection();
  $schema = $connection->getSchemaBuilder();
  $schema->create('wbcms_plugin_lifecycles', function ($table): void {
    $table->id();
    foreach (['root_hash', 'handle', 'version', 'enabled_version', 'disabled_at', 'failed_at'] as $name) {
      $table->string($name)->nullable();
    }
  });
  $schema->create('wbcms_persistent_documents', function ($table): void {
    $table->id();
    $table->unsignedBigInteger('plugin_lifecycle_id');
    foreach (['page_id', 'page_slot_id', 'page_layout_id', 'block_id', 'block_text_translation_id'] as $owner) {
      $table->unsignedBigInteger($owner)->nullable();
    }
    $table->string('attribute');
    $table->string('format');
  });
  $schema->create('wbcms_persistent_nodes', function ($table): void {
    $table->unsignedBigInteger('document_id');
    foreach (['node_index', 'parent_index', 'ref_index'] as $name) {
      $table->unsignedInteger($name)->nullable();
    }
    foreach (['kind', 'key_kind', 'key_text', 'ref_table', 'ref_field'] as $name) {
      $table->string($name)->nullable();
    }
  });
  $schema->create('wbcms_persistent_metadata', function ($table): void {
    $table->unsignedBigInteger('document_id');
    $table->unsignedInteger('item_index');
    foreach (['status', 'status_kind', 'status_text'] as $name) {
      $table->string($name)->nullable();
    }
  });
  $id = $connection->table('wbcms_plugin_lifecycles')->insertGetId([
    'root_hash' => hash('sha256', realpath($root)), 'handle' => 'synthetic', 'version' => '1.0.0', 'enabled_version' => '1.0.0',
  ]);
  $document = $connection->table('wbcms_persistent_documents')->insertGetId(['plugin_lifecycle_id' => $id, 'attribute' => 'setup_result', 'format' => 'value']);
  $connection->table('wbcms_persistent_nodes')->insert([
    ['document_id' => $document, 'node_index' => 0, 'parent_index' => null, 'kind' => 'array', 'key_kind' => null, 'key_text' => null, 'ref_table' => null, 'ref_index' => null, 'ref_field' => null],
    ['document_id' => $document, 'node_index' => 1, 'parent_index' => 0, 'kind' => 'column', 'key_kind' => 'string', 'key_text' => 'status', 'ref_table' => 'persistent_metadata', 'ref_index' => 0, 'ref_field' => 'status'],
  ]);
  $connection->table('wbcms_persistent_metadata')->insert(['document_id' => $document, 'item_index' => 0, 'status' => 'success', 'status_kind' => 'string']);
  $app->instance('request', Request::create('/synthetic'));
  $repository = app(InstalledPluginRepository::class);
  $connection->enableQueryLog();
  $assert(! $repository->setupBlocksBoot('synthetic', '1.0.0'), 'Successful setup was blocked.');
  $assert(count(array_filter($connection->getQueryLog(), fn ($q) => str_contains($q['query'], 'from `fixture_wbcms_plugin_lifecycles`'))) === 1, 'Expected one prefixed projection.');
  $connection->flushQueryLog();
  $assert(! $repository->runtimeFailed('synthetic', '1.0.0') && $connection->getQueryLog() === [], 'Version health did not reuse native status.');
  $connection->beginTransaction();
  $connection->table('wbcms_persistent_metadata')->where('document_id', $document)->update(['status' => 'running']);
  $assert($repository->setupBlocksBoot('synthetic', '1.0.0'), 'Running setup was allowed.');
  $connection->rollBack();
  $assert(! $repository->setupBlocksBoot('synthetic', '1.0.0'), 'Rollback retained a failed status.');
  $connection->table('wbcms_persistent_metadata')->where('document_id', $document)->update(['status_text' => 'failed']);
  $assert($repository->setupBlocksBoot('synthetic', '1.0.0'), 'Canonical preserved status text was ignored.');
  echo 'PASS '.$version.'; prefixed native boot projection, version health reuse, DML/rollback refresh and canonical scalar status.'.PHP_EOL;
} catch (Throwable $error) {
  $failure = $error;
} finally {
  if (isset($app)) {
    DB::purge('boot-reads');
  }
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
