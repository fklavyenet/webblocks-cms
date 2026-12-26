<?php

declare(strict_types=1);

/** Disposable schema only; never loads a host environment or an existing database. */
use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Orchestra\Testbench\Foundation\Application;
use WebBlocks\Cms\Support\Database\RequestSchema;
use WebBlocks\Cms\WebBlocksCmsServiceProvider;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$database = 'wbcms_public_reads_'.bin2hex(random_bytes(6));
$socket = getenv('CMS_PUBLIC_READ_TEST_SOCKET') ?: '';
$host = getenv('CMS_PUBLIC_READ_TEST_HOST') ?: '127.0.0.1';
$port = getenv('CMS_PUBLIC_READ_TEST_PORT') ?: '3306';
$user = getenv('CMS_PUBLIC_READ_TEST_USER') ?: 'root';
$password = getenv('CMS_PUBLIC_READ_TEST_PASSWORD') ?: '';
$pdo = new PDO($socket !== '' ? 'mysql:unix_socket='.$socket : 'mysql:host='.$host.';port='.$port, $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$version = $pdo->query('SELECT VERSION()')->fetchColumn();
if (str_contains($version, 'MariaDB') && ! in_array('--allow-mariadb', $argv, true)) {
  throw new RuntimeException('MySQL required; use --allow-mariadb for additional compatibility checks only.');
}
$root = sys_get_temp_dir().'/'.$database;
$created = false;
try {
  $pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
  $created = true;
  mkdir($root.'/storage', 0700, true);
  $app = Application::create(options: ['load_environment_variables' => false, 'enabled_package_discoveries' => false]);
  $app->useStoragePath($root.'/storage');
  $connectionConfig = ['driver' => 'mysql', 'host' => $host, 'port' => $port, 'unix_socket' => $socket, 'database' => $database, 'username' => $user, 'password' => $password, 'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'strict' => true, 'prefix' => 'fixture_'];
  config([
    'database.default' => 'public-reads', 'database.connections.public-reads' => $connectionConfig,
    'database.connections.public-reads-other' => array_replace($connectionConfig, ['prefix' => 'other_']),
    'webblocks-cms.routes.admin' => false, 'webblocks-cms.routes.public' => false,
    'webblocks-cms.migrations.load' => false, 'webblocks-cms.install.load_routes' => false,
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
  foreach (['First', 'second'] as $name) {
    $schema->create($name, function ($table): void {
      $table->id();
      $table->string('label')->nullable();
    });
  }
  $connection->statement('CREATE VIEW fixture_visible AS SELECT * FROM fixture_second');
  $lookup = app(RequestSchema::class);
  foreach (['First', 'first', 'second', 'visible', 'missing', $database.'.second'] as $name) {
    $assert($schema->hasTable($name) === $lookup->hasTable($name), 'Native schema answer differs.');
  }
  $lookup->clear();
  $connection->enableQueryLog();
  $connection->flushQueryLog();
  $assert($lookup->hasTable('First') && $lookup->hasTable('second'), 'Existing tables not found.');
  $assert(count($connection->getQueryLog()) === 1, 'Expected one native current-schema table listing.');
  $other = DB::connection('public-reads-other');
  $assert(! $lookup->hasTable('second', $other), 'Table prefix identity was lost.');
  $other->getSchemaBuilder()->create('second', fn ($table) => $table->id());
  $assert($lookup->hasTable('second', $other), 'DDL did not refresh a negative lookup.');
  $schema->drop('second');
  $assert(! $lookup->hasTable('second'), 'DROP did not refresh a positive lookup.');
  $schema->create('second', fn ($table) => $table->id());
  $assert($lookup->hasTable('second'), 'CREATE did not refresh a negative lookup.');
  $app->instance('request', Request::create('/another-request'));
  $connection->flushQueryLog();
  $assert($lookup->hasTable('second') && count($connection->getQueryLog()) === 1, 'Next request retained the previous schema snapshot.');
  $connection->table('First')->insert(['label' => 'bound value']);
  $queries = [$connection->table('First')->where('label', 'bound value'), $connection->table('second')];
  $probe = $connection->query();
  foreach ($queries as $index => $query) {
    $probe->selectSub($query->getGrammar()->compileExists($query), 'seed_'.$index);
    $probe->addBinding($query->getBindings(), 'select');
  }
  $assert(array_map('boolval', array_values((array) $probe->first())) === [true, false], 'Combined native EXISTS changed bindings or missing-record behavior.');
  echo 'PASS '.$version.'; native table/view/case/prefix/qualified-name parity; one current-schema listing; DDL and request refresh; bound EXISTS results.'.PHP_EOL;
} catch (Throwable $error) {
  $failure = $error;
} finally {
  if (isset($app)) {
    DB::purge('public-reads');
    DB::purge('public-reads-other');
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
