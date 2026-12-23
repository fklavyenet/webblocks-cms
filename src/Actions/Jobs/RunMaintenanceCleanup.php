<?php

namespace WebBlocks\Cms\Actions\Jobs;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;
use WebBlocks\Cms\Support\Jobs\JobRegistry;
use WebBlocks\Cms\Support\Jobs\JobRunner;
use WebBlocks\Cms\Support\Jobs\JobSchema;
use WebBlocks\Cms\Support\Jobs\MaintenanceJobOutcome;
use WebBlocks\Cms\Support\System\MaintenanceCleanup;
use WebBlocks\Cms\Support\System\MaintenanceCleanupResult;
use WebBlocks\Cms\Support\System\SystemBackupCleanup;
use WebBlocks\Cms\Support\System\SystemBackupCleanupResult;
use WebBlocks\Cms\Support\System\SystemMaintenanceReports;

/** Record existing, authorized domain actions without making CLI-only jobs web-step capable. */
final class RunMaintenanceCleanup
{
  public function all(?int $actor = null): MaintenanceCleanupResult
  {
    $lock = Cache::lock('cms:maintenance-cleanup-all', 86400);
    if (! $lock->get()) {
      return new MaintenanceCleanupResult(0, 0, failures: [['code' => 'busy']]);
    }
    $candidates = $candidateBytes = $deleted = $deletedBytes = 0;
    $failures = [];
    try {
      foreach (['backups', ...MaintenanceCleanup::MANUAL] as $category) {
        try {
          $result = $this->execute($category, $actor, refreshReport: false);
          $candidates += $result instanceof SystemBackupCleanupResult ? $result->candidateCount() : $result->candidateCount;
          $candidateBytes += $result->candidateBytes;
          $deleted += $result instanceof SystemBackupCleanupResult ? $result->deletedCount() : $result->deletedCount;
          $deletedBytes += $result->deletedBytes;
          foreach ($result->failures as $failure) {
            $failures[] = ['category' => $category, ...$failure];
          }
        } catch (Throwable $exception) {
          $failures[] = ['category' => $category, 'code' => 'execution_failed'];
          Log::warning('Combined maintenance cleanup category failed.', ['category' => $category, 'exception' => $exception::class]);
        }
      }

      return new MaintenanceCleanupResult($candidates, $candidateBytes, $deleted, $deletedBytes, $failures);
    } finally {
      try {
        app(SystemMaintenanceReports::class)->afterCleanup();
      } finally {
        $lock->release();
      }
    }
  }

  public function execute(string $category, ?int $actor = null, string $source = 'panel', bool $refreshReport = true): MaintenanceCleanupResult|SystemBackupCleanupResult
  {
    $work = fn () => $category === 'backups' ? app(SystemBackupCleanup::class)->run(force: true, refreshReport: $refreshReport) : app(MaintenanceCleanup::class)->run($category, refreshReport: $refreshReport);
    if (! JobSchema::ready() || ! app(JobRegistry::class)->get($category === 'backups' ? 'backups-cleanup' : 'cleanup-'.$category)) {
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
