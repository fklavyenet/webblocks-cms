<?php

namespace WebBlocks\Cms\Support\System\Updates;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use WebBlocks\Cms\Models\AdminUpdateOperation;
use WebBlocks\Cms\Models\SystemUpdateRun;
use WebBlocks\Cms\Support\System\BackupOperations;
use WebBlocks\Cms\Support\Updates\CmsUpdateMaintenance;

class RecoverDependencySecurityUpdate
{
  public function execute(string $id, ?int $actorId, string $reason): string
  {
    if (trim($reason) === '' || mb_strlen($reason) > 1000) {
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
      $auditId = DB::table('wbcms_dependency_checks')->insertGetId([
        'operation_id' => $operation->id, 'system_update_run_id' => $operation->system_update_run_id,
        'stage' => 'recovery', 'scope' => 'installed', 'status' => 'recovery_running',
        'actor_type' => $actorId === null ? 'server' : 'user', 'actor_id' => $actorId, 'reason' => $reason,
        'manifest_sha256' => is_file(base_path('composer.json')) ? hash_file('sha256', base_path('composer.json')) : '',
        'lock_sha256' => is_file(base_path('composer.lock')) ? hash_file('sha256', base_path('composer.lock')) : '', 'checked_at' => now(),
      ]);
      app(BackupOperations::class)->run(function () use ($operation, $snapshot, $runner, $committed, $auditId, &$output): void {
        if ($committed) {
          $check = DB::table('wbcms_dependency_checks')->where('operation_id', $operation->id)->where('stage', 'lock-final')->where('status', 'clean')->latest('id')->first();
          if (! $check || ! hash_equals($check->lock_sha256, hash_file('sha256', base_path('composer.lock')))
            || ! hash_equals($check->manifest_sha256, hash_file('sha256', base_path('composer.json')))) {
            throw DependencyAuditResult::unverified();
          }
          DependencyInventory::assertInstalled(base_path());
          $snapshot->discard('committed');
          DB::table('wbcms_dependency_checks')->where('id', $auditId)->update(['status' => 'cleanup', 'checked_at' => now()]);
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
          $runner->run($runner->artisanCommand(['webblocks:dependencies:checkpoint', $operation->id]), base_path(), $output);
        } elseif (! hash_equals($operation->input_fingerprint, DependencyInventory::fingerprint(base_path()))) {
          throw DependencyAuditResult::unverified();
        } else {
          DependencyInventory::assertInstalled(base_path());
          app(DependencyRuntimeProbe::class)->verify();
        }
        DB::table('wbcms_dependency_checks')->where('id', $auditId)->update([
          'status' => 'restored', 'manifest_sha256' => hash_file('sha256', base_path('composer.json')),
          'lock_sha256' => hash_file('sha256', base_path('composer.lock')), 'checked_at' => now(),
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
