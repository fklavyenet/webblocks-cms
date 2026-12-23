<?php

namespace WebBlocks\Cms\Tests\Feature;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpKernel\Exception\HttpException;
use WebBlocks\Cms\Actions\Jobs\TransitionJobRun;
use WebBlocks\Cms\Actions\Jobs\UpdateRevisionRetentionSettings;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\SharedSlot;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Models\SlotType;
use WebBlocks\Cms\Support\Jobs\JobRunner;
use WebBlocks\Cms\Support\Pages\PageRevisionManager;
use WebBlocks\Cms\Support\Revisions\RevisionMaintenance;
use WebBlocks\Cms\Support\Revisions\RevisionRetention;
use WebBlocks\Cms\Support\SharedSlots\SharedSlotRevisionManager;
use WebBlocks\Cms\Support\System\SystemSettings;
use WebBlocks\Cms\Tests\CmsSqlTestUser;
use WebBlocks\Cms\Tests\Support\RefreshDatabaseFromSnapshot;
use WebBlocks\Cms\Tests\TestCase;

class RevisionMaintenanceTest extends TestCase
{
  use RefreshDatabaseFromSnapshot;

  protected function defineDatabaseMigrations(): void
  {
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
  }

  private function fixture(): array
  {
    $actor = $this->cmsActor((new CmsSqlTestUser)->forceFill(['role' => 'super_admin', 'is_active' => true]));
    $site = Site::create(['name' => 'Synthetic', 'handle' => 'synthetic', 'is_primary' => true]);
    Locale::create(['code' => 'en', 'name' => 'English', 'is_default' => true, 'is_enabled' => true]);
    $page = Page::create(['site_id' => $site->id, 'title' => 'Initial', 'status' => 'draft']);
    app(SystemSettings::class)->save([RevisionRetention::MODE_KEYS['page'] => RevisionRetention::LEGACY]);
    for ($i = 1; $i <= 8; $i++) {
      $page->title = 'State '.$i;
      $page->save();
      app(PageRevisionManager::class)->capture($page);
    }

    return [$actor, $page];
  }

  private function scope(Page $page, int $keep = 0, bool $activate = false): array
  {
    return ['scope_type' => $activate ? 'installation' : 'owner', 'site_id' => $activate ? null : $page->site_id,
      'owner_kind' => 'page', 'owner_id' => $activate ? null : $page->id, 'page_keep' => $keep, 'shared_keep' => null, 'activate_limit' => $activate];
  }

  private function finish($run)
  {
    for ($i = 0; $i < 25 && in_array($run->state, ['queued', 'running'], true); $i++) {
      $run = app(JobRunner::class)->advance($run, seconds: 1);
    }
    $this->assertSame('complete', $run->state, $run->reason ?? '');

    return $run;
  }

  #[Test]
  public function active_site_admission_blocks_moving_pages_and_shared_slots_out_of_scope(): void
  {
    [$actor, $page] = $this->fixture();
    $slot = SharedSlot::create(['site_id' => $page->site_id, 'name' => 'Shared', 'handle' => 'shared', 'slot_name' => 'main', 'is_active' => true]);
    $other = Site::create(['name' => 'Other', 'handle' => 'other']);
    $scope = [...$this->scope($page), 'scope_type' => 'site', 'owner_kind' => 'both', 'owner_id' => null, 'shared_keep' => 0];
    $service = app(RevisionMaintenance::class);
    $service->start($scope, $service->preview($scope)['preview_hash'], $actor->id);
    foreach ([$page, $slot] as $owner) {
      try {
        $owner->site_id = $other->id;
        $owner->save();
        $this->fail('Moving out must respect the original site admission.');
      } catch (HttpException $exception) {
        $this->assertSame(409, $exception->getStatusCode());
        $this->assertSame($scope['site_id'], $owner->fresh()->site_id);
      }
    }
  }

  #[Test]
  public function a_stored_target_cannot_delete_history_after_its_owner_moves_to_another_site(): void
  {
    [$actor, $page] = $this->fixture();
    SlotType::create(['name' => 'Main', 'slug' => 'main', 'status' => 'published']);
    $slot = SharedSlot::create(['site_id' => $page->site_id, 'name' => 'Shared', 'handle' => 'shared', 'slot_name' => 'main', 'is_active' => true]);
    app(SharedSlotRevisionManager::class)->capture($slot);
    $other = Site::create(['name' => 'Other', 'handle' => 'other']);
    $scope = [...$this->scope($page), 'scope_type' => 'site', 'owner_kind' => 'both', 'owner_id' => null, 'shared_keep' => 0];
    $service = app(RevisionMaintenance::class);
    $run = $service->start($scope, $service->preview($scope)['preview_hash'], $actor->id);
    DB::table('wbcms_revision_maintenance')->where('run_id', $run->id)->update(['admitted_until' => now()->subSecond()]);
    // Use a translation-free synthetic page so its composite locale FK does not block the move itself.
    $page->translations()->delete();
    $page->update(['site_id' => $other->id]);
    $slot->update(['site_id' => $other->id]);
    // Even an old worker with renewed admission must recheck the stored site scope.
    DB::table('wbcms_revision_maintenance')->where('run_id', $run->id)->update(['admitted_until' => now()->addMinute()]);
    $this->finish($run);
    $this->assertSame(8, $page->revisions()->count());
    $this->assertSame(1, $slot->revisions()->count());
    $this->assertSame(0, (int) DB::table('wbcms_revision_maintenance')->where('run_id', $run->id)->value('deleted_revisions'));
  }

