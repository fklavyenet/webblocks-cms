<?php

namespace WebBlocks\Cms\Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpKernel\Exception\HttpException;
use WebBlocks\Cms\Actions\Pages\RestorePageDraft;
use WebBlocks\Cms\Http\Middleware\EnsureInstalled;
use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Models\BlockType;
use WebBlocks\Cms\Models\CmsRole;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\PageRevision;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Models\SlotType;
use WebBlocks\Cms\Support\InternalApiTokens\CmsApiTokenIssuer;
use WebBlocks\Cms\Support\InternalApiTokens\PersonalApiTokenPolicy;
use WebBlocks\Cms\Support\Pages\PageRevisionManager;
use WebBlocks\Cms\Support\PublicRendering\RequestMemo;
use WebBlocks\Cms\Tests\Support\MaintenanceTestUser;
use WebBlocks\Cms\Tests\TestCase;

class InternalPageRestoreDraftApiTest extends TestCase
{
  protected function defineEnvironment($app): void
  {
    parent::defineEnvironment($app);
    $app['config']->set('webblocks-cms.routes.admin', true);
    $app['config']->set('webblocks-cms.routes.public', true);
  }

  protected function defineDatabaseMigrations(): void
  {
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
  }

  protected function setUp(): void
  {
    if (! class_exists(User::class)) {
      class_alias(MaintenanceTestUser::class, User::class);
    }
    parent::setUp();
    $this->withoutMiddleware(EnsureInstalled::class);
  }

  private function fixture(string $status = Page::STATUS_PUBLISHED): Page
  {
    $site = Site::firstOrCreate(['handle' => 'draft-restore'], ['name' => 'Synthetic site', 'is_primary' => true]);
    $locale = Locale::firstOrCreate(['code' => 'en'], ['name' => 'English', 'is_enabled' => true, 'is_default' => true]);
    $site->locales()->syncWithoutDetaching([$locale->id => ['is_enabled' => true]]);
    $page = Page::create(['site_id' => $site->id, 'status' => $status, 'published_at' => now()->subDay(), 'review_requested_at' => now()->subDays(2)]);
    $page->translations()->create(['locale_id' => $locale->id, 'name' => 'Keep this content', 'slug' => 'keep-'.$page->id, 'path' => '/keep-'.$page->id, 'seo_description' => 'Keep SEO']);
    $slot = SlotType::firstOrCreate(['slug' => 'main'], ['name' => 'Main', 'status' => 'published']);
    $page->slots()->create(['slot_type_id' => $slot->id, 'source_type' => 'page']);
    foreach (['html' => 'published', 'plain_text' => 'draft'] as $type => $blockStatus) {
      $definition = BlockType::firstOrCreate(['slug' => $type], ['name' => $type, 'status' => 'published']);
      $block = Block::create(['page_id' => $page->id, 'block_type_id' => $definition->id, 'type' => $type, 'slot' => 'main', 'slot_type_id' => $slot->id, 'status' => $blockStatus]);
      $block->textTranslations()->create(['locale_id' => $locale->id, 'content' => $type === 'html' ? '<p>Existing trusted HTML</p>' : 'Structured copy']);
    }

    return $page;
  }

  private function token(?User $actor = null, array $caps = ['content.publish'], ?array $sites = null, string $type = 'system')
  {
    return app(CmsApiTokenIssuer::class)->issue('Synthetic restore workflow', $actor, $caps, $type, $sites);
  }

  private function content(Page $page): array
  {
    return [
      // Native Page saves may touch translation bookkeeping timestamps. Compare
      // editorial values independently; block/slot attributes stay exact below.
      $page->translations()->orderBy('id')->get()->map(fn ($row) => array_diff_key($row->getAttributes(), ['updated_at' => true]))->all(),
      $page->blocks()->orderBy('id')->get()->map(fn ($block) => [$block->getAttributes(), $block->textTranslations()->orderBy('id')->get()->map->getAttributes()->all()])->all(),
      $page->slots()->orderBy('id')->get()->map->getAttributes()->all(),
    ];
  }

