<?php

namespace WebBlocks\Cms\Tests\Integration;

use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use WebBlocks\Cms\Support\Relational\SettingScalar;
use WebBlocks\Cms\Tests\TestCase;

/** Real-engine migration checks; only a uniquely named disposable database is touched. */
class BrandMediaUpgradeDatabaseTest extends TestCase
{
  public function test_mysql_compatible_fresh_upgrade_and_partial_retry_preserve_typed_values_and_foreign_keys(): void
  {
    if (! $socket = getenv('WEBBLOCKS_CMS_BRAND_TEST_MYSQL_SOCKET')) {
    $this->markTestSkipped('Set WEBBLOCKS_CMS_BRAND_TEST_MYSQL_SOCKET for isolated brand schema checks.');
    }
    $database = 'wb_brand_upgrade_'.bin2hex(random_bytes(6));
    $original = config('database.default');
    $connection = ['driver' => 'mysql', 'unix_socket' => $socket, 'host' => 'localhost', 'database' => '', 'username' => getenv('WEBBLOCKS_CMS_BRAND_TEST_MYSQL_USER') ?: 'root', 'password' => '', 'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'prefix' => '', 'strict' => true];
    config(['database.connections.brand_admin' => $connection]);
    $admin = DB::connection('brand_admin');
    $admin->statement('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
    try {
      config(['database.connections.brand_probe' => array_replace($connection, ['database' => $database]), 'database.default' => 'brand_probe']);
      $engine = DB::selectOne('SELECT VERSION() AS version')->version;
      $tables = ['wbcms_block_media_settings' => 'wbcms_setting_documents', 'wbcms_snapshot_block_media_settings' => 'wbcms_persistent_documents'];
      foreach ($tables as $table => $owner) {
        Schema::create($owner, fn (Blueprint $blueprint) => $blueprint->id());
        Schema::create($table, function (Blueprint $blueprint) use ($owner, $table): void {
          $blueprint->foreignId('document_id')->constrained($owner, indexName: 'brand_owner_'.substr(md5($table), 0, 8))->cascadeOnDelete();
          $blueprint->unsignedInteger('item_index');
          SettingScalar::columns($blueprint, 'viewer_group', 'text');
          $blueprint->primary(['document_id', 'item_index'], 'brand_pk_'.substr(md5($table), 0, 8));
        });
        DB::table($owner)->insert(['id' => 1]);
        DB::table($table)->insert(['document_id' => 1, 'item_index' => 0, ...SettingScalar::pack('viewer_group', 'text', 'preserved-'.$table)]);
      }
      $fresh = require dirname(__DIR__, 2).'/database/migrations/fresh/2026_12_13_050000_ensure_image_usage_settings.php';
      $upgrade = require dirname(__DIR__, 2).'/database/migrations/updates/2026_12_13_050000_ensure_image_usage_settings.php';
      $columns = ['image_usage', 'image_usage_kind', 'image_usage_text'];
      $assertColumns = function () use ($tables, $columns): void {
        foreach ($tables as $table => $owner) {
        foreach ($columns as $column) {
        $this->assertTrue(Schema::hasColumn($table, $column));
        }
        }
      };
      $fresh->up();
      $fresh->up();
      $assertColumns();
      foreach ($tables as $table => $owner) {
        DB::table($table)->update(SettingScalar::pack('image_usage', 'text', 'logo'));
        $this->assertSame('logo', SettingScalar::unpack(DB::table($table)->first(), 'image_usage', 'text'));
        Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropColumn($columns));
      }
      $upgrade->up();
      $upgrade->up();
      $assertColumns();
      foreach ($tables as $table => $owner) {
        $this->assertSame('preserved-'.$table, DB::table($table)->value('viewer_group'));
        Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropColumn($columns));
      }
      $interrupted = false;
      DB::connection()->beforeExecuting(function ($sql) use (&$interrupted): void {
        if (! $interrupted && str_starts_with(strtolower($sql), 'alter table') && str_contains($sql, 'wbcms_snapshot_block_media_settings') && str_contains($sql, 'image_usage_kind')) {
          $interrupted = true;
          DB::table('wbcms_block_media_settings')->update(SettingScalar::pack('image_usage', 'text', 'logo'));
          throw new RuntimeException('Synthetic interrupted DDL.');
        }
      });
      try {
      $upgrade->up();
      $this->fail('Expected interrupted DDL.');
      } catch (RuntimeException $error) {
      $this->assertSame('Synthetic interrupted DDL.', $error->getMessage());
      }
      $this->assertTrue(Schema::hasColumn('wbcms_snapshot_block_media_settings', 'image_usage'));
      $this->assertFalse(Schema::hasColumn('wbcms_snapshot_block_media_settings', 'image_usage_kind'));
      $upgrade->up();
      $upgrade->up();
      $assertColumns();
      $upgrade->down();
      $this->assertSame('logo', DB::table('wbcms_block_media_settings')->value('image_usage'));
      foreach ($tables as $table => $owner) {
        $this->assertSame('preserved-'.$table, DB::table($table)->value('viewer_group'));
        $this->assertSame(1, DB::table($table)->count());
        try {
        DB::table($table)->insert(['document_id' => 99999, 'item_index' => 0]);
        $this->fail('Foreign key must remain enforced.');
        } catch (QueryException $error) {
        $this->assertSame(1452, $error->errorInfo[1]);
        }
      }
      Schema::create('wbcms_media', fn (Blueprint $table) => $table->id());
      DB::table('wbcms_media')->insert(['id' => 1]);
      foreach (['fresh', 'updates'] as $track) {
        Schema::create('wbcms_sites', function (Blueprint $table): void {
          $table->id();
          $table->unsignedBigInteger('favicon_media_id')->nullable();
        });
        DB::table('wbcms_sites')->insert(['id' => 1, 'favicon_media_id' => 1]);
        $icons = require dirname(__DIR__, 2).'/database/migrations/'.$track.'/2026_12_28_200000_add_dark_site_favicon.php';
        $icons->up();
        $this->assertNull(DB::table('wbcms_sites')->value('dark_favicon_media_id'));
        DB::table('wbcms_media')->insert(['id' => 2]);
        DB::table('wbcms_sites')->update(['dark_favicon_media_id' => 2]);
        Schema::table('wbcms_sites', fn (Blueprint $table) => $table->dropForeign('wb_site_dark_icon_fk'));
        $icons->up();
        $icons->up();
        $this->assertSame(2, DB::table('wbcms_sites')->value('dark_favicon_media_id'));
        DB::table('wbcms_media')->where('id', 2)->delete();
        $this->assertNull(DB::table('wbcms_sites')->value('dark_favicon_media_id'));
        $this->assertSame(1, DB::table('wbcms_sites')->value('favicon_media_id'));
        Schema::drop('wbcms_sites');
      }
      if ($path = getenv('WEBBLOCKS_CMS_BRAND_TEST_RECEIPT')) {
      file_put_contents($path, json_encode(['engine' => $engine, 'scope' => 'brand media live/snapshot migration tables and site icons', 'fresh' => true, 'upgrade' => true, 'partial_ddl_retry' => true, 'typed_values_preserved' => true, 'foreign_keys_preserved' => true], JSON_PRETTY_PRINT)."\n");
      }
    } finally {
      config(['database.default' => $original]);
      DB::purge('brand_probe');
      $admin->statement('DROP DATABASE `'.$database.'`');
      DB::purge('brand_admin');
    }
  }
}
