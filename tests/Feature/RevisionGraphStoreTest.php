<?php

namespace WebBlocks\Cms\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\PageRevision;
use WebBlocks\Cms\Models\SharedSlot;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Models\SlotType;
use WebBlocks\Cms\Support\Revisions\RevisionGraphStore;
use WebBlocks\Cms\Support\SharedSlots\SharedSlotRevisionManager;
use WebBlocks\Cms\Support\Sites\SiteDeleteService;
use WebBlocks\Cms\Tests\Support\RefreshDatabaseFromSnapshot;
use WebBlocks\Cms\Tests\TestCase;

class RevisionGraphStoreTest extends TestCase
{
  use RefreshDatabaseFromSnapshot;

  protected function defineDatabaseMigrations(): void
  {
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
  }

  private function page(): Page
  {
    $site = Site::query()->create(['name' => 'Synthetic', 'handle' => 'synthetic', 'is_primary' => true]);

    return Page::query()->create(['site_id' => $site->id, 'title' => 'Original', 'status' => Page::STATUS_DRAFT]);
  }

  private function payload(): array
  {
    return ['schema_version' => 2, 'captured_at' => '2026-12-22T12:00:00+00:00', 'page' => ['title' => 'Title', 'settings' => '{"foo":{"bar":null}}'], 'blocks' => [
      ['snapshot_id' => 10, 'revision_key' => 'a', 'sort_order' => 1, 'slot' => 'main', 'title' => null, 'content' => 'Original', 'text_translations' => [
        ['locale_id' => 1, 'title' => 'English', 'content' => 'Original EN'], ['locale_id' => 2, 'title' => 'Türkçe', 'content' => 'Özgün TR'],
      ]],
      ['snapshot_id' => 20, 'revision_key' => 'b', 'sort_order' => 2, 'slot' => 'main', 'title' => '', 'content' => 'Unchanged'],
    ]];
  }

  private function save(Page $page, array $payload): PageRevision
  {
    return PageRevision::query()->create(['page_id' => $page->id, 'site_id' => $page->site_id, 'snapshot' => $payload]);
  }

  #[Test]
  public function complete_payload_roundtrips_without_scalar_structure_nodes(): void
  {
    $page = $this->page();
    $payload = $this->payload();
    $revision = $this->save($page, $payload);
    $this->assertSame($payload, $revision->fresh()->snapshot);
    $this->assertDatabaseCount('wbcms_revision_manifests', 1);
    $this->assertSame(0, DB::table('wbcms_persistent_documents')->whereNotNull('page_revision_id')->count());
    $this->assertSame(2, DB::table('wbcms_rev_blocks')->count());
    $this->assertSame(2, DB::table('wbcms_rev_text_translations')->count());
  }

  #[Test]
  public function only_changed_locale_is_copied_and_reordering_reuses_content(): void
  {
    $page = $this->page();
    $payload = $this->payload();
    $first = $this->save($page, $payload);
    $payload['blocks'][0]['text_translations'][1]['content'] = 'Yeni TR';
    $second = $this->save($page, $payload);
    $this->assertSame(2, DB::table('wbcms_rev_blocks')->count());
    $this->assertSame(3, DB::table('wbcms_rev_text_translations')->count());
    $payload['blocks'] = array_reverse($payload['blocks']);
    $payload['blocks'][0]['sort_order'] = 1;
    $payload['blocks'][1]['sort_order'] = 2;
    $third = $this->save($page, $payload);
    $this->assertSame(2, DB::table('wbcms_rev_blocks')->count());
    $this->assertSame(3, DB::table('wbcms_rev_text_translations')->count());
    $first->delete();
    DB::transaction(function () use ($page): void {
      $page = Page::query()->lockForUpdate()->findOrFail($page->id);
      app(RevisionGraphStore::class)->collect($page);
    });
    $this->assertSame($payload, $third->fresh()->snapshot);
    $this->assertSame('Yeni TR', $second->fresh()->snapshot['blocks'][0]['text_translations'][1]['content']);
    $this->assertSame(2, DB::table('wbcms_rev_text_translations')->count());
  }