  #[Test]
  public function confirmed_purge_removes_history_and_preserves_current_content(): void
  {
    [$actor, $page] = $this->fixture();
    $scope = $this->scope($page);
    $service = app(RevisionMaintenance::class);
    $before = app(PageRevisionManager::class)->snapshotForInspection($page->fresh());
    $run = $service->start($scope, $service->preview($scope)['preview_hash'], $actor->id);
    $run = $this->finish($run);
    $this->assertSame($run->id, $service->start($scope, DB::table('wbcms_revision_maintenance')->where('run_id', $run->id)->value('preview_hash'), $actor->id)->id);
    $this->assertSame(0, $page->revisions()->count());
    $this->assertDatabaseCount('wbcms_revision_components', 0);
    $this->assertDatabaseCount('wbcms_revision_manifests', 0);
    $after = app(PageRevisionManager::class)->snapshotForInspection($page->fresh());
    unset($before['captured_at'], $after['captured_at']);
    $this->assertSame($before, $after);
    $this->assertSame(8, (int) DB::table('wbcms_revision_maintenance')->where('run_id', $run->id)->value('deleted_revisions'));
  }

  #[Test]
  public function limit_becomes_effective_only_after_the_existing_history_is_reduced(): void
  {
    [$actor, $page] = $this->fixture();
    $scope = $this->scope($page, 2, true);
    $service = app(RevisionMaintenance::class);
    $run = $service->start($scope, $service->preview($scope)['preview_hash'], $actor->id);
    $this->assertNull(app(RevisionRetention::class)->limit($page));
    $this->finish($run);
    $this->assertSame(2, app(RevisionRetention::class)->limit($page));
    $this->assertSame(2, $page->revisions()->count());
    $page->title = 'New state';
    $page->save();
    app(PageRevisionManager::class)->capture($page);
    $this->assertSame(2, $page->revisions()->count());
  }

  #[Test]
  public function pause_releases_admission_and_an_old_preview_cannot_delete_new_history(): void
  {
    [$actor, $page] = $this->fixture();
    $scope = $this->scope($page);
    $service = app(RevisionMaintenance::class);
    $preview = $service->preview($scope);
    $run = $service->start($scope, $preview['preview_hash'], $actor->id);
    try {
      DB::transaction(fn () => app(PageRevisionManager::class)->capture($page));
      $this->fail('Capture must not pass the active scope admission.');
    } catch (HttpException $exception) {
      $this->assertSame(409, $exception->getStatusCode());
    }
    app(TransitionJobRun::class)->execute($run, 'pause');
    $page->title = 'Changed while paused';
    $page->save();
    app(PageRevisionManager::class)->capture($page);
    $this->expectException(HttpException::class);
    $service->start($scope, $preview['preview_hash'], $actor->id);
  }

  #[Test]
  public function settings_keep_the_active_policy_until_the_confirmed_job_finishes(): void
  {
    [$actor, $page] = $this->fixture();
    $settings = app(SystemSettings::class);
    $query = app(UpdateRevisionRetentionSettings::class)->execute([
      RevisionRetention::MODE_KEYS['page'] => RevisionRetention::COUNT,
      SystemSettings::CLEANUP_KEEP_LATEST_PAGE_REVISIONS => 5]);
    $this->assertSame('activate', $query['action']);
    $this->assertNull(app(RevisionRetention::class)->limit($page));
    $this->assertSame(8, $page->revisions()->count());
    $scope = $this->scope($page, $query['page_keep'], true);
    $service = app(RevisionMaintenance::class);
    $this->finish($service->start($scope, $service->preview($scope)['preview_hash'], $actor->id));
    $this->assertSame(5, app(RevisionRetention::class)->limit($page));
    $this->assertSame(5, $page->revisions()->count());
  }

