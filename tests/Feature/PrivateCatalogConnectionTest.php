<?php

namespace WebBlocks\Cms\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\ViewErrorBag;
use WebBlocks\Cms\Actions\Installation\AdoptInstallationIdentity;
use WebBlocks\Cms\Models\CmsApiToken;
use WebBlocks\Cms\Policies\Plugins\PrivateCatalogPolicy;
use WebBlocks\Cms\Support\InternalApiTokens\CmsApiTokenAuthenticator;
use WebBlocks\Cms\Support\Plugins\Catalog\PluginCatalogClient;
use WebBlocks\Cms\Support\Plugins\Catalog\PrivateCatalogConnection;
use WebBlocks\Cms\Support\Plugins\Catalog\PrivateCatalogException;
use WebBlocks\Cms\Support\Plugins\Catalog\PrivateCatalogHttp;
use WebBlocks\Cms\Support\Plugins\PluginRegistry;
use WebBlocks\Cms\Support\WebBlocks;
use WebBlocks\Cms\Tests\Support\MaintenanceTestUser;
use WebBlocks\Cms\Tests\TestCase;

final class PrivateCatalogConnectionTest extends TestCase
{
  private const ORIGIN = 'https://extensions.webblocksui.com';

  private const TOKEN = 'wbinst_'.'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

  private const CODE = 'wbpair_'.'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';

  protected function defineEnvironment($app): void
  {
    parent::defineEnvironment($app);
    $app['config']->set('webblocks-cms.routes.admin', true);
    $app['config']->set('app.url', 'https://cms.example.test');
  }

  protected function defineDatabaseMigrations(): void
  {
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
  }

  protected function setUp(): void
  {
    parent::setUp();
    if (! class_exists(User::class)) {
      class_alias(MaintenanceTestUser::class, User::class);
    }
    app(AdoptInstallationIdentity::class)->execute();
    $this->withoutMiddleware();
    view()->share('errors', new ViewErrorBag);
    Http::preventStrayRequests();
    $this->actingAs(User::query()->forceCreate([
      'name' => 'Synthetic operator', 'email' => 'catalog@example.test', 'password' => 'unused', 'role' => 'super_admin', 'is_active' => true,
    ]));
  }

  private function connection(): PrivateCatalogConnection
  {
    return app(PrivateCatalogConnection::class);
  }

  private function pairing(array $changes = []): array
  {
    return ['data' => array_replace([
      'consumer_id' => 1, 'installation_id' => $this->connection()->installationId(), 'name' => 'Synthetic catalog',
      'token' => self::TOKEN, 'expires_at' => now()->addDays(90)->toIso8601String(),
      'catalog_url' => self::ORIGIN.'/api/private/catalog/plugins',
    ], $changes)];
  }

  private function seedCredential(): void
  {
    $this->connection()->write(['credential' => Crypt::encryptString(self::TOKEN), 'status' => 'connected']);
  }

  private function plugin(): array
  {
    return ['handle' => 'private-example', 'name' => 'Private example', 'status' => 'unlisted', 'compatibility_status' => 'compatible', 'latest_compatible_release' => [
      'version' => '1.0.0', 'channel' => 'stable', 'status' => 'published', 'required_cms_version' => '^1.149', 'artifact' => [
        'download_url' => self::ORIGIN.'/api/private/catalog/artifacts/1/1/1/1/'.str_repeat('c', 64).'?signature=synthetic',
        'checksum_sha256' => str_repeat('c', 64), 'file_name' => 'private-example-1.0.0.zip', 'size_bytes' => 123, 'validation_status' => 'passed',
      ],
    ]];
  }

  public function test_pairing_without_installed_plugins_persists_identity_and_encrypted_credential_without_output(): void
  {
    $id = $this->connection()->installationId();
    Http::fake([self::ORIGIN.'/*' => Http::response($this->pairing())]);
    $response = $this->postJson('/webadmin/api/plugins/catalog-connection/pair', ['code' => self::CODE]);
    $response->assertOk()->assertJsonPath('data.installation_id', $id)->assertJsonPath('data.status', 'connected');
    $this->assertStringNotContainsString(self::TOKEN, $response->getContent());
    $this->assertStringNotContainsString(self::CODE, $response->getContent());
    $cipher = $this->connection()->value('credential');
    $this->assertNotSame(self::TOKEN, $cipher);
    $this->assertSame(self::TOKEN, Crypt::decryptString($cipher));
    $this->assertSame($id, app(PrivateCatalogConnection::class)->installationId());
    Http::assertSent(fn ($request) => $request->url() === self::ORIGIN.'/api/private/catalog/pair'
      && $request['installation_id'] === $id && $request['installation_url'] === 'https://cms.example.test' && ! $request->hasHeader('Authorization'));
    $this->assertSame([], app(PluginRegistry::class)->all());
  }

