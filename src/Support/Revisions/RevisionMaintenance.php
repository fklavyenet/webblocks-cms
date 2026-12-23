<?php

namespace WebBlocks\Cms\Support\Revisions;

use Illuminate\Support\Facades\DB;
use WebBlocks\Cms\Models\JobRun;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\PageRevision;
use WebBlocks\Cms\Models\SharedSlot;
use WebBlocks\Cms\Models\SharedSlotRevision;
use WebBlocks\Cms\Support\Jobs\JobRunner;
use WebBlocks\Cms\Support\System\SystemSettings;

/** A bounded domain job on the existing runner, with typed scope and a fenced admission. */
final class RevisionMaintenance
{
  public const JOB = 'revision-maintenance';

  public function admit(Page|SharedSlot $owner): void
  {
    if (! app(RevisionGraphStore::class)->available()) {
      return;
    }
    DB::table('wbcms_revision_admission')->where('id', 1)->sharedLock()->first();
    $work = DB::table('wbcms_revision_maintenance as w')->join('wbcms_job_runs as r', 'r.id', '=', 'w.run_id')
      ->whereIn('r.state', ['queued', 'running'])->where('w.admitted_until', '>', now())->get(['w.*']);
    foreach ($work as $scope) {
      if ($this->matches($scope, $owner)) {
        abort(409, __('webblocks-cms::revision-storage.editing_paused'));
      }
    }
  }

  public function admitPage(Page $page): void
  {
    if ($page->isRevisionRestoreCandidate()) {
      return;
    }
    if ($page->isSharedSlotSourcePage() && ($shared = SharedSlot::query()->find($page->setting('shared_slot_id')))) {
      $this->admit($shared);

      return;
    }
    $this->admit($page);
  }

  public function preview(array $scope): array
  {
    $fingerprint = hash_init('sha256');
    hash_update($fingerprint, serialize($scope));
    $owners = [];
    $count = $bytes = 0;
    $watermarks = ['page_watermark' => 0, 'shared_watermark' => 0];
    foreach ($this->kinds($scope) as $kind) {
      [$owner, $revision, $column] = $this->classes($kind);
      $query = DB::table((new $revision)->getTable().' as r')->join((new $owner)->getTable().' as o', 'o.id', '=', 'r.'.$column)
        ->when(($scope['scope_type'] ?? '') !== 'installation', fn ($q) => $q->where('o.site_id', $scope['site_id']))
        ->when(($scope['scope_type'] ?? '') === 'owner', fn ($q) => $q->where('o.id', $scope['owner_id']))
        ->orderBy('o.id')->orderBy('r.id')->select(['o.id as owner_id', 'r.id', 'r.snapshot_hash', 'r.snapshot_bytes']);
      foreach ($query->cursor() as $row) {
        $count++;
        $key = $kind === 'page' ? 'page_watermark' : 'shared_watermark';
        $watermarks[$key] = max($watermarks[$key], (int) $row->id);
        $bytes += (int) $row->snapshot_bytes;
        hash_update($fingerprint, serialize([$kind, (int) $row->owner_id, (int) $row->id, $row->snapshot_hash, (int) $row->snapshot_bytes]));
        $owners[$kind.':'.$row->owner_id] = ['owner_kind' => $kind, 'owner_id' => (int) $row->owner_id];
      }
    }

    return ['preview_hash' => hash_final($fingerprint), 'revision_count' => $count,
      ...$watermarks, 'logical_bytes' => $bytes, 'owner_count' => count($owners), 'owners' => array_values($owners)];
  }

