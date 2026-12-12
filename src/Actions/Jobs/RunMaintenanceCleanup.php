<?php

namespace WebBlocks\Cms\Actions\Jobs;

use WebBlocks\Cms\Support\Jobs\JobRunner;
use WebBlocks\Cms\Support\Jobs\JobSchema;
use WebBlocks\Cms\Support\Jobs\MaintenanceJobOutcome;
use WebBlocks\Cms\Support\System\MaintenanceCleanup;
use WebBlocks\Cms\Support\System\MaintenanceCleanupResult;
use WebBlocks\Cms\Support\System\SystemBackupCleanup;
use WebBlocks\Cms\Support\System\SystemBackupCleanupResult;

/** Record existing, authorized domain actions without making CLI-only jobs web-step capable. */
final class RunMaintenanceCleanup
{
  public function execute(string $category, ?int $actor = null, string $source = 'panel'): MaintenanceCleanupResult|SystemBackupCleanupResult
  {
    $work = fn () => $category === 'backups' ? app(SystemBackupCleanup::class)->run(force: true) : app(MaintenanceCleanup::class)->run($category);
    if (! JobSchema::ready()) {
      return $work();
    }
    $runner = app(JobRunner::class);
    $run = $runner->request($category === 'backups' ? 'backups-cleanup' : 'cleanup-'.$category, actor: $actor, source: $source);
    $result = null;
    $finished = $runner->advance($run, $source, step: function () use ($work, &$result): array {
      $result = $work();

      return MaintenanceJobOutcome::cleanup($result);
    });

    $failure = $finished->state === 'failed' ? 'execution_failed' : 'busy';

    return $result ?? ($category === 'backups'
      ? new SystemBackupCleanupResult([], 0, failures: [['message' => $failure]])
      : new MaintenanceCleanupResult(0, 0, failures: [['code' => $failure]]));
  }
}
