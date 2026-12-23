<?php

namespace WebBlocks\Cms\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Models\SlotType;
use WebBlocks\Cms\Support\Pages\PageRevisionManager;
use WebBlocks\Cms\Tests\TestCase;

class RevisionStorageMetadataMigrationTest extends TestCase
{
  use RefreshDatabase;

  protected bool $cacheFreshDatabaseSchema = false;

  protected function defineDatabaseMigrations(): void
  {
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
  }

  #[Test]
  public function update_migration_is_repeatable_and_preserves_historical_snapshots(): void
  {
    $site = Site::query()->create(['name' => 'Synthetic', 'handle' => 'synthetic', 'is_primary' => true]);
    Locale::query()->create(['code' => 'en', 'name' => 'English', 'is_default' => true, 'is_enabled' => true]);
    SlotType::query()->create(['name' => 'Main', 'slug' => 'main', 'status' => 'published']);
    $owner = Page::query()->create(['site_id' => $site->id, 'title' => 'Original', 'status' => Page::STATUS_DRAFT]);
    $revision = app(PageRevisionManager::class)->capture($owner, label: 'saved', reason: 'Reason saved', event: 'saved', source: 'system', force: false);
    $payload = $revision->snapshot;
    Schema::drop('wbcms_revision_capture_events');
    foreach (['wbcms_page_revisions', 'wbcms_shared_slot_revisions'] as $table) {
      Schema::table($table, function ($blueprint) use ($table): void {
        $blueprint->dropIndex($table.'_cleanup_order');
        $blueprint->dropIndex($table.'_latest_hash');
        $blueprint->dropIndex($table.'_site_sizes');
        $blueprint->dropIndex($table.'_missing_sizes');
        $blueprint->dropColumn(['snapshot_hash', 'snapshot_bytes']);
      });
    }
    $migration = require dirname(__DIR__, 2).'/database/migrations/updates/2026_10_12_200000_ensure_revision_storage_metadata.php';
    $migration->up();
    $migration->up();

    $this->assertSame($payload, $revision->fresh()->snapshot);
    $this->assertGreaterThan(0, $revision->fresh()->snapshot_bytes);
    $this->assertNull($revision->fresh()->snapshot_hash);
    $this->assertTrue(Schema::hasIndex('wbcms_page_revisions', 'wbcms_page_revisions_cleanup_order'));
    $this->assertTrue(Schema::hasIndex('wbcms_shared_slot_revisions', 'wbcms_shared_slot_revisions_cleanup_order'));
    $this->assertDatabaseCount('wbcms_page_revisions', 1);
  }
}
