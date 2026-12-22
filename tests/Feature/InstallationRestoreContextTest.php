<?php

namespace WebBlocks\Cms\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use WebBlocks\Cms\Actions\Installation\AdoptInstallationIdentity;
use WebBlocks\Cms\Support\Installation\InstallationIdentityRepository;
use WebBlocks\Cms\Support\Installation\InstallationRestoreContext;
use WebBlocks\Cms\Support\Installation\InstallationSchema;
use WebBlocks\Cms\Support\System\DatabaseDumpWriter;
use WebBlocks\Cms\Support\System\DatabaseRestoreRunner;
use WebBlocks\Cms\Tests\Support\LegacyInstallationSchema;
use WebBlocks\Cms\Tests\TestCase;

class InstallationRestoreContextTest extends TestCase
{
  private string $root;

  protected function defineDatabaseMigrations(): void
  {
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
  }

  protected function setUp(): void
  {
    parent::setUp();
    $this->root = sys_get_temp_dir().'/identity-restore-'.bin2hex(random_bytes(6));
    File::ensureDirectoryExists($this->root.'/storage/framework');
    $this->app->useStoragePath($this->root.'/storage');
    config(['webblocks-updates.installer.workspace_root' => 'app/no-legacy-source']);
  }

  protected function tearDown(): void
  {
    config(['app.maintenance.driver' => 'file']);
    app()->maintenanceMode()->deactivate();
    File::deleteDirectory($this->root);
    parent::tearDown();
  }

  public function test_clone_import_keeps_its_selected_uuid_and_requires_private_connection_repair(): void
  {
    $source = app(AdoptInstallationIdentity::class)->execute();
    DB::table('wbcms_system_settings')->insert(['key' => 'private_catalog.credential', 'value' => 'synthetic-source-credential']);
    $file = $this->root.'/source.sql';
    app(DatabaseDumpWriter::class)->dumpTo($file);
    $context = app(InstallationRestoreContext::class);
    $plan = $context->prepare('clone', hash_file('sha256', $file));
    $context->importing($plan, 'synthetic-safety.zip');
    app(DatabaseRestoreRunner::class)->restoreFrom($file);
    $this->assertTrue(app()->isDownForMaintenance());
    $this->assertSame('restore_pending', app(InstallationIdentityRepository::class)->environmentState());
    $context->finish($plan);
    $context->finish($plan);
    $this->assertSame($plan->selected_uuid, app(InstallationIdentityRepository::class)->id());
    $this->assertNotSame($source, $plan->selected_uuid);
    $context->completed($plan);
    $this->assertFalse(app()->isDownForMaintenance());
    $this->assertFalse(app(InstallationIdentityRepository::class)->mayUseConnection('private-catalog'));
    $this->assertSame('synthetic-source-credential', DB::table('wbcms_system_settings')->where('key', 'private_catalog.credential')->value('value'));
    foreach (InstallationSchema::retiredTables() as $table) {
      $this->assertFalse(Schema::hasTable($table));
    }
  }

  public function test_replace_content_preserves_destination_uuid_and_existing_private_settings(): void
  {
    $id = app(AdoptInstallationIdentity::class)->execute();
    DB::table('wbcms_system_settings')->insert(['key' => 'private_catalog.credential', 'value' => 'synthetic-destination-credential']);
    $context = app(InstallationRestoreContext::class);
    $plan = $context->prepare('replace-content', str_repeat('a', 64));
    $context->importing($plan, 'synthetic-safety.zip');
    DB::table('wbcms_system_settings')->insert(['key' => InstallationIdentityRepository::KEY, 'value' => (string) Str::uuid()]);
    DB::table('wbcms_system_settings')->where('key', 'private_catalog.credential')->update(['value' => 'synthetic-source-credential']);
    $context->finish($plan);
    $context->completed($plan);
    $this->assertSame($id, app(InstallationIdentityRepository::class)->id());
    $this->assertSame('synthetic-destination-credential', DB::table('wbcms_system_settings')->where('key', 'private_catalog.credential')->value('value'));
    $this->assertFalse(app()->isDownForMaintenance());
  }