  public function start(array $scope, string $hash, ?int $actor, string $source = 'panel'): JobRun
  {
    return DB::transaction(function () use ($scope, $hash, $actor, $source): JobRun {
      $gate = DB::table('wbcms_revision_admission')->where('id', 1)->lockForUpdate()->first();
      $replayQuery = JobRun::query()->join('wbcms_revision_maintenance as w', 'w.run_id', '=', 'wbcms_job_runs.id')
        ->where('w.preview_hash', $hash)->where('wbcms_job_runs.requested_by', $actor)->where('wbcms_job_runs.job_key', self::JOB)
        ->where(function ($query): void {
          $query->where('wbcms_job_runs.state', 'complete')->orWhere(fn ($q) => $q->whereIn('wbcms_job_runs.state', ['queued', 'running'])->where('w.admitted_until', '>', now()));
        });
      foreach ($scope as $field => $value) {
        $replayQuery->where('w.'.$field, $value);
      }
      $replay = $replayQuery->latest('wbcms_job_runs.id')->first(['wbcms_job_runs.*']);
      if ($replay) {
        return $replay;
      }
      $active = JobRun::query()->where('job_key', self::JOB)->whereIn('state', ['queued', 'running', 'paused'])->lockForUpdate()->first();
      if ($active) {
        $options = DB::table('wbcms_revision_maintenance')->where('run_id', $active->id)->first();
        abort_if($options?->admitted_until !== null && now()->lt($options->admitted_until) && $active->state !== 'paused', 409, __('webblocks-cms::revision-storage.busy'));
        $sameScope = $options !== null && (string) $active->requested_by === (string) $actor;
        foreach (['scope_type', 'site_id', 'owner_kind', 'owner_id'] as $field) {
          $sameScope = $sameScope && (string) ($options?->{$field} ?? '') === (string) ($scope[$field] ?? '');
        }
        abort_unless($sameScope, 409, __('webblocks-cms::revision-storage.busy'));
        // A fresh confirmed preview starts a new pass, including writes made while paused.
        $active->update(['state' => 'cancelled', 'active_key' => null, 'lease_token' => null, 'lease_until' => null, 'completed_at' => now()]);
        DB::table('wbcms_revision_maintenance')->where('run_id', $active->id)->update(['admitted_until' => null]);
      }
      $preview = $this->preview($scope);
      abort_unless(hash_equals($preview['preview_hash'], $hash), 409, __('webblocks-cms::revision-storage.preview_changed'));
      $run = app(JobRunner::class)->request(self::JOB, site: $scope['site_id'] ?? null, actor: $actor, source: $source);
      $epoch = (int) $gate->epoch + 1;
      DB::table('wbcms_revision_admission')->where('id', 1)->update(['epoch' => $epoch]);
      DB::table('wbcms_revision_maintenance')->insert(['run_id' => $run->id, ...$scope, 'preview_hash' => $hash, 'page_watermark' => $preview['page_watermark'], 'shared_watermark' => $preview['shared_watermark'], 'epoch' => $epoch, 'admitted_until' => now()->addMinute()]);
      foreach (array_chunk($preview['owners'], 200) as $chunk) {
        DB::table('wbcms_revision_maintenance_targets')->insert(array_map(fn ($row) => ['run_id' => $run->id] + $row, $chunk));
      }
      $run->update(['total' => $preview['owner_count']]);

      return $run->refresh();
    });
  }

