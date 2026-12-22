<?php

namespace WebBlocks\Cms\Tests\Feature;

use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use WebBlocks\Cms\Http\Controllers\InternalContentApi\InternalApiDiscoveryController;
use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Models\CmsModel;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\PageRevision;
use WebBlocks\Cms\Models\SharedSlot;
use WebBlocks\Cms\Models\SharedSlotRevision;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Models\SlotType;
use WebBlocks\Cms\Support\Blocks\CoreBlockTypeCatalogSyncer;
use WebBlocks\Cms\Support\InternalApiTokens\CmsApiTokenIssuer;
use WebBlocks\Cms\Support\Revisions\BlockMutationBatch;
use WebBlocks\Cms\Support\Revisions\RevisionCaptureRecorder;
use WebBlocks\Cms\Support\Search\PublicSearchIndexer;
use WebBlocks\Cms\Support\SharedSlots\SharedSlotSourcePageManager;
use WebBlocks\Cms\Tests\Support\MaintenanceTestUser;
use WebBlocks\Cms\Tests\TestCase;

class BatchBlockContentApiTest extends TestCase
{
  private Site $site;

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
    parent::setUp();
    if (! class_exists(User::class)) {
      class_alias(MaintenanceTestUser::class, User::class);
    }
    $this->site = Site::create(['name' => 'Synthetic', 'handle' => 'synthetic', 'is_primary' => true]);
    foreach (['en', 'tr', 'de'] as $code) {
      $locale = Locale::create(['code' => $code, 'name' => $code, 'is_default' => $code === 'en', 'is_enabled' => true]);
      $this->site->locales()->syncWithoutDetaching([$locale->id => ['is_enabled' => true]]);
    }
    SlotType::create(['name' => 'Main', 'slug' => 'main', 'status' => 'published']);
    app(CoreBlockTypeCatalogSyncer::class)->sync();
    $this->token();
  }

  private function token(array $capabilities = ['content.apply', 'shared-slots.write'], ?array $sites = null): void
  {
    $creator = $sites === null ? null : $this->cmsActor((new User)->forceFill(['role' => 'super_admin', 'is_active' => true]), []);
    $this->withToken(app(CmsApiTokenIssuer::class)->issue('Synthetic batch editor', creator: $creator, capabilities: $capabilities, tokenType: $sites === null ? 'system' : 'personal', allowedSiteIds: $sites)->plainToken);
  }

  private function page(): Page
  {
    return Page::create(['site_id' => $this->site->id, 'title' => 'Synthetic '.(Page::max('id') + 1), 'status' => 'draft']);
  }

  private function block(Page $page, string $type = 'plain_text'): Block
  {
    $block = Block::create(['page_id' => $page->id, 'type' => $type, 'slot' => 'main', 'status' => 'draft']);
    if ($type === 'plain_text') {
      $block->textTranslations()->create(['locale_id' => Locale::where('code', 'en')->sole()->id, 'content' => 'Original']);
    }

    return $block;
  }

  private function update(Block $block, string $content, string $locale = 'en'): array
  {
    return ['block_id' => $block->id, 'patch' => ['locale' => $locale, 'translations' => ['content' => $content]]];
  }

  #[Test]
  public function many_block_and_locale_changes_capture_only_complete_before_and_after_versions(): void
  {
    $page = $this->page();
    $blocks = collect(range(1, 24))->map(fn () => $this->block($page));
    $updates = [];
    foreach ($blocks as $block) {
      foreach (['en', 'tr', 'de'] as $locale) {
        $updates[] = $this->update($block, $locale.' '.$block->id, $locale);
      }
    }
    $this->patchJson('/webadmin/api/pages/'.$page->id.'/blocks', ['updates' => $updates])->assertOk()
      ->assertJsonPath('updates_applied', 72)->assertJsonCount(24, 'updated_block_ids');

    $versions = PageRevision::orderBy('id')->get();
    $this->assertCount(2, $versions);
    $this->assertDatabaseCount('wbcms_revision_capture_events', 2);
    $this->assertSame('blocks_update_started', $versions[0]->event);
    $this->assertSame('blocks_updated', $versions[1]->event);
    $this->assertCount(24, $versions[0]->snapshot['blocks']);
    $this->assertCount(24, $versions[1]->snapshot['blocks']);
    foreach ($versions[0]->snapshot['blocks'] as $block) {
      $this->assertSame('Original', $block['text_translations'][0]['content']);
      $this->assertCount(1, $block['text_translations']);
    }
    foreach ($versions[1]->snapshot['blocks'] as $block) {
      $this->assertCount(3, $block['text_translations']);
      foreach ($block['text_translations'] as $translation) {
        $locale = Locale::findOrFail($translation['locale_id']);
        $this->assertSame($locale->code.' '.$block['snapshot_id'], $translation['content']);
      }
    }
    $this->assertSame($blocks->pluck('id')->all(), $page->blocks()->orderBy('id')->pluck('id')->all());
  }

  #[Test]
  public function invalid_late_updates_roll_back_content_versions_and_events_without_leaking_the_batch_scope(): void
  {
    $page = $this->page();
    $block = $this->block($page);
    $this->patchJson('/webadmin/api/pages/'.$page->id.'/blocks', ['updates' => [
      $this->update($block, 'Temporary'), $this->update($block, 'Rejected', 'not-a-locale'),
    ]])->assertUnprocessable()->assertJsonPath('failed_update', 1)->assertJsonPath('code', 'invalid_block_translation_locale');
    $this->assertSame('Original', $block->textTranslations()->sole()->content);
    $this->assertDatabaseEmpty('wbcms_page_revisions');
    $this->assertDatabaseEmpty('wbcms_revision_capture_events');
    $this->assertFalse(app(BlockMutationBatch::class)->active($page));
    $this->patchJson('/webadmin/api/blocks/'.$block->id, ['translations' => ['content' => 'Independent']])->assertOk();
    $this->assertDatabaseCount('wbcms_page_revisions', 1);
    $this->assertSame('block_updated', PageRevision::sole()->event);
  }

  #[Test]
  public function foreign_page_and_foreign_site_block_ids_are_refused_before_any_write(): void
  {
    $page = $this->page();
    $first = $this->block($page);
    $foreign = $this->block($this->page());
    $this->patchJson('/webadmin/api/pages/'.$page->id.'/blocks', ['updates' => [$this->update($first, 'Rejected'), $this->update($foreign, 'Rejected')]])->assertNotFound();
    $this->assertSame('Original', $first->textTranslations()->sole()->content);
    $this->assertDatabaseEmpty('wbcms_page_revisions');
    $foreignSite = Site::create(['name' => 'Other', 'handle' => 'other']);
    $this->token(sites: [$foreignSite->id]);
    $this->patchJson('/webadmin/api/pages/'.$page->id.'/blocks', ['updates' => [$this->update($first, 'Rejected')]])->assertForbidden();
    $this->token(sites: [$this->site->id]);
    $this->patchJson('/webadmin/api/pages/'.$page->id.'/blocks', ['updates' => [$this->update($first, 'Allowed')]])->assertOk();
    $this->assertNotNull(PageRevision::latest('id')->firstOrFail()->created_by_user_id);
  }

  #[Test]
  public function human_only_blocks_and_topology_changes_keep_the_single_write_guards(): void
  {
    $page = $this->page();
    $first = $this->block($page);
    $html = $this->block($page, 'html');
    $this->patchJson('/webadmin/api/pages/'.$page->id.'/blocks', ['updates' => [$this->update($first, 'Rejected'), $this->update($html, 'Rejected')]])
      ->assertUnprocessable()->assertJsonPath('code', 'block_type_not_api_writable')->assertJsonPath('failed_update', 1);
    $this->patchJson('/webadmin/api/pages/'.$page->id.'/blocks', ['updates' => [['block_id' => $first->id, 'patch' => ['parent_id' => $html->id]]]])
      ->assertUnprocessable()->assertJsonPath('code', 'unsupported_existing_block_update_fields');
    $this->assertSame('Original', $first->textTranslations()->sole()->content);
    $this->assertDatabaseEmpty('wbcms_page_revisions');
  }

  #[Test]
  public function shared_slot_batches_require_shared_authority_and_capture_only_the_shared_owner(): void
  {
    $slot = SharedSlot::create(['site_id' => $this->site->id, 'name' => 'Shared', 'handle' => 'shared', 'slot_name' => 'main', 'is_active' => true]);
    $page = app(SharedSlotSourcePageManager::class)->ensureFor($slot);
    $block = $this->block($page);
    app(SharedSlotSourcePageManager::class)->rebuildAssignments($slot);
    $updates = [$this->update($block, 'English'), $this->update($block, 'Türkçe', 'tr')];
    $this->token(['content.apply']);
    $this->patchJson('/webadmin/api/pages/'.$page->id.'/blocks', ['updates' => $updates])->assertForbidden();
    $this->assertDatabaseEmpty('wbcms_shared_slot_revisions');
    $this->token();
    $this->patchJson('/webadmin/api/pages/'.$page->id.'/blocks', ['updates' => $updates])->assertOk();
    $this->assertDatabaseEmpty('wbcms_page_revisions');
    $this->assertDatabaseCount('wbcms_shared_slot_revisions', 2);
    $this->assertDatabaseCount('wbcms_shared_slot_blocks', 1);
    $versions = SharedSlotRevision::orderBy('id')->get();
    $this->assertSame('Original', $versions[0]->snapshot['blocks'][0]['text_translations'][0]['content']);
    $this->assertCount(2, $versions[1]->snapshot['blocks'][0]['text_translations']);
  }

  #[Test]
  public function batches_require_content_apply_and_a_bounded_list_of_nonempty_patches(): void
  {
    $page = $this->page();
    $block = $this->block($page);
    $this->token(['content.read']);
    $this->patchJson('/webadmin/api/pages/'.$page->id.'/blocks', ['updates' => [$this->update($block, 'Rejected')]])->assertForbidden();
    $this->token();
    foreach ([[], array_fill(0, 501, $this->update($block, 'Rejected')), ['named' => $this->update($block, 'Rejected')], [['block_id' => $block->id, 'patch' => []]]] as $updates) {
      $this->patchJson('/webadmin/api/pages/'.$page->id.'/blocks', ['updates' => $updates])->assertUnprocessable();
    }
    $this->assertDatabaseEmpty('wbcms_page_revisions');
  }

  #[Test]
  public function a_full_size_batch_has_constant_revision_count_and_does_not_inherit_outer_query_locale(): void
  {
    $page = $this->page();
    $block = $this->block($page);
    $updates = array_map(fn (int $number): array => ['block_id' => $block->id, 'patch' => ['translations' => ['content' => 'Version '.$number]]], range(1, 500));
    $this->patchJson('/webadmin/api/pages/'.$page->id.'/blocks?locale=tr', ['updates' => $updates])->assertOk()->assertJsonPath('updates_applied', 500);
    $this->assertDatabaseCount('wbcms_page_revisions', 2);
    $this->assertSame('Version 500', $block->textTranslations()->sole()->content);
    $this->assertSame(Locale::where('code', 'en')->sole()->id, $block->textTranslations()->sole()->locale_id);
  }

  #[Test]
  public function discovery_documents_the_batch_limits_permissions_and_atomicity(): void
  {
    $controller = app(InternalApiDiscoveryController::class);
    $path = $controller->openapi()->getData(true)['paths']['/pages/{page}/blocks']['patch'];
    $this->assertStringContainsString('content.apply', $path['x-required-capability']);
    $this->assertStringContainsString('shared-slots.write', $path['x-required-capability']);
    $this->assertSame(500, $path['requestBody']['content']['application/json']['schema']['properties']['updates']['maxItems']);
    $this->assertStringContainsString('rolls back', $path['x-note']);
    $this->assertStringContainsString('PATCH /webadmin/api/pages/{page}/blocks', $controller->aiGuide()->getData(true)['content']);
  }

  #[Test]
  public function final_revision_failure_rolls_back_the_whole_batch(): void
  {
    $page = $this->page();
    $block = $this->block($page);
    $this->app->instance(RevisionCaptureRecorder::class, new class extends RevisionCaptureRecorder
    {
      public function record(CmsModel $owner, string $revisionModel, string $ownerKey, Closure $snapshot, array $metadata, bool $force = false): CmsModel
      {
        if (($metadata['event'] ?? '') === 'blocks_updated') {
          throw new RuntimeException('Synthetic final capture failure');
        }

        return parent::record($owner, $revisionModel, $ownerKey, $snapshot, $metadata, $force);
      }
    });
    $this->patchJson('/webadmin/api/pages/'.$page->id.'/blocks', ['updates' => [$this->update($block, 'Rejected')]])->assertStatus(500);
    $this->assertSame('Original', $block->textTranslations()->sole()->content);
    $this->assertDatabaseEmpty('wbcms_page_revisions');
    $this->assertDatabaseEmpty('wbcms_revision_capture_events');
    $this->assertFalse(app(BlockMutationBatch::class)->active($page));
    $this->assertFalse(PublicSearchIndexer::isCoalescing());
  }

  #[Test]
  public function capture_suppression_is_confined_to_its_connection_and_owner(): void
  {
    $one = $this->page();
    $two = $this->page();
    DB::transaction(function () use ($one, $two): void {
      app(BlockMutationBatch::class)->during($one, function () use ($one, $two): void {
        $this->assertTrue(app(BlockMutationBatch::class)->active($one));
        $this->assertFalse(app(BlockMutationBatch::class)->active($two));
        app(BlockMutationBatch::class)->during($two, fn () => $this->assertTrue(app(BlockMutationBatch::class)->active($two)));
        $this->assertTrue(app(BlockMutationBatch::class)->active($one));
        $this->assertFalse(app(BlockMutationBatch::class)->active($two));
      });
    });
    $this->assertFalse(app(BlockMutationBatch::class)->active($one));
  }
}
