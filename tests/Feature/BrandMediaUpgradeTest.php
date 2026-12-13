<?php

namespace WebBlocks\Cms\Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Models\SlotType;
use WebBlocks\Cms\Support\Pages\PageRevisionManager;
use WebBlocks\Cms\Tests\TestCase;

class BrandMediaUpgradeTest extends TestCase
{
  private const TABLES = ['wbcms_block_media_settings', 'wbcms_snapshot_block_media_settings'];

  private const COLUMNS = ['image_usage', 'image_usage_kind', 'image_usage_text'];

  protected function defineDatabaseMigrations(): void
  {
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
  }

  private function block(): Block
  {
    $site = Site::create(['name' => 'Synthetic', 'handle' => 'synthetic']);
    $page = Page::create(['site_id' => $site->id, 'title' => 'Synthetic', 'slug' => 'synthetic']);
    $slot = SlotType::firstOrCreate(['slug' => 'main'], ['name' => 'Main']);

    return Block::create(['page_id' => $page->id, 'slot_type_id' => $slot->id, 'type' => 'image', 'settings' => ['viewer_enabled' => true, 'viewer_group' => 'preserved']]);
  }

  private function oldSchema(): void
  {
    foreach (self::TABLES as $name) {
    Schema::table($name, fn (Blueprint $table) => $table->dropColumn(self::COLUMNS));
    }
  }

  private function migrate(): void
  {
    (require dirname(__DIR__, 2).'/database/migrations/updates/2026_12_13_050000_ensure_image_usage_settings.php')->up();
  }

  private function assertColumns(): void
  {
    foreach (self::TABLES as $name) {
    foreach (self::COLUMNS as $column) {
    $this->assertTrue(Schema::hasColumn($name, $column), $name.'.'.$column);
    }
    }
  }

  public function test_fresh_installation_persists_logo_in_live_and_revision_settings(): void
  {
    $this->assertColumns();
    $block = $this->block();
    $block->update(['settings' => [...$block->decodedSettings(), 'image_usage' => 'logo']]);
    $revision = app(PageRevisionManager::class)->capture($block->page, source: 'test', event: 'logo_selected');
    $this->assertSame('logo', $block->fresh()->setting('image_usage'));
    $this->assertStringContainsString('logo', json_encode($revision->fresh()->snapshot));
    $this->assertGreaterThan(0, DB::table('wbcms_snapshot_block_media_settings')->where('image_usage', 'logo')->count());
  }

  public function test_upgrade_preserves_existing_values_and_history_and_allows_role_write(): void
  {
    $block = $this->block();
    $revision = app(PageRevisionManager::class)->capture($block->page, source: 'test', event: 'before_upgrade');
    $history = $revision->fresh()->snapshot;
    $this->oldSchema();
    try {
      $block->update(['settings' => [...$block->decodedSettings(), 'image_usage' => 'logo']]);
      $this->fail('The 1.156.0 upgrade failure must be reproduced.');
    } catch (QueryException) {
    }
    $this->migrate();
    $this->migrate();
    $this->assertColumns();
    $this->assertSame($history, $revision->fresh()->snapshot);
    $block = $block->fresh();
    $this->assertSame('preserved', $block->setting('viewer_group'));
    $block->update(['settings' => [...$block->decodedSettings(), 'image_usage' => 'logo']]);
    $this->assertSame('logo', $block->fresh()->setting('image_usage'));
    $after = app(PageRevisionManager::class)->capture($block->page, source: 'test', event: 'after_upgrade');
    $this->assertStringContainsString('logo', json_encode($after->fresh()->snapshot));
    (require dirname(__DIR__, 2).'/database/migrations/updates/2026_12_13_050000_ensure_image_usage_settings.php')->down();
    $this->assertSame('logo', $block->fresh()->setting('image_usage'));
    $this->assertSame($history, $revision->fresh()->snapshot);
  }

  public function test_retry_completes_partially_committed_columns_without_losing_values_or_foreign_keys(): void
  {
    $block = $this->block();
    $this->oldSchema();
    $interrupted = false;
    DB::connection()->beforeExecuting(function ($sql) use (&$interrupted): void {
      if (! $interrupted && str_starts_with(strtolower($sql), 'alter table') && str_contains($sql, 'wbcms_snapshot_block_media_settings') && str_contains($sql, 'image_usage_kind')) {
        $interrupted = true;
        throw new RuntimeException('Synthetic interrupted DDL.');
      }
    });
    try {
    $this->migrate();
    $this->fail('Expected interrupted DDL.');
    } catch (RuntimeException $error) {
    $this->assertSame('Synthetic interrupted DDL.', $error->getMessage());
    }
    $this->assertTrue(Schema::hasColumn(self::TABLES[1], 'image_usage'));
    $this->assertFalse(Schema::hasColumn(self::TABLES[1], 'image_usage_kind'));
    $this->migrate();
    $this->migrate();
    $this->assertColumns();
    $this->assertSame('preserved', $block->fresh()->setting('viewer_group'));
    try {
      DB::table(self::TABLES[0])->insert(['document_id' => 999999, 'item_index' => 0, 'image_usage' => 'logo']);
      $this->fail('Owner foreign key must remain enforced.');
    } catch (QueryException) {
    $this->assertTrue(true);
    }

  }
}
