<?php

namespace WebBlocks\Cms\Support\Jobs;

use WebBlocks\Cms\Support\System\MaintenanceCleanupResult;
use WebBlocks\Cms\Support\System\SystemBackupCleanupResult;
use WebBlocks\Cms\Support\System\SystemMaintenanceReports;

final class MaintenanceJobOutcome
{
  public static function cleanup(MaintenanceCleanupResult|SystemBackupCleanupResult $result): array
  {
    $candidates = $result instanceof SystemBackupCleanupResult ? $result->candidateCount() : $result->candidateCount;
    $deleted = $result instanceof SystemBackupCleanupResult ? $result->deletedCount() : $result->deletedCount;
    $codes = array_merge(array_column($result->failures, 'code'), array_column($result->failures, 'message'));

    return ['state' => $result->failures === [] ? 'complete' : 'failed',
      'reason' => $result->failures !== [] ? (in_array('busy', $codes, true) ? 'busy' : 'execution_failed') : ($candidates === 0 ? 'nothing_to_do' : null),
      'processed' => $deleted, 'total' => $candidates];
  }

  public static function reports(): array
  {
    $completed = app(SystemMaintenanceReports::class)->refresh();

    return ['state' => 'complete', 'reason' => $completed ? null : 'busy', 'processed' => $completed ? 1 : 0, 'total' => 1];
  }

  public static function skipped(): array
  {
    return ['state' => 'complete', 'reason' => 'policy_disabled', 'processed' => 0, 'total' => 0];
  }
}
