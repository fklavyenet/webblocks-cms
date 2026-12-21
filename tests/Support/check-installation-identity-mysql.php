<?php

/** Real MySQL only; creates and removes its own disposable database. */
use Illuminate\Database\QueryException;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\Foundation\Application;
use Symfony\Component\Process\Process;
use WebBlocks\Cms\Actions\Installation\AdoptInstallationIdentity;
use WebBlocks\Cms\Actions\Installation\ReportInstallation;
use WebBlocks\Cms\Actions\Installation\ResolveInstallationEnvironment;
use WebBlocks\Cms\Support\Installation\InstallationIdentityRepository;
use WebBlocks\Cms\Support\Installation\InstallationRestoreContext;
use WebBlocks\Cms\Support\Installation\InstallationSchema;
use WebBlocks\Cms\Support\System\DatabaseDumpWriter;
use WebBlocks\Cms\Support\System\DatabaseRestoreRunner;
use WebBlocks\Cms\Support\Updates\ReleaseDefaults;
use WebBlocks\Cms\WebBlocksCmsServiceProvider;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$forkWorker = in_array('--fork-worker', $argv, true);
$worker = $forkWorker || in_array('--adopt-worker', $argv, true);
$database = $worker ? getenv('IDENTITY_TEST_DATABASE') : 'wbcms_identity_'.bin2hex(random_bytes(6));
if (! is_string($database) || ! preg_match('/\Awbcms_identity_[a-f0-9]{12}\z/', $database)) {
  throw new RuntimeException('A disposable identity database is required.');
}
$socket = getenv('IDENTITY_TEST_SOCKET') ?: '/tmp/mysql.sock';
$user = getenv('IDENTITY_TEST_USER') ?: 'root';
$password = getenv('IDENTITY_TEST_PASSWORD') ?: '';
$pdo = new PDO('mysql:unix_socket='.$socket, $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$version = $pdo->query('SELECT VERSION()')->fetchColumn();
if (! str_starts_with($version, '8.0.') || str_contains($version, 'MariaDB')) {
  throw new RuntimeException('MySQL 8.0 is required, not a compatible replacement.');
}
$root = sys_get_temp_dir().'/'.$database;
$created = false;
try {
  if (! $worker) {
    $pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $created = true;
    mkdir($root.'/storage/app/identity', 0700, true);
    mkdir($root.'/public', 0700, true);
  }
  $app = Application::create(options: ['load_environment_variables' => false, 'enabled_package_discoveries' => false]);
  $app->useStoragePath($root.'/storage');
  $app->usePublicPath($root.'/public');
  config(['database.default' => 'identity', 'database.connections.identity' => ['driver' => 'mysql', 'unix_socket' => $socket,
    'database' => $database, 'username' => $user, 'password' => $password, 'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'strict' => true],
    'app.key' => 'base64:'.base64_encode(str_repeat('i', 32)),
    'cache.default' => 'array', 'webblocks-cms.routes.admin' => false, 'webblocks-cms.routes.public' => false,
    'webblocks-cms.migrations.load' => false, 'webblocks-cms.install.load_routes' => false,
    'webblocks-updates.installer.workspace_root' => 'app/identity']);
  $app->register(WebBlocksCmsServiceProvider::class);
  $app->boot();
  if ($worker) {
    if ($forkWorker) {
      app(ResolveInstallationEnvironment::class)->execute('fork', '95278d96-d8a5-4c43-b2c1-8a643ff4d750', '09a5872e-f11d-4c90-bb3d-a010a5fca249');
      exit(0);
    }
    $id = app(AdoptInstallationIdentity::class)->execute();
    if ($id !== '95278d96-d8a5-4c43-b2c1-8a643ff4d750') {
    throw new RuntimeException('Worker did not preserve the old UUID.');
    }
    exit(0);
  }
  foreach (glob(dirname(__DIR__, 2).'/database/migrations/fresh/*.php') as $path) {
    if (! str_ends_with($path, '_create_installation_identity.php')) {
    (require $path)->up();
    }
  }
  (require dirname(__DIR__, 2).'/database/migrations/fresh/2026_12_21_120000_create_installation_identity.php')->up();
  Schema::drop('wbcms_installation_connections');
  DB::statement('ALTER TABLE wbcms_installation_aliases DROP INDEX wbi_alias_uq');
  InstallationSchema::ensure();
  $id = '95278d96-d8a5-4c43-b2c1-8a643ff4d750';
  DB::table('wbcms_system_settings')->insert(['key' => 'telemetry.installation_id', 'value' => $id]);
  DB::table('wbcms_system_settings')->insert(['key' => 'system.installed_version', 'value' => '1.167.3']);
  (require dirname(__DIR__, 2).'/database/migrations/updates/2026_12_21_120000_create_installation_identity.php')->up();
  if (app(InstallationIdentityRepository::class)->id() !== $id) {
  throw new RuntimeException('Upgrade replaced the old UUID.');
  }
  $before = DB::table('wbcms_installation_aliases')->get()->toArray();
  DB::statement('ALTER TABLE wbcms_installation_aliases DROP INDEX wbi_alias_uq');
  InstallationSchema::ensure();
  InstallationSchema::ensure();
  if ($before != DB::table('wbcms_installation_aliases')->get()->toArray()) {
  throw new RuntimeException('Partial DDL retry altered aliases.');
  }
  try {
  DB::table('wbcms_installation_aliases')->insert((array) $before[0]);
  throw new LogicException('Duplicate accepted.');
  } catch (QueryException) {
  }
  foreach (InstallationSchema::TABLES as $name) {
  DB::table(InstallationSchema::table($name))->delete();
  }
  $environment = ['IDENTITY_TEST_DATABASE' => $database, 'IDENTITY_TEST_SOCKET' => $socket, 'IDENTITY_TEST_USER' => $user, 'IDENTITY_TEST_PASSWORD' => $password];
  $children = [new Process([PHP_BINARY, __FILE__, '--adopt-worker'], null, $environment), new Process([PHP_BINARY, __FILE__, '--adopt-worker'], null, $environment)];
  foreach ($children as $child) {
  $child->start();
  }
  foreach ($children as $child) {
    $child->wait();
    if (! $child->isSuccessful()) {
    throw new RuntimeException('Concurrent identity adoption failed: '.$child->getErrorOutput());
    }
  }
  if (DB::table('wbcms_installations')->count() !== 1 || DB::table('wbcms_installation_events')->count() !== 1) {
  throw new RuntimeException('Concurrent adoption duplicated the identity.');
  }
  if ($fixture = getenv('IDENTITY_CONTINUITY_FIXTURE')) {
    $app['env'] = 'production';
    config(['webblocks-updates.telemetry.enabled' => true, 'publisher-client.telemetry.enabled' => true]);
    Http::fake(fn ($request) => Http::response(['status' => 'ok', 'data' => [
      'schema_version' => 3, 'result' => 'accepted', 'sequence' => $request['sequence'],
      'accepted_at' => now('UTC')->format('Y-m-d\TH:i:s\Z'),
      'continuity' => ['state' => 'linked', 'production_id' => 1042, 'matched_alias_digests' => [
        hash('sha256', 'production_v2|'.$request['continuity']['production_id']),
        hash('sha256', 'legacy_uuid|'.$request['installation_id']),
      ]],
    ]]));
    $result = app(ReportInstallation::class)->afterCheck((object) [
      'product' => 'webblocks-cms', 'serverUrl' => ReleaseDefaults::SERVER_URL,
      'state' => 'up_to_date', 'serverReachable' => true, 'channel' => 'stable', 'installedVersion' => '1.168.0',
    ]);
    if ($result['state'] !== 'accepted') {
      throw new RuntimeException('CMS continuity fixture was not accepted.');
    }
    $body = Http::recorded()->first()[0]->body();
    $file = @fopen($fixture, 'xb');
    if ($file === false) {
      throw new RuntimeException('Continuity fixture output already exists or is unavailable.');
    }
    chmod($fixture, 0600);
    fwrite($file, $body);
    fclose($file);
    $app['env'] = 'testing';
  }
  $children = [new Process([PHP_BINARY, __FILE__, '--fork-worker'], null, $environment), new Process([PHP_BINARY, __FILE__, '--fork-worker'], null, $environment)];
  foreach ($children as $child) {
  $child->start();
  }
  foreach ($children as $child) {
    $child->wait();
    if (! $child->isSuccessful()) {
    throw new RuntimeException('Concurrent fork failed: '.$child->getErrorOutput());
    }
  }
  if (DB::table('wbcms_installation_events')->count() !== 2 || app(InstallationIdentityRepository::class)->id() === $id) {
  throw new RuntimeException('Fork retry duplicated or lost the result.');
  }
  $id = app(InstallationIdentityRepository::class)->id();
  if ($fixture = getenv('IDENTITY_REPORT_FIXTURE')) {
    $app['env'] = 'production';
    config(['webblocks-updates.telemetry.enabled' => true, 'publisher-client.telemetry.enabled' => true]);
    Http::fake(fn ($request) => Http::response(['status' => 'ok', 'data' => [
      'schema_version' => 3, 'result' => 'accepted', 'sequence' => $request['sequence'], 'accepted_at' => now('UTC')->format('Y-m-d\TH:i:s\Z'),
    ]]));
    $result = app(ReportInstallation::class)->afterCheck((object) [
      'product' => 'webblocks-cms', 'serverUrl' => ReleaseDefaults::SERVER_URL,
      'state' => 'up_to_date', 'serverReachable' => true, 'channel' => 'stable', 'installedVersion' => '1.167.3',
    ]);
    if ($result['state'] !== 'accepted') {
    throw new RuntimeException('CMS report fixture was not accepted.');
    }
    $body = Http::recorded()->first()[0]->body();
    $file = fopen($fixture, 'xb');
    chmod($fixture, 0600);
    fwrite($file, $body);
    fclose($file);
  }
  $dump = $root.'/source.sql';
  app(DatabaseDumpWriter::class)->dumpTo($dump);
  $recovery = app(InstallationRestoreContext::class);
  $plan = $recovery->prepare('clone', hash_file('sha256', $dump));
  $recovery->importing($plan, 'synthetic-safety.zip');
  app(DatabaseRestoreRunner::class)->restoreFrom($dump);
  if (app(InstallationIdentityRepository::class)->environmentState() !== 'restore_pending') {
  throw new RuntimeException('Restore control plane was lost.');
  }
  $recovery->finish($recovery->prepare('clone', hash_file('sha256', $dump)));
  if (app(InstallationIdentityRepository::class)->id() !== $plan->selected_uuid || $plan->selected_uuid === $id) {
  throw new RuntimeException('Clone identity was not resumed.');
  }
  $legacyPlan = $recovery->prepare('recover', str_repeat('b', 64));
  $recovery->importing($legacyPlan, 'legacy-safety.zip');
  DB::table('wbcms_system_settings')->updateOrInsert(['key' => 'telemetry.installation_id'], ['value' => '95278d96-d8a5-4c43-b2c1-8a643ff4d750']);
  $recovery->finish($recovery->prepare('recover', str_repeat('b', 64)));
  if (app(InstallationIdentityRepository::class)->id() !== '95278d96-d8a5-4c43-b2c1-8a643ff4d750') {
  throw new RuntimeException('Legacy recovery lost its source UUID.');
  }
  echo 'PASS MySQL '.$version.'; fresh/upgrade, partial-DDL retry, uniqueness, concurrent adoption/fork and canonical/legacy SQL restore/resume.'.PHP_EOL;
} finally {
  if ($created) {
    DB::disconnect();
    $pdo->exec('DROP DATABASE `'.$database.'`');
    (new Filesystem)->deleteDirectory($root);
  }
}
