<?php

namespace WebBlocks\Cms\Support\System;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use WebBlocks\Cms\Models\JobRun;
use WebBlocks\Cms\Models\Media;
use WebBlocks\Cms\Support\Jobs\JobRunner;
use WebBlocks\Cms\Support\Jobs\JobSchema;
use WebBlocks\Cms\Support\Media\MediaTransformService;

/** Runtime-owned housekeeping. Never runs backup or revision retention jobs. */
final class DisposableCleanup
{
  public const VARIANT_GRACE_SECONDS = 86400;

  private const WRITE_ACTIONS = ['store', 'update', 'destroy', 'create', 'save', 'replace', 'upload', 'fetch',
    'move', 'copy', 'duplicate', 'publish', 'unpublish', 'archive', 'restore', 'apply', 'install',
    'uninstall', 'enable', 'disable', 'reorder', 'sync', 'import', 'export'];

  public function afterResponse(Request $request, Response $response): void
  {
    $name = $request->route()?->getName() ?? '';
    $action = substr(strrchr($name, '.') ?: '', 1);
    if ($request->isMethodSafe() || $response->getStatusCode() >= 400
      || (! str_starts_with($name, 'admin.') && ! str_starts_with($name, 'internal-content-api.'))
      || ! in_array($action, self::WRITE_ACTIONS, true)
      || preg_match('/(?:^|\.)(?:jobs|(?:backup-)?cleanup|health|reports|preview|inspect|sample|probe)(?:\.|$)/', $name)) {
      return;
    }
    $this->advance();
  }

  public function advance(): void
  {
    try {
      if (app()->isDownForMaintenance() || DB::transactionLevel() !== 0 || ! JobSchema::ready()) {
        return;
      }
      $runner = app(JobRunner::class);
      foreach (MaintenanceCleanup::DISPOSABLE as $category) {
        $key = 'cleanup-'.$category;
        $latest = JobRun::query()->where('job_key', $key)->latest('id')->first();
        if ($latest && ($latest->lease_until?->isFuture() || ($latest->progress_at ?? $latest->created_at)->gt(now()->subMinute()))) {
          continue;
        }
        $run = $runner->request($key, source: 'system');
        $runner->advance($run, 'http', 1);
        $boundary = JobRun::query()->where('job_key', $key)->latest('id')->skip(19)->value('id');
        if ($boundary) {
          JobRun::query()->where('job_key', $key)->where('id', '<', $boundary)
            ->whereIn('state', ['complete', 'failed', 'cancelled'])->limit(20)->get()->each->delete();
        }
      }
    } catch (\Throwable $exception) {
      // Housekeeping cannot change the outcome of an already committed action.
      Log::warning('Automatic disposable cleanup unavailable.', ['exception' => $exception::class]);
    }
  }

  public function step(JobRun $run, int $seconds): array
  {
    $category = substr($run->job_key, 8);
    $state = app(MaintenanceCleanupState::class);
    if (! in_array($category, MaintenanceCleanup::DISPOSABLE, true) || ! $state->ready()) {
      return ['state' => 'failed', 'reason' => 'schema_missing'];
    }
    $deferred = false;
    try {
      $deadline = microtime(true) + max(1, min(5, $seconds));
      if ($category === MaintenanceCleanup::TEMPORARY_WORKSPACES) {
        $batch = app(TemporaryWorkspaceCleanup::class)->batch((int) $run->cursor, $deadline);
        $result = $batch['result'];
        $cursor = $batch['cursor'];
        $complete = $batch['complete'];
        $deferred = $batch['deferred'] ?? false;
      } else {
        $mediaBatch = Media::query()->where('kind', Media::KIND_IMAGE)->where('id', '>', (int) $run->cursor)->orderBy('id')->limit(25)->get();
        $cursor = (int) $run->cursor;
        $deleted = $bytes = 0;
        $failures = [];
        foreach ($mediaBatch as $media) {
          if (microtime(true) >= $deadline) {
            break;
          }
          try {
            $outcome = app(MediaTransformService::class)->pruneWithResult($media, self::VARIANT_GRACE_SECONDS);
            if ($outcome['busy'] ?? false) {
              $deferred = true;
              break;
            }
            $deleted += $outcome['deleted'];
            $bytes += $outcome['bytes'];
            $failures = [...$failures, ...$outcome['failures']];
          } catch (\Throwable) {
            $failures[] = ['code' => 'delete_failed'];
          }
          $cursor = $media->id;
        }
        $result = new MaintenanceCleanupResult($deleted, $bytes, $deleted, $bytes, $failures);
        $complete = $mediaBatch->isEmpty();
      }
    } catch (\Throwable) {
      $result = new MaintenanceCleanupResult(0, 0, failures: [['code' => 'failed']]);
      $cursor = (int) $run->cursor;
      $complete = true;
    }
    if (! $deferred || $result->deletedCount > 0 || $result->failures !== []) {
      $state->start($category, 'scheduled');
      $state->finish($category, $result);
    }
    if ($result->deletedCount > 0 || $result->failures !== []) {
      app(SystemMaintenanceReports::class)->invalidate();
    }

    $failed = $result->failures !== [] || $run->reason === 'delete_failed';

    return ['state' => $complete ? ($failed ? 'failed' : 'complete') : 'running',
      'reason' => $failed ? 'delete_failed' : ($deferred ? 'busy' : null),
      'cursor' => $cursor, 'processed' => (int) $run->processed + $result->deletedCount];
  }
}
