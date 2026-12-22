<?php

namespace WebBlocks\Cms\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use WebBlocks\Cms\Actions\Installation\AdoptInstallationIdentity;
use WebBlocks\Cms\Actions\Installation\CleanupInstallationIdentitySources;
use WebBlocks\Cms\Actions\Installation\ResolveInstallationEnvironment;
use WebBlocks\Cms\Support\Installation\InstallationIdentityRepository;
use WebBlocks\Cms\Support\Installation\InstallationSchema;
use WebBlocks\Cms\Tests\TestCase;

class InstallationIdentityTest extends TestCase
{
  private string $workspace;

  protected function defineDatabaseMigrations(): void
  {
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
  }

  protected function setUp(): void
  {
    parent::setUp();
    $this->workspace = 'app/identity-test-'.bin2hex(random_bytes(6));
    config(['webblocks-updates.installer.workspace_root' => $this->workspace]);
    File::ensureDirectoryExists(storage_path($this->workspace));
  }

  protected function tearDown(): void
  {
    File::deleteDirectory(storage_path($this->workspace));
    parent::tearDown();
  }

  public function test_reads_and_preferences_never_create_an_identity(): void
  {
    $repository = app(InstallationIdentityRepository::class);
    $this->assertNull($repository->id());
    $this->assertSame('missing', $repository->status()['state']);
    config(['webblocks-updates.telemetry.enabled' => false]);
    $id = app(AdoptInstallationIdentity::class)->execute(true);
    $this->assertTrue(Str::isUuid($id));
    $this->assertSame($id, $repository->id());
    $this->assertSame(1, DB::table('wbcms_system_settings')->where('key', InstallationIdentityRepository::KEY)->count());
    foreach (InstallationSchema::retiredTables() as $table) {
      $this->assertFalse(Schema::hasTable($table));
    }
  }

  public function test_existing_setting_wins_over_historical_files_and_survives_repair(): void
  {
    $id = (string) Str::uuid();
    DB::table('wbcms_system_settings')->insert(['key' => InstallationIdentityRepository::KEY, 'value' => $id]);
    File::put(storage_path($this->workspace.'/installation-id'), (string) Str::uuid());
    $action = app(AdoptInstallationIdentity::class);
    $this->assertSame($id, $action->execute());
    config(['app.key' => 'changed', 'app.url' => 'https://renamed.example.test']);
    $this->assertSame($id, $action->execute());
    $this->assertSame('bound', app(InstallationIdentityRepository::class)->environmentState());
    $this->assertNull(app(InstallationIdentityRepository::class)->record()->installed_at);
  }

  public function test_historical_file_uuid_is_adopted_once_without_creating_a_new_file(): void
  {
    $id = (string) Str::uuid();
    File::put(storage_path($this->workspace.'/installation-id'), $id);
    $this->assertSame($id, app(AdoptInstallationIdentity::class)->execute());
    File::deleteDirectory(storage_path($this->workspace));
    $this->assertSame($id, app(AdoptInstallationIdentity::class)->execute());
    $this->assertDirectoryDoesNotExist(storage_path($this->workspace));
  }

  public function test_invalid_setting_or_file_is_not_silently_replaced(): void
  {
    File::put(storage_path($this->workspace.'/installation-id'), 'invalid');
    $this->assertNull(app(AdoptInstallationIdentity::class)->execute());
    DB::table('wbcms_system_settings')->insert(['key' => InstallationIdentityRepository::KEY, 'value' => 'invalid']);
    File::put(storage_path($this->workspace.'/installation-id'), (string) Str::uuid());
    $this->assertNull(app(AdoptInstallationIdentity::class)->execute());
    $this->assertSame('needs_review', app(InstallationIdentityRepository::class)->environmentState());
    $this->assertSame('invalid', DB::table('wbcms_system_settings')->where('key', InstallationIdentityRepository::KEY)->value('value'));
  }

  public function test_explicit_relocation_preserves_uuid_and_fork_retries_keep_the_same_result(): void
  {
    $id = app(AdoptInstallationIdentity::class)->execute();
    $action = app(ResolveInstallationEnvironment::class);
    $this->assertSame($id, $action->execute('relocate', $id, (string) Str::uuid()));
    $operation = (string) Str::uuid();
    $copy = $action->execute('fork', $id, $operation);
    $this->assertNotSame($id, $copy);
    $this->assertSame($copy, $action->execute('fork', $id, $operation));
    $this->assertFalse(app(InstallationIdentityRepository::class)->mayUseConnection('private-catalog'));
    $this->assertTrue(app(InstallationIdentityRepository::class)->mayReport());
  }

  public function test_stale_identity_cannot_replace_the_current_uuid(): void
  {
    app(AdoptInstallationIdentity::class)->execute();
    $this->expectException(ValidationException::class);
    app(ResolveInstallationEnvironment::class)->execute('fork', (string) Str::uuid(), (string) Str::uuid());
  }

  public function test_configured_test_credentials_must_be_removed_before_a_fork(): void
  {
    $id = app(AdoptInstallationIdentity::class)->execute();
    config(['webblocks-updates.test.installation_key' => 'synthetic-test-key']);
    try {
      app(ResolveInstallationEnvironment::class)->execute('fork', $id, (string) Str::uuid());
      $this->fail('Inherited test access was allowed.');
    } catch (ValidationException) {
      $this->assertSame($id, app(InstallationIdentityRepository::class)->id());
    }
  }

  public function test_cleanup_does_not_remove_the_setting_or_legacy_files(): void
  {
    $id = app(AdoptInstallationIdentity::class)->execute();
    $path = storage_path($this->workspace.'/installation-id');
    File::put($path, $id);
    $this->assertSame(0, app(CleanupInstallationIdentitySources::class)->execute()['retired_sources']);
    $this->assertSame($id, app(InstallationIdentityRepository::class)->id());
    $this->assertFileExists($path);
  }

  public function test_invalid_installation_day_stays_unknown(): void
  {
    DB::table('wbcms_system_settings')->insert(['key' => 'telemetry.first_installation_day', 'value' => '2026-02-31']);
    app(AdoptInstallationIdentity::class)->execute();
    $this->assertNull(app(InstallationIdentityRepository::class)->record()->installed_on);
  }
}
