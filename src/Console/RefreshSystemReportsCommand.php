<?php

namespace WebBlocks\Cms\Console;

use Illuminate\Console\Command;
use Throwable;
use WebBlocks\Cms\Support\Jobs\JobCommandBridge;
use WebBlocks\Cms\Support\Jobs\MaintenanceJobOutcome;
use WebBlocks\Cms\Support\System\SystemMaintenanceReports;

class RefreshSystemReportsCommand extends Command
{
  protected $signature = 'system:reports:refresh';

  protected $description = 'Refresh cached CMS maintenance and health reports outside panel requests';

  public function handle(SystemMaintenanceReports $reports): int
  {
    return JobCommandBridge::run('reports', fn () => $this->work($reports));
  }

  private function work(SystemMaintenanceReports $reports): array
  {
    try {
      return MaintenanceJobOutcome::reports();
    } catch (Throwable) {
      $this->error(__('webblocks-cms::maintenance_reports.refresh_failed'));

      return ['state' => 'failed', 'reason' => 'execution_failed'];
    }
  }
}