  public function step(JobRun $claimed, int $seconds): array
  {
    $deadline = microtime(true) + min(3, max(1, $seconds));
    do {
      try {
        $result = DB::transaction(function () use ($claimed): array {
          $gate = DB::table('wbcms_revision_admission')->where('id', 1)->sharedLock()->first();
          $run = JobRun::query()->lockForUpdate()->findOrFail($claimed->id);
          $scope = DB::table('wbcms_revision_maintenance')->where('run_id', $run->id)->lockForUpdate()->first();
          if ($run->lease_token !== $claimed->lease_token || ! $scope || (int) $gate->epoch !== (int) $scope->epoch || $scope->admitted_until === null || now()->gte($scope->admitted_until)) {
            return ['state' => 'paused', 'reason' => 'revision_preview_expired', 'processed' => $run->processed];
          }
          if ($run->requested_state !== null) {
            DB::table('wbcms_revision_maintenance')->where('run_id', $run->id)->update(['admitted_until' => null]);

            return ['state' => 'paused', 'processed' => $run->processed];
          }
          $target = DB::table('wbcms_revision_maintenance_targets')->where('run_id', $run->id)->where('id', '>', $scope->target_cursor)->orderBy('id')->first();
          if (! $target) {
            return ['state' => 'finalizing'];
          }
          [$ownerClass, $revisionClass, $ownerKey] = $this->classes($target->owner_kind);
          $owner = $ownerClass::query()
            ->when($scope->scope_type !== 'installation', fn ($query) => $query->where('site_id', $scope->site_id))
            ->when($scope->scope_type === 'owner', fn ($query) => $query->whereKey($scope->owner_id))
            ->lockForUpdate()->find($target->owner_id);
          if ($owner && now()->gte($scope->admitted_until)) {
            return ['state' => 'paused', 'reason' => 'revision_preview_expired', 'processed' => $run->processed];
          }
          $completed = ! $owner;
          $deleted = $converted = 0;
          if ($owner) {
            $keep = (int) ($target->owner_kind === 'page' ? $scope->page_keep : $scope->shared_keep);
            $query = $revisionClass::query()->where($ownerKey, $owner->id)->where('id', '<=', $target->owner_kind === 'page' ? $scope->page_watermark : $scope->shared_watermark)->orderByDesc('revision_sequence')->orderByDesc('created_at')->orderByDesc('id');
            $protected = (clone $query)->limit($keep)->pluck('id');
            $old = (clone $query)->whereNotIn('id', $protected)->limit(1)->value('id');
            if ($old !== null) {
              $deleted = app(RevisionRetention::class)->delete($owner, [(int) $old]);
            } else {
              $legacy = (clone $query)->whereNotExists(fn ($q) => $q->selectRaw('1')->from('wbcms_revision_manifests as m')->whereColumn('m.'.($target->owner_kind === 'page' ? 'page_revision_id' : 'shared_slot_revision_id'), (new $revisionClass)->getTable().'.id'))->first();
              if ($legacy) {
                $snapshot = $legacy->snapshot;
                app(RevisionGraphStore::class)->write($legacy, $snapshot);
                [$found, $readback] = app(RevisionGraphStore::class)->read($legacy);
                if (! $found || SnapshotContent::hash($snapshot) !== SnapshotContent::hash($readback)) {
                  throw new \RuntimeException('Revision conversion verification failed.');
                }
                $converted = 1;
              } else {
                if ((clone $query)->whereNull('revision_sequence')->exists()) {
                  foreach ((clone $query)->pluck('id')->reverse() as $id) {
                    DB::table((new $revisionClass)->getTable())->where('id', $id)->update(['revision_sequence' => app(RevisionRetention::class)->nextSequence($owner)]);
                  }
                }
                app(RevisionGraphStore::class)->collect($owner);
                $completed = true;
              }
            }
          }
          if (now()->gte($scope->admitted_until)) {
            throw new RevisionMaintenanceExpired;
          }
          $changes = ['admitted_until' => now()->addMinute(), 'deleted_revisions' => $scope->deleted_revisions + $deleted,
            'converted_revisions' => $scope->converted_revisions + $converted];
          if ($completed) {
            $changes['target_cursor'] = $target->id;
            $run->increment('processed');
          }
          DB::table('wbcms_revision_maintenance')->where('run_id', $run->id)->update($changes);

          return ['state' => 'running', 'processed' => $run->processed, 'total' => $run->total];
        });
      } catch (RevisionMaintenanceExpired) {
        return ['state' => 'paused', 'reason' => 'revision_preview_expired', 'processed' => (int) JobRun::query()->whereKey($claimed->id)->value('processed')];
      }
      if ($result['state'] === 'finalizing') {
        return $this->finalize($claimed);
      }
    } while ($result['state'] === 'running' && microtime(true) < $deadline);

    return $result;
  }

