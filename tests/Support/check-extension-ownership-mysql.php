<?php

/** Exclusively created disposable database; never accepts a database name. */
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\Foundation\Application;
use WebBlocks\Cms\Support\Extensions\Ownership\OwnershipLedger;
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
$database = 'wbcms_ownership_'.bin2hex(random_bytes(6));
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
  $file = '2027_01_01_100000_record_extension_ownership.php';
  foreach (glob(dirname(__DIR__, 2).'/database/migrations/fresh/*.php') as $path) {
    if (! $upgrade || basename($path) !== $file) {
      (require $path)->up();
    }
  }
  $update = require dirname(__DIR__, 2).'/database/migrations/updates/'.$file;
  if ($upgrade) {
    Schema::create('older_messages', fn ($t) => $t->id());
    DB::table('older_messages')->insert(['id' => 27]);
    DB::table('wbcms_plugin_lifecycles')->insert(['root_hash' => OwnershipLedger::root('plugin'),
      'handle' => 'older', 'version' => '1.0.0']);
    // Interrupted after CREATE, before either index or any later table.
    Schema::create('wbcms_ext_resources', function ($t): void {
      $t->id();
      $t->char('identity_hash', 64);
      $t->string('kind', 32);
      $t->string('locator', 190)->nullable();
      $t->string('verification', 32);
      $t->timestamp('first_seen_at');
      $t->timestamp('last_seen_at');
    });
    $update->up();
    $check(DB::table('wbcms_ext_resources')->where('locator', 'older_messages')->value('verification') === 'candidate', 'Unsafe legacy claim.');
    $check((int) DB::table('older_messages')->value('id') === 27, 'Lost legacy data.');
  }
  $one = OwnershipLedger::begin('plugin', 'example', '1.0.0', null, 'install');
  OwnershipLedger::observe($one, ['id' => 'item', 'type' => 'table', 'sharing' => 'exclusive'], 'example_records', 'created', ['expected_column' => 'id']);
  OwnershipLedger::finish($one);
  $count = DB::table('wbcms_ext_owners')->count();
  if ($upgrade) {
    DB::statement('ALTER TABLE wbcms_ext_steps DROP FOREIGN KEY wxe_steps_resource_id');
  }
  $update->up();
  $update->up();
  $check($count === DB::table('wbcms_ext_owners')->count(), 'Replay changed the owner history.');
  $check(Schema::hasIndex('wbcms_ext_resources', 'wxe_resource_identity', 'unique'), 'Missing unique index.');
  foreach (['installs' => 1, 'resources' => 0, 'owners' => 2, 'bindings' => 1, 'operations' => 1, 'steps' => 2] as $suffix => $total) {
    $table = 'wbcms_ext_'.$suffix;
    $keys = Schema::getForeignKeys($table);
    $check(count($keys) === $total, 'Missing foreign key in '.$table);
    foreach ([$table, ...array_column($keys, 'name'), ...array_column(Schema::getIndexes($table), 'name')] as $name) {
      $check(strlen($name) <= 64, 'Oversized identifier.');
    }
  }
  try {
    DB::table('wbcms_ext_installs')->where('id', $one->id)->delete();
    throw new RuntimeException('Unexpected cascade.');
  } catch (QueryException $ex) {
    $check(($ex->errorInfo[1] ?? null) === 1451, 'Wrong FK behavior.');
  }
  $two = OwnershipLedger::begin('plugin', 'other', '1.0.0', null, 'install');
  OwnershipLedger::observe($two, ['id' => 'other', 'type' => 'table', 'sharing' => 'exclusive'], 'example_records', 'created');
  OwnershipLedger::finish($two);
  $check(DB::table('wbcms_ext_resources')->where('locator', 'example_records')->value('verification') === 'conflict', 'Conflict lost.');
  $check(! OwnershipLedger::allowsPermanentRemoval(), 'Removal enabled.');
  echo 'PASS MySQL '.$version.' '.($upgrade ? 'upgrade + partial DDL retries' : 'fresh').' + replay + 7 FK checks + conflict'.PHP_EOL;
} finally {
  if ($created) {
    $pdo->exec('DROP DATABASE '.$database);
  }
}