  #[Test]
  public function shared_slot_roundtrip_preserves_logical_size(): void
  {
    $page = $this->page();
    Locale::query()->create(['code' => 'en', 'name' => 'English', 'is_default' => true, 'is_enabled' => true]);
    SlotType::query()->create(['name' => 'Main', 'slug' => 'main', 'status' => 'published']);
    $slot = SharedSlot::query()->create(['site_id' => $page->site_id, 'name' => 'Shared', 'handle' => 'shared', 'slot_name' => 'main', 'is_active' => true]);
    $manager = app(SharedSlotRevisionManager::class);
    $expected = (new \ReflectionMethod($manager, 'snapshot'))->invoke($manager, $slot);
    $revision = $manager->capture($slot);
    $actual = $revision->fresh()->snapshot;
    unset($actual['captured_at'], $expected['captured_at']);
    $this->assertSame($expected, $actual);
    $this->assertSame(strlen(json_encode($revision->fresh()->snapshot, JSON_THROW_ON_ERROR)), $revision->snapshot_bytes);
  }

  #[Test]
  public function deleting_the_owner_removes_shared_components_without_breaking_foreign_keys(): void
  {
    $page = $this->page();
    $payload = $this->payload();
    $this->save($page, $payload);
    $payload['blocks'][0]['content'] = 'Changed';
    $this->save($page, $payload);
    $page->delete();
    $this->assertDatabaseCount('wbcms_revision_components', 0);
    $this->assertDatabaseCount('wbcms_revision_manifests', 0);
    $this->assertDatabaseCount('wbcms_page_revisions', 0);
  }

  #[Test]
  public function site_deletion_collects_history_before_bulk_owner_cascades(): void
  {
    $page = $this->page();
    $this->save($page, $this->payload());
    $site = $page->site;
    Site::create(['name' => 'Primary', 'handle' => 'primary', 'is_primary' => true]);
    $site->update(['is_primary' => false]);
    $result = app(SiteDeleteService::class)->delete($site);
    $this->assertTrue($result->deleted);
    $this->assertNull($page->fresh());
    $this->assertDatabaseCount('wbcms_revision_components', 0);
  }

  #[Test]
  public function repeated_declared_map_values_remain_typed_records(): void
  {
    $page = $this->page();
    $payload = $this->payload();
    $payload['blocks'][0]['settings'] = json_encode([
      'caption_tracks' => ['en' => '/en.vtt', 'tr' => '/tr.vtt'],
      'gallery_weights' => ['first' => 1, 'second' => '2'],
      'application_settings' => ['enabled' => true, 'message' => 'Synthetic'],
    ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    $first = $this->save($page, $payload);
    $this->assertSame($payload, $first->fresh()->snapshot);
    foreach (['block_video_caption_tracks', 'block_gallery_weights', 'application_values'] as $family) {
      $this->assertSame(2, DB::table('wbcms_rev_'.$family)->count(), $family);
    }
    $settings = json_decode($payload['blocks'][0]['settings'], true);
    $settings['caption_tracks']['tr'] = '/tr-new.vtt';
    $payload['blocks'][0]['settings'] = json_encode($settings, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    $second = $this->save($page, $payload);
    $this->assertSame(3, DB::table('wbcms_rev_block_video_caption_tracks')->count());
    $this->assertSame(2, DB::table('wbcms_rev_block_gallery_weights')->count());
    $this->assertSame(2, DB::table('wbcms_rev_application_values')->count());
    $this->assertSame($payload, $second->fresh()->snapshot);
    $this->assertStringContainsString('/tr.vtt', $first->fresh()->snapshot['blocks'][0]['settings']);
  }

  #[Test]
  public function schema_discovery_recovers_when_tables_appear_after_bootstrap(): void
  {
    $store = app(RevisionGraphStore::class);
    Schema::rename('wbcms_revision_manifests', 'wbcms_revision_manifests_pending');
    $store->clear();
    try {
      $this->assertFalse($store->available());
    } finally {
      Schema::rename('wbcms_revision_manifests_pending', 'wbcms_revision_manifests');
    }
    $this->assertTrue($store->available());
  }
}
