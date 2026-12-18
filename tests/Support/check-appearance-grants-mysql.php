<?php

/** Disposable database only. Never accepts an existing database name. */
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Orchestra\Testbench\Foundation\Application;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\WebBlocksCmsServiceProvider;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$database = 'wbcms_appearance_grants_'.bin2hex(random_bytes(6));
$socket = getenv('CMS_APPEARANCE_TEST_SOCKET') ?: '';
$host = getenv('CMS_APPEARANCE_TEST_HOST') ?: '127.0.0.1';
$port = getenv('CMS_APPEARANCE_TEST_PORT') ?: '3306';
$user = getenv('CMS_APPEARANCE_TEST_USER') ?: 'root';
$password = getenv('CMS_APPEARANCE_TEST_PASSWORD') ?: '';
$pdo = new PDO($socket !== '' ? 'mysql:unix_socket='.$socket : 'mysql:host='.$host.';port='.$port, $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$version = $pdo->query('SELECT VERSION()')->fetchColumn();
if (! str_starts_with($version, '8.') && ! in_array('--allow-mariadb', $argv, true)) {
  throw new RuntimeException('MySQL 8 required; available engine: '.$version.'. --allow-mariadb runs additional compatibility checks only.');
}
$root = sys_get_temp_dir().'/'.$database;
$created = false;
try {
  $pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
  $created = true;
  mkdir($root.'/public', 0700, true);
  mkdir($root.'/storage', 0700, true);
  $app = Application::create(options: ['load_environment_variables' => false, 'enabled_package_discoveries' => false]);
  $app->useStoragePath($root.'/storage');
  $app->usePublicPath($root.'/public');
  config([
    'database.default' => 'appearance',
    'database.connections.appearance' => ['driver' => 'mysql', 'host' => $host, 'port' => $port, 'unix_socket' => $socket, 'database' => $database, 'username' => $user, 'password' => $password, 'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'strict' => true],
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
  $grants = fn ($role) => DB::table('wbcms_acl_role_permissions')->where('role_id', $role)->where('permission', 'like', 'cms.appearance.%')->orderBy('permission')->pluck('permission')->all();
  $editor = DB::table('wbcms_acl_roles')->where('handle', 'editor')->value('id');
  $admin = DB::table('wbcms_acl_roles')->where('handle', 'site_admin')->value('id');
  $assert($grants($editor) === ['cms.appearance.read', 'cms.appearance.update'], 'Fresh Editor grants missing.');
  $assert($grants($admin) === ['cms.appearance.read', 'cms.appearance.update'], 'Fresh Site Admin grants missing.');
  $site = Site::create(['name' => 'Preserved studio', 'handle' => 'preserved']);
  DB::table('wbcms_acl_locks')->where('id', 4)->delete();
  DB::table('wbcms_acl_role_permissions')->where('permission', 'like', 'cms.appearance.%')->delete();
  $reader = DB::table('wbcms_acl_roles')->insertGetId(['handle' => 'old-reader', 'name' => 'Old reader', 'version' => 1, 'is_protected' => false]);
  $writer = DB::table('wbcms_acl_roles')->insertGetId(['handle' => 'old-writer', 'name' => 'Old writer', 'version' => 1, 'is_protected' => false]);
  $none = DB::table('wbcms_acl_roles')->insertGetId(['handle' => 'no-design', 'name' => 'No design', 'version' => 1, 'is_protected' => false]);
  foreach ([$reader => ['cms.site-settings.read'], $writer => ['cms.site-settings.read', 'cms.site-settings.update', 'cms.appearance.read']] as $id => $permissions) {
    foreach ($permissions as $permission) {
      DB::table('wbcms_acl_role_permissions')->insert(['role_id' => $id, 'permission' => $permission]);
    }
  }
  $before = DB::table('wbcms_acl_role_permissions')->orderBy('id')->get()->toArray();
  $versions = DB::table('wbcms_acl_roles')->orderBy('id')->pluck('version')->all();
  $fail = true;
  DB::connection()->beforeExecuting(function ($query, $bindings) use (&$fail): void {
    if ($fail && str_starts_with($query, 'insert') && str_contains($query, 'wbcms_acl_role_permissions') && in_array('cms.appearance.update', $bindings, true)) {
      throw new RuntimeException('Synthetic appearance grant interruption');
    }
  });
  $migration = require dirname(__DIR__, 2).'/database/migrations/updates/2026_12_18_180000_grant_appearance_permissions.php';
  try {
    $migration->up();
    throw new LogicException('Expected an interrupted grant migration.');
  } catch (RuntimeException $error) {
    $assert($error->getMessage() === 'Synthetic appearance grant interruption', 'Unexpected migration failure.');
  }
  $assert(! DB::table('wbcms_acl_locks')->where('id', 4)->exists(), 'Failed adoption was marked complete.');
  $assert($before == DB::table('wbcms_acl_role_permissions')->orderBy('id')->get()->toArray(), 'Failed adoption left partial grants.');
  $assert($versions === DB::table('wbcms_acl_roles')->orderBy('id')->pluck('version')->all(), 'Failed adoption changed role versions.');
  $fail = false;
  $migration->up();
  $assert($grants($reader) === ['cms.appearance.read'], 'Custom reader scope changed.');
  $assert($grants($writer) === ['cms.appearance.read', 'cms.appearance.update'], 'Custom writer scope lost.');
  $assert($grants($none) === [], 'Unrelated custom role received design authority.');
  $assert($grants($editor) === ['cms.appearance.read', 'cms.appearance.update'], 'Editor upgrade failed.');
  DB::table('wbcms_acl_role_permissions')->where('role_id', $editor)->where('permission', 'cms.appearance.update')->delete();
  $migration->up();
  $assert($grants($editor) === ['cms.appearance.read'], 'Retry restored a later revocation.');
  $assert($site->fresh()->name === 'Preserved studio', 'Authored site data changed.');
  echo 'PASS '.$version.'; fresh installation, upgrade, interrupted transaction recovery, existing partial grants, repeat execution, preserved custom scopes and later revocations.'.PHP_EOL;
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
  throw $failure;
}
