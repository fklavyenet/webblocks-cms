<?php

namespace WebBlocks\Cms\Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use WebBlocks\Cms\Actions\Installation\AdoptInstallationIdentity;
use WebBlocks\Cms\Http\Controllers\Admin\InstallationController;
use WebBlocks\Cms\Models\CmsApiToken;
use WebBlocks\Cms\Support\Installation\InstallationHistoryClient;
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

  protected function defineRoutes($router): void
  {
    Route::get('/test-installation', [InstallationController::class, 'show']);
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
    $this->assertSame(0, DB::table('wbcms_installations')->count());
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

  public function test_panel_uses_native_table_copy_control_and_the_same_read_only_uuid(): void
  {
    $actor = $this->cmsActor((new User)->forceFill(['name' => 'Synthetic Operator', 'role' => 'super_admin', 'is_active' => true]), []);
    $this->actingAs($actor);
    $id = app(AdoptInstallationIdentity::class)->execute();
    $before = DB::table('wbcms_installation_events')->count();
    $this->get('/test-installation')->assertOk()->assertSee($id)->assertSee('data-wb-copy', false)->assertSee('wb-table-key')->assertDontSee('<fieldset', false);
    $this->assertSame($before, DB::table('wbcms_installation_events')->count());
    $this->artisan('webblocks:installation')->expectsOutputToContain($id)->assertSuccessful();
  }

  public function test_history_completion_requires_readback_and_marks_only_matched_aliases(): void
  {
    $uuid = (string) Str::uuid();
    DB::table('wbcms_system_settings')->insert(['key' => 'telemetry.installation_id', 'value' => $uuid]);
    app(AdoptInstallationIdentity::class)->execute();
    DB::table('wbcms_installation_aliases')->insert(['kind' => 'legacy_client_uuid', 'value' => (string) Str::uuid(), 'state' => 'pending']);
    $request = (string) Str::uuid();
    $receipt = ['request_id' => $request, 'product_key' => 'webblocks-cms', 'state' => 'completed', 'installation_record_id' => 7,
      'matched_alias_digests' => [hash('sha256', 'legacy_uuid|'.$uuid)]];
    $before = DB::table('wbcms_installation_aliases')->where('state', 'pending')->count();
    Http::fake(['*' => Http::response(['status' => 'ok', 'data' => $receipt])]);
    $result = app(InstallationHistoryClient::class)->complete($request, str_repeat('t', 64));
    $this->assertSame('completed', $result['state']);
    $this->assertSame($before - 1, DB::table('wbcms_installation_aliases')->where('state', 'pending')->count());
    $this->assertSame(1, DB::table('wbcms_installation_aliases')->where('state', 'matched')->count());
    Http::assertSentCount(2);
  }
}
