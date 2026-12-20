<?php

/** Disposable database only. Never reads a host .env or accepts an existing database. */
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\Foundation\Application;
use WebBlocks\Cms\Support\System\SystemSettings;
use WebBlocks\Cms\Support\System\TemporaryWorkspaceCleanup;
use WebBlocks\Cms\WebBlocksCmsServiceProvider;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$database = 'wbcms_cleanup_cache_'.bin2hex(random_bytes(6));
$socket = getenv('CMS_CLEANUP_TEST_SOCKET') ?: '';
$host = getenv('CMS_CLEANUP_TEST_HOST') ?: '127.0.0.1';
$port = getenv('CMS_CLEANUP_TEST_PORT') ?: '3306';
$user = getenv('CMS_CLEANUP_TEST_USER') ?: 'root';
$password = getenv('CMS_CLEANUP_TEST_PASSWORD') ?: '';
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
  mkdir($root.'/public', 0700, true);
  $app = Application::create(options: ['load_environment_variables' => false, 'enabled_package_discoveries' => false]);
  $app->useStoragePath($root.'/storage');
  $app->usePublicPath($root.'/public');
  config([
    'database.default' => 'cleanup',
    'database.connections.cleanup' => ['driver' => 'mysql', 'host' => $host, 'port' => $port, 'unix_socket' => $socket, 'database' => $database, 'username' => $user, 'password' => $password, 'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'strict' => true],
    'cache.default' => 'cleanup',
    'cache.stores.cleanup' => ['driver' => 'database', 'connection' => 'cleanup', 'table' => 'cache', 'lock_table' => 'cache_locks', 'lock_lottery' => [0, 100], 'prefix' => ''],
    'filesystems.disks.backups' => ['driver' => 'local', 'root' => $root.'/backups', 'throw' => true],
    'filesystems.disks.public' => ['driver' => 'local', 'root' => $root.'/public', 'throw' => true],
    'webblocks-cms.routes.admin' => false, 'webblocks-cms.routes.public' => false,
    'webblocks-cms.migrations.load' => false, 'webblocks-cms.install.load_routes' => false,
  ]);
  $app->register(WebBlocksCmsServiceProvider::class);
  $app->boot();
  foreach (['cache' => 'value', 'cache_locks' => 'owner'] as $table => $column) {
    Schema::create($table, function (Blueprint $blueprint) use ($column): void {
      $blueprint->string('key')->primary();
      $blueprint->text($column);
      $blueprint->integer('expiration');
    });
  }
  $assert = function (bool $ok, string $message): void {
    if (! $ok) {
      throw new RuntimeException($message);
    }
  };
  // Freeze cache expiration so the second upsert is truly identical, including
  // on a slow test host. The cleanup heartbeat still uses the real wall clock.
  Carbon::setTestNow(now());
  $assert(Cache::put('probe', 123, 7200), 'Initial cache insert failed.');
  $assert(Cache::put('probe', 123, 7200) === false, 'Expected a zero-row no-op upsert.');
  $assert(Cache::get('probe') === 123, 'No-op upsert lost the saved value.');
  $app->instance(SystemSettings::class, new class extends SystemSettings
  {
    public function maintenanceCleanupSettings(): array
    {
      return ['temporary_workspace_hours' => 24];
    }
  });
  $old = time() - 172800;
  foreach (range(1, 4) as $index) {
    $path = storage_path('app/temp/system-backups/2026010112000'.$index.'-abcdefgh');
    mkdir($path, 0700, true);
    file_put_contents($path.'/database.sql', 'synthetic');
    touch($path.'/database.sql', $old);
    touch($path, $old);
  }
  $cleanup = app(TemporaryWorkspaceCleanup::class);
  $assert($cleanup->preview()->candidateCount === 4, 'Expected four eligible workspaces.');
  $result = $cleanup->run();
  $assert($result->deletedCount === 4 && $result->deletedBytes === 36 && $result->failures === [], 'Cleanup stopped on a valid repeated database-cache heartbeat: deleted='.$result->deletedCount.' failures='.count($result->failures));
  $assert(Cache::get('system-updates:run:heartbeat') === null, 'Cleanup left its heartbeat behind.');
  $assert(DB::table('cache_locks')->count() === 0, 'Cleanup left its execution lease behind.');
  echo 'PASS '.$version.'; identical cache upsert returns false with verified readback; four workspaces removed; heartbeat and leases released.'.PHP_EOL;
} catch (Throwable $error) {
  $failure = $error;
} finally {
  Carbon::setTestNow();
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
