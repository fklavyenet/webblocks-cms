<?php

declare(strict_types=1);

// Dedicated disposable database only; never load a consuming application's .env.
require dirname(__DIR__, 2).'/vendor/autoload.php';

use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\Foundation\Application;
use WebBlocks\Cms\WebBlocksCmsServiceProvider;

$database = 'cms_install_dates_'.bin2hex(random_bytes(6));
$host = getenv('CMS_INSTALL_DATES_TEST_HOST') ?: '127.0.0.1';
$port = getenv('CMS_INSTALL_DATES_TEST_PORT') ?: '3306';
$user = getenv('CMS_INSTALL_DATES_TEST_USER') ?: 'root';
$password = getenv('CMS_INSTALL_DATES_TEST_PASSWORD') ?: '';
$pdo = new PDO("mysql:host={$host};port={$port};charset=utf8mb4", $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec("CREATE DATABASE `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$root = dirname(__DIR__, 2);

try {
  $app = Application::create(options: ['load_environment_variables' => false, 'enabled_package_discoveries' => false]);
  config([
    'database.default' => 'installation_dates',
    'database.connections.installation_dates' => [
      'driver' => 'mysql', 'host' => $host, 'port' => $port, 'database' => $database,
      'username' => $user, 'password' => $password, 'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'strict' => true,
    ],
    'cache.default' => 'array', 'webblocks-cms.routes.admin' => false, 'webblocks-cms.routes.public' => false,
    'webblocks-cms.migrations.load' => false, 'webblocks-cms.install.load_routes' => false,
  ]);
  $app->register(WebBlocksCmsServiceProvider::class);
  $app->boot();
  $assert = static function (bool $ok, string $message): void {
    if (! $ok) {
      throw new RuntimeException($message);
    }
  };
  foreach (glob($root.'/database/migrations/fresh/*.php') as $path) {
    (require $path)->up();
  }
  $tables = ['wbcms_plugin_lifecycles', 'wbcms_native_language_packs'];
  foreach ($tables as $table) {
    $assert(Schema::hasColumn($table, 'installed_at'), 'Fresh installation is missing its date column.');
  }
  DB::table($tables[0])->insert(['root_hash' => str_repeat('a', 64), 'handle' => 'synthetic-plugin', 'version' => '', 'enabled_version' => '1.0.0']);
  DB::table($tables[1])->insert(['code' => 'zz', 'name' => 'Synthetic language', 'source_version' => '1.157.1', 'release_version' => '1.0.0', 'checksum' => str_repeat('b', 64)]);
  DB::table('wbcms_native_language_lines')->insert(['language_code' => 'zz', 'catalog_group' => 'synthetic', 'translation_key' => 'label', 'source_hash' => str_repeat('c', 64), 'translation' => 'Preserved']);
  $dropDates = static function () use ($tables): void {
    foreach ($tables as $table) {
      Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropColumn('installed_at'));
    }
  };
  $migration = require $root.'/database/migrations/updates/2026_12_14_180000_record_extension_installation_dates.php';
  $dropDates();
  $migration->up();
  foreach ($tables as $table) {
    $assert(DB::table($table)->value('installed_at') === null, 'Upgrade invented a historical installation date.');
  }
  $dropDates();
  $fail = true;
  DB::connection()->beforeExecuting(static function ($sql) use (&$fail): void {
    if ($fail && str_starts_with($sql, 'alter table `wbcms_native_language_packs`')) {
      throw new RuntimeException('Synthetic second-table DDL failure');
    }
  });
  try {
    $migration->up();
    throw new LogicException('Expected partial DDL failure.');
  } catch (RuntimeException $exception) {
    $assert($exception->getMessage() === 'Synthetic second-table DDL failure', 'Unexpected migration failure.');
  }
  $assert(Schema::hasColumn($tables[0], 'installed_at') && ! Schema::hasColumn($tables[1], 'installed_at'), 'Partial failure did not retain the first committed DDL.');
  $fail = false;
  $migration->up();
  DB::table($tables[0])->update(['installed_at' => '2026-12-01 10:00:00']);
  $migration->up();
  $assert(DB::table($tables[0])->value('installed_at') === '2026-12-01 10:00:00', 'Retry overwrote a recorded date.');
  $assert(DB::table($tables[0])->value('enabled_version') === '1.0.0', 'Upgrade altered activation.');
  $assert(DB::table('wbcms_native_language_lines')->value('translation') === 'Preserved', 'Upgrade altered translations.');
  try {
    DB::table('wbcms_native_language_lines')->insert(['language_code' => 'missing', 'catalog_group' => 'synthetic', 'translation_key' => 'label', 'source_hash' => str_repeat('d', 64), 'translation' => 'Invalid']);
    throw new LogicException('Foreign key no longer enforced.');
  } catch (QueryException $exception) {
    $assert(($exception->errorInfo[0] ?? null) === '23000', 'Unexpected foreign key result.');
  }
  printf("%s: fresh installation, upgrade, partial DDL retry, retained data and foreign key verified.\n", $pdo->query('select version()')->fetchColumn());
} finally {
  DB::disconnect('installation_dates');
  $pdo->exec("DROP DATABASE `{$database}`");
}
