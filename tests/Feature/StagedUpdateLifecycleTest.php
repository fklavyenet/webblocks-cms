<?php

namespace WebBlocks\Cms\Tests\Feature;

use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\Test;
use WebBlocks\Cms\Http\Controllers\InternalContentApi\InternalApiDiscoveryController;
use WebBlocks\Cms\Http\Controllers\InternalContentApi\InternalContentResourceController;
use WebBlocks\Cms\Http\Controllers\InternalContentApi\InternalPagePublishController;
use WebBlocks\Cms\Models\BlockType;
use WebBlocks\Cms\Models\CmsApiToken;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\PageRevision;
use WebBlocks\Cms\Models\PageSlot;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Models\SlotType;
use WebBlocks\Cms\Support\InternalContentApi\InternalContentPlanService;
use WebBlocks\Cms\Tests\TestCase;

class StagedUpdateLifecycleTest extends TestCase
{
  protected function defineDatabaseMigrations(): void
  {
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
  }

  #[Test]
  public function native_page_publication_preserves_html_bytes_and_uses_the_publish_workflow(): void
  {
    $page = $this->seedPublishedPage();
    $page->update(['status' => 'draft']);
    $type = BlockType::create(['slug' => 'html', 'name' => 'HTML', 'source_type' => 'static', 'status' => 'published']);
    $html = $page->blocks()->create(['block_type_id' => $type->id, 'type' => 'html', 'slot_type_id' => $page->slots->sole()->slot_type_id, 'slot' => 'main', 'status' => 'draft', 'content' => '<p>Publish unchanged</p>']);
    $request = Request::create('/webadmin/api/pages/'.$page->id.'/publish', 'POST', ['include_page_owned_blocks' => true]);
    $request->attributes->set('cms_api_token', new CmsApiToken(['token_type' => 'system', 'capabilities' => ['content.publish']]));
    $this->app->instance('request', $request);
    $response = app(InternalPagePublishController::class)->publish($request, $page);
    $this->assertSame(200, $response->getStatusCode());
    $this->assertSame('published', $page->fresh()->status);
    $this->assertSame('published', $html->fresh()->status);
    $this->assertSame('<p>Publish unchanged</p>', $html->fresh()->content);
  }

  #[Test]
  public function staging_and_promotion_preserve_existing_html_without_accepting_html_payloads(): void
  {
    $source = $this->seedPublishedPage();
    $type = BlockType::create(['slug' => 'html', 'name' => 'HTML', 'source_type' => 'static', 'status' => 'published']);
    $html = $source->blocks()->create(['block_type_id' => $type->id, 'type' => 'html', 'slot_type_id' => $source->slots->sole()->slot_type_id, 'slot' => 'main', 'status' => 'published', 'content' => '<p>Existing reviewed HTML</p>']);
    $service = app(InternalContentPlanService::class);
    $created = $service->apply($this->createPlan($source));
    $this->assertTrue($created->ok, json_encode($created->errors));
    $draft = Page::findOrFail($created->data['staged_page']['id']);
    $this->assertSame($html->content, $draft->blocks()->sole()->content);
    $promoted = $service->apply(['plan' => ['mode' => 'promote_staged_page_update', 'staged_page_id' => $draft->id, 'expected_source_page_id' => $source->id, 'expected_source_path' => '/source', 'promote_slots' => ['main']]]);
    $this->assertTrue($promoted->ok, json_encode($promoted->errors));
    $this->assertSame('<p>Existing reviewed HTML</p>', $source->blocks()->sole()->content);
    $this->assertSame('published', $source->blocks()->sole()->status);
  }

  #[Test]
  public function successful_promotion_deletes_the_technical_staged_page_and_keeps_source_versions(): void
  {
    $source = $this->seedPublishedPage();
    $service = app(InternalContentPlanService::class);
    $type = BlockType::query()->firstOrCreate(['slug' => 'plain_text'], ['name' => 'Plain text', 'source_type' => 'static', 'status' => 'published']);
    $block = $source->blocks()->create([
      'block_type_id' => $type->id, 'slot_type_id' => $source->slots->sole()->slot_type_id, 'status' => 'published',
      'meta' => '{"source":"document","parts":[1,true,null]}',
    ]);
    $block->textTranslations()->create([
      'locale_id' => $source->site->locales->sole()->id, 'content' => 'Text',
      'meta' => '["translated",{"status":"reviewed"}]',
    ]);
    $blockMeta = $block->fresh()->meta;
    $translationMeta = $block->textTranslations()->sole()->meta;
    $this->assertJsonStringEqualsJsonString('{"source":"document","parts":[1,true,null]}', $blockMeta);
    $this->assertJsonStringEqualsJsonString('["translated",{"status":"reviewed"}]', $translationMeta);

    $created = $service->apply($this->createPlan($source));
    $this->assertTrue($created->ok, json_encode($created->errors, JSON_PRETTY_PRINT));
    $stagedPageId = $created->data['staged_page']['id'];
    $stagedBlock = Page::query()->findOrFail($stagedPageId)->blocks()->sole();
    $this->assertSame($blockMeta, $stagedBlock->meta);
    $this->assertSame($translationMeta, $stagedBlock->textTranslations()->sole()->meta);

    $promoted = $service->apply([
      'plan' => [
        'mode' => 'promote_staged_page_update',
        'staged_page_id' => $stagedPageId,
        'expected_source_page_id' => $source->id,
        'expected_source_path' => '/source',
        'promote_slots' => ['main'],
      ],
    ]);

    $this->assertTrue($promoted->ok, json_encode($promoted->errors, JSON_PRETTY_PRINT));
    $this->assertNull(Page::query()->find($stagedPageId));
    $this->assertSame([
      'id' => $stagedPageId,
      'state' => 'promoted',
      'deleted' => true,
      'promoted_to_page_id' => $source->id,
    ], $promoted->data['staged_update']);
    $this->assertSame(Page::STATUS_PUBLISHED, $source->fresh()->status);
    $promotedBlock = $source->blocks()->sole();
    $this->assertSame($blockMeta, $promotedBlock->meta);
    $this->assertSame($translationMeta, $promotedBlock->textTranslations()->sole()->meta);
    $this->assertGreaterThanOrEqual(2, PageRevision::query()->where('page_id', $source->id)->count());
  }

