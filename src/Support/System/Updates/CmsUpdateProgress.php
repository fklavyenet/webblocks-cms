<?php

namespace WebBlocks\Cms\Support\System\Updates;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use WebBlocks\Cms\Models\AdminUpdateOperation;
use WebBlocks\Cms\Models\SystemUpdateRun;
use WebBlocks\Cms\Models\UpdateChainStep;
use WebBlocks\Cms\Support\Updates\Client\Updates\RunHeartbeat;
use WebBlocks\Cms\Support\WebBlocks;

class CmsUpdateProgress
{
  private ?int $runId = null;

  private ?string $operationId = null;

  private float $lastBeat = 0;

  public function operation(string $id): void
  {
  $this->operationId = $id;
  }

  public function beat(): void
  {
    if (($this->operationId === null && $this->runId === null) || microtime(true) - $this->lastBeat < 5) {
    return;
    }
    $this->lastBeat = microtime(true);
    if ($this->operationId !== null) {
      AdminUpdateOperation::whereKey($this->operationId)->update(['heartbeat_at' => now()]);
    }
    if ($this->runId !== null && app(UpdateWorkerEvidence::class)->available('wbcms_system_update_runs')) {
      SystemUpdateRun::whereKey($this->runId)->update(['heartbeat_at' => now()]);
    }
  }

  public function start(SystemUpdateRun $run): void
  {
    $this->runId = (int) $run->id;
    $this->lastBeat = 0;
    if ($this->operationId !== null) {
      AdminUpdateOperation::whereKey($this->operationId)->update(['system_update_run_id' => $run->id]);
    }
    $this->beat();
  }

  public function completed(string $status, string $summary): void
  {
    if ($this->operationId !== null) {
      if (AdminUpdateOperation::find($this->operationId)?->chain_protocol === 1) {
        return; // Only the supervisor can finish a multi-step operation.
      }
      AdminUpdateOperation::whereKey($this->operationId)->update(['status' => $status, 'summary' => $summary, 'finished_at' => now(), 'heartbeat_at' => now()]);
    }
  }

  public function stage(string $stage): void
  {
    if ($this->runId === null || ! Schema::hasTable('wbcms_system_update_run_steps')) {
      return;
    }
    $existing = DB::table('wbcms_system_update_run_steps')->where('system_update_run_id', $this->runId)->whereNull('finished_at')->first();
    if ($existing && $existing->stage === $stage) {
    return;
    }
    $this->finish();
    DB::table('wbcms_system_update_run_steps')->insert(['system_update_run_id' => $this->runId, 'stage' => $stage, 'started_at' => now()->format('Y-m-d H:i:s.v'), 'finished_at' => null, 'duration_ms' => null]);
  }

  public function finish(string $state = 'complete'): void
  {
    if ($this->runId === null || ! Schema::hasTable('wbcms_system_update_run_steps')) {
      return;
    }
    $step = DB::table('wbcms_system_update_run_steps')->where('system_update_run_id', $this->runId)->whereNull('finished_at')->first();
    if ($step !== null) {
      $extra = Schema::hasColumn('wbcms_system_update_run_steps', 'state') ? ['state' => $state] : [];
      DB::table('wbcms_system_update_run_steps')->where('id', $step->id)->update($extra + ['finished_at' => now()->format('Y-m-d H:i:s.v'), 'duration_ms' => max(0, (int) Carbon::parse($step->started_at)->diffInMilliseconds(now()))]);
    }
  }

