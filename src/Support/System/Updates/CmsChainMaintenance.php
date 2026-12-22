<?php

namespace WebBlocks\Cms\Support\System\Updates;

use WebBlocks\Cms\Models\AdminUpdateOperation;
use WebBlocks\Cms\Models\UpdateChainStep;
use WebBlocks\Cms\Support\Updates\CmsUpdateMaintenance;

/** A child requests maintenance only after its verified preparation succeeds. */
final class CmsChainMaintenance
{
  public function enter(): void
  {
    $stepId = app(CmsChainContext::class)->stepId;
    if ($stepId === null || CmsUpdateMaintenance::active()) {
      return;
    }
    $step = UpdateChainStep::findOrFail($stepId);
    $operation = AdminUpdateOperation::findOrFail($step->operation_id);
    if ($step->status !== 'running' || (int) $step->worker_pid !== getmypid()
      || $operation->status !== 'running' || $operation->recovery_required
      || $operation->last_verified_version !== $step->from_version) {
      throw new ApprovedUpdateTargetChanged;
    }
    $operation->update(['maintenance_owned' => true]);
    $runner = app(UpdateCommandRunner::class);
    $output = [];
    $runner->run($runner->artisanCommand(CmsUpdateMaintenance::arguments()), base_path(), $output);
  }
}
