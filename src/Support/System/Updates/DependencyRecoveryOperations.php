<?php

namespace WebBlocks\Cms\Support\System\Updates;

use Illuminate\Support\Collection;
use WebBlocks\Cms\Models\AdminUpdateOperation;

/** Recovery controls remain in the ordinary update screen after report removal. */
final class DependencyRecoveryOperations
{
  public function pending(): Collection
  {
    return AdminUpdateOperation::where('operation_kind', 'dependencies')->where(function ($query): void {
      $query->where('recovery_required', true)->orWhereNotNull('dependency_snapshot_state');
    })->orderBy('started_at')->get()->filter(fn ($operation) => $operation->recovery_required
      || is_dir(base_path('.publisher-recovery-dependencies-'.$operation->id)));
  }
}