  /** Keep the current operation's audit trail when its own backup replaces the database. */
  public function restorePreservingProgress(callable $restore): void
  {
    $this->stage('rollback');
    $rows = [];
    foreach (['wbcms_system_update_runs', 'wbcms_admin_update_operations', 'wbcms_system_update_requests', 'wbcms_system_update_run_steps'] as $table) {
      $column = $table === 'wbcms_system_update_runs' ? 'id' : 'system_update_run_id';
      if ($this->runId === null || ! Schema::hasColumns($table, ['id', $column])) {
        continue;
      }
      $rows[$table] = DB::table($table)->where($column, $this->runId)->get()->map(fn ($row) => (array) $row)->all();
    }
    $operation = $this->operationId && Schema::hasColumn('wbcms_admin_update_operations', 'id')
      ? AdminUpdateOperation::find($this->operationId) : null;
    // When the failed update damaged the step table, recover its existing receipts from the backup.
    if ($operation?->chain_protocol === 1 && Schema::hasColumns('wbcms_update_chain_steps', ['id', 'operation_id', 'system_update_run_id'])) {
      $chain = DB::table('wbcms_update_chain_steps')->where('operation_id', $operation->id)->get();
      $ids = $chain->pluck('system_update_run_id')->filter()->all();
      $rows['wbcms_system_update_runs'] = DB::table('wbcms_system_update_runs')->whereIn('id', $ids)->get()->map(fn ($row) => (array) $row)->all();
      $rows['wbcms_admin_update_operations'] = [(array) DB::table('wbcms_admin_update_operations')->where('id', $operation->id)->first()];
      $rows['wbcms_update_chain_steps'] = $chain->map(fn ($row) => (array) $row)->all();
      $rows['wbcms_system_update_run_steps'] = DB::table('wbcms_system_update_run_steps')->whereIn('system_update_run_id', $ids)->get()->map(fn ($row) => (array) $row)->all();
    }
    if (Schema::hasTable('wbcms_dependency_checks')) {
      $ids = array_column($rows['wbcms_system_update_runs'] ?? [], 'id');
      $checks = DB::table('wbcms_dependency_checks')->where(function ($query) use ($ids): void {
        $query->whereIn('system_update_run_id', $ids);
        if ($this->operationId !== null) {
          $query->orWhere('operation_id', $this->operationId);
        }
      })->get();
      $rows['wbcms_dependency_checks'] = $checks->map(fn ($row) => (array) $row)->all();
      foreach (['wbcms_dependency_findings', 'wbcms_dependency_changes'] as $table) {
        if (Schema::hasTable($table)) {
          $rows[$table] = DB::table($table)->whereIn('check_id', $checks->pluck('id'))->get()->map(fn ($row) => (array) $row)->all();
        }
      }
    }
    try {
      $restore();
    } finally {
      foreach ($rows as $table => $records) {
        if (! Schema::hasTable($table)) {
          continue;
        }
        $columns = array_flip(Schema::getColumnListing($table));
        foreach ($records as $record) {
          DB::table($table)->updateOrInsert(['id' => $record['id']], array_intersect_key($record, $columns));
        }
      }
      $this->beat();
    }
  }

  public function activePayload(): array
  {
    if (! Schema::hasTable('wbcms_admin_update_operations')) {
      return [];
    }

    $operation = AdminUpdateOperation::whereIn('status', ['queued', 'running'])->latest('started_at')->first();
    if (! $operation && Schema::hasColumn('wbcms_admin_update_operations', 'recovery_required')) {
      $operation = AdminUpdateOperation::where('status', 'interrupted')->where('recovery_required', true)->latest('started_at')->first();
    }

    return $operation ? $this->payload($operation->id) : [];
  }

