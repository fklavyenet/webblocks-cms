<?php

namespace WebBlocks\Cms\Actions\Jobs;

use RuntimeException;
use WebBlocks\Cms\Support\Jobs\JobRunner;
use WebBlocks\Cms\Support\Jobs\JobSchema;
use WebBlocks\Cms\Support\Jobs\MaintenanceJobOutcome;
use WebBlocks\Cms\Support\System\SystemMaintenanceReports;

final class RefreshMaintenanceReports
{
  public function execute(?int $actor = null): bool
  {
    if (! JobSchema::ready()) {
      return app(SystemMaintenanceReports::class)->refresh();
    }
    $runner = app(JobRunner::class);
    $run = $runner->advance($runner->request('reports', actor: $actor), step: fn () => MaintenanceJobOutcome::reports());
    if ($run->state === 'failed') {
      throw new RuntimeException('Maintenance report refresh failed.');
    }

    return $run->state === 'complete' && $run->reason === null;
  }
}
