<?php

namespace WebBlocks\Cms\Actions\System;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use WebBlocks\Cms\Models\AdminUpdateOperation;
use WebBlocks\Cms\Models\SystemBackup;
use WebBlocks\Cms\Models\SystemUpdateRequest;
use WebBlocks\Cms\Models\SystemUpdateRun;
use WebBlocks\Cms\Models\UpdateChainStep;
use WebBlocks\Cms\Queries\System\UnfinishedSystemUpdates;
use WebBlocks\Cms\Support\System\BackupOperations;
use WebBlocks\Cms\Support\System\Updates\CmsComposerState;
use WebBlocks\Cms\Support\System\Updates\CmsPublisherClientConfigurator;
use WebBlocks\Cms\Support\System\Updates\FailedBackupUpdateChain;
use WebBlocks\Cms\Support\System\Updates\SystemUpdateLiveness;
use WebBlocks\Cms\Support\System\Updates\UpdateChainSchema;
use WebBlocks\Cms\Support\System\Updates\UpdateCommandRunner;
use WebBlocks\Cms\Support\System\Updates\UpdateException;
use WebBlocks\Cms\Support\System\Updates\UpdateInstaller;
use WebBlocks\Cms\Support\System\Updates\UpdateWorkerProcess;
use WebBlocks\Cms\Support\Updates\CmsUpdateMaintenance;
use WebBlocks\Cms\Support\WebBlocks;