  #[Test]
  public function an_expired_worker_cannot_delete_edits_made_after_its_admission_expires(): void
  {
    [$actor, $page] = $this->fixture();
    $scope = $this->scope($page);
    $service = app(RevisionMaintenance::class);
    $run = $service->start($scope, $service->preview($scope)['preview_hash'], $actor->id);
    DB::table('wbcms_revision_maintenance')->where('run_id', $run->id)->update(['admitted_until' => now()->subSecond()]);
    $page->title = 'After expired admission';
    $page->save();
    app(PageRevisionManager::class)->capture($page);
    $run = app(JobRunner::class)->advance($run, seconds: 1);
    $this->assertSame('paused', $run->state);
    $this->assertSame(9, $page->revisions()->count());
    $fresh = $service->preview($scope);
    $this->finish($service->start($scope, $fresh['preview_hash'], $actor->id));
    $this->assertSame(0, $page->revisions()->count());
    $this->assertSame('After expired admission', $page->fresh()->title);
  }

  #[Test]
  public function explicit_cli_preview_and_purge_share_the_bounded_domain_job(): void
  {
    [, $page] = $this->fixture();
    $options = ['category' => 'page-revisions', '--site' => $page->site_id, '--owner' => $page->id, '--purge-all' => true];
    $this->artisan('system:cleanup', [...$options, '--dry-run' => true])->assertSuccessful();
    $this->assertSame(8, $page->revisions()->count());
    $this->artisan('system:cleanup', [...$options, '--confirm' => true])->assertSuccessful();
    $this->assertSame(0, $page->revisions()->count());
    $this->assertSame('State 8', $page->fresh()->title);
  }

  #[Test]
  public function a_step_that_outlives_admission_rolls_back_instead_of_resurrecting_its_fence(): void
  {
    [$actor, $page] = $this->fixture();
    $scope = $this->scope($page);
    $service = app(RevisionMaintenance::class);
    $run = $service->start($scope, $service->preview($scope)['preview_hash'], $actor->id);
    $expired = false;
    DB::listen(function ($query) use (&$expired): void {
      if (! $expired && str_starts_with($query->sql, 'delete from "wbcms_page_revisions"')) {
        $expired = true;
        $this->travel(61)->seconds();
      }
    });
    $run = app(JobRunner::class)->advance($run, seconds: 1);
    $this->assertTrue($expired);
    $this->assertSame('paused', $run->state);
    $this->assertSame(8, $page->revisions()->count());
    $this->assertSame(0, (int) DB::table('wbcms_revision_maintenance')->where('run_id', $run->id)->value('deleted_revisions'));
    $page->title = 'Editing admitted again';
    $page->save();
    app(PageRevisionManager::class)->capture($page);
    $this->assertSame(9, $page->revisions()->count());
  }

  #[Test]
  public function work_is_bound_to_preview_ids_and_cannot_activate_a_stale_policy(): void
  {
    [$actor, $page] = $this->fixture();
    $scope = $this->scope($page, 2, true);
    $service = app(RevisionMaintenance::class);
    $run = $service->start($scope, $service->preview($scope)['preview_hash'], $actor->id);
    DB::table('wbcms_revision_maintenance')->where('run_id', $run->id)->update(['admitted_until' => now()->subSecond()]);
    $page->title = 'New history outside preview';
    $page->save();
    $new = app(PageRevisionManager::class)->capture($page);
    // Simulate an old step attempting to renew admission after an intervening write.
    DB::table('wbcms_revision_maintenance')->where('run_id', $run->id)->update(['admitted_until' => now()->addMinute()]);
    $run = app(JobRunner::class)->advance($run, seconds: 3);
    $this->assertSame('paused', $run->state);
    $this->assertNotNull($new->fresh());
    $this->assertNull(app(RevisionRetention::class)->limit($page));
    $this->assertSame(3, $page->revisions()->count());
    $this->assertSame('New history outside preview', $page->fresh()->title);
  }

  #[Test]
  public function a_lost_response_after_finalization_cannot_undo_the_committed_job_outcome(): void
  {
    [$actor, $page] = $this->fixture();
    $scope = $this->scope($page, 2, true);
    $service = app(RevisionMaintenance::class);
    $hash = $service->preview($scope)['preview_hash'];
    $run = $service->start($scope, $hash, $actor->id);
    $run = app(JobRunner::class)->advance($run, seconds: 3, step: function ($claimed) use ($service): array {
      $outcome = $service->step($claimed, 3);
      $this->assertSame('complete', $outcome['state']);
      $this->assertSame('complete', $claimed->fresh()->state);
      throw new \RuntimeException('Synthetic lost response after committed finalization');
    });
    $this->assertSame('complete', $run->state);
    $this->assertSame(2, app(RevisionRetention::class)->limit($page));
    $this->assertSame(2, $page->revisions()->count());
    $this->assertSame($run->id, $service->start($scope, $hash, $actor->id)->id);
  }
}