  public function test_failed_or_replayed_pairing_preserves_the_working_credential(): void
  {
    $this->seedCredential();
    $cipher = $this->connection()->value('credential');
    Http::fake([self::ORIGIN.'/*' => Http::response(['code' => 'private_catalog_pairing_invalid'], 422)]);
    $this->postJson('/webadmin/api/plugins/catalog-connection/pair', ['code' => self::CODE])->assertStatus(422);
    $this->assertSame($cipher, $this->connection()->value('credential'));
    $this->assertSame('connected', $this->connection()->value('status'));
  }

  public function test_pairing_rejects_mismatched_identity_and_foreign_catalog_url(): void
  {
    $this->seedCredential();
    foreach ([['installation_id' => '00000000-0000-4000-8000-000000000000'], ['catalog_url' => 'https://foreign.example.test/catalog'], ['expires_at' => now()->subMinute()->toIso8601String()]] as $changes) {
      Http::fake([self::ORIGIN.'/*' => Http::response($this->pairing($changes))]);
      $this->postJson('/webadmin/api/plugins/catalog-connection/pair', ['code' => self::CODE])->assertStatus(503);
      $this->assertSame(self::TOKEN, $this->connection()->token());
    }
  }

  public function test_invalid_code_is_not_flashed_to_the_session_or_returned(): void
  {
    $response = $this->post('/webadmin/plugins/catalog-connection/pair', ['code' => 'sensitive-invalid-code']);
    $response->assertRedirect(route('admin.plugins.connection.show'));
    $this->assertNull(session()->getOldInput('code'));
    $this->assertStringNotContainsString('sensitive-invalid-code', $response->getContent());
    Http::assertNothingSent();
  }