  #[Test]
  public function active_staged_draft_can_be_discarded_without_the_general_page_delete_flow(): void
  {
    $source = $this->seedPublishedPage();
    $created = app(InternalContentPlanService::class)->apply($this->createPlan($source));
    $staged = Page::query()->findOrFail($created->data['staged_page']['id']);

    $response = app(InternalContentResourceController::class)->discardStagedUpdate($staged);

    $this->assertSame(200, $response->getStatusCode());
    $this->assertTrue($response->getData(true)['ok']);
    $this->assertNull(Page::query()->find($staged->id));
    $this->assertNotNull(Page::query()->find($source->id));
  }

  #[Test]
  public function discard_rejects_an_ordinary_draft_and_is_advertised_as_content_apply(): void
  {
    $ordinaryDraft = Page::query()->create([
      'site_id' => $this->seedPublishedPage()->site_id,
      'title' => 'Ordinary draft',
      'slug' => 'ordinary-draft',
      'status' => Page::STATUS_DRAFT,
    ]);

    $response = app(InternalContentResourceController::class)->discardStagedUpdate($ordinaryDraft);

    $this->assertSame(422, $response->getStatusCode());
    $this->assertSame('page_not_active_staged_update', $response->getData(true)['errors'][0]['code']);
    $this->assertNotNull($ordinaryDraft->fresh());

    $paths = app(InternalApiDiscoveryController::class)->openapi()->getData(true)['paths'];
    $this->assertSame('content.apply', $paths['/pages/{page}/staged-update']['delete']['x-required-capability']);
  }

  #[Test]
  public function prune_command_only_deletes_legacy_promoted_archived_staged_pages(): void
  {
    $source = $this->seedPublishedPage();
    $legacy = Page::query()->create([
      'site_id' => $source->site_id,
      'title' => 'Legacy staged update',
      'slug' => 'legacy-staged-update',
      'status' => Page::STATUS_ARCHIVED,
      'settings' => [
        'staged_update' => [
          'type' => 'published_page_update',
          'state' => 'promoted',
          'source_page_id' => $source->id,
        ],
      ],
    ]);
    $ordinaryArchive = Page::query()->create([
      'site_id' => $source->site_id,
      'title' => 'Ordinary archive',
      'slug' => 'ordinary-archive',
      'status' => Page::STATUS_ARCHIVED,
    ]);

    $this->artisan('webblocks:staged-updates:prune', ['--dry-run' => true])
      ->expectsOutput('eligible=1 deleted=0')
      ->assertSuccessful();
    $this->assertNotNull($legacy->fresh());

    $this->artisan('webblocks:staged-updates:prune')
      ->expectsOutput('eligible=1 deleted=1')
      ->assertSuccessful();
    $this->assertNull($legacy->fresh());
    $this->assertNotNull($ordinaryArchive->fresh());
  }

  private function seedPublishedPage(): Page
  {
    $site = Site::query()->firstOrCreate(['handle' => 'default'], ['name' => 'Default', 'is_primary' => true]);
    $locale = Locale::query()->firstOrCreate(['code' => 'en'], ['name' => 'English', 'is_default' => true, 'is_enabled' => true]);
    $site->locales()->syncWithoutDetaching([$locale->id]);
    $main = SlotType::query()->firstOrCreate(['slug' => 'main'], ['name' => 'Main', 'status' => 'published', 'sort_order' => 0]);
    $page = Page::query()->create([
      'site_id' => $site->id,
      'title' => 'Source',
      'slug' => 'source',
      'status' => Page::STATUS_PUBLISHED,
    ]);
    PageSlot::query()->create([
      'page_id' => $page->id,
      'slot_type_id' => $main->id,
      'source_type' => PageSlot::SOURCE_TYPE_PAGE,
      'sort_order' => 0,
    ]);

    return $page->fresh(['site.locales', 'translations.locale', 'slots.slotType']);
  }

  private function createPlan(Page $source): array
  {
    return [
      'plan' => [
        'mode' => 'create_staged_update_for_published_page',
        'source_page_id' => $source->id,
        'expected_source_path' => '/source',
        'managed_slots' => ['main'],
      ],
    ];
  }
}
