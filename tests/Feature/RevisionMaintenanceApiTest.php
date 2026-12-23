<?php

namespace WebBlocks\Cms\Tests\Feature;

use App\Models\User;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\Test;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Policies\JobPolicy;
use WebBlocks\Cms\Policies\RevisionMaintenancePolicy;
use WebBlocks\Cms\Support\InternalApiTokens\CmsApiTokenIssuer;
use WebBlocks\Cms\Support\Pages\PageRevisionManager;
use WebBlocks\Cms\Support\Revisions\RevisionMaintenance;
use WebBlocks\Cms\Support\Sites\SiteDeleteService;
use WebBlocks\Cms\Tests\CmsSqlTestUser;
use WebBlocks\Cms\Tests\Support\RefreshDatabaseFromSnapshot;
use WebBlocks\Cms\Tests\TestCase;

class RevisionMaintenanceApiTest extends TestCase
{
  use RefreshDatabaseFromSnapshot;

  protected function defineDatabaseMigrations(): void
  {
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
  }

  protected function defineEnvironment($app): void
  {
    parent::defineEnvironment($app);
    $app['config']->set('webblocks-cms.routes.admin', true);
  }

  protected function setUp(): void
  {
    if (! class_exists('App\\Models\\User')) {
      class_alias(CmsSqlTestUser::class, 'App\\Models\\User');
    }
    parent::setUp();
  }

  private function fixture(array $capabilities = ['content.history.delete'], ?array $sites = null): array
  {
    $actor = $this->cmsActor((new User)->forceFill(['role' => 'super_admin', 'is_active' => true]), []);
    $site = Site::create(['name' => 'Synthetic', 'handle' => 'synthetic', 'is_primary' => true]);
    Locale::create(['code' => 'en', 'name' => 'English', 'is_default' => true, 'is_enabled' => true]);
    $page = Page::create(['site_id' => $site->id, 'title' => 'Current content', 'status' => 'draft']);
    app(PageRevisionManager::class)->capture($page);
    $this->withToken(app(CmsApiTokenIssuer::class)->issue('Synthetic history maintenance', creator: $actor, capabilities: $capabilities, tokenType: 'system', allowedSiteIds: $sites)->plainToken);

    return [$actor, $page];
  }

  #[Test]
  public function only_installation_authority_can_close_a_run_whose_site_was_deleted(): void
  {
    [$actor, $page] = $this->fixture();
    $scope = ['scope_type' => 'site', 'site_id' => $page->site_id, 'owner_kind' => 'page', 'action' => 'purge'];
    $preview = $this->getJson('/webadmin/api/revisions/maintenance/preview?'.http_build_query($scope))->assertOk()->json('preview');
    $run = $this->postJson('/webadmin/api/revisions/maintenance', [...$scope, 'preview_hash' => $preview['preview_hash'], 'confirmed' => true])->assertStatus(202)->json('run');
    $this->postJson($run['pause_url'], ['action' => 'pause'])->assertOk()->assertJsonPath('state', 'paused');
    $site = Site::findOrFail($page->site_id);
    Site::create(['name' => 'Other', 'handle' => 'other', 'is_primary' => true]);
    $site->update(['is_primary' => false]);
    $this->assertTrue(app(SiteDeleteService::class)->delete($site)->deleted);
    $this->withToken(app(CmsApiTokenIssuer::class)->issue('Narrow history token', creator: $actor, capabilities: ['content.history.delete'], tokenType: 'system', allowedSiteIds: [$site->id])->plainToken);
    $this->getJson($run['progress_url'])->assertForbidden();
    $this->postJson($run['pause_url'], ['action' => 'cancel'])->assertForbidden();
    $this->withToken(app(CmsApiTokenIssuer::class)->issue('Installation history token', creator: $actor, capabilities: ['content.history.delete'], tokenType: 'system')->plainToken);
    $this->getJson($run['progress_url'])->assertOk()->assertJsonPath('state', 'paused');
    $this->postJson($run['pause_url'], ['action' => 'cancel'])->assertOk()->assertJsonPath('state', 'cancelled');
    $this->getJson('/webadmin/api/revisions/maintenance/preview?'.http_build_query($scope))->assertForbidden();
    $scope = ['scope_type' => 'installation', 'owner_kind' => 'both', 'action' => 'purge'];
    $preview = $this->getJson('/webadmin/api/revisions/maintenance/preview?'.http_build_query($scope))->assertOk()->json('preview');
    $this->postJson('/webadmin/api/revisions/maintenance', [...$scope, 'preview_hash' => $preview['preview_hash'], 'confirmed' => true])->assertStatus(202);
  }

