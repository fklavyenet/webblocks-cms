<?php

namespace WebBlocks\Cms\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Mockery;
use WebBlocks\Cms\Actions\Installation\AdoptInstallationIdentity;
use WebBlocks\Cms\Support\Install\InstallState;
use WebBlocks\Cms\Support\Installation\InstallationIdentityRepository;
use WebBlocks\Cms\Support\System\InstalledVersionStore;
use WebBlocks\Cms\Support\System\Updates\InstallationTelemetry;
use WebBlocks\Cms\Support\System\Updates\InventoryReportingUpdateClient as EmbeddedClient;
use WebBlocks\Cms\Support\System\Updates\UpdateServerClient;
use WebBlocks\Cms\Support\Updates\Client\Contracts\TelemetryProvider;
use WebBlocks\Cms\Support\Updates\Client\Support\Version\VersionResolver;
use WebBlocks\Cms\Tests\TestCase;

class CmsProductionTelemetryTest extends TestCase
{
  private string $workspace;

  protected function defineDatabaseMigrations(): void
  {
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
  }

  protected function setUp(): void
  {
    parent::setUp();
    $this->workspace = 'app/cms-production-telemetry-test-'.bin2hex(random_bytes(8));
    $this->app['env'] = 'production';
    config([
      'app.key' => 'base64:'.base64_encode(random_bytes(32)),
      'webblocks-updates.enabled' => true,
      'webblocks-updates.telemetry.enabled' => true,
      'publisher-client.enabled' => true,
      'publisher-client.telemetry.enabled' => true,
      'publisher-client.apply.workspace_root' => $this->workspace,
      'webblocks-plugins.install.root' => storage_path($this->workspace.'/plugins'),
    ]);
    File::ensureDirectoryExists(storage_path($this->workspace.'/plugins'));
    config(['webblocks-updates.installer.workspace_root' => $this->workspace]);
    app(AdoptInstallationIdentity::class)->execute();
  }

  protected function tearDown(): void
  {
    File::deleteDirectory(storage_path($this->workspace));
    parent::tearDown();
  }

  public function test_panel_and_embedded_checks_report_the_same_canonical_uuid_in_separate_posts(): void
  {
    $redirects = [];
    Http::fake(function ($request, array $options) use (&$redirects) {
      $redirects[] = $options['allow_redirects'] ?? null;

      return Http::response(['status' => 'ok', 'data' => ['product' => 'webblocks-cms', 'channel' => 'stable', 'version' => '1.0.0', 'artifact_url' => 'https://publisher.example.test/cms.zip']]);
    });
    $this->panelClient()->check();
    $this->embeddedClient()->check();
    Http::assertSentCount(4);
    $ids = [];
    foreach (Http::recorded() as [$request]) {
      if ($request->method() !== 'POST') {
        continue;
      }
      $this->assertStringNotContainsString('installation_id', $request->url());
      $this->assertStringNotContainsString('telemetry_schema_version', $request->url());
      $this->assertFalse($request->hasHeader('X-WebBlocks-Telemetry'));
      $data = $request->data();
      $this->assertSame(3, $data['schema_version']);
      $this->assertSame('production', $data['environment']);
      $this->assertSame('webblocks-cms', $data['product_key']);
      $this->assertSame('1.0.0', $data['installed_version']);
      $this->assertTrue(Str::isUuid($data['installation_id']));
      $this->assertStringNotContainsString(config('app.key'), json_encode($data));
      $ids[] = $data['installation_id'];
    }
    $this->assertSame($ids[0], $ids[1]);
    $this->assertSame([false, false, false, false], $redirects);
  }

  public function test_fresh_install_day_survives_repair_and_reports_the_same_details_on_both_paths(): void
  {
    $this->travelTo(now('UTC')->setDate(2026, 11, 17));
    DB::table('wbcms_system_settings')->where('key', 'telemetry.installation_id')->delete();
    $state = app(InstallState::class);
    $state->markInstalled(true);
    app(AdoptInstallationIdentity::class)->execute(true);
    $this->travel(3)->days();
    $state->markInstalled();
    config([
      'app.key' => 'base64:'.base64_encode(random_bytes(16)),
      'webblocks-updates.telemetry.country_code' => ' de ',
    ]);
    Http::fake(['*' => Http::response(['status' => 'ok', 'data' => ['product' => 'webblocks-cms', 'channel' => 'stable', 'version' => '1.0.0', 'artifact_url' => 'https://publisher.example.test/cms.zip']], 200)]);

    $this->panelClient()->check();
    $this->embeddedClient()->check();
    Http::assertSentCount(4);
    $ids = [];
    foreach (Http::recorded() as [$request]) {
      if ($request->method() !== 'POST') {
      continue;
      }
      $this->assertFalse($request->hasHeader('X-WebBlocks-Telemetry'));
      $data = $request->data();
      $this->assertSame('2026-11-17', $data['installed_on']);
      $this->assertSame('DE', $data['country_code']);
      $this->assertSame(strtolower(PHP_OS_FAMILY), $data['os_family']);
      $this->assertSame('sqlite', $data['database_engine']);
      $this->assertSame(3, $data['database_major_version']);
      $this->assertSame('en', $data['cms_locale']);
      $this->assertStringNotContainsString('installed_on', $request->url());
      $ids[] = $data['installation_id'];
    }
    $this->assertTrue(Str::isUuid($ids[0]));
    $this->assertSame($ids[0], $ids[1]);
  }

