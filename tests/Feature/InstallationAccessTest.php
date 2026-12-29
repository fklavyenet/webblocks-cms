<?php

namespace WebBlocks\Cms\Tests\Feature;

use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use WebBlocks\Cms\Actions\Installation\AdoptInstallationIdentity;
use WebBlocks\Cms\Models\CmsApiToken;
use WebBlocks\Cms\Support\Installation\InstallationHistoryClient;
use WebBlocks\Cms\Support\Installation\InstallationIdentityRepository;
use WebBlocks\Cms\Support\InternalApiTokens\CmsApiTokenAuthenticator;
use WebBlocks\Cms\Support\InternalApiTokens\CmsApiTokenCapabilities;
use WebBlocks\Cms\Tests\Support\MaintenanceTestUser;
use WebBlocks\Cms\Tests\TestCase;

class InstallationAccessTest extends TestCase
{
  protected function defineEnvironment($app): void
  {
    parent::defineEnvironment($app);
    $app['config']->set('webblocks-cms.routes.admin', true);
  }

  protected function defineDatabaseMigrations(): void
  {
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
  }

  protected function setUp(): void
  {
    if (! class_exists('App\\Models\\User')) {
      class_alias(MaintenanceTestUser::class, 'App\\Models\\User');
    }
    parent::setUp();
    config(['webblocks-updates.installer.workspace_root' => 'app/missing-installation-source']);
  }

  private function token(array $capabilities, array $overrides = []): CmsApiToken
  {
    $actor = $this->cmsActor((new User)->forceFill(['role' => 'super_admin', 'is_active' => true]), []);
    $token = CmsApiToken::query()->create(array_replace(['name' => 'Identity fixture', 'token_hash' => hash('sha256', random_bytes(20)),
      'token_preview' => 'fixture', 'token_type' => 'system', 'created_by_user_id' => $actor->id,
      'capabilities' => $capabilities, 'allowed_site_ids' => null], $overrides));
    $token->setRelation('creator', $actor);
    $this->withoutMiddleware('install.required');
    $this->mock(CmsApiTokenAuthenticator::class)->shouldReceive('authenticate')->andReturn($token);

    return $token;
  }

  public function test_installation_read_does_not_create_identity_and_manage_is_explicit(): void
  {
    $this->token(['installation.read']);
    $this->getJson('/webadmin/api/installation')->assertOk()->assertJsonPath('data.installation_id', null);
    $this->postJson('/webadmin/api/installation/adopt')->assertForbidden();
    $this->assertFalse(DB::table('wbcms_system_settings')->where('key', 'telemetry.installation_id')->exists());
  }

  public function test_personal_and_site_scoped_tokens_never_gain_installation_authority(): void
  {
    foreach ([['token_type' => 'personal'], ['allowed_site_ids' => [1]]] as $override) {
      $token = $this->token(['installation.read', 'installation.manage'], $override);
      $this->assertFalse(app(CmsApiTokenCapabilities::class)->has($token, 'installation.manage'));
    }
  }

  public function test_management_api_preserves_uuid_and_idempotent_clone_result(): void
  {
    $this->token(['installation.read', 'installation.manage']);
    $id = (string) Str::uuid();
    DB::table('wbcms_system_settings')->insert(['key' => 'telemetry.installation_id', 'value' => $id]);
    $this->postJson('/webadmin/api/installation/adopt')->assertOk()->assertJsonPath('data.installation_id', $id);
    $operation = ['mode' => 'fork', 'expected_uuid' => $id, 'operation_id' => (string) Str::uuid()];
    $clone = $this->postJson('/webadmin/api/installation/resolve', $operation)->assertOk()->json('data.installation_id');
    $this->postJson('/webadmin/api/installation/resolve', $operation)->assertOk()->assertJsonPath('data.installation_id', $clone);
    $this->assertNotSame($id, $clone);
  }