  #[Test]
  public function api_requires_explicit_deletion_capability(): void
  {
    [, $page] = $this->fixture(['content.apply']);
    $this->getJson('/webadmin/api/revisions/maintenance/preview')->assertForbidden();
    $this->assertSame(1, $page->revisions()->count());
  }

  #[Test]
  public function preview_confirmation_and_steps_use_the_same_scope_and_preserve_content(): void
  {
    [, $page] = $this->fixture();
    $scope = ['scope_type' => 'owner', 'site_id' => $page->site_id, 'owner_kind' => 'page', 'owner_id' => $page->id, 'action' => 'purge'];
    $preview = $this->getJson('/webadmin/api/revisions/maintenance/preview?'.http_build_query($scope))->assertOk()->json('preview');
    $this->postJson('/webadmin/api/revisions/maintenance', $scope)->assertUnprocessable();
    $start = [...$scope, 'preview_hash' => $preview['preview_hash'], 'confirmed' => true];
    $run = $this->postJson('/webadmin/api/revisions/maintenance', $start)->assertStatus(202)->json('run');
    $this->assertSame('queued', $run['state']);
    $replay = $this->postJson('/webadmin/api/revisions/maintenance', $start)->assertStatus(202)->json('run');
    $this->assertSame($run['run_id'], $replay['run_id']);
    $this->getJson($run['progress_url'])->assertOk()->assertJsonPath('state', 'queued');
    $this->assertSame(1, $page->revisions()->count());
    $this->postJson($run['step_url'])->assertOk()->assertJsonPath('state', 'complete');
    $this->assertSame(0, $page->revisions()->count());
    $this->assertSame('Current content', $page->fresh()->title);
  }

  #[Test]
  public function a_site_limited_token_cannot_preview_installation_history(): void
  {
    $this->fixture(sites: [999]);
    $this->getJson('/webadmin/api/revisions/maintenance/preview')->assertForbidden();
  }

  #[Test]
  public function panel_preview_and_progress_templates_render(): void
  {
    [$actor, $page] = $this->fixture();
    $this->actingAs($actor);
    $url = route('admin.revision-maintenance.index', ['scope_type' => 'owner', 'site_id' => $page->site_id, 'owner_kind' => 'page', 'owner_id' => $page->id]);
    $response = $this->get($url)->assertOk()->assertSee('Delete all revisions')->assertSee('name="page_keep" value="3"', false);
    if ($path = getenv('WEBBLOCKS_CMS_REVISION_QA_HTML')) {
      file_put_contents($path, $response->getContent());
    }
    $scope = ['scope_type' => 'owner', 'site_id' => $page->site_id, 'owner_kind' => 'page', 'owner_id' => $page->id, 'action' => 'purge'];
    $service = app(RevisionMaintenance::class);
    $run = $service->start(['scope_type' => 'owner', 'site_id' => $page->site_id, 'owner_kind' => 'page', 'owner_id' => $page->id, 'page_keep' => 0, 'shared_keep' => null, 'activate_limit' => false],
      $this->getJson('/webadmin/api/revisions/maintenance/preview?'.http_build_query($scope))->json('preview.preview_hash'), $actor->id);
    $this->get(route('admin.revision-maintenance.show', $run))->assertOk()->assertSee('Revision history maintenance');
  }

  #[Test]
  public function generic_native_job_authority_does_not_grant_history_deletion(): void
  {
    [$actor, $page] = $this->fixture();
    $service = app(RevisionMaintenance::class);
    $scope = ['scope_type' => 'owner', 'site_id' => $page->site_id, 'owner_kind' => 'page', 'owner_id' => $page->id,
      'page_keep' => 0, 'shared_keep' => null, 'activate_limit' => false];
    $run = $service->start($scope, $service->preview($scope)['preview_hash'], $actor->id);
    $issued = app(CmsApiTokenIssuer::class)->issue('Synthetic job-only token', creator: $actor, capabilities: ['jobs.run', 'jobs.read'], tokenType: 'system');
    $request = Request::create('/webadmin/jobs/'.$run->id.'/step', 'POST');
    $request->attributes->set('cms_api_token', $issued->record);
    $request->setUserResolver(fn () => $actor);
    $this->assertFalse(app(JobPolicy::class)->run($request, $run));
    $this->assertFalse(app(RevisionMaintenancePolicy::class)->scope($request, 'installation', null));
    $this->assertSame(1, $page->revisions()->count());
  }
}
