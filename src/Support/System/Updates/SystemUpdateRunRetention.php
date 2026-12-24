<?php

namespace WebBlocks\Cms\Support\System\Updates;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use WebBlocks\Cms\Models\AdminUpdateOperation;
use WebBlocks\Cms\Models\SystemUpdateRun;
use WebBlocks\Cms\Models\UpdateChainStep;
use WebBlocks\Cms\Queries\System\UnfinishedSystemUpdates;

class SystemUpdateRunRetention
{
  public function retainedRuns(?int $keep = null): Collection
  {
    if (! $this->schemaReady()) {
      return collect();
    }

    $query = SystemUpdateRun::query();
    $userModel = config('auth.providers.users.model', 'App\\Models\\User');

    if (is_string($userModel) && class_exists($userModel)) {
      $query->with('triggeredBy');
    }

    $latestIds = SystemUpdateRun::query()->orderByDesc('started_at')->orderByDesc('id')->limit($this->keep($keep))->pluck('id')->all();

    return $query->whereIn('id', array_unique(array_merge($latestIds, app(UnfinishedSystemUpdates::class)->runIds(), $this->dependencyRecoveryRunIds())))
      ->orderByDesc('started_at')
      ->orderByDesc('id')
      ->get();
  }

  public function prune(?int $keep = null): int
  {
    $chainSchema = app(UpdateChainSchema::class);
    $hasChainStorage = Schema::hasColumn('wbcms_admin_update_operations', 'chain_protocol') || Schema::hasTable('wbcms_update_chain_steps');
    if (! $this->schemaReady() || (($chainSchema->required() || $hasChainStorage) && $chainSchema->state() !== 'ready')) {
      return 0;
    }

    $keep = $this->keep($keep);
    $protectedIds = $this->protectedIds($keep);
    $deleted = 0;

    SystemUpdateRun::query()
      ->whereNotIn('id', $protectedIds)
      ->orderBy('started_at')
      ->orderBy('id')
      ->chunkById(100, function (Collection $runs) use (&$deleted): void {
        foreach ($runs as $run) {
          $deleted += $run->delete() ? 1 : 0;
        }
      });

    $details = app(SystemUpdateDetailRetention::class);
    $details->pruneReceiptLogs();
    $details->pruneAuditHistory();

    return $deleted;
  }

  public function schemaReady(): bool
  {
    $table = 'wbcms_system_update_runs';

    return Schema::hasTable($table)
      && collect(['summary', 'warning_count', 'started_at', 'finished_at', 'duration_ms', 'triggered_by_user_id'])
        ->every(fn (string $column): bool => Schema::hasColumn($table, $column));
  }

  private function protectedIds(int $keep): array
  {
    $ids = SystemUpdateRun::query()
      ->orderByDesc('started_at')
      ->orderByDesc('id')
      ->limit($keep)
      ->pluck('id')
      ->all();

    $inProgressIds = SystemUpdateRun::query()
      ->whereIn('status', [SystemUpdateRun::STATUS_PENDING, SystemUpdateRun::STATUS_RUNNING])
      ->pluck('id')
      ->all();

    $latestFailedRun = SystemUpdateRun::query()
      ->where('status', SystemUpdateRun::STATUS_FAILED)
      ->orderByDesc('started_at')
      ->orderByDesc('id')
      ->first();

    if ($latestFailedRun && ! $this->latestSuccessIsNewerThan($latestFailedRun)) {
      $ids[] = $latestFailedRun->id;
    }

    if (app(UpdateChainSchema::class)->stepsReady() && Schema::hasColumns('wbcms_admin_update_operations', ['chain_protocol', 'recovery_required'])) {
      $operations = AdminUpdateOperation::where('chain_protocol', 1)
        ->where(function ($query): void {
        $query->whereIn('status', ['queued', 'running', 'interrupted'])->orWhere('recovery_required', true);
        })->pluck('id');
      $ids = array_merge($ids, UpdateChainStep::whereIn('operation_id', $operations)->whereNotNull('system_update_run_id')->pluck('system_update_run_id')->all());
    }

    return array_values(array_unique(array_merge($ids, $inProgressIds, app(UnfinishedSystemUpdates::class)->runIds(), $this->dependencyRecoveryRunIds())));
  }

  private function dependencyRecoveryRunIds(): array
  {
    if (! Schema::hasColumns('wbcms_admin_update_operations', ['operation_kind', 'dependency_snapshot_state'])) {
      return [];
    }

    // A DB write may fail after commit/cleanup fails. The retained physical copy
    // must protect its verification receipts even if the recovery flag was not saved.
    return AdminUpdateOperation::where('operation_kind', 'dependencies')->whereNotNull('dependency_snapshot_state')
      ->whereNotNull('system_update_run_id')->get(['id', 'system_update_run_id'])
      ->filter(fn ($operation) => Str::isUuid($operation->id) && is_dir(base_path('.publisher-recovery-dependencies-'.$operation->id)))
      ->pluck('system_update_run_id')->all();
  }

  private function latestSuccessIsNewerThan(SystemUpdateRun $run): bool
  {
    $latestSuccess = SystemUpdateRun::query()
      ->whereIn('status', [SystemUpdateRun::STATUS_SUCCESS, SystemUpdateRun::STATUS_SUCCESS_WITH_WARNINGS])
      ->orderByDesc('started_at')
      ->orderByDesc('id')
      ->first();

    if (! $latestSuccess) {
      return false;
    }

    $successStartedAt = $latestSuccess->started_at?->getTimestamp() ?? 0;
    $runStartedAt = $run->started_at?->getTimestamp() ?? 0;

    if ($successStartedAt !== $runStartedAt) {
      return $successStartedAt > $runStartedAt;
    }

    return $latestSuccess->id > $run->id;
  }

  private function keep(?int $keep): int
  {
    $configured = $keep ?? (int) config('webblocks-updates.runs.keep', 5);

    return max(1, min(50, $configured));
  }
}