  public function test_runtime_information_shows_the_same_read_only_uuid_with_native_copy_feedback(): void
  {
    $actor = $this->cmsActor((new User)->forceFill(['name' => 'Synthetic Operator', 'role' => 'super_admin', 'is_active' => true]), []);
    $this->actingAs($actor);
    $this->withoutMiddleware('install.required');
    $id = app(AdoptInstallationIdentity::class)->execute();
    $before = DB::table('wbcms_system_settings')->get()->toArray();
    $response = $this->get(route('admin.system.settings.edit', ['tab' => 'runtime']))->assertOk()->assertSee($id)
      ->assertDontSee('Publisher history')->assertDontSee('<fieldset', false);
    $dom = new DOMDocument;
    @$dom->loadHTML($response->getContent());
    $xpath = new DOMXPath($dom);
    $panel = '//*[@id="system-settings-runtime-panel" and contains(@class,"is-active")]';
    $this->assertSame(1, $xpath->query($panel.'//table//tr/th[@scope="row"]/following-sibling::td//*[@id="installation-uuid" and @dir="ltr"]')->length);
    $this->assertSame(1, $xpath->query($panel.'//button[@data-wb-copy and @data-wb-target="#installation-uuid" and @data-wb-copy-status="#installation-copy-status"]')->length);
    $this->assertSame(1, $xpath->query($panel.'//*[@id="installation-copy-status" and @role="status" and @aria-live="polite"]')->length);
    $this->assertEquals($before, DB::table('wbcms_system_settings')->get()->toArray());
    $this->artisan('webblocks:installation')->expectsOutputToContain($id)->assertSuccessful();
  }

  public function test_runtime_information_does_not_create_a_missing_identity_or_offer_to_copy_it(): void
  {
    $actor = $this->cmsActor((new User)->forceFill(['name' => 'Synthetic Operator', 'role' => 'super_admin', 'is_active' => true]), []);
    $this->actingAs($actor)->withoutMiddleware('install.required');
    $before = DB::table('wbcms_system_settings')->get()->toArray();
    $this->get(route('admin.system.settings.edit', ['tab' => 'runtime']))->assertOk()
      ->assertSee('id="installation-uuid">Not recorded</bdi>', false)
      ->assertDontSee('data-wb-target="#installation-uuid"', false);
    $this->assertEquals($before, DB::table('wbcms_system_settings')->get()->toArray());
  }

  public function test_the_separate_installation_panel_and_its_mutation_routes_are_retired(): void
  {
    foreach (['show', 'adopt', 'resolve', 'preview', 'complete', 'cleanup'] as $operation) {
      $this->assertFalse(Route::has('admin.system.installation.'.$operation));
      $this->assertTrue(Route::has('internal-content-api.installation.'.$operation));
    }
    $retired = array_filter(Route::getRoutes()->getRoutes(), fn ($route) => str_starts_with($route->uri(), 'webadmin/system/installation'));
    $this->assertSame([], $retired);
  }

  public function test_invalid_history_authorization_returns_json_without_flashing_credentials(): void
  {
    $this->token(['installation.manage']);
    $this->post('/webadmin/api/installation/complete', ['request_id' => (string) Str::uuid(), 'authorization' => 'synthetic-invalid-authorization'])
      ->assertUnprocessable()->assertJsonPath('code', 'installation_invalid')->assertSessionMissing('_old_input');
  }

  public function test_history_completion_requires_readback_without_a_local_ledger(): void
  {
    $uuid = (string) Str::uuid();
    DB::table('wbcms_system_settings')->insert(['key' => 'telemetry.installation_id', 'value' => $uuid]);
    app(AdoptInstallationIdentity::class)->execute();
    $request = (string) Str::uuid();
    $receipt = ['request_id' => $request, 'product_key' => 'webblocks-cms', 'state' => 'completed', 'installation_record_id' => 7,
      'matched_alias_digests' => [hash('sha256', 'legacy_uuid|'.$uuid)]];
    Http::fake(['*' => Http::response(['status' => 'ok', 'data' => $receipt])]);
    $result = app(InstallationHistoryClient::class)->complete($request, str_repeat('t', 64));
    $this->assertSame('completed', $result['state']);
    $this->assertSame($uuid, app(InstallationIdentityRepository::class)->id());
    $this->assertSame([], app(InstallationHistoryClient::class)->preview()['aliases']);
    Http::assertSentCount(2);
  }
}
