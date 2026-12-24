<?php

/** Fresh/upgrade/partial-DDL probes in an exclusively created disposable database. */
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\Foundation\Application;
use WebBlocks\Cms\Support\System\Updates\DependencyAuditRetirement;
use WebBlocks\Cms\Support\System\Updates\DependencyAuditStore;
use WebBlocks\Cms\Support\System\Updates\DependencySecurityException;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$database = 'wbcms_dep_security_'.bin2hex(random_bytes(6));
$socket = getenv('CMS_DEP_TEST_SOCKET') ?: '';
$host = getenv('CMS_DEP_TEST_HOST') ?: '127.0.0.1';
$port = getenv('CMS_DEP_TEST_PORT') ?: '3306';
$user = getenv('CMS_DEP_TEST_USER') ?: 'root';
$password = getenv('CMS_DEP_TEST_PASSWORD') ?: '';
$pdo = new PDO($socket !== '' ? 'mysql:unix_socket='.$socket : 'mysql:host='.$host.';port='.$port, $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$version = $pdo->query('SELECT VERSION()')->fetchColumn();
if (str_contains($version, 'MariaDB') && ! in_array('--allow-mariadb', $argv, true)) {
  throw new RuntimeException('MySQL required; --allow-mariadb explicitly selects compatibility verification.');
}
$created = false;
try {
  $pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
  $created = true;
  $app = Application::create(options: ['load_environment_variables' => false, 'enabled_package_discoveries' => false]);
  config(['database.default' => 'dependency_probe', 'database.connections.dependency_probe' => [
    'driver' => 'mysql', 'host' => $host, 'port' => $port, 'unix_socket' => $socket, 'database' => $database,
    'username' => $user, 'password' => $password, 'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'strict' => true,
  ]]);
  $assert = static function (bool $ok, string $message): void {
    if (! $ok) {
      throw new RuntimeException($message);
    }
  };
  foreach (['fresh', 'upgrade'] as $mode) {
    Schema::create('wbcms_system_update_runs', function (Blueprint $t): void {
      $t->id();
      $t->string('status')->default('success');
      $t->boolean('recovery_required')->default(false);
    });
    Schema::create('wbcms_admin_update_operations', function (Blueprint $t) use ($mode): void {
      $t->uuid('id')->primary();
      $t->string('status')->default('success');
      $t->unsignedBigInteger('system_update_run_id')->nullable();
      $t->boolean('recovery_required')->default(false);
      $t->unsignedBigInteger('user_id')->nullable($mode === 'fresh');
      $t->string('checksum_sha256', 64)->nullable($mode === 'fresh');
    });
    $migration = require dirname(__DIR__, 2).'/database/migrations/'.($mode === 'fresh' ? 'fresh' : 'updates').'/2026_12_24_090000_create_dependency_security_checks.php';
    $migration->up();
    (new DependencyAuditStore)->assertReady();
    $run = DB::table('wbcms_system_update_runs')->insertGetId([]);
    $id = DB::table('wbcms_dependency_checks')->insertGetId([
      'system_update_run_id' => $run, 'stage' => 'before', 'scope' => 'lock', 'status' => 'issues',
      'manifest_sha256' => str_repeat('a', 64), 'lock_sha256' => str_repeat('b', 64), 'checked_at' => now(),
    ]);
    DB::table('wbcms_dependency_findings')->insert([
      'check_id' => $id, 'package_name' => 'example/runtime', 'package_version' => '1.0.0', 'scope' => 'production',
      'advisory_id' => 'PKSA-fixture', 'severity' => 'high', 'affected_versions' => '<1.0.1',
    ]);
    // Simulate CREATE having committed, followed by an interrupted FK/index DDL.
    Schema::table('wbcms_dependency_checks', function (Blueprint $t): void {
      $t->dropForeign('wbcms_dep_check_run_fk');
      $t->dropIndex('wbcms_dep_check_run_stage_idx');
    });
    Schema::table('wbcms_dependency_findings', function (Blueprint $t): void {
      $t->dropForeign('wbcms_dep_finding_check_fk');
      $t->dropUnique('wbcms_dep_finding_identity_uq');
    });
    Schema::drop('wbcms_dependency_changes');
    $migration->up();
    $migration->up();
    $assert(DB::table('wbcms_dependency_checks')->where('id', $id)->value('status') === 'issues', 'Retry lost a saved check.');
    $assert(DB::table('wbcms_dependency_findings')->where('check_id', $id)->count() === 1, 'Retry lost a saved finding.');
    $assert(count(Schema::getForeignKeys('wbcms_dependency_checks')) === 2, 'Retry did not repair parent constraints.');
    $assert(Schema::hasIndex('wbcms_dependency_findings', 'wbcms_dep_finding_identity_uq'), 'Retry did not repair uniqueness.');
    $columns = collect(Schema::getColumns('wbcms_admin_update_operations'))->keyBy('name');
    $assert($columns['user_id']['nullable'] && $columns['checksum_sha256']['nullable'], 'Dependency-only actor/checksum remain required.');
    $prepare = require dirname(__DIR__, 2).'/database/migrations/updates/2026_12_24_140000_prepare_transient_dependency_verification.php';
    $prepare->up();
    $prepare->up();
    DB::table('wbcms_system_update_runs')->where('id', $run)->update(['status' => 'running']);
    putenv('WEBBLOCKS_UPDATE_RUN_ID='.$run);
    try {
      (new DependencyAuditRetirement)->execute();
      throw new RuntimeException('An active old engine lost its audit tables.');
    } catch (DependencySecurityException) {
      $assert(DB::table('wbcms_dependency_findings')->count() === 1, 'Guard removed legacy findings.');
    }
    DB::table('wbcms_system_update_runs')->where('id', $run)->update(['dependency_verification_protocol' => 2]);
    Schema::drop('wbcms_dependency_changes');
    (new DependencyAuditRetirement)->execute();
    (new DependencyAuditRetirement)->execute();
    foreach (DependencyAuditRetirement::TABLES as $table) {
      $assert(! Schema::hasTable($table), 'Retirement left an audit table.');
    }
    $assert(DB::table('wbcms_system_update_runs')->where('id', $run)->value('status') === 'running', 'Retirement altered update history.');
    putenv('WEBBLOCKS_UPDATE_RUN_ID');
    // Recreate only to test the older migration's native FK contract in isolation.
    $migration->up();
    DB::table('wbcms_system_update_runs')->where('id', $run)->delete();
    $assert(DB::table('wbcms_dependency_checks')->count() === 0 && DB::table('wbcms_dependency_findings')->count() === 0, 'Native run retention does not cascade.');
    foreach (['wbcms_dependency_findings', 'wbcms_dependency_changes', 'wbcms_dependency_checks', 'wbcms_admin_update_operations', 'wbcms_system_update_runs'] as $table) {
      Schema::drop($table);
    }
  }
  echo 'PASS '.$version.'; fresh/upgrade, partial-DDL repair, repeated retry, data preservation, nullable admission fields, FK cascades, legacy-worker guard and complete audit-table retirement.'.PHP_EOL;
} catch (Throwable $failure) {
  fwrite(STDERR, $failure->getMessage().PHP_EOL);
  $failed = true;
} finally {
  if ($created) {
    $pdo->exec('DROP DATABASE `'.$database.'`');
  }
}
exit(isset($failed) ? 1 : 0);