  public function test_existing_installation_still_reports_without_an_invented_installation_day(): void
  {
    app(InstallState::class)->markInstalled();
    $payload = app(TelemetryProvider::class)->updateCheckPayload('webblocks-cms', '1.0.0', 'stable');
    $this->assertSame([], $payload);
    $this->assertTrue(Str::isUuid(app(InstallationTelemetry::class)->installationId()));
    $this->assertNull(app(InstallationIdentityRepository::class)->record()->installed_on);
  }

  public function test_cms_and_shared_client_opt_out_both_suppress_telemetry_on_both_update_paths(): void
  {
    $this->assertInstanceOf(InstallationTelemetry::class, app(TelemetryProvider::class));
    foreach (['webblocks-updates.telemetry.enabled', 'publisher-client.telemetry.enabled'] as $key) {
      config([$key => false]);
      Http::fake(['*' => Http::response(['status' => 'ok', 'data' => ['product' => 'webblocks-cms', 'channel' => 'stable', 'version' => '1.0.0', 'artifact_url' => 'https://publisher.example.test/cms.zip']], 200)]);
      $this->panelClient()->check();
      $this->embeddedClient()->check();
      Http::assertSentCount(2);
      foreach (Http::recorded() as [$request]) {
        $this->assertFalse($request->hasHeader('X-WebBlocks-Telemetry'));
        $this->assertStringNotContainsString('installation_id', $request->url());
      }
      config([$key => true]);
    }
    $this->assertFileDoesNotExist(storage_path($this->workspace.'/production-identity-'.hash('sha256', 'webblocks-cms')));
  }

  public function test_non_production_environments_retain_identity_without_reporting(): void
  {
    foreach (['local', 'testing', 'test', 'staging'] as $environment) {
      $this->app['env'] = $environment;
      $this->assertTrue(Str::isUuid(app(InstallationTelemetry::class)->installationId()));
      $this->assertSame([], app(TelemetryProvider::class)->updateCheckPayload('webblocks-cms', '1.0.0', 'stable'));
    }
    $this->assertFileDoesNotExist(storage_path($this->workspace.'/production-identity-'.hash('sha256', 'webblocks-cms')));
  }

  public function test_production_identity_survives_legacy_id_changes_and_storage_loss(): void
  {
    $telemetry = app(InstallationTelemetry::class);
    $id = $telemetry->installationId();
    File::put(storage_path($this->workspace.'/installation-id'), 'replacement-legacy-uuid');
    $this->assertSame($id, $telemetry->installationId());
    File::deleteDirectory(storage_path($this->workspace));
    $this->assertSame($id, $telemetry->installationId());
    config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
    $this->assertSame($id, $telemetry->installationId());
  }

  public function test_embedded_http_transport_suppresses_identity_and_redirects_are_not_followed(): void
  {
    config(['publisher-client.server_url' => 'http://publisher.example.test']);
    Http::fake(['*' => Http::response([], 302, ['Location' => 'https://other.example.test'])]);
    $this->embeddedClient()->check();
    Http::assertSentCount(1);
    Http::assertSent(fn ($request) => ! $request->hasHeader('X-WebBlocks-Telemetry') && ! str_contains($request->url(), 'installation_id'));
  }

  private function panelClient(): UpdateServerClient
  {
    $store = Mockery::mock(InstalledVersionStore::class);
    $store->shouldReceive('currentVersion')->andReturn('1.0.0');

    return new UpdateServerClient($store, app(InstallationTelemetry::class));
  }

  private function embeddedClient(): EmbeddedClient
  {
    $versions = Mockery::mock(VersionResolver::class);
    $versions->shouldReceive('current')->andReturn('1.0.0');

    return new EmbeddedClient($versions, app(TelemetryProvider::class));
  }
}