  #[Test]
  public function published_archived_and_review_pages_become_draft_without_changing_content_or_block_states(): void
  {
    $this->freezeSecond();
    $this->withToken($this->token()->plainToken)->withHeader('X-WebBlocks-Confirm', '1');
    foreach ([Page::STATUS_PUBLISHED, Page::STATUS_ARCHIVED, Page::STATUS_IN_REVIEW] as $status) {
      $page = $this->fixture($status);
      $before = $this->content($page);
      if ($status === Page::STATUS_PUBLISHED) {
        $this->get('/keep-'.$page->id)->assertOk()->assertSee('Existing trusted HTML', false);
      }
      $this->travel(2)->seconds();
      $result = $this->postJson('/webadmin/api/pages/'.$page->id.'/restore-draft')->assertOk()
        ->assertJsonPath('from_status', $status)->assertJsonPath('page.status', 'draft')->assertJsonPath('changed', true);
      $this->assertSame($before, $this->content($page));
      $this->assertNull($page->fresh()->published_at);
      $this->assertNull($page->fresh()->review_requested_at);
      $revision = PageRevision::findOrFail($result->json('revision_id'));
      $this->assertSame('workflow_changed', $revision->event);
      $this->assertNull($revision->created_by_user_id);
      $this->get('/keep-'.$page->id)->assertNotFound();
    }
  }

  #[Test]
  public function panel_and_api_share_native_transition_semantics_without_lending_a_browser_actor(): void
  {
    $this->freezeSecond();
    $actor = $this->cmsActor((new User)->forceFill(['role' => 'super_admin', 'is_active' => true]));
    $panel = $this->fixture();
    $api = $this->fixture();
    $before = $this->content($api);
    $this->travel(1)->seconds();
    $this->actingAs($actor)->post(route('admin.pages.workflow', $panel), ['action' => 'restore_draft'])->assertRedirect();
    $this->travel(1)->seconds();
    $this->withToken($this->token($actor)->plainToken)->withHeader('X-WebBlocks-Confirm', '1')
      ->postJson('/webadmin/api/pages/'.$api->id.'/restore-draft')->assertOk();
    foreach (['status', 'published_at', 'review_requested_at'] as $field) {
      $this->assertSame($panel->fresh()->getRawOriginal($field), $api->fresh()->getRawOriginal($field));
    }
    $this->assertSame($before, $this->content($api));
    $this->assertSame($actor->id, $panel->fresh()->updated_by_user_id);
    $this->assertNull($api->fresh()->updated_by_user_id);
    $this->assertNull(PageRevision::where('page_id', $api->id)->sole()->created_by_user_id);
  }

  #[Test]
  public function retrying_an_already_draft_page_does_not_change_timestamps_or_capture_another_revision(): void
  {
    $this->freezeSecond();
    $page = $this->fixture();
    $this->withToken($this->token()->plainToken)->withHeader('X-WebBlocks-Confirm', '1');
    $url = '/webadmin/api/pages/'.$page->id.'/restore-draft';
    $this->postJson($url)->assertOk();
    $attributes = $page->fresh()->getAttributes();
    $translations = $page->translations()->get()->map->getAttributes()->all();
    $this->travel(2)->seconds();
    $revisions = PageRevision::count();
    $this->postJson($url)->assertOk()->assertJsonPath('changed', false)->assertJsonPath('from_status', 'draft')->assertJsonPath('revision_id', null);
    $this->assertSame($attributes, $page->fresh()->getAttributes());
    $this->assertSame($translations, $page->translations()->get()->map->getAttributes()->all());
    $this->assertSame($revisions, PageRevision::count());
  }

  #[Test]
  public function capability_confirmation_and_system_site_scope_are_independent_requirements(): void
  {
    $page = $this->fixture();
    $url = '/webadmin/api/pages/'.$page->id.'/restore-draft';
    $this->withToken($this->token(caps: ['content.read'])->plainToken)->withHeader('X-WebBlocks-Confirm', '1')->postJson($url)->assertForbidden();
    $this->withToken($this->token()->plainToken)->withHeader('X-WebBlocks-Confirm', '0')->postJson($url, ['confirmation' => '1'])->assertUnprocessable();
    $this->withToken($this->token(sites: [$page->site_id + 100])->plainToken)->withHeader('X-WebBlocks-Confirm', '1')->postJson($url)->assertForbidden();
    $this->assertSame('published', $page->fresh()->status);
  }

