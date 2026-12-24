<?php

namespace WebBlocks\Cms\Support\System\Updates;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use WebBlocks\Cms\Models\AdminUpdateOperation;
use WebBlocks\Cms\Models\SystemUpdateRun;
use WebBlocks\Cms\Support\System\BackupOperations;
use WebBlocks\Cms\Support\Updates\CmsUpdateMaintenance;

class RecoverDependencySecurityUpdate
{
  public function execute(string $id, ?int $actorId, string $reason): string
  {
    if (trim($reason) === '' || mb_strlen($reason) > 500) {
      throw DependencyAuditResult::unverified();
    }
    app(CmsPublisherClientConfigurator::class)->configure();
    $locks = [];
    try {
      foreach (['system-updates:admission', (string) config('publisher-client.lock.name'), 'system-updates:worker:'.$id] as $name) {
        $lock = Cache::lock($name, 3600);
        if (! $lock->get()) {
          throw DependencyAuditResult::unverified();
        }
        $locks[$name] = $lock;
      }
      $operation = AdminUpdateOperation::findOrFail($id);
      if ($operation->operation_kind !== 'dependencies'
        || app(UpdateWorkerProcess::class)->state($operation->worker_pid, $operation->worker_host) !== 'dead') {
        throw DependencyAuditResult::unverified();
      }
      $committed = in_array($operation->status, ['success', 'success_with_warnings'], true);
      if (! $committed) {
        $inspection = app(SystemUpdateLiveness::class)->inspect($operation, array_keys($locks));
        if (array_diff($inspection['reasons'], ['worker_dead', 'recovery_required']) !== []) {
          throw DependencyAuditResult::unverified();
        }
      }
      $runner = app(UpdateCommandRunner::class);
      $output = [];
      $snapshot = new DependencyRecoverySnapshot($operation);
      // Record the authority and reason before any recovery file can be removed.
      $auditId = DB::table('wbcms_update_reconciliations')->insertGetId([
        'record_type' => 'operation', 'record_id' => $operation->id, 'actor_id' => $actorId,
        'previous_status' => $operation->status, 'status' => 'dependency_recovery_started', 'reason' => $reason,
        'worker_pid' => $operation->worker_pid, 'worker_host' => $operation->worker_host,
        'last_heartbeat_at' => $operation->heartbeat_at, 'worker_state' => 'dead',
        'admission_lock_verified' => true, 'run_lock_verified' => true,
        'recovery_required' => true, 'checked_at' => now(),
      ]);
      app(BackupOperations::class)->run(function () use ($operation, $snapshot, $runner, $committed, $auditId, &$output): void {
        if ($committed) {
          [$installed] = app(DependencyAuditStore::class)->check('installed', base_path(), false);
          [$locked] = app(DependencyAuditStore::class)->check('lock-final', base_path());
          $installed->assertClean();
          $locked->assertClean();
          app(DependencyRuntimeProbe::class)->verify();
          DependencyInventory::assertInstalled(base_path());
          $snapshot->discard('committed');
          DB::table('wbcms_update_reconciliations')->where('id', $auditId)->update(['status' => 'dependency_cleanup_complete', 'recovery_required' => false, 'checked_at' => now()]);
          $operation->update(['recovery_required' => false]);
          SystemUpdateRun::whereKey($operation->system_update_run_id)->update(['recovery_required' => false]);

          return;
        }
        if ($operation->dependency_snapshot_state !== null) {
          if (! CmsUpdateMaintenance::active()) {
            $operation->update(['maintenance_owned' => true]);
            $runner->run($runner->artisanCommand(CmsUpdateMaintenance::arguments()), base_path(), $output);
          }
          $snapshot->restore();
          if (is_file($snapshot->path.'/host.env')) {
            if (is_link($snapshot->path.'/host.env') || is_link(base_path('.env')) || filesize($snapshot->path.'/host.env') > 1048576) {
              throw DependencyAuditResult::unverified();
            }
            File::replace(base_path('.env'), File::get($snapshot->path.'/host.env'), fileperms(base_path('.env')) & 0777);
            $runner->run($runner->artisanCommand(['config:clear']), base_path(), $output);
          }
          $runner->run($runner->artisanCommand(['webblocks:dependencies:checkpoint', $operation->id]), base_path(), $output);
        } elseif (! hash_equals($operation->input_fingerprint, DependencyInventory::fingerprint(base_path()))) {
          throw DependencyAuditResult::unverified();
        } else {
          DependencyInventory::assertInstalled(base_path());
          app(DependencyRuntimeProbe::class)->verify();
        }
        DB::table('wbcms_update_reconciliations')->where('id', $auditId)->update([
          'status' => 'dependency_restored', 'recovery_required' => false, 'checked_at' => now(),
        ]);
        if ($operation->dependency_snapshot_state !== null) {
          $snapshot->discard('restored');
        }
        if ($operation->maintenance_owned) {
          $runner->run($runner->artisanCommand(['up']), base_path(), $output);
        }
        $summary = __('webblocks-cms::dependency_security.restored', [], 'en');
        SystemUpdateRun::whereKey($operation->system_update_run_id)->update(['status' => 'restored', 'recovery_required' => false, 'summary' => $summary, 'finished_at' => now()]);
        $operation->update(['status' => 'restored', 'recovery_required' => false, 'maintenance_owned' => false, 'summary' => $summary, 'finished_at' => now()]);
      });

      return $committed ? 'cleanup_complete' : 'restored';
    } finally {
      foreach (array_reverse($locks) as $lock) {
        $lock->release();
      }
    }
  }
}
