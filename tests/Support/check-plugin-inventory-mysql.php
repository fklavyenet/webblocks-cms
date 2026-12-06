<?php

declare(strict_types=1);

// Disposable SQL acceptance; never reads a host .env or connects to its database.
require dirname(__DIR__, 2).'/vendor/autoload.php';

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\Foundation\Application;
use WebBlocks\Cms\Models\SystemSetting;
use WebBlocks\Cms\Support\Relational\OperationalSchema;
use WebBlocks\Cms\Support\System\Updates\PluginInventoryTelemetry;
use WebBlocks\Cms\WebBlocksCmsServiceProvider;

$worker = ($argv[1] ?? '') === 'worker';
$database = $worker ? getenv('CMS_INVENTORY_TEST_DB') : 'cms_inventory_'.bin2hex(random_bytes(6));
if (! is_string($database) || ! preg_match('/\Acms_inventory_[a-f0-9]{12}\z/', $database)) {
  throw new RuntimeException('Invalid disposable database name.');
}
$host = getenv('CMS_INVENTORY_TEST_HOST') ?: '127.0.0.1';
$port = getenv('CMS_INVENTORY_TEST_PORT') ?: '3306';
$user = getenv('CMS_INVENTORY_TEST_USER') ?: 'root';
$password = getenv('CMS_INVENTORY_TEST_PASSWORD') ?: '';
$pdo = new PDO("mysql:host={$host};port={$port};charset=utf8mb4", $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$root = sys_get_temp_dir().'/'.$database;
if (! $worker) {
  $pdo->exec("CREATE DATABASE `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
  mkdir($root);
}

try {
  $app = Application::create(options: ['load_environment_variables' => false, 'enabled_package_discoveries' => false]);
  config([
    'database.default' => 'inventory',
    'database.connections.inventory' => ['driver' => 'mysql', 'host' => $host, 'port' => $port,
      'database' => $database, 'username' => $user, 'password' => $password, 'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'strict' => true],
    'cache.default' => 'array', 'webblocks-cms.routes.admin' => false, 'webblocks-cms.routes.public' => false,
    'webblocks-cms.migrations.load' => false, 'webblocks-cms.install.load_routes' => false,
    'webblocks-plugins.install.root' => $root,
  ]);
  $app->register(WebBlocksCmsServiceProvider::class);
  $app->boot();
  $capture = new ReflectionMethod(PluginInventoryTelemetry::class, 'capture');
  $reporter = app(PluginInventoryTelemetry::class);
  if ($worker) {
    while (microtime(true) < (float) getenv('CMS_INVENTORY_TEST_START')) {
      usleep(1000);
    }
    echo $capture->invoke($reporter, str_repeat('a', 64))['sequence'];
    exit;
  }
  // Identical scalar table shape to the shipped fresh schema; no new migration.
  Schema::create('wbcms_system_settings', function (Blueprint $table): void {
    $table->id();
    $table->string('key')->unique();
    $table->longText('value')->nullable();
    $table->timestamps();
  });
  OperationalSchema::ensure();
  DB::table('wbcms_system_settings')->insert(['key' => 'unrelated-existing-setting', 'value' => 'preserved']);
  $assert = static function (bool $ok, string $message): void {
    if (! $ok) {
      throw new RuntimeException($message);
    }
  };
  $key = PluginInventoryTelemetry::SEQUENCE_KEY;
  $value = static fn () => SystemSetting::query()->where('key', $key)->value('value');
  $assert($capture->invoke($reporter, str_repeat('a', 64))['sequence'] === 1, 'Fresh counter failed.');
  (new ReflectionMethod($reporter, 'raiseFloor'))->invoke($reporter, 50);
  $assert($capture->invoke($reporter, str_repeat('a', 64))['sequence'] === 51, 'Restore floor failed.');
  $fail = true;
  DB::connection()->beforeExecuting(function ($sql) use (&$fail): void {
    if ($fail && str_starts_with($sql, 'update `wbcms_system_settings`')) {
      throw new RuntimeException('Synthetic SQL write failure');
    }
  });
  try {
    $capture->invoke($reporter, str_repeat('a', 64));
    throw new LogicException('Expected SQL write failure.');
  } catch (RuntimeException $exception) {
    $assert($exception->getMessage() === 'Synthetic SQL write failure', 'Unexpected failure.');
  }
  $fail = false;
  $assert($value() === '51', 'Failed transaction advanced counter.');
  // Concurrent first insertion exercises the unique setting key and row lock.
  SystemSetting::query()->where('key', $key)->delete();
  $environment = array_merge(getenv(), ['CMS_INVENTORY_TEST_DB' => $database, 'CMS_INVENTORY_TEST_START' => (string) (microtime(true) + 2)]);
  $processes = [];
  for ($index = 0; $index < 6; $index++) {
    $process = proc_open([PHP_BINARY, __FILE__, 'worker'], [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__, 2), $environment);
    $processes[] = [$process, $pipes];
  }
  $sequences = [];
  foreach ($processes as [$process, $pipes]) {
    $output = stream_get_contents($pipes[1]);
    $error = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exit = proc_close($process);
    if ($exit !== 0 || $error !== '' || ! ctype_digit(trim($output))) {
      fwrite(STDERR, substr($output.$error, 0, 2000));
      throw new RuntimeException('Concurrent worker failed.');
    }
    $sequences[] = (int) $output;
  }
  sort($sequences);
  $assert($sequences === [1, 2, 3, 4, 5, 6] && $value() === '6', 'Concurrent capture was not serialized.');
  $assert(DB::table('wbcms_system_settings')->where('key', 'unrelated-existing-setting')->value('value') === 'preserved', 'Existing setting changed.');
  echo 'PASS '.DB::selectOne('SELECT VERSION() AS v')->v.': scalar fresh/restore floor, SQL rollback/retry, six concurrent first captures, existing data preserved.'.PHP_EOL;
} catch (Throwable $exception) {
  fwrite(STDERR, 'FAIL: '.$exception::class.': '.$exception->getMessage().PHP_EOL);
  $failed = true;
} finally {
  if (! $worker) {
    $pdo->exec("DROP DATABASE `{$database}`");
    File::deleteDirectory($root);
  }
}

exit(isset($failed) ? 1 : 0);
