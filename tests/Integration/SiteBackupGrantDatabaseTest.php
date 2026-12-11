<?php

namespace WebBlocks\Cms\Tests\Integration;

use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use WebBlocks\Cms\Support\Access\AclSchema;
use WebBlocks\Cms\Tests\TestCase;

/** Opt-in test: creates and removes only a uniquely named disposable database. */
class SiteBackupGrantDatabaseTest extends TestCase
{
  #[Test]
  public function mysql_compatible_fresh_upgrade_and_interrupted_retry_preserve_grants_and_foreign_keys(): void
  {
    if (! $socket = getenv('WEBBLOCKS_CMS_TEST_MYSQL_SOCKET')) {
      $this->markTestSkipped('Set WEBBLOCKS_CMS_TEST_MYSQL_SOCKET for the disposable MySQL-compatible database check.');
    }
    $database = 'cms_site_backup_'.bin2hex(random_bytes(6));
    $original = config('database.default');
    $connection = ['driver' => 'mysql', 'unix_socket' => $socket, 'host' => 'localhost', 'database' => '',
      'username' => getenv('WEBBLOCKS_CMS_TEST_MYSQL_USER') ?: 'root', 'password' => getenv('WEBBLOCKS_CMS_TEST_MYSQL_PASSWORD') ?: '',
      'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'prefix' => '', 'strict' => true,
    ];
    config(['database.connections.backup_admin' => $connection]);
    $admin = DB::connection('backup_admin');
    $admin->statement('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
    try {
      config(['database.connections.backup_probe' => array_replace($connection, ['database' => $database]), 'database.default' => 'backup_probe']);
      $version = DB::selectOne('SELECT VERSION() AS version')->version;
      Schema::create('users', function (Blueprint $table): void {
        $table->id();
        $table->string('role')->nullable();
        $table->boolean('is_admin')->default(false);
      });
      Schema::create('wbcms_sites', function (Blueprint $table): void {
      $table->id();
      });
      Schema::create('wbcms_site_user', function (Blueprint $table): void {
        $table->id();
        $table->unsignedBigInteger('site_id');
        $table->unsignedBigInteger('user_id');
      });
      (new AclSchema)->migrate();
      $fresh = require dirname(__DIR__, 2).'/database/migrations/fresh/2026_12_11_230000_grant_site_backup_permissions.php';
      $fresh->up();
      $count = fn () => DB::table('wbcms_acl_role_permissions')->whereIn('permission', ['cms.site-backups.read', 'cms.site-backups.create'])->count();
      $this->assertSame(4, $count());
      $update = require dirname(__DIR__, 2).'/database/migrations/updates/2026_12_11_230000_grant_site_backup_permissions.php';
      DB::table('wbcms_acl_role_permissions')->where('permission', 'cms.site-backups.create')->delete();
      $update->up();
      $this->assertSame(2, $count());
      DB::table('wbcms_acl_locks')->where('id', 3)->delete();
      DB::table('wbcms_acl_role_permissions')->whereIn('permission', ['cms.site-backups.read', 'cms.site-backups.create'])->delete();
      $interrupted = false;
      DB::connection()->beforeExecuting(function ($sql, $bindings) use (&$interrupted): void {
        if (! $interrupted && str_starts_with($sql, 'insert') && str_contains($sql, 'wbcms_acl_role_permissions') && in_array('cms.site-backups.create', $bindings, true)) {
          $interrupted = true;
          throw new RuntimeException('Synthetic interrupted grant write');
        }
      });
      try {
        $update->up();
        $this->fail('Expected interrupted transaction.');
      } catch (RuntimeException) {
        $this->assertSame(0, $count());
        $this->assertFalse(DB::table('wbcms_acl_locks')->where('id', 3)->exists());
      }
      $update->up();
      $update->up();
      $this->assertSame(4, $count());
      try {
        DB::table('wbcms_acl_role_permissions')->insert(['role_id' => 999999, 'permission' => 'cms.site-backups.read']);
        $this->fail('Expected role foreign key rejection.');
      } catch (QueryException $exception) {
        $this->assertSame(1452, $exception->errorInfo[1]);
        $this->assertSame(4, $count());
      }
      if ($receipt = getenv('WEBBLOCKS_CMS_TEST_DB_RECEIPT')) {
        file_put_contents($receipt, json_encode(['engine' => $version, 'fresh' => true, 'upgrade' => true, 'interrupted_retry' => true, 'revocation_preserved' => true, 'foreign_keys' => true], JSON_PRETTY_PRINT)."\n");
      }
    } finally {
      config(['database.default' => $original]);
      DB::purge('backup_probe');
      $admin->statement('DROP DATABASE `'.$database.'`');
      DB::purge('backup_admin');
    }
  }
}
