<?php

namespace WebBlocks\Cms\Support\System;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;
use Throwable;
use WebBlocks\Cms\Models\SystemBackup;

/** Count-only decisions shared by creation, API and CLI diagnostics. */
final class BackupRetentionPlan
{
  public function __construct(
    private readonly SystemBackupArchiveResolver $resolver,
    private readonly BackupRestoreArchiveInspector $inspector,
  ) {}

  public function overview(bool $verifyArchives = true, array $newestPaths = []): array
  {
    $state = app(MaintenanceCleanupState::class)->overview();
    $ready = BackupRetentionSchema::ready() && $state['ready'];
    $rows = Schema::hasTable('wbcms_system_backups') ? $this->ordered($newestPaths)->get() : collect();
    $keep = app(CountRetentionSettings::class)->backups();
    $position = 0;
    $keptPaths = [];
    $items = $paths = $physicalArchives = [];
    $validation = app(BackupArchiveValidation::class);
    $records = $validation->records($rows->modelKeys());
    $pending = [];
    foreach ($rows as $backup) {
      $reason = ! $ready ? 'schema_missing' : ($backup->isRunning() ? 'running' : 'eligible');
      $bytes = 0;
      try {
        $resolution = $this->resolver->resolveForRetention($backup);
        $path = $resolution->absolutePath;
        if ($path !== null && is_file($path)) {
          $bytes = (int) filesize($path);
          $paths[$backup->id] = $path;
          $physicalArchives[$backup->id] = ['path' => $path, 'bytes' => $bytes];
        }
        if ($ready && $backup->isSuccessful()) {
          $reason = 'eligible';
          if ($position < $keep && $resolution->isAvailable() && ! isset($keptPaths[$path])) {
            $status = $validation->status($records->get($backup->id), $path);
            if ($verifyArchives) {
              $this->inspector->inspect($path);
              $status = 'valid';
            }
            if ($status === 'valid') {
              $position++;
              $keptPaths[$path] = true;
              $reason = 'minimum_count';
            } elseif ($status === 'pending') {
              $pending[$backup->id] = true;
            }
          }
        }
      } catch (Throwable) {
        // Invalid archives cannot displace usable restore points. Paths are
        // checked again by deletion under the operation lease.
      }
      $items[] = ['id' => (int) $backup->id, 'reason' => $reason, 'expires_at' => null, 'bytes' => $bytes];
    }
    if ($pending !== []) {
      foreach ($items as &$item) {
        if ($item['reason'] === 'eligible') {
          $item['reason'] = 'validation_pending';
        }
      }
      unset($item);
    }
    $retainedPaths = [];
    foreach ($items as $item) {
      if ($item['reason'] !== 'eligible' && isset($paths[$item['id']])) {
        $retainedPaths[$paths[$item['id']]] = true;
      }
    }
    $files = [];
    foreach ($items as $item) {
      $path = $paths[$item['id']] ?? null;
      if ($item['reason'] === 'eligible' && $path !== null && ! isset($retainedPaths[$path])) {
        $files[$path] = $item['bytes'];
      }
    }
    $eligible = array_sum($files);
    $measurement = app(StorageUsageReport::class)->backups();

    return ['ready' => $ready, 'validation_pending' => count($pending), 'last_run' => $state['categories']['backups'] ?? null, 'items' => array_reverse($items),
      'reason_summary' => $this->reasonSummary($items, $physicalArchives, $measurement), 'storage' => [
        'status' => $measurement['status'], 'total_bytes' => $measurement['bytes'], 'protected_bytes' => 0,
        'eligible_bytes' => $eligible, 'after_cleanup_bytes' => max(0, $measurement['bytes'] - $eligible),
        'budget_bytes' => null, 'over_budget_bytes' => 0, 'remaining_over_budget_bytes' => 0, 'budget_status' => 'unset',
      ]];
  }

  private function ordered(array $newestPaths): Builder
  {
    $query = SystemBackup::query();
    if ($newestPaths !== []) {
      $paths = array_reverse(array_values(array_unique($newestPaths)));
      $when = [];
      foreach ($paths as $rank => $path) {
        $when[] = 'WHEN archive_path = ? THEN '.$rank;
      }
      // A just-completed reserved row may have an older ID or a clock tie.
      // Archive paths survive SQL restore even when row IDs are reassigned.
      $query->orderByRaw('CASE '.implode(' ', $when).' ELSE '.count($paths).' END', $paths);
    }

    return $query->orderByRaw('COALESCE(finished_at, created_at) DESC')->orderByDesc('id');
  }

  private function reasonSummary(array $items, array $archives, array $measurement): array
  {
    // Attribute shared physical files to one determining reason, strongest first.
    $groups = [];
    foreach (['schema_missing', 'running', 'minimum_count', 'validation_pending', 'eligible'] as $reason) {
      $groups[$reason] = ['reason' => $reason, 'record_count' => 0, 'file_count' => 0, 'bytes' => 0];
    }
    $byReason = [];
    foreach ($items as $item) {
      $groups[$item['reason']]['record_count']++;
      if (isset($archives[$item['id']])) {
        $byReason[$item['reason']][] = $archives[$item['id']];
      }
    }
    $seen = [];
    foreach ($groups as $reason => &$group) {
      foreach ($byReason[$reason] ?? [] as $archive) {
        if (! isset($seen[$archive['path']])) {
          $seen[$archive['path']] = true;
          $group['file_count']++;
          $group['bytes'] += $archive['bytes'];
        }
      }
    }
    unset($group);
    $knownBytes = array_sum(array_column($groups, 'bytes'));
    $complete = in_array($measurement['status'], ['available', 'missing'], true)
      && $measurement['files'] >= count($seen) && $measurement['bytes'] >= $knownBytes;

    return [
      'status' => $complete ? $measurement['status'] : ($measurement['status'] === 'unavailable' ? 'unavailable' : 'partial'),
      'groups' => array_values(array_filter($groups, fn ($group) => $group['record_count'] > 0)),
      'record_count' => count($items),
      'file_count' => $complete ? $measurement['files'] : null,
      'bytes' => $complete ? $measurement['bytes'] : null,
      'other_files' => ['file_count' => $complete ? $measurement['files'] - count($seen) : null, 'bytes' => $complete ? $measurement['bytes'] - $knownBytes : null],
    ];
  }
}
