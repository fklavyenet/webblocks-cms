<?php

namespace WebBlocks\Cms\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use WebBlocks\Cms\Actions\Installation\AdoptInstallationIdentity;
use WebBlocks\Cms\Actions\Installation\CleanupInstallationIdentitySources;
use WebBlocks\Cms\Actions\Installation\ResolveInstallationEnvironment;
use WebBlocks\Cms\Support\Installation\InstallationEnvironmentProbe;
use WebBlocks\Cms\Support\Installation\InstallationIdentityRepository;
use WebBlocks\Cms\Support\Plugins\Catalog\PrivateCatalogException;
use WebBlocks\Cms\Support\Plugins\Catalog\PrivateCatalogHttp;
use WebBlocks\Cms\Tests\TestCase;

class InstallationIdentityTest extends TestCase
{
  private string $workspace;

  private MutableInstallationProbe $probe;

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
    $this->probe = new MutableInstallationProbe;
    $this->app->instance(InstallationEnvironmentProbe::class, $this->probe);
  }

  protected function tearDown(): void
  {
    File::deleteDirectory(storage_path($this->workspace));
    parent::tearDown();
  }

  public function test_reads_and_telemetry_preferences_never_create_an_identity(): void
  {
    $repository = app(InstallationIdentityRepository::class);
    $this->assertNull($repository->id());
    $this->assertSame('missing', $repository->status()['state']);
    $this->assertSame(0, DB::table('wbcms_installations')->count());
    config(['webblocks-updates.telemetry.enabled' => false]);
    $id = app(AdoptInstallationIdentity::class)->execute(true);
    $this->assertTrue(Str::isUuid($id));
    $this->assertSame($id, $repository->id());
    $this->assertNotNull($repository->record()->installed_at);
  }

  public function test_sql_uuid_wins_and_all_valid_historical_identities_are_preserved(): void
  {
    $sql = (string) Str::uuid();
    $file = (string) Str::uuid();
    $production = str_repeat('a', 64);
    DB::table('wbcms_system_settings')->insert(['key' => 'telemetry.installation_id', 'value' => $sql]);
    File::put(storage_path($this->workspace.'/installation-id'), $file);
    File::put(storage_path($this->workspace.'/production-identity-'.hash('sha256', 'webblocks-cms')), $production);
    $action = app(AdoptInstallationIdentity::class);
    $this->assertSame($sql, $action->execute());
    config(['app.key' => 'changed']);
    $this->assertSame($sql, $action->execute());
    $this->assertSame(3, DB::table('wbcms_installation_aliases')->count());
    $this->assertSame($file, File::get(storage_path($this->workspace.'/installation-id')));
    $this->assertNull(app(InstallationIdentityRepository::class)->record()->installed_at);
  }

  public function test_file_uuid_is_preserved_when_no_sql_identity_exists(): void
  {
    $id = (string) Str::uuid();
    File::put(storage_path($this->workspace.'/installation-id'), $id);
    $this->assertSame($id, app(AdoptInstallationIdentity::class)->execute());
  }

  public function test_invalid_source_stops_adoption_instead_of_silently_replacing_it(): void
  {
    DB::table('wbcms_system_settings')->insert(['key' => 'telemetry.installation_id', 'value' => 'not-a-uuid']);
    File::put(storage_path($this->workspace.'/installation-id'), (string) Str::uuid());
    $this->assertNull(app(AdoptInstallationIdentity::class)->execute());
    $this->assertSame('needs_review', app(InstallationIdentityRepository::class)->environmentState());
    $this->assertSame(0, DB::table('wbcms_installation_aliases')->count());
  }

  public function test_environment_change_is_detected_without_rekeying_or_read_mutations(): void
  {
    $id = app(AdoptInstallationIdentity::class)->execute();
    $before = DB::table('wbcms_installation_events')->count();
    $this->probe->root = str_repeat('c', 64);
    $repository = app(InstallationIdentityRepository::class);
    $this->assertSame('environment_changed', $repository->environmentState());
    $this->assertFalse($repository->mayReport());
    $this->assertFalse($repository->mayUseConnection('private-catalog'));
    $this->assertSame($id, $repository->id());
    $this->assertSame($before, DB::table('wbcms_installation_events')->count());
  }

  public function test_relocation_keeps_identity_and_clone_is_idempotent_and_quarantines_connections(): void
  {
    $id = app(AdoptInstallationIdentity::class)->execute();
    $this->probe->root = str_repeat('d', 64);
    $action = app(ResolveInstallationEnvironment::class);
    $this->assertSame($id, $action->execute('relocate', $id, (string) Str::uuid()));
    $operation = (string) Str::uuid();
    $clone = $action->execute('fork', $id, $operation);
    $this->assertNotSame($id, $clone);
    $this->assertSame($clone, $action->execute('fork', $id, $operation));
    $this->assertFalse(app(InstallationIdentityRepository::class)->mayUseConnection('publisher-test'));
    $this->assertTrue(app(InstallationIdentityRepository::class)->mayReport());
    $this->assertSame(3, DB::table('wbcms_installation_events')->count());
  }

  public function test_stale_identity_and_reused_operation_with_different_intent_are_rejected(): void
  {
    $id = app(AdoptInstallationIdentity::class)->execute();
    $operation = (string) Str::uuid();
    app(ResolveInstallationEnvironment::class)->execute('relocate', $id, $operation);
    $this->expectException(ValidationException::class);
    app(ResolveInstallationEnvironment::class)->execute('fork', $id, $operation);
  }

  public function test_missing_sensor_is_distinct_from_a_detected_copy(): void
  {
    app(AdoptInstallationIdentity::class)->execute();
    $this->probe->machine = null;
    $this->assertSame('insufficient_evidence', app(InstallationIdentityRepository::class)->environmentState());
  }

  public function test_host_name_and_runtime_version_changes_do_not_change_identity(): void
  {
    $id = app(AdoptInstallationIdentity::class)->execute();
    config(['app.url' => 'https://renamed.example.test', 'app.key' => 'rotated', 'webblocks-updates.current_version' => '999.0.0']);
    $this->probe->hostname = str_repeat('f', 64);
    $this->assertSame('bound', app(InstallationIdentityRepository::class)->environmentState());
    $this->assertSame($id, app(InstallationIdentityRepository::class)->id());
  }

  public function test_changed_environment_blocks_private_service_requests_before_credentials_are_used(): void
  {
    app(AdoptInstallationIdentity::class)->execute();
    $this->probe->root = str_repeat('c', 64);
    Http::fake();
    try {
      app(PrivateCatalogHttp::class)->request('GET', 'catalog', token: 'synthetic-source-credential');
      $this->fail('Copied connection was used.');
    } catch (PrivateCatalogException) {
      Http::assertNothingSent();
    }
  }

  public function test_cleanup_preserves_pending_and_changed_files_and_removes_only_acknowledged_sources(): void
  {
    $uuid = (string) Str::uuid();
    $path = storage_path($this->workspace.'/installation-id');
    File::put($path, $uuid);
    app(AdoptInstallationIdentity::class)->execute();
    $cleanup = app(CleanupInstallationIdentitySources::class);
    $this->assertSame(0, $cleanup->execute()['retired_sources']);
    $this->assertFileExists($path);
    DB::table('wbcms_installation_aliases')->where('kind', 'legacy_client_uuid')->update(['state' => 'matched']);
    File::put($path, (string) Str::uuid());
    $this->assertSame(0, $cleanup->execute()['retired_sources']);
    $this->assertFileExists($path);
    File::put($path, $uuid);
    $this->assertSame(1, $cleanup->execute()['retired_sources']);
    $this->assertFileDoesNotExist($path);
    $this->assertSame($uuid, app(InstallationIdentityRepository::class)->id());
  }

  public function test_invalid_historical_installation_date_remains_unknown(): void
  {
    DB::table('wbcms_system_settings')->insert(['key' => 'telemetry.first_installation_day', 'value' => '2026-02-31']);
    app(AdoptInstallationIdentity::class)->execute();
    $this->assertNull(app(InstallationIdentityRepository::class)->record()->installed_on);
  }
}

class MutableInstallationProbe extends InstallationEnvironmentProbe
{
  public ?string $machine = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

  public ?string $root = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';

  public ?string $hostname = 'eeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeee';

  public function signals(): array
  {
    return ['sensor_version' => 1, 'machine_digest' => $this->machine, 'root_digest' => $this->root, 'hostname_digest' => $this->hostname];
  }
}