  public function test_recovery_of_an_old_archive_retires_its_tables_and_keeps_source_uuid(): void
  {
    $source = (string) Str::uuid();
    app(AdoptInstallationIdentity::class)->execute();
    $context = app(InstallationRestoreContext::class);
    $plan = $context->prepare('recover', str_repeat('b', 64), $source);
    $context->importing($plan, 'synthetic-safety.zip');
    LegacyInstallationSchema::ensure();
    DB::table('wbcms_installations')->insert(['id' => 1, 'installation_id' => $source, 'adopted_at' => now(), 'state' => 'bound']);
    $context->finish($plan);
    $context->completed($plan);
    $this->assertSame($source, app(InstallationIdentityRepository::class)->id());
    foreach (InstallationSchema::retiredTables() as $table) {
      $this->assertFalse(Schema::hasTable($table));
    }
  }

  public function test_missing_source_uuid_never_invents_or_inherits_destination_uuid(): void
  {
    app(AdoptInstallationIdentity::class)->execute();
    $context = app(InstallationRestoreContext::class);
    $plan = $context->prepare('recover', str_repeat('c', 64));
    $context->importing($plan, 'synthetic-safety.zip');
    try {
      $context->finish($plan);
      $this->fail('Recovery invented a UUID.');
    } catch (RuntimeException) {
      $this->assertNull(app(InstallationIdentityRepository::class)->id());
      $this->assertTrue(app()->isDownForMaintenance());
      $this->assertFalse(app(InstallationIdentityRepository::class)->mayReport());
      $this->assertFalse(app(InstallationIdentityRepository::class)->mayUseConnection('publisher-test'));
      $this->assertNull(app(AdoptInstallationIdentity::class)->execute());
    }
  }

  public function test_source_manifest_and_restored_uuid_must_agree(): void
  {
    $context = app(InstallationRestoreContext::class);
    $plan = $context->prepare('recover', str_repeat('d', 64), (string) Str::uuid());
    $context->importing($plan, 'synthetic-safety.zip');
    DB::table('wbcms_system_settings')->insert(['key' => InstallationIdentityRepository::KEY, 'value' => (string) Str::uuid()]);
    $this->expectException(RuntimeException::class);
    $context->finish($plan);
  }

  public function test_recovery_does_not_release_preexisting_maintenance_mode(): void
  {
    $id = app(AdoptInstallationIdentity::class)->execute();
    app()->maintenanceMode()->activate(['time' => time(), 'status' => 503]);
    $context = app(InstallationRestoreContext::class);
    $plan = $context->prepare('recover', str_repeat('e', 64), $id);
    $context->importing($plan, 'synthetic-safety.zip');
    $context->finish($plan);
    $context->completed($plan);
    $this->assertTrue(app()->isDownForMaintenance());
    $this->assertSame($id, app(InstallationIdentityRepository::class)->id());
  }

  public function test_cache_maintenance_driver_is_rejected_before_import(): void
  {
    $id = app(AdoptInstallationIdentity::class)->execute();
    config(['app.maintenance.driver' => 'cache']);
    try {
      app(InstallationRestoreContext::class)->prepare('recover', str_repeat('f', 64));
      $this->fail('Cache maintenance would be overwritten by SQL or cache clearing.');
    } catch (RuntimeException $exception) {
      $this->assertStringContainsString('APP_MAINTENANCE_DRIVER=file', $exception->getMessage());
      $this->assertSame($id, app(InstallationIdentityRepository::class)->id());
    }
  }

  public function test_invalid_mode_or_checksum_fails_before_import(): void
  {
    $this->expectException(RuntimeException::class);
    app(InstallationRestoreContext::class)->prepare('recover', 'not-a-checksum');
  }
}
