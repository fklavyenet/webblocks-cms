<?php

namespace WebBlocks\Cms\Support\System\Updates;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use WebBlocks\Cms\Models\AdminUpdateOperation;
use WebBlocks\Cms\Models\SystemUpdateRun;
use WebBlocks\Cms\Models\UpdateChainStep;
use WebBlocks\Cms\Queries\System\UnfinishedSystemUpdates;
use WebBlocks\Cms\Support\System\BackupOperations;
use WebBlocks\Cms\Support\Updates\CmsUpdateMaintenance;
use WebBlocks\Cms\Support\WebBlocks;

/** Compatibility entry for a stopped OLD supervisor; no update is replayed. */
final class HostingPreApplyCheckpoint
{
  private const REASON = 'Owner-authorized hosting preparation: stopped pre-apply checkpoint verified before maintenance exit.';

  public function verify(string $id, bool $child = false, array $ownedLocks = []): AdminUpdateOperation
  {
    $operation = AdminUpdateOperation::findOrFail($id);
    if ($operation->chain_protocol !== 1 || $operation->status !== 'interrupted'
      || ! $operation->recovery_required || ! $operation->maintenance_owned
      || $operation->last_verified_version !== WebBlocks::version()
      || ! app(FailedBackupUpdateChain::class)->step($operation)
      || app(UpdateWorkerProcess::class)->state($operation->worker_pid, $operation->worker_host) !== 'dead') {
      throw DependencyAuditResult::unverified();
    }
    $checkpoint = DB::table('wbcms_update_reconciliations')->where('record_type', 'operation')->where('record_id', $id)
      ->where('reason', self::REASON)->where('status', 'pre_apply_checkpoint')->exists();
    if (($child && ! $checkpoint) || (! CmsUpdateMaintenance::active() && ! $checkpoint)) {
      throw DependencyAuditResult::unverified();
    }
    if (! $child) {
      $evidence = app(SystemUpdateLiveness::class)->inspect($operation, $ownedLocks);
      if (! in_array($evidence['state'], ['stopped', 'recovery'], true)
        || ! in_array('worker_dead', $evidence['reasons'], true)
        || array_diff($evidence['reasons'], ['worker_dead', 'recovery_required']) !== []) {
        throw DependencyAuditResult::unverified();
      }
    }
    app(CmsComposerState::class)->assertCurrent();
    app(UpdateChainSchema::class)->assertReady();
    $output = [];
    app(UpdateInstaller::class)->verifyAppliedVersion(WebBlocks::version(), $output);

    return $operation;
  }

  public function execute(string $id, string $entry, bool $apply): void
  {
    $operation = AdminUpdateOperation::findOrFail($id);
    $step = app(FailedBackupUpdateChain::class)->step($operation);
    if (! $step) {
      throw DependencyAuditResult::unverified();
    }
    $locks = [];
    $exited = false;
    try {
      foreach (['system-updates:admission', (string) config('publisher-client.lock.name'),
        'system-updates:worker:'.$id, config('publisher-client.lock.name').':chain:'.$id.':'.$step->position] as $name) {
        $lock = Cache::lock($name, 120);
        if (! $lock->get()) {
          throw DependencyAuditResult::unverified();
        }
        $locks[$name] = $lock;
      }
      app(BackupOperations::class)->run(function () use ($id, $entry, $locks, $apply, &$exited): void {
        DB::transaction(function () use ($id, $locks, $apply): void {
          $this->lockEvidence($id);
          $operation = $this->verify($id, ownedLocks: array_keys($locks));
          $this->assertOwned($locks);
          if ($apply) {
            $this->receipt($operation, 'pre_apply_checkpoint', true);
          }
        });
        if (! $apply) {
          return;
        }
        $runner = app(UpdateCommandRunner::class);
        $output = [];
        $runner->run([$runner->phpBinary(), $entry, base_path(), '--verify-operation='.$id], base_path(), $output);
        $this->assertOwned($locks);
        $exited = true;
        if (Artisan::call('up') !== 0 || CmsUpdateMaintenance::active()) {
          throw DependencyAuditResult::unverified();
        }
        DB::transaction(function () use ($id, $locks): void {
          $this->lockEvidence($id);
          $operation = $this->verify($id, ownedLocks: array_keys($locks));
          $this->assertOwned($locks);
          $this->receipt($operation, 'resolved_pre_apply', false);
          $operation->update(['status' => 'failed', 'recovery_required' => false, 'maintenance_owned' => false]);
          $this->assertOwned($locks);
        });
      });
    } catch (\Throwable $failure) {
      if ($exited) {
        $arguments = CmsUpdateMaintenance::arguments();
        Artisan::call(array_shift($arguments), $this->artisanOptions($arguments));
      }
      throw $failure;
    } finally {
      foreach (array_reverse($locks) as $lock) {
        $lock->release();
      }
    }
  }

  private function artisanOptions(array $arguments): array
  {
    $options = [];
    foreach ($arguments as $argument) {
      [$key, $value] = array_pad(explode('=', $argument, 2), 2, true);
      $options[$key] = $value;
    }

    return $options;
  }

  private function lockEvidence(string $id): void
  {
    $operation = AdminUpdateOperation::whereKey($id)->lockForUpdate()->firstOrFail();
    $related = app(UnfinishedSystemUpdates::class)->related($operation)->sortBy(fn ($row) => $row->getTable().':'.$row->getKey());
    foreach ($related as $row) {
      $row->newQuery()->whereKey($row->getKey())->lockForUpdate()->firstOrFail();
    }
    UpdateChainStep::where('operation_id', $id)->orderBy('position')->lockForUpdate()->get();
    $runIds = $related->whereInstanceOf(SystemUpdateRun::class)->pluck('id');
    DB::table('wbcms_system_update_run_steps')->whereIn('system_update_run_id', $runIds)->orderBy('id')->lockForUpdate()->get();
  }

  private function receipt(AdminUpdateOperation $operation, string $status, bool $recovery): void
  {
    DB::table('wbcms_update_reconciliations')->insert([
      'record_type' => 'operation', 'record_id' => $operation->id, 'actor_id' => null,
      'previous_status' => $operation->status, 'status' => $status, 'reason' => self::REASON,
      'worker_pid' => $operation->worker_pid, 'worker_host' => $operation->worker_host,
      'last_heartbeat_at' => $operation->heartbeat_at, 'worker_state' => 'dead',
      'admission_lock_verified' => true, 'run_lock_verified' => true, 'recovery_required' => $recovery, 'checked_at' => now(),
    ]);
  }

  private function assertOwned(array $locks): void
  {
    foreach ($locks as $lock) {
      if (! $lock->isOwnedByCurrentProcess()) {
        throw DependencyAuditResult::unverified();
      }
    }
  }
}
