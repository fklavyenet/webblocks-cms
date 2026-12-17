<?php

namespace WebBlocks\Cms\Tests\Feature;

use Illuminate\Support\Facades\DB;
use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Models\BlockType;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\PageSlot;
use WebBlocks\Cms\Models\PublicSearchIndex;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Models\SlotType;
use WebBlocks\Cms\Support\Search\PublicSearchIndexer;
use WebBlocks\Cms\Tests\TestCase;

class PublicSearchRebuildMemoryTest extends TestCase
{
  protected function defineDatabaseMigrations(): void
  {
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
  }

  public function test_rebuilding_many_content_heavy_pages_releases_processed_content(): void
  {
    $pageCount = 240;
    PublicSearchIndexer::deferring(function () use ($pageCount): void {
      $site = Site::create(['name' => 'Synthetic search studio', 'handle' => 'search-memory', 'is_primary' => true]);
      $locale = Locale::create(['code' => 'en', 'name' => 'English', 'is_enabled' => true, 'is_default' => true]);
      $site->locales()->sync([$locale->id => ['is_enabled' => true]]);
      $slot = SlotType::create(['name' => 'Main', 'slug' => 'main', 'status' => 'published']);
      $type = BlockType::create(['name' => 'Plain text', 'slug' => 'plain_text', 'source_type' => 'static', 'status' => 'published']);
      $content = str_repeat('Synthetic searchable content. ', 9000);

      for ($index = 0; $index < $pageCount; $index++) {
        $page = Page::create(['site_id' => $site->id, 'title' => 'Page '.$index, 'slug' => 'page-'.$index, 'status' => Page::STATUS_PUBLISHED]);
        PageSlot::create(['page_id' => $page->id, 'slot_type_id' => $slot->id, 'source_type' => PageSlot::SOURCE_TYPE_PAGE]);
        $block = Block::create(['page_id' => $page->id, 'block_type_id' => $type->id, 'type' => $type->slug,
          'slot_type_id' => $slot->id, 'slot' => $slot->slug, 'source_type' => 'static', 'status' => 'published']);
        DB::table('wbcms_block_text_translations')->insert(['block_id' => $block->id, 'locale_id' => $locale->id, 'content' => $content]);
      }
    });

    gc_collect_cycles();
    $start = memory_get_usage();
    memory_reset_peak_usage();
    $result = app(PublicSearchIndexer::class)->rebuild();
    $growth = memory_get_peak_usage() - $start;

    $this->assertSame($pageCount, $result->indexed);
    $this->assertSame(0, $result->skipped);
    $this->assertSame($pageCount, PublicSearchIndex::count());
    $this->assertSame($pageCount, PublicSearchIndex::where('content', 'like', '%Synthetic searchable content.%')->count());
    $this->assertLessThan(16 * 1024 * 1024, $growth, 'Rebuild must release processed content instead of retaining every page. Peak growth: '.$growth.' bytes.');
  }
}