  public function payload(?string $operationId = null, ?int $runId = null): array
  {
    $operation = $runId === null && Schema::hasTable('wbcms_admin_update_operations')
      ? ($operationId ? AdminUpdateOperation::find($operationId) : (AdminUpdateOperation::whereIn('status', ['queued', 'running'])->first() ?? AdminUpdateOperation::latest('started_at')->first())) : null;
    $run = $runId !== null ? SystemUpdateRun::find($runId) : ($operation ? ($operation->system_update_run_id ? SystemUpdateRun::find($operation->system_update_run_id) : null)
      : (Schema::hasTable('wbcms_system_update_runs') ? SystemUpdateRun::latest('id')->first() : null));
    if ($runId === null && ! $operationId && ($operation?->chain_protocol !== 1
      || (! in_array($operation->status, ['queued', 'running', 'interrupted'], true) && ! $operation->recovery_required))) {
      $latest = Schema::hasTable('wbcms_system_update_runs') ? SystemUpdateRun::latest('id')->first() : null;
      if ($latest && (! $operation || ($operation->system_update_run_id !== null && $latest->id > $operation->system_update_run_id))) {
        $operation = null;
        $run = $latest;
      }
    }
    if ($operationId && ! $operation) {
    return ['state' => 'unknown', 'running' => false, 'terminal' => false];
    }
    $status = $operation?->status ?? $run?->status;
    $active = in_array($status, ['queued', 'running'], true);
    $alive = $operation
      ? ($operation->heartbeat_at ? ($operation->heartbeat_at->gt(now()->subSeconds(90)) || ! app(RunHeartbeat::class)->isStale()) : $operation->started_at->gt(now()->subSeconds(60)))
      : ! app(RunHeartbeat::class)->isStale();
    $state = $active ? ($alive ? $status : 'interrupted') : ($status ?? 'idle');
    $terminal = in_array($state, ['success', 'success_with_warnings', 'failed', 'restored', 'cancelled'], true);
    $step = $run && Schema::hasTable('wbcms_system_update_run_steps')
      ? DB::table('wbcms_system_update_run_steps')->where('system_update_run_id', $run->id)->orderByDesc('id')->first() : null;
    $started = $operation?->started_at ?? $run?->started_at;

    $chain = $operation?->chain_protocol === 1;
    $chainSteps = $chain && app(UpdateChainSchema::class)->stepsReady()
      ? UpdateChainStep::where('operation_id', $operation->id)->orderBy('position')->get() : collect();
    $currentStep = $chainSteps->firstWhere('status', 'running') ?? $chainSteps->firstWhere('status', 'queued') ?? $chainSteps->last();
    $totalSteps = $chainSteps->count();

    $dependencyOperation = ($operation?->operation_kind ?? null) === 'dependencies';

    return [
      'operation_kind' => $dependencyOperation ? 'dependencies' : 'cms',
      'chain_label' => $totalSteps > 1 && $currentStep ? __('webblocks-cms::admin.update_chain.progress', ['step' => $currentStep->position,
        'total' => $totalSteps, 'from' => $currentStep->from_version, 'to' => $currentStep->version]) : null,
      'chain_steps' => $chainSteps->map(fn ($item) => ['position' => $item->position, 'from_version' => $item->from_version,
        'version' => $item->version, 'status' => $item->status])->all(),
      'checkpoint_version' => $chain ? $operation->last_verified_version : null,
      'state' => $state, 'running' => $active && $alive, 'terminal' => $terminal,
      'message' => $dependencyOperation
        ? __('webblocks-cms::dependency_security.'.(! $terminal ? 'running' : (in_array($state, ['success', 'success_with_warnings'], true) ? 'complete' : ($state === 'restored' ? 'restored' : 'unverified'))))
        : ($chain && $terminal ? $operation->summary : __('publisher-client::updates.progress.'.($state === 'failed' ? 'failure_message' : ($state === 'queued' ? 'running' : $state)))),
      'operation_id' => $operation?->id, 'run_id' => $run?->id,
      'target_version' => $operation?->target_version ?? $run?->to_version,
      'installed_version' => $this->installedVersion($terminal),
      'duration_ms' => $chain ? ($operation->finished_at ? max(0, (int) $operation->started_at->diffInMilliseconds($operation->finished_at)) : null) : $run?->duration_ms,
      'elapsed_ms' => $chain ? max(0, (int) $operation->started_at->diffInMilliseconds($operation->finished_at ?? now())) : ($run?->duration_ms ?? ($started ? max(0, (int) $started->diffInMilliseconds($operation?->finished_at ?? $run?->finished_at ?? now())) : null)),
      'steps' => $run && Schema::hasTable('wbcms_system_update_run_steps') ? DB::table('wbcms_system_update_run_steps')->where('system_update_run_id', $run->id)->orderBy('id')->get()->map(function ($row) use ($state, $terminal, $operation, $run): array {
        return ['phase' => $row->stage, 'label' => $this->labelForStage($row->stage),
          'state' => $row->state ?? ($row->finished_at ? 'complete' : ($state === 'interrupted' ? 'interrupted' : ($terminal ? 'failed' : 'running'))),
          'elapsed_ms' => $row->duration_ms ?? max(0, (int) Carbon::parse($row->started_at)->diffInMilliseconds($operation?->finished_at ?? $run?->finished_at ?? now()))];
      })->all() : [],
      'stage' => $step?->stage,
      'stage_label' => $this->labelForStage($step?->stage),
    ];
  }

  private function labelForStage(?string $stage): ?string
  {
    if ($stage === null) {
      return null;
    }
    foreach (['webblocks-cms::admin.updates.phases.', 'publisher-client::updates.phases.'] as $prefix) {
      $key = $prefix.$stage;
      if (trans()->has($key)) {
        return __($key);
      }
    }

    return __('webblocks-cms::admin.updates.updating_body');
  }

  private function installedVersion(bool $terminal): string
  {
    $root = dirname(__DIR__, 4);
    $source = File::get($root.'/src/Support/WebBlocks.php');
    if (! preg_match("/const VERSION = '([0-9]+\\.[0-9]+\\.[0-9]+(?:-[0-9A-Za-z.-]+)?)'/", $source, $match)) {
      return WebBlocks::version();
    }
    if ($terminal && $match[1] !== WebBlocks::version() && function_exists('opcache_invalidate')) {
      // This executes in the web worker's opcode cache, not the detached CLI's.
      foreach (File::allFiles($root) as $file) {
        if ($file->getExtension() === 'php') {
          opcache_invalidate($file->getPathname(), true);
        }
      }
      foreach (glob(base_path('vendor/composer/*.php')) ?: [] as $file) {
        opcache_invalidate($file, true);
      }
    }

    return $match[1];
  }
}
