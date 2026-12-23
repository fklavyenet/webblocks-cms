<?php

namespace WebBlocks\Cms\Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\SharedSlot;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Models\SlotType;
use WebBlocks\Cms\Support\Pages\PageRevisionManager;
use WebBlocks\Cms\Support\Revisions\RevisionGraphStore;
use WebBlocks\Cms\Support\Revisions\RevisionRetention;
use WebBlocks\Cms\Support\SharedSlots\SharedSlotRevisionManager;
use WebBlocks\Cms\Support\System\SystemSettings;
use WebBlocks\Cms\Tests\CmsSqlTestUser;
use WebBlocks\Cms\Tests\Support\RefreshDatabaseFromSnapshot;
use WebBlocks\Cms\Tests\TestCase;

class RevisionRetentionLimitTest extends TestCase
{
  use RefreshDatabaseFromSnapshot;

  protected function defineDatabaseMigrations(): void
  {
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
  }

  public static function limits(): array
  {
    return ['one' => [1], 'three' => [3], 'five' => [5]];
  }

  private function page(): Page
  {
    $site = Site::query()->create(['name' => 'Synthetic', 'handle' => 'synthetic', 'is_primary' => true]);
    Locale::query()->create(['code' => 'en', 'name' => 'English', 'is_default' => true, 'is_enabled' => true]);

    return Page::query()->create(['site_id' => $site->id, 'title' => 'Initial', 'status' => Page::STATUS_DRAFT]);
  }

  #[Test]
  #[DataProvider('limits')]
  public function configured_n_is_a_commit_time_upper_bound(int $n): void
  {
    app(SystemSettings::class)->save([SystemSettings::CLEANUP_KEEP_LATEST_PAGE_REVISIONS => $n]);
    $page = $this->page();
    $manager = app(PageRevisionManager::class);
    $ids = [];
    for ($i = 1; $i <= 12; $i++) {
      DB::transaction(function () use ($page, $manager, $i, &$ids): void {
        $page->title = 'State '.$i;
        $page->save();
        $ids[] = $manager->capture($page)->id;
      });
      $this->assertSame(min($i, $n), $page->revisions()->count());
    }
    $this->assertSame(array_reverse(array_slice($ids, -$n)), $page->revisions()->pluck('id')->all());
    $this->assertSame($n, DB::table('wbcms_revision_manifests')->count());
    $this->assertSame($n, DB::table('wbcms_rev_pages')->count());
  }

  #[Test]
  public function fresh_default_is_three_and_manual_zero_keeps_live_content(): void
  {
    $this->assertSame(RevisionRetention::COUNT, app(RevisionRetention::class)->mode('page'));
    $page = $this->page();
    $this->assertSame(3, app(RevisionRetention::class)->limit($page));
    $revision = app(PageRevisionManager::class)->capture($page);
    $sequence = $revision->revision_sequence;
    DB::transaction(function () use ($page): void {
      $locked = Page::query()->lockForUpdate()->findOrFail($page->id);
      $this->assertSame(1, app(RevisionRetention::class)->keep($locked, 0));
    });
    $this->assertSame('Initial', $page->fresh()->title);
    $this->assertSame(0, $page->revisions()->count());
    $this->assertDatabaseCount('wbcms_revision_components', 0);
    $next = app(PageRevisionManager::class)->capture($page);
    $this->assertGreaterThan($sequence, $next->revision_sequence);
    $this->assertTrue(app(RevisionGraphStore::class)->read($next)[0]);
  }

  #[Test]
  public function a_full_restore_can_prune_its_source_at_n_one(): void
  {
    if (! class_exists('App\\Models\\User')) {
      class_alias(CmsSqlTestUser::class, 'App\\Models\\User');
    }
    $actor = $this->cmsActor((new User)->forceFill(['role' => 'super_admin', 'is_active' => true]));
    app(SystemSettings::class)->save([SystemSettings::CLEANUP_KEEP_LATEST_PAGE_REVISIONS => 1]);
    $page = $this->page();
    $manager = app(PageRevisionManager::class);
    $source = $manager->capture($page);
    $page->title = 'Current';
    $page->save();
    $manager->restore($page, $source, $actor);
    $this->assertSame('Initial', $page->fresh()->title);
    $this->assertNull($source->fresh());
    $this->assertSame(1, $page->revisions()->count());
    $this->assertSame('Initial', $page->revisions()->first()->snapshot['page']['title']);
  }

  #[Test]
  public function shared_slots_obey_the_configured_limit_and_can_be_purged(): void
  {
    app(SystemSettings::class)->save([SystemSettings::CLEANUP_KEEP_LATEST_SHARED_SLOT_REVISIONS => 2]);
    $page = $this->page();
    SlotType::create(['name' => 'Main', 'slug' => 'main', 'status' => 'published']);
    $slot = SharedSlot::create(['site_id' => $page->site_id, 'name' => 'Shared', 'handle' => 'shared', 'slot_name' => 'main', 'is_active' => true]);
    $manager = app(SharedSlotRevisionManager::class);
    for ($i = 1; $i <= 8; $i++) {
      $slot->name = 'Shared '.$i;
      $slot->save();
      $manager->capture($slot);
      $this->assertSame(min($i, 2), $slot->revisions()->count());
    }
    DB::transaction(fn () => app(RevisionRetention::class)->keep($slot, 0));
    $this->assertSame(0, $slot->revisions()->count());
    $this->assertSame('Shared 8', $slot->fresh()->name);
    $this->assertDatabaseCount('wbcms_revision_components', 0);
  }
}