/** Resolve only proven stopped work that never left its proven pre-apply phase. */
class ResolvePreApplySystemUpdate
{
  public function execute(string $kind, string $id, ?int $actorId, string $reason): int
  {
    app(CmsPublisherClientConfigurator::class)->configure();
    $queries = app(UnfinishedSystemUpdates::class);
    $locks = [];
    $maintenanceExited = false;
    $wasMaintenance = CmsUpdateMaintenance::active();
    $acquire = function (string $name) use (&$locks): void {
      if (isset($locks[$name])) {
        return;
      }
      $lock = Cache::lock($name, 120);
      if (! $lock->get()) {
        throw new UpdateException(__('webblocks-cms::update_recovery.refused'));
      }
      $locks[$name] = $lock;
    };
    try {
      $acquire('system-updates:admission');
      $acquire((string) config('publisher-client.lock.name', 'system-updates:run'));

      return app(BackupOperations::class)->run(function () use ($queries, $kind, $id, $actorId, $reason, $acquire, &$locks, $wasMaintenance, &$maintenanceExited): int {
        $perform = function (bool $commit) use ($queries, $kind, $id, $actorId, $reason, $acquire, &$locks, $wasMaintenance): int {
        return DB::transaction(function () use ($queries, $kind, $id, $actorId, $reason, $acquire, &$locks, $wasMaintenance, $commit): int {
          $record = $queries->find($kind, $id, true);
          $related = $queries->related($record)->sortBy(fn (Model $row) => $row->getTable().':'.$row->getKey());
          foreach ($related as $row) {
            $row->newQuery()->whereKey($row->getKey())->lockForUpdate()->firstOrFail();
            if ($row instanceof AdminUpdateOperation) {
              if ($row->chain_protocol === 1) {
                UpdateChainStep::where('operation_id', $row->id)->orderBy('position')->lockForUpdate()->get();
              }
              $acquire('system-updates:worker:'.$row->id);
            }
          }
          $lockedKeys = $related->map(fn (Model $row) => $row->getTable().':'.$row->getKey())->all();
          $related = $queries->related($record->fresh())->sortBy(fn (Model $row) => $row->getTable().':'.$row->getKey());
          if ($lockedKeys !== $related->map(fn (Model $row) => $row->getTable().':'.$row->getKey())->all()) {
            throw new UpdateException(__('webblocks-cms::update_recovery.resolve_refused'));
          }
          $evidence = app(SystemUpdateLiveness::class)->inspect($record->fresh(), array_keys($locks));
          if (! in_array($evidence['state'], ['stopped', 'recovery'], true)
            || ! in_array('worker_dead', $evidence['reasons'], true)
            || array_diff($evidence['reasons'], ['worker_dead', 'recovery_required']) !== []) {
            throw new UpdateException(__('webblocks-cms::update_recovery.resolve_refused'));
          }
          $chains = $related->whereInstanceOf(AdminUpdateOperation::class)->where('chain_protocol', 1);
          $chain = $chains->first();
          $chainStep = null;
          if ($chain) {
            if ($chains->count() !== 1 || $related->whereInstanceOf(AdminUpdateOperation::class)->count() !== 1) {
              throw new UpdateException(__('webblocks-cms::update_recovery.resolve_refused'));
            }
            foreach ($related->whereInstanceOf(SystemUpdateRun::class) as $relatedRun) {
              DB::table('wbcms_system_update_run_steps')->where('system_update_run_id', $relatedRun->id)->lockForUpdate()->get();
            }
            $chainStep = app(FailedBackupUpdateChain::class)->step($chain);
            if (! $chainStep) {
              throw new UpdateException(__('webblocks-cms::update_recovery.resolve_refused'));
            }
            $acquire(config('publisher-client.lock.name').':chain:'.$chain->id.':'.$chainStep->position);
          }
          $runs = $related->whereInstanceOf(SystemUpdateRun::class);
          $run = $chainStep ? $runs->where('id', $chainStep->system_update_run_id)->sole() : $runs->sole();
          $steps = DB::table('wbcms_system_update_run_steps')->where('system_update_run_id', $run->id)->lockForUpdate()->get();
          if ($run->from_version !== WebBlocks::version()
            || (! $chainStep && ($steps->count() !== 1 || $steps->first()->stage !== 'backup'))
            || (! $chainStep && ($steps->first()->finished_at !== null || ! in_array($run->status, ['running', 'interrupted'], true)))
            || (CmsUpdateMaintenance::active() && (! $wasMaintenance || ! $chainStep || ! $chain->maintenance_owned))
            || ($wasMaintenance && ! $commit && ! CmsUpdateMaintenance::active())
            || ($wasMaintenance && $commit && CmsUpdateMaintenance::active())
            || ($wasMaintenance && (! $chainStep || ! $chain->maintenance_owned))
            || (glob(base_path('.publisher-recovery-*')) ?: []) !== []) {
            throw new UpdateException(__('webblocks-cms::update_recovery.resolve_refused'));
          }
          app(CmsComposerState::class)->assertCurrent();
          $output = [];
          app(UpdateInstaller::class)->verifyAppliedVersion($run->from_version, $output);
          app(UpdateChainSchema::class)->assertReady();
          $this->assertOwned($locks);
          if (! $commit) {
            DB::table('wbcms_update_reconciliations')->insert([
              'record_type' => 'operation', 'record_id' => $chain->id, 'actor_id' => $actorId,
              'previous_status' => $chain->status, 'status' => 'pre_apply_checkpoint', 'reason' => $reason,
              'worker_pid' => $chain->worker_pid, 'worker_host' => $chain->worker_host,
              'last_heartbeat_at' => $chain->heartbeat_at, 'worker_state' => 'dead',
              'admission_lock_verified' => true, 'run_lock_verified' => true, 'recovery_required' => true, 'checked_at' => now(),
            ]);

            return (int) $chainStep->position;
          }
          $note = __('webblocks-cms::update_recovery.'.($chainStep ? 'chain_resolved_note' : 'resolved_note'), [], 'en');
          $changed = 0;
          foreach ($related as $row) {
            if ($chainStep && $row->getKey() !== $chain->getKey() && ! $row->is($run)
              && ! ($row instanceof SystemUpdateRequest && (int) $row->system_update_run_id === (int) $run->id)) {
              if (! in_array($row->status, ['success', 'success_with_warnings'], true) || $row->recovery_required) {
                throw new UpdateException(__('webblocks-cms::update_recovery.resolve_refused'));
              }

              continue; // Earlier verified steps remain successful, with their original evidence.
            }
            if (! in_array($row->status, $chainStep ? ['running', 'interrupted', 'failed'] : ['running', 'interrupted'], true)
              || ($row->worker_pid ?? null) === null || ! $row->worker_host
              || app(UpdateWorkerProcess::class)->state($row->worker_pid, $row->worker_host) !== 'dead') {
              throw new UpdateException(__('webblocks-cms::update_recovery.resolve_refused'));
            }
            $type = array_search(get_class($row), UnfinishedSystemUpdates::MODELS, true);
            DB::table('wbcms_update_reconciliations')->insert([
              'record_type' => $type, 'record_id' => (string) $row->getKey(), 'actor_id' => $actorId,
              'previous_status' => $row->status, 'status' => 'resolved_pre_apply', 'reason' => $reason,
              'worker_pid' => $row->worker_pid, 'worker_host' => $row->worker_host,
              'last_heartbeat_at' => $row->heartbeat_at, 'worker_state' => 'dead',
              'admission_lock_verified' => true, 'run_lock_verified' => true, 'recovery_required' => false, 'checked_at' => now(),
            ]);
            $row->forceFill(['status' => 'failed', 'recovery_required' => false]);
            if ($row instanceof SystemUpdateRun) {
              $row->output = trim((string) $row->output).PHP_EOL.(string) $row->summary.PHP_EOL.$note;
              $row->summary = $note;
            } elseif ($row instanceof SystemUpdateRequest) {
              $row->code = 'system_update_interrupted_before_apply';
            } else {
              $row->summary = $note;
              if ($chainStep) {
                $row->maintenance_owned = false;
              }
            }
            // The exact process death time is unknown: retain original timestamps and duration.
            $row->save();
            $changed++;
          }
          if (! $chainStep) {
            DB::table('wbcms_system_update_run_steps')->where('id', $steps->first()->id)->update(['state' => 'interrupted']);
          }
          // Keep the partial archive as evidence. Do not delete or turn it into a successful backup.
          SystemBackup::where('status', 'running')->where('type', 'pre_update')->where('started_at', $run->started_at)
            ->where('label', 'Pre-update backup before '.$run->from_version.' -> '.$run->to_version)
            ->update(['status' => 'failed', 'summary' => $note, 'error_message' => $note]);
          $this->assertOwned($locks);

          return $changed;
        });
        };
        if ($wasMaintenance) {
          $position = $perform(false);
          $record = $queries->find($kind, $id);
          $chain = $queries->related($record)->whereInstanceOf(AdminUpdateOperation::class)->sole();
          $runner = app(UpdateCommandRunner::class);
          $output = [];
          $runner->run($runner->artisanCommand(['webblocks:updates:chain-verify', $chain->id, (string) $position, '--checkpoint', '--recover']), base_path(), $output);
          $this->assertOwned($locks);
          $maintenanceExited = true; // An unsuccessful `up` may still have removed its file.
          $runner->run($runner->artisanCommand(['up']), base_path(), $output);
          if (CmsUpdateMaintenance::active()) {
            throw new UpdateException(__('webblocks-cms::update_recovery.resolve_refused'));
          }
        }

        return $perform(true);
      });
    } catch (\Throwable $failure) {
      if ($maintenanceExited) {
        $output = [];
        $runner = app(UpdateCommandRunner::class);
        $runner->run($runner->artisanCommand(CmsUpdateMaintenance::arguments()), base_path(), $output);
      }
      throw $failure;
    } finally {
      foreach (array_reverse($locks) as $lock) {
        $lock->release();
      }
    }
  }

  private function assertOwned(array $locks): void
  {
    foreach ($locks as $lock) {
      if (! $lock->isOwnedByCurrentProcess()) {
        throw new UpdateException(__('webblocks-cms::update_recovery.refused'));
      }
    }
  }
}