  private function finalize(JobRun $claimed): array
  {
    return DB::transaction(function () use ($claimed): array {
      // No owner locks in this phase: take admission exclusively before reading a
      // fresh scope, so a pending writer can complete against the committed policy.
      $gate = DB::table('wbcms_revision_admission')->where('id', 1)->lockForUpdate()->first();
      $run = JobRun::query()->lockForUpdate()->findOrFail($claimed->id);
      $scope = DB::table('wbcms_revision_maintenance')->where('run_id', $run->id)->lockForUpdate()->first();
      if ($run->lease_token !== $claimed->lease_token || ! $scope || (int) $gate->epoch !== (int) $scope->epoch || $scope->admitted_until === null || now()->gte($scope->admitted_until)) {
        return ['state' => 'paused', 'reason' => 'revision_preview_expired', 'processed' => $run->processed];
      }
      if ($run->requested_state !== null) {
        $this->release($run);

        return ['state' => 'paused', 'processed' => $run->processed];
      }
      foreach ($this->kinds((array) $scope) as $kind) {
        [$owner, $revision, $column] = $this->classes($kind);
        $changed = DB::table((new $revision)->getTable().' as r')->join((new $owner)->getTable().' as o', 'o.id', '=', 'r.'.$column)
          ->when($scope->scope_type !== 'installation', fn ($query) => $query->where('o.site_id', $scope->site_id))
          ->when($scope->scope_type === 'owner', fn ($query) => $query->where('o.id', $scope->owner_id))
          ->where('r.id', '>', $kind === 'page' ? $scope->page_watermark : $scope->shared_watermark)->exists();
        if ($changed) {
          $this->release($run);

          return ['state' => 'paused', 'reason' => 'revision_preview_expired', 'processed' => $run->processed];
        }
      }
      if ($run->processed !== $run->total) {
        throw new \RuntimeException('Incomplete revision maintenance inventory.');
      }
      if ($scope->activate_limit) {
        $values = [];
        foreach ($this->kinds((array) $scope) as $kind) {
          $values[RevisionRetention::MODE_KEYS[$kind]] = RevisionRetention::COUNT;
          $values[$kind === 'page' ? SystemSettings::CLEANUP_KEEP_LATEST_PAGE_REVISIONS : SystemSettings::CLEANUP_KEEP_LATEST_SHARED_SLOT_REVISIONS] = $kind === 'page' ? $scope->page_keep : $scope->shared_keep;
        }
        app(SystemSettings::class)->save($values);
      }
      $this->release($run);
      $result = ['state' => 'complete', 'processed' => $run->processed, 'total' => $run->total];
      app(JobRunner::class)->finishClaimed($run, $claimed->lease_token, $result);

      return $result;
    });
  }

  public function release(JobRun $run): void
  {
    DB::table('wbcms_revision_maintenance')->where('run_id', $run->id)->update(['admitted_until' => null]);
  }

  private function matches(object $scope, Page|SharedSlot $owner): bool
  {
    $siteIds = [(int) $owner->site_id];
    if ($owner->exists && $owner->isDirty('site_id')) {
      $siteIds[] = (int) $owner->getRawOriginal('site_id');
    }

    return ($scope->owner_kind === 'both' || $scope->owner_kind === RevisionRetention::kind($owner))
      && ($scope->scope_type === 'installation' || in_array((int) $scope->site_id, $siteIds, true))
      && ($scope->scope_type !== 'owner' || (int) $scope->owner_id === (int) $owner->id);
  }

  private function kinds(array $scope): array
  {
    return $scope['owner_kind'] === 'both' ? ['page', 'shared_slot'] : [$scope['owner_kind']];
  }

  private function classes(string $kind): array
  {
    return $kind === 'page' ? [Page::class, PageRevision::class, 'page_id'] : [SharedSlot::class, SharedSlotRevision::class, 'shared_slot_id'];
  }
}
