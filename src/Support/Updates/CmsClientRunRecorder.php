<?php

namespace WebBlocks\Cms\Support\Updates;

use Illuminate\Support\Facades\Schema;
use WebBlocks\Cms\Models\AdminUpdateOperation;
use WebBlocks\Cms\Models\SystemUpdateRun;
use WebBlocks\Cms\Models\UpdateChainStep;
use WebBlocks\Cms\Support\System\Updates\CmsChainContext;
use WebBlocks\Cms\Support\System\Updates\CmsPackageRollback;
use WebBlocks\Cms\Support\System\Updates\CmsUpdateAdmissionContext;
use WebBlocks\Cms\Support\System\Updates\CmsUpdateProgress;
use WebBlocks\Cms\Support\System\Updates\DependencySecurityContext;
use WebBlocks\Cms\Support\System\Updates\SystemUpdateRunOutputSanitizer;
use WebBlocks\Cms\Support\System\Updates\SystemUpdateRunRetention;
use WebBlocks\Cms\Support\System\Updates\UpdateWorkerEvidence;
use WebBlocks\Cms\Support\Updates\Client\Contracts\RunRecorder;

final class CmsClientRunRecorder implements RunRecorder
{
  public function __construct(private readonly SystemUpdateRunRetention $retention) {}

  public function start(string $fromVersion, string $toVersion, ?int $userId): mixed
  {
    $kind = Schema::hasColumn('wbcms_system_update_runs', 'operation_kind') ? [
      'operation_kind' => AdminUpdateOperation::find(app(CmsUpdateAdmissionContext::class)->operationId)?->operation_kind ?? 'cms',
    ] : [];
    if (Schema::hasColumn('wbcms_system_update_runs', 'dependency_verification_protocol')) {
      $kind['dependency_verification_protocol'] = 2;
    }
    $run = SystemUpdateRun::query()->create($kind + [
      'from_version' => $fromVersion,
      'to_version' => $toVersion,
      'status' => SystemUpdateRun::STATUS_RUNNING,
      'summary' => 'Update started.',
      'started_at' => now(),
      'triggered_by_user_id' => $userId,
    ] + app(UpdateWorkerEvidence::class)->capture('wbcms_system_update_runs'));
    app(CmsUpdateProgress::class)->start($run);
    app(DependencySecurityContext::class)->runId = (int) $run->id;
    if ($id = app(CmsChainContext::class)->stepId) {
      UpdateChainStep::whereKey($id)->update(['system_update_run_id' => $run->id]);
    }

    return $run;
  }

  public function finish(mixed $ref, string $status, string $summary, string $output, int $warningCount, int $durationMs): void
  {
    if (! $ref instanceof SystemUpdateRun) {
      return;
    }

    $rollback = app(CmsPackageRollback::class);
    if (! in_array($status, ['success', 'success_with_warnings'], true)) {
      $rollback->restore();
    }
    app(CmsUpdateProgress::class)->finish();
    $ref->forceFill([
      'status' => $status,
      'summary' => $summary,
      'output' => app(SystemUpdateRunOutputSanitizer::class)->sanitize($output, 100000),
      'warning_count' => $warningCount,
      'duration_ms' => $durationMs,
      'finished_at' => now(),
    ])->save();
    if ($id = app(CmsChainContext::class)->stepId) {
      UpdateChainStep::whereKey($id)->update(['status' => $status, 'finished_at' => now()]);
    }
    app(CmsUpdateProgress::class)->completed($status, $summary);
  }

  public function prune(): void
  {
    $this->retention->prune();
  }

  public function all(): array
  {
    return $this->retention->retainedRuns()->map(fn (SystemUpdateRun $run): array => [
      'id' => $run->id,
      'from_version' => $run->from_version,
      'to_version' => $run->to_version,
      'status' => $run->status,
      'summary' => $run->summary,
      'output' => $run->output,
      'warning_count' => $run->warning_count,
      'duration_ms' => $run->duration_ms,
      'started_at' => $run->started_at?->toIso8601String(),
      'finished_at' => $run->finished_at?->toIso8601String(),
      'user_id' => $run->triggered_by_user_id,
    ])->all();
  }
}
