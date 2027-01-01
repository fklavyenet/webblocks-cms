<?php

/** Exclusively created disposable database; never accepts a database name. */
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\Foundation\Application;
use WebBlocks\Cms\Support\Applications\ApplicationReleaseSchema;
use WebBlocks\Cms\WebBlocksCmsServiceProvider;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$socket = getenv('CMS_APP_RELEASE_SOCKET');
if (! $socket || ! str_starts_with($socket, '/') || ! file_exists($socket) || str_contains($socket, ';')) {
  throw new RuntimeException('Supply a disposable MySQL socket.');
}
$user = getenv('CMS_APP_RELEASE_USER') ?: 'root';
$password = getenv('CMS_APP_RELEASE_PASSWORD') ?: '';
$pdo = new PDO('mysql:unix_socket='.$socket, $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$version = $pdo->query('SELECT VERSION()')->fetchColumn();
if (! str_starts_with($version, '8.0.')) {
  throw new RuntimeException('MySQL 8.0 required.');
}
$database = 'wbcms_app_release_'.bin2hex(random_bytes(6));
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
  $file = '2027_01_01_120000_create_application_releases.php';
  foreach (glob(dirname(__DIR__, 2).'/database/migrations/fresh/*.php') as $path) {
    if (! $upgrade || basename($path) !== $file) {
      (require $path)->up();
    }
  }
  $site = DB::table('wbcms_sites')->insertGetId(['name' => 'Fixture', 'handle' => 'fixture']);
  $appId = DB::table('wbcms_embedded_applications')->insertGetId(['name' => 'Fixture', 'handle' => 'fixture', 'render_mode' => 'iframe', 'entry_url' => '/old']);
  $migration = require dirname(__DIR__, 2).'/database/migrations/updates/'.$file;
  $table = ApplicationReleaseSchema::TABLE;
  if ($upgrade) {
    $fail = true;
    DB::connection()->beforeExecuting(function ($query) use (&$fail): void {
      if ($fail && str_contains($query, 'war_application_id')) {
        $fail = false;
        throw new RuntimeException('Partial DDL');
      }
    });
    try {
      $migration->up();
      throw new RuntimeException('Expected an interruption.');
    } catch (RuntimeException $e) {
      $check($e->getMessage() === 'Partial DDL' && Schema::hasTable($table) && count(Schema::getForeignKeys($table)) === 1, 'Expected one FK.');
    }
  }
  $release = ['application_id' => $appId, 'site_id' => $site, 'version' => '1.0.0', 'handle' => 'fixture',
    'cms_version' => '1.0.0', 'sha256' => str_repeat('a', 64), 'size_bytes' => 1, 'release_notes' => 'Test', 'installed_at' => now()];
  DB::table($table)->insert($release);
  $migration->up();
  $migration->up();
  $check(DB::table($table)->count() === 1 && DB::table('wbcms_embedded_applications')->value('entry_url') === '/old', 'Replay lost data.');
  $migration->down();
  $check(DB::table($table)->count() === 1, 'Update rollback lost the release.');
  $migration->up();
  foreach ([1062 => $release, 1452 => ['application_id' => 99999] + $release] as $code => $data) {
    try {
      DB::table($table)->insert($data);
      throw new RuntimeException('Expected constraint rejection.');
    } catch (QueryException $e) {
      $check($e->errorInfo[1] === $code, 'Unexpected constraint.');
    }
  }
  DB::table('wbcms_embedded_applications')->where('id', $appId)->delete();
  $check(DB::table($table)->count() === 0 && count(Schema::getForeignKeys($table)) === 2, 'Cascade failed.');
  if (! $upgrade) {
    $fresh = require dirname(__DIR__, 2).'/database/migrations/fresh/'.$file;
    $fresh->down();
    $check(! Schema::hasTable($table) && Schema::hasTable('wbcms_sites'), 'Fresh rollback failed.');
    $fresh->up();
    $check(count(Schema::getForeignKeys($table)) === 2, 'Fresh migration replay failed.');
  }
  echo 'PASS MySQL '.$version.' '.($upgrade ? 'upgrade + partial DDL recovery' : 'fresh').' + replay + unique + FK'.PHP_EOL;
} finally {
  if ($created) {
    $pdo->exec('DROP DATABASE '.$database);
  }
}