  #[Test]
  public function delegated_roles_need_unpublish_for_live_pages_and_return_to_draft_for_archived_pages(): void
  {
    $page = $this->fixture();
    $actor = $this->cmsActor((new User)->forceFill(['role' => 'editor', 'is_active' => true]), [$page->site_id]);
    $role = CmsRole::create(['name' => 'Synthetic draft reviewer', 'handle' => 'synthetic-draft-reviewer']);
    $grants = ['cms.panel.access', 'cms.pages.read', 'cms.pages.return-to-draft'];
    foreach ($grants as $permission) {
      DB::table('wbcms_acl_role_permissions')->insert(['role_id' => $role->id, 'permission' => $permission]);
    }
    DB::table('wbcms_site_user')->where('user_id', $actor->id)->update(['role_id' => $role->id]);
    app(RequestMemo::class)->clear();
    $this->assertTrue(app(PersonalApiTokenPolicy::class)->canUse($actor, 'content.publish'));
    $issued = $this->token($actor, sites: [$page->site_id], type: 'personal');
    $this->withToken($issued->plainToken)->withHeader('X-WebBlocks-Confirm', '1')->postJson('/webadmin/api/pages/'.$page->id.'/restore-draft')->assertForbidden();
    $page->update(['status' => 'archived']);
    $this->postJson('/webadmin/api/pages/'.$page->id.'/restore-draft')->assertOk()->assertJsonPath('page.status', 'draft');
    $this->assertSame($actor->id, $page->fresh()->updated_by_user_id);
    $this->assertSame($actor->id, PageRevision::latest('id')->first()->created_by_user_id);
    $other = Site::create(['name' => 'Other', 'handle' => 'other-draft-site']);
    $outside = Page::create(['site_id' => $other->id, 'status' => 'archived']);
    $this->postJson('/webadmin/api/pages/'.$outside->id.'/restore-draft')->assertForbidden();

    DB::table('wbcms_acl_role_permissions')->insert(['role_id' => $role->id, 'permission' => 'cms.pages.unpublish']);
    $live = $this->fixture();
    $this->postJson('/webadmin/api/pages/'.$live->id.'/restore-draft')->assertOk();
    $this->postJson('/webadmin/api/pages/'.$live->id.'/publish')->assertForbidden();
    DB::table('wbcms_acl_role_permissions')->where('role_id', $role->id)->where('permission', 'cms.pages.unpublish')->delete();
    app(RequestMemo::class)->clear();

    // Reauthorize the fresh, locked status even when a caller retained an old model.
    $page->update(['status' => 'archived']);
    $stale = $page->fresh();
    Page::whereKey($page->id)->update(['status' => 'published']);
    $this->expectException(HttpException::class);
    app(RestorePageDraft::class)->execute($stale, $issued->record);
  }

  #[Test]
  public function revision_failure_rolls_back_the_transition_and_does_not_return_backend_details(): void
  {
    $page = $this->fixture();
    $before = $this->content($page);
    $this->mock(PageRevisionManager::class)->shouldReceive('capture')->once()->andThrow(new \RuntimeException('private backend value'));
    $this->withToken($this->token()->plainToken)->withHeader('X-WebBlocks-Confirm', '1')
      ->postJson('/webadmin/api/pages/'.$page->id.'/restore-draft')->assertStatus(500)->assertJsonPath('code', 'page_restore_draft_failed')->assertDontSee('private backend value');
    $this->assertSame('published', $page->fresh()->status);
    $this->assertSame($before, $this->content($page));
    $this->assertSame(0, PageRevision::count());
  }

  #[Test]
  public function ordinary_restore_draft_refuses_staged_candidates_and_shared_slot_sources(): void
  {
    $this->withToken($this->token()->plainToken)->withHeader('X-WebBlocks-Confirm', '1');
    $stage = $this->fixture('draft');
    $stage->settings = ['staged_update' => ['type' => 'published_page_update', 'source_page_id' => 999]];
    $stage->save();
    $this->postJson('/webadmin/api/pages/'.$stage->id.'/restore-draft')->assertConflict();
    $candidate = $this->fixture('draft');
    $candidate->settings = ['revision_restore_candidate' => ['source_page_id' => 999]];
    $candidate->save();
    $this->postJson('/webadmin/api/pages/'.$candidate->id.'/restore-draft')->assertNotFound();
    $shared = $this->fixture('published');
    $shared->update(['page_type' => Page::TYPE_SHARED_SLOT_SOURCE]);
    $this->postJson('/webadmin/api/pages/'.$shared->id.'/restore-draft')->assertNotFound();
  }

  #[Test]
  public function workflow_discovery_advertises_the_existing_capability_and_confirmation(): void
  {
    $this->withToken($this->token(caps: ['content.read'])->plainToken);
    $this->getJson('/webadmin/api')->assertOk()->assertJsonPath('_links.page_restore_draft', '/webadmin/api/pages/{page}/restore-draft');
    $op = $this->getJson('/webadmin/api/openapi.json')->assertOk()->json('paths./pages/{page}/restore-draft.post');
    $this->assertSame('content.publish', $op['x-required-capability']);
    $this->assertSame('X-WebBlocks-Confirm', $op['parameters'][1]['name']);
  }
}
