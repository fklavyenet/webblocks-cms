<?php

namespace WebBlocks\Cms\Support\System\Updates;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use WebBlocks\Cms\Models\AdminUpdateOperation;
use WebBlocks\Cms\Models\SystemUpdateRun;
use WebBlocks\Cms\Models\UpdateChainStep;
use WebBlocks\Cms\Support\WebBlocks;

/** Durable evidence that the current chain step failed before any package was applied. */
class FailedBackupUpdateChain
{
  public function step(AdminUpdateOperation $operation): ?UpdateChainStep
  {
    if ($operation->chain_protocol !== 1 || ! in_array($operation->status, ['running', 'interrupted'], true)
      || ! app(UpdateChainSchema::class)->ready()
      || (glob(base_path('.publisher-recovery-*')) ?: []) !== []
      || ! Schema::hasColumns('wbcms_system_update_run_steps', ['system_update_run_id', 'stage', 'state', 'finished_at'])) {
      return null;
    }
    $steps = UpdateChainStep::where('operation_id', $operation->id)->orderBy('position')->get();
    $expected = $operation->from_version;
    $failed = null;
    foreach ($steps as $index => $step) {
      if ((int) $step->position !== $index + 1 || $step->from_version !== $expected) {
        return null;
      }
      $expected = $step->version;
      if ($failed) {
        if ($step->status !== 'queued' || $step->system_update_run_id || $step->worker_pid || $step->started_at || $step->finished_at) {
          return null;
        }

        continue;
      }
      $run = $step->system_update_run_id ? SystemUpdateRun::find($step->system_update_run_id) : null;
      if (! $run || $run->from_version !== $step->from_version || $run->to_version !== $step->version
        || $run->recovery_required || ! $run->finished_at || ! $step->finished_at) {
        return null;
      }
      if (in_array($step->status, ['success', 'success_with_warnings'], true)) {
        if (! in_array($run->status, ['success', 'success_with_warnings'], true)) {
          return null;
        }

        continue;
      }
      if ($step->status !== 'failed' || $run->status !== 'failed'
        || $step->from_version !== WebBlocks::version() || $operation->last_verified_version !== $step->from_version
        || (int) $step->worker_pid !== (int) $run->worker_pid
        || app(UpdateWorkerProcess::class)->state($run->worker_pid, $run->worker_host) !== 'dead') {
        return null;
      }
      $stages = DB::table('wbcms_system_update_run_steps')->where('system_update_run_id', $run->id)->orderBy('id')->get();
      $sequence = ['download', 'verify', 'extract', 'preflight', 'backup'];
      $legacyBackup = $stages->count() === 1 && $stages->first()->stage === 'backup';
      if ($stages->isEmpty() || (! $legacyBackup && $stages->pluck('stage')->all() !== array_slice($sequence, 0, $stages->count()))
        || $stages->last()->state !== 'failed'
        || $stages->contains(fn ($stage) => ! $stage->finished_at)
        || $stages->slice(0, -1)->contains(fn ($stage) => $stage->state !== 'complete')) {
        return null;
      }
      $failed = $step;
    }

    return $failed && $expected === $operation->target_version
      && (int) $operation->system_update_run_id === (int) $failed->system_update_run_id ? $failed : null;
  }
}