  public function test_successful_empty_entitlements_are_available_and_check_uses_consumer_versions(): void
  {
    $this->seedCredential();
    Http::fake([self::ORIGIN.'/*' => Http::response(['data' => ['plugins' => [], 'consumer' => ['installation_id' => $this->connection()->installationId()]]])]);
    $this->postJson('/webadmin/api/plugins/catalog-connection/check')->assertOk()->assertJsonPath('data.status', 'connected');
    Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer '.self::TOKEN)
      && $request->hasHeader('X-WebBlocks-Installation', $this->connection()->installationId())
      && $request['cms_version'] === WebBlocks::version() && $request['php_version'] === PHP_VERSION
      && $request['laravel_version'] === Application::VERSION);
  }

  public function test_private_failure_does_not_hide_public_catalog_or_public_update_metadata(): void
  {
    $this->seedCredential();
    Http::fake([
      self::ORIGIN.'/api/private/*' => Http::response([], 401),
      self::ORIGIN.'/api/plugins?*' => Http::response(['data' => ['plugins' => [['handle' => 'public-example', 'name' => 'Public example']]]]),
      self::ORIGIN.'/api/plugins/public-example/latest*' => Http::response(['data' => ['version' => '2.0.0', 'status' => 'published']]),
    ]);
    $client = app(PluginCatalogClient::class);
    $result = $client->browse();
    $this->assertTrue($result->available);
    $this->assertFalse($result->privateAvailable);
    $this->assertSame('public-example', $result->plugins[0]->handle);
    $this->assertSame('2.0.0', $client->installedReleases(['public-example'])['public-example']->version);
    Http::assertNotSent(fn ($request) => str_contains($request->url(), '/api/plugins') && $request->hasHeader('Authorization'));
  }

  public function test_list_detail_and_installed_release_use_the_same_private_metadata(): void
  {
    $this->seedCredential();
    $plugin = $this->plugin();
    Http::fake([
      self::ORIGIN.'/api/private/catalog/plugins/private-example*' => Http::response(['data' => $plugin]),
      self::ORIGIN.'/api/private/catalog/plugins*' => Http::response(['data' => ['plugins' => [$plugin], 'consumer' => ['installation_id' => $this->connection()->installationId()]]]),
      self::ORIGIN.'/api/plugins*' => Http::response([], 404),
    ]);
    $client = app(PluginCatalogClient::class);
    $list = $client->browse();
    $this->assertTrue($list->privateAvailable);
    $this->assertSame('private-example', $list->plugins[0]->handle);
    $this->assertEquals($list->plugins[0], $client->show('private-example')->plugin);
    $this->assertEquals($list->plugins[0]->latestCompatibleRelease, $client->installedReleases(['private-example'])['private-example']);
    $this->getJson('/webadmin/api/plugins/catalog')->assertOk()->assertJsonPath('sources.private_available', true)->assertDontSee('signature=synthetic', false)->assertDontSee(self::TOKEN, false);
  }

  public function test_malformed_private_catalog_is_unavailable_instead_of_empty(): void
  {
    $this->seedCredential();
    Http::fake([self::ORIGIN.'/*' => Http::response(['data' => ['plugins' => 'invalid']])]);
    $this->postJson('/webadmin/api/plugins/catalog-connection/check')->assertStatus(503);
    $this->assertSame('unavailable', $this->connection()->value('status'));
    $this->assertSame(self::TOKEN, $this->connection()->token());
  }

  public function test_disconnect_clears_only_local_connection_and_reports_remote_failure_truthfully(): void
  {
    $id = $this->connection()->installationId();
    $this->seedCredential();
    Http::fake([self::ORIGIN.'/*' => Http::response([], 503)]);
    $this->postJson('/webadmin/api/plugins/catalog-connection/disconnect')->assertOk()->assertJsonPath('result', 'disconnect_unconfirmed')->assertJsonPath('data.configured', false);
    $this->assertNull($this->connection()->value('credential'));
    $this->assertSame($id, $this->connection()->installationId());
    $this->postJson('/webadmin/api/plugins/catalog-connection/disconnect')->assertOk()
      ->assertJsonPath('result', 'disconnect_unconfirmed')->assertJsonPath('data.remote_disconnect_pending', true);
    Http::assertSentCount(1);
  }

  public function test_repeated_disconnect_retains_only_a_previously_confirmed_remote_result(): void
  {
    $this->seedCredential();
    Http::fake([self::ORIGIN.'/*' => Http::response(['data' => ['disconnected' => true]])]);
    foreach ([1, 2] as $attempt) {
      $this->postJson('/webadmin/api/plugins/catalog-connection/disconnect')->assertOk()
        ->assertJsonPath('result', 'disconnect_succeeded')->assertJsonPath('data.remote_disconnect_confirmed', true);
    }
    Http::assertSentCount(1);
  }

  public function test_redirect_is_not_followed_and_existing_credential_survives(): void
  {
    $this->seedCredential();
    Http::fake([self::ORIGIN.'/*' => Http::response('', 302, ['Location' => 'https://foreign.example.test'])]);
    $this->postJson('/webadmin/api/plugins/catalog-connection/pair', ['code' => self::CODE])->assertStatus(503);
    Http::assertSentCount(1);
    $this->assertSame(self::TOKEN, $this->connection()->token());
  }

  public function test_origin_override_is_loopback_only_and_ignored_in_production(): void
  {
    config(['webblocks-plugins.catalog.private_development_origin' => 'http://127.0.0.1:8061']);
    $this->assertSame('http://127.0.0.1:8061', PrivateCatalogHttp::origin());
    $this->app->detectEnvironment(fn () => 'production');
    $this->assertSame(self::ORIGIN, PrivateCatalogHttp::origin());
  }

  public function test_browser_screen_never_contains_credentials_and_has_native_summary_and_confirmation(): void
  {
    $this->seedCredential();
    $html = $this->get('/webadmin/plugins/catalog-connection')->assertOk()->getContent();
    $this->assertStringContainsString('wb-settings-shell', $html);
    $this->assertStringContainsString('scope="row"', $html);
    $this->assertStringContainsString('<dialog class="wb-modal', $html);
    $this->assertSame(1, substr_count($html, 'id="catalog-disconnect-title"'));
    $this->assertSame(1, substr_count($html, 'id="catalog-connection-title"'));
    $this->assertStringNotContainsString('id="catalog-pairing-code"', $html);
    $this->assertStringContainsString('reconnect=1', $html);
    $this->assertStringContainsString('<summary class="wb-accordion-trigger">', $html);
    $this->assertStringNotContainsString(self::TOKEN, $html);
    Http::assertNothingSent();
  }

  public function test_pairing_form_is_available_for_initial_expired_and_explicit_reconnection_without_remote_reads(): void
  {
    $url = route('admin.plugins.connection.show');
    $this->get($url)->assertOk()->assertSee('id="catalog-pairing-code"', false)
      ->assertSee('form="catalog-pairing-form"', false)->assertDontSee('data-wb-target="#catalog-disconnect"', false);
    $this->seedCredential();
    $this->get($url.'?reconnect=1')->assertOk()->assertSee('id="catalog-pairing-code"', false);
    $this->connection()->write(['expires_at' => now()->subMinute()->toIso8601String()]);
    $this->get($url)->assertOk()->assertSee('id="catalog-pairing-code"', false)->assertSee('Catalog access has expired');
    Http::assertNothingSent();
  }

  public function test_failed_browser_reconnection_keeps_the_reconnection_form_and_existing_credential(): void
  {
    $this->seedCredential();
    Http::fake([self::ORIGIN.'/*' => Http::response([], 422)]);
    $this->post(route('admin.plugins.connection.pair'), ['code' => self::CODE])
      ->assertRedirect(route('admin.plugins.connection.show', ['reconnect' => 1]));
    $this->assertSame(self::TOKEN, $this->connection()->token());
    $this->assertNull(session()->getOldInput('code'));
    $this->get(route('admin.plugins.connection.show', ['reconnect' => 1]))->assertOk()
      ->assertSee('id="catalog-pairing-code"', false)->assertDontSee(self::CODE)->assertDontSee(self::TOKEN);
  }

  public function test_connection_api_rejects_personal_and_site_scoped_tokens(): void
  {
    foreach ([['token_type' => 'personal'], ['token_type' => 'system', 'allowed_site_ids' => [1]]] as $overrides) {
      $token = new CmsApiToken(array_replace(['token_type' => 'system', 'capabilities' => ['plugins.manage'], 'allowed_site_ids' => null], $overrides));
      $token->setRelation('creator', auth()->user());
      request()->attributes->set('cms_api_token', $token);
      $this->assertFalse(app(PrivateCatalogPolicy::class)->manage(request()));
      request()->attributes->remove('cms_api_token');
    }
  }

  public function test_real_api_middleware_accepts_only_installation_wide_system_authority(): void
  {
    $this->withMiddleware();
    $this->withoutMiddleware('install.required');
    $token = CmsApiToken::query()->create([
      'name' => 'Synthetic catalog automation', 'token_type' => 'system',
      'token_hash' => hash('sha256', 'synthetic-only'), 'token_preview' => 'synthetic',
      'created_by_user_id' => auth()->id(), 'capabilities' => ['plugins.manage'], 'allowed_site_ids' => null,
    ]);
    $token->setRelation('creator', auth()->user());
    $authenticator = \Mockery::mock(CmsApiTokenAuthenticator::class);
    $authenticator->shouldReceive('authenticate')->andReturn($token);
    $this->app->instance(CmsApiTokenAuthenticator::class, $authenticator);
    $this->getJson('/webadmin/api/plugins/catalog-connection')->assertOk()->assertJsonPath('data.configured', false);
    $token->allowed_site_ids = [1];
    $this->getJson('/webadmin/api/plugins/catalog-connection')->assertForbidden();
    $token->allowed_site_ids = null;
    $token->token_type = 'personal';
    $this->getJson('/webadmin/api/plugins/catalog-connection')->assertForbidden();
  }

  public function test_stale_catalog_observation_cannot_overwrite_a_repaired_connection(): void
  {
    $this->seedCredential();
    $old = $this->connection()->value('credential');
    $this->connection()->write(['credential' => Crypt::encryptString(self::TOKEN), 'status' => 'connected']);
    $this->connection()->observe($old, ['status' => 'unauthorized']);
    $this->assertSame('connected', $this->connection()->value('status'));
    $this->connection()->write(['credential' => null, 'status' => 'disconnected']);
    $this->connection()->observe($old, ['status' => 'connected']);
    $this->assertSame('disconnected', $this->connection()->value('status'));
  }

  public function test_foreign_artifact_and_insecure_remote_origin_are_rejected(): void
  {
    $plugin = $this->plugin();
    $plugin['latest_compatible_release']['artifact']['download_url'] = 'https://foreign.example.test/plugin.zip';
    try {
      app(PrivateCatalogHttp::class)->validatePlugin($plugin);
      $this->fail('Foreign private download accepted.');
    } catch (PrivateCatalogException) {
      $this->assertTrue(true);
    }
    config(['webblocks-plugins.catalog.private_development_origin' => 'http://remote.example.test']);
    $this->expectException(PrivateCatalogException::class);
    PrivateCatalogHttp::origin();
  }

  public function test_invalid_configured_url_is_reported_without_echoing_embedded_credentials(): void
  {
    config(['app.url' => 'https://sensitive-user:sensitive-password@cms.example.test']);
    $this->getJson('/webadmin/api/plugins/catalog-connection')->assertOk()
      ->assertJsonPath('data.installation_url', null)->assertJsonPath('data.status', 'installation_url_invalid')
      ->assertDontSee('sensitive-password', false);
    $this->postJson('/webadmin/api/plugins/catalog-connection/pair', ['code' => self::CODE])->assertStatus(503);
    Http::assertNothingSent();
  }

  public function test_expired_local_connection_is_not_presented_as_connected(): void
  {
    $this->seedCredential();
    $this->connection()->write(['expires_at' => now()->subMinute()->toIso8601String()]);
    $this->assertSame('unauthorized', $this->connection()->status()['status']);
  }
}
