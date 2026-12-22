<?php

namespace WebBlocks\Cms\Support\System;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;
use WebBlocks\Cms\Models\SystemBackup;
use WebBlocks\Cms\Models\SystemBackupRestore;
use WebBlocks\Cms\Support\Installation\InstallationRestoreContext;

class SystemBackupRestoreManager
{
  public function __construct(
    private readonly SystemBackupManager $systemBackupManager,
    private readonly BackupRestoreArchiveInspector $archiveInspector,
    private readonly BackupRestoreArchiveExtractor $archiveExtractor,
    private readonly DatabaseRestoreRunner $databaseRestoreRunner,
    private readonly SystemBackupRestoreMaintenanceRunner $maintenanceRunner,
  ) {}

  public function describeRestoreSource(string $reference): array
  {
    $target = $this->resolveRestoreSource($reference);
    $inspection = $this->archiveInspector->inspect(
      $this->systemBackupManager->archiveDisk()->path($target['archive_path'])
    );

    return $target + [
      'inspection' => $inspection,
      'backup_summary' => [
        'created_at' => (string) ($inspection->manifest['created_at'] ?? 'unknown'),
        'backup_id' => $inspection->manifest['backup_id'] ?? null,
        'backup_type' => $inspection->manifest['backup_type'] ?? null,
        'app_version' => $inspection->manifest['app_version'] ?? null,
        'restored_parts' => $inspection->restoredParts(),
        'source_backup_status' => $target['backup']?->status,
      ],
    ];
  }

  public function restoreReference(string $reference, ?int $triggeredByUserId = null, string $identityMode = 'recover'): BackupRestoreResult
  {
    $target = $this->resolveRestoreSource($reference);

    $target['identity_mode'] = $identityMode;

    return $this->restoreTarget($target, $triggeredByUserId);
  }

  public function restoreFromBackup(SystemBackup $backup, ?int $triggeredByUserId = null, string $identityMode = 'recover'): BackupRestoreResult
  {
    if (! $backup->isSuccessful() || $backup->archive_path === null) {
      throw new RuntimeException(__('webblocks-cms::admin-feedback.backup_archive.restore_incomplete'));
    }

    $this->systemBackupManager->assertValidArchiveRelativePath($backup->archive_path);

    return $this->restoreTarget([
      'backup' => $backup,
      'identity_mode' => $identityMode,
      'archive_disk' => SystemBackupManager::ARCHIVE_DISK,
      'archive_path' => $backup->archive_path,
      'archive_filename' => $backup->archive_filename ?? basename((string) $backup->archive_path),
      'display_name' => 'backup #'.$backup->id.' ('.$backup->archive_filename.')',
    ], $triggeredByUserId);
  }

  public function latestRestoresForBackup(SystemBackup $backup, int $limit = 10)
  {
    if (! $this->hasRestoreTable()) {
      return collect();
    }

    return SystemBackupRestore::query()
      ->with(['triggeredBy', 'safetyBackup'])
      ->where('source_backup_id', $backup->id)
      ->latest()
      ->limit($limit)
      ->get();
  }

  private function restoreTarget(array $target, ?int $triggeredByUserId): BackupRestoreResult
  {
    return app(BackupOperations::class)->run(fn () => $this->restoreUnderLease($target, $triggeredByUserId));
  }

  private function restoreUnderLease(array $target, ?int $triggeredByUserId): BackupRestoreResult
  {
    $startedAt = now();
    $output = [];
    $temporaryDirectory = storage_path('app/temp/system-backup-restores/'.$startedAt->format('YmdHis').'-'.Str::lower(Str::random(8)));
    $extractedDirectory = $temporaryDirectory.'/archive';
    $sourceBackup = $target['backup'];
    $archiveDisk = $target['archive_disk'];
    $archivePath = $target['archive_path'];
    $archiveFilename = $target['archive_filename'];
    $displayName = $target['display_name'];
    $restoreRecord = null;

    File::ensureDirectoryExists($temporaryDirectory);

    try {
      $output[] = 'Preparing restore from '.$displayName.'.';

      $disk = $this->systemBackupManager->archiveDisk();
      $resolvedArchivePath = $disk->path($archivePath);
      $inspection = $this->archiveInspector->inspect($resolvedArchivePath);
      $output[] = 'Archive validation passed.';
      $sourceChecksum = hash_file('sha256', $resolvedArchivePath);
      if (! is_string($sourceChecksum)) {
        throw new RuntimeException(__('webblocks-cms::admin-feedback.backup_archive.archive_changed'));
      }
      if ($sourceBackup && Schema::hasTable(BackupArchiveValidation::TABLE)) {
        $expectedChecksum = app(BackupArchiveValidation::class)->records([$sourceBackup->id])->get($sourceBackup->id)?->sha256;
        if (is_string($expectedChecksum) && ! hash_equals($expectedChecksum, $sourceChecksum)) {
          throw new RuntimeException(__('webblocks-cms::admin-feedback.backup_archive.archive_changed'));
        }
      }
      $identityRecovery = app(InstallationRestoreContext::class);
      $identityContext = $identityRecovery->prepare($target['identity_mode'] ?? 'recover', $sourceChecksum, $inspection->manifest['installation_id'] ?? null);

      // Restores consume the existing listed archive directly. The only new archive
      // expected in this flow is the mandatory pre-restore safety backup.
      $safetyBackup = $this->systemBackupManager->createRestoreSafetyBackup(
        $triggeredByUserId,
        'Pre-restore safety backup before restoring '.$archiveFilename,
      );

      $output[] = 'Created pre-restore safety backup #'.$safetyBackup->id.' ('.$safetyBackup->archive_filename.').';

      $this->archiveExtractor->extractTo($resolvedArchivePath, $extractedDirectory);
      $output[] = 'Archive extracted to temporary restore workspace.';

      $currentChecksum = hash_file('sha256', $resolvedArchivePath);
      if (! is_string($currentChecksum) || ! hash_equals($identityContext->source_checksum, $currentChecksum)) {
        throw new RuntimeException(__('webblocks-cms::admin-feedback.backup_archive.archive_changed'));
      }
      $identityRecovery->importing($identityContext, (string) $safetyBackup->archive_path);
      $this->databaseRestoreRunner->restoreFrom($extractedDirectory.DIRECTORY_SEPARATOR.$inspection->databaseSqlPath, $output);
      $sourceBackup = $this->completeRestoredSourceRecord($inspection, $archivePath, $sourceBackup);

      if ($inspection->includesUploads && $inspection->uploadsRootPath !== null) {
        $this->restoreUploads(
          $extractedDirectory.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $inspection->uploadsRootPath),
          $temporaryDirectory,
          $output,
        );
      } else {
        $output[] = 'No uploads payload was present in this backup archive.';
      }

      if ($inspection->includesSitePublic && $inspection->sitePublicRootPath !== null) {
        $this->restoreDirectory(
          $extractedDirectory.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $inspection->sitePublicRootPath),
          public_path('site'),
          $temporaryDirectory.'/current-site-public-rollback',
          'Site public files restored to public/site.',
          $output,
        );
      } else {
        $output[] = 'No site public payload was present in this backup archive.';
      }

      $this->maintenanceRunner->run($output);
      $identityRecovery->finish($identityContext);
      $safetyBackup = $this->preserveSafetyBackupRecord($safetyBackup, false);

      $restoreRecord = $this->recordRestoreOutcome(
        status: SystemBackupRestore::STATUS_COMPLETED,
        sourceBackup: $sourceBackup,
        archiveDisk: $archiveDisk,
        archivePath: $archivePath,
        archiveFilename: $archiveFilename,
        safetyBackup: $safetyBackup,
        inspection: $inspection,
        startedAt: $startedAt,
        output: $output,
        triggeredByUserId: $triggeredByUserId,
      );

      $identityRecovery->completed($identityContext);

      return new BackupRestoreResult(
        sourceBackup: $sourceBackup,
        sourceArchivePath: $archivePath,
        sourceArchiveFilename: $archiveFilename,
        inspection: $inspection,
        safetyBackup: $safetyBackup,
        output: $output,
        restoreRecord: $restoreRecord,
      );
    } catch (Throwable $throwable) {
      if (isset($safetyBackup)) {
        try {
          $safetyBackup = $this->preserveSafetyBackupRecord($safetyBackup, true);
        } catch (Throwable) {
          // The full safety archive remains on disk even if the damaged SQL cannot record it.
        }
      }
      $sanitizedFailureDetail = $this->sanitizeFailureDetail($throwable->getMessage());
      $output[] = 'Restore failed: '.$sanitizedFailureDetail;

      $this->recordRestoreOutcome(
        status: SystemBackupRestore::STATUS_FAILED,
        sourceBackup: $sourceBackup,
        archiveDisk: $archiveDisk,
        archivePath: $archivePath,
        archiveFilename: $archiveFilename,
        safetyBackup: $safetyBackup ?? null,
        inspection: $inspection ?? null,
        startedAt: $startedAt,
        output: $output,
        triggeredByUserId: $triggeredByUserId,
        errorMessage: $sanitizedFailureDetail,
      );

      throw new RuntimeException($sanitizedFailureDetail, previous: $throwable);
    } finally {
      File::deleteDirectory($temporaryDirectory);
    }
  }

  private function preserveSafetyBackupRecord(SystemBackup $backup, bool $protected): SystemBackup
  {
    if (! Schema::hasTable('wbcms_system_backups')) {
      return $backup;
    }
    BackupRetentionSchema::migrate();
    $current = SystemBackup::query()->where('archive_disk', $backup->archive_disk)->where('archive_path', $backup->archive_path)->first();
    if ($current === null) {
      $attributes = $backup->only($backup->getFillable());
      $attributes['triggered_by_user_id'] = null;
      $attributes['is_protected'] = $protected;
      $current = SystemBackup::query()->create($attributes);
    } else {
      $current->update(['is_protected' => $protected]);
    }

    return $current;
  }

  private function resolveRestoreSource(string $reference): array
  {
    $backup = null;

    if (ctype_digit($reference)) {
      $backup = SystemBackup::query()->find((int) $reference);

      if ($backup instanceof SystemBackup) {
        if (! $backup->isSuccessful() || $backup->archive_path === null || $backup->archive_filename === null) {
          throw new RuntimeException(__('webblocks-cms::admin-feedback.backup_archive.restore_record_incomplete', ['id' => $backup->id]));
        }

        return [
          'backup' => $backup,
          'archive_disk' => SystemBackupManager::ARCHIVE_DISK,
          'archive_path' => $backup->archive_path,
          'archive_filename' => $backup->archive_filename,
          'display_name' => 'backup #'.$backup->id.' ('.$backup->archive_filename.')',
        ];
      }
    }

    $this->systemBackupManager->assertValidArchiveRelativePath($reference);

    if (! $this->systemBackupManager->archiveDisk()->exists($reference)) {
      throw new RuntimeException(__('webblocks-cms::admin-feedback.backup_archive.restore_reference_missing', ['reference' => $reference]));
    }

    $backup = SystemBackup::query()
      ->where('archive_disk', SystemBackupManager::ARCHIVE_DISK)
      ->where('archive_path', $reference)
      ->first();

    return [
      'backup' => $backup,
      'archive_disk' => SystemBackupManager::ARCHIVE_DISK,
      'archive_path' => $reference,
      'archive_filename' => $backup?->archive_filename ?? basename($reference),
      'display_name' => $backup instanceof SystemBackup
        ? 'backup #'.$backup->id.' ('.$backup->archive_filename.')'
        : 'archive '.$reference,
    ];
  }

  /**
   * New dumps contain their own in-progress row. Only the matching row in the
   * restored database can inherit completion from the archive just inspected.
   */
  private function completeRestoredSourceRecord(BackupRestoreInspection $inspection, string $archivePath, ?SystemBackup $source): ?SystemBackup
  {
    $id = $inspection->manifest['backup_id'] ?? null;
    $filename = $inspection->manifest['archive_filename'] ?? null;
    if (! is_int($id) || ! is_string($filename) || ! preg_match(SystemBackupManager::GENERATED_ARCHIVE_PATTERN, $filename)
      || ! Schema::hasTable('wbcms_system_backups')) {
      return $source;
    }

    $restored = SystemBackup::query()->whereKey($id)
      ->where('status', SystemBackup::STATUS_RUNNING)->whereNotNull('started_at')->whereNull('finished_at')
      ->where('archive_disk', SystemBackupManager::ARCHIVE_DISK)->where('archive_path', $filename)
      ->where('archive_filename', $filename)->first();
    if ($restored === null) {
      return $source;
    }

    $sameSource = $source && $source->id === $id && $source->archive_filename === $filename && $source->isSuccessful();
    $message = __('webblocks-cms::backup-retention.restored_source');
    $restored->update([
      'status' => SystemBackup::STATUS_COMPLETED,
      'archive_path' => $archivePath,
      'archive_filename' => basename($archivePath),
      'archive_size_bytes' => $this->systemBackupManager->archiveDisk()->size($archivePath),
      'finished_at' => $sameSource ? ($source->finished_at ?? $restored->started_at) : $restored->started_at,
      'duration_ms' => $sameSource ? $source->duration_ms : null,
      'summary' => $sameSource ? ($source->summary ?? $message) : $message,
      'output' => $sameSource ? ($source->output ?? $message) : $message,
      'error_message' => null,
    ]);

    return $restored;
  }

  private function restoreUploads(string $sourceDirectory, string $temporaryDirectory, array &$output): void
  {
    if (! File::isDirectory($sourceDirectory)) {
      throw new RuntimeException(__('webblocks-cms::admin-feedback.backup_archive.restore_extracted_uploads_missing'));
    }

    $targetDirectory = (string) config('filesystems.disks.public.root');
    $rollbackDirectory = $temporaryDirectory.'/current-public-rollback';
    $hadExistingTarget = File::isDirectory($targetDirectory);

    File::ensureDirectoryExists(dirname($targetDirectory));

    if ($hadExistingTarget) {
      $this->moveDirectory($targetDirectory, $rollbackDirectory);
    }

    try {
      $this->moveDirectory($sourceDirectory, $targetDirectory);
      $output[] = 'Uploads restored to storage/app/public.';

      if ($hadExistingTarget) {
        File::deleteDirectory($rollbackDirectory);
      }
    } catch (Throwable $throwable) {
      File::deleteDirectory($targetDirectory);

      if ($hadExistingTarget && File::isDirectory($rollbackDirectory)) {
        $this->moveDirectory($rollbackDirectory, $targetDirectory);
      }

      throw $throwable;
    }
  }

  private function restoreDirectory(string $sourceDirectory, string $targetDirectory, string $rollbackDirectory, string $successMessage, array &$output): void
  {
    if (! File::isDirectory($sourceDirectory)) {
      throw new RuntimeException(__('webblocks-cms::admin-feedback.backup_archive.restore_extracted_directory_missing'));
    }

    $hadExistingTarget = File::isDirectory($targetDirectory);
    File::ensureDirectoryExists(dirname($targetDirectory));

    if ($hadExistingTarget) {
      $this->moveDirectory($targetDirectory, $rollbackDirectory);
    }

    try {
      $this->moveDirectory($sourceDirectory, $targetDirectory);
      $output[] = $successMessage;
      if ($hadExistingTarget) {
        File::deleteDirectory($rollbackDirectory);
      }
    } catch (Throwable $throwable) {
      File::deleteDirectory($targetDirectory);
      if ($hadExistingTarget && File::isDirectory($rollbackDirectory)) {
        $this->moveDirectory($rollbackDirectory, $targetDirectory);
      }
      throw $throwable;
    }
  }

  private function moveDirectory(string $from, string $to): void
  {
    if (@rename($from, $to)) {
      return;
    }

    if (! File::copyDirectory($from, $to)) {
      throw new RuntimeException('Directory move failed from '.$from.' to '.$to.'.');
    }

    File::deleteDirectory($from);
  }

  private function recordRestoreOutcome(
    string $status,
    ?SystemBackup $sourceBackup,
    string $archiveDisk,
    string $archivePath,
    string $archiveFilename,
    ?SystemBackup $safetyBackup,
    ?BackupRestoreInspection $inspection,
    $startedAt,
    array $output,
    ?int $triggeredByUserId,
    ?string $errorMessage = null,
  ): ?SystemBackupRestore {
    if (! $this->hasRestoreTable()) {
      return null;
    }

    $resolvedSourceBackupId = $this->resolveRestoredBackupReferenceId($sourceBackup);
    $resolvedSafetyBackupId = $this->resolveRestoredBackupReferenceId($safetyBackup);
    $finishedAt = now();

    return SystemBackupRestore::query()->create([
      'source_backup_id' => $resolvedSourceBackupId,
      'source_archive_disk' => $archiveDisk,
      'source_archive_path' => $archivePath,
      'source_archive_filename' => $archiveFilename,
      'safety_backup_id' => $resolvedSafetyBackupId,
      'status' => $status,
      'restored_parts' => $inspection?->restoredParts() ?? [],
      'manifest' => $inspection?->manifest,
      'started_at' => $startedAt,
      'finished_at' => $finishedAt,
      'duration_ms' => $startedAt->diffInMilliseconds($finishedAt),
      'summary' => $status === SystemBackupRestore::STATUS_COMPLETED
        ? 'Restore completed from '.$archiveFilename.'.'
        : 'Restore failed for '.$archiveFilename.'.',
      'output' => implode(PHP_EOL, $output),
      'error_message' => $errorMessage,
      'triggered_by_user_id' => $triggeredByUserId,
    ]);
  }

  private function hasRestoreTable(): bool
  {
    return Schema::hasTable('wbcms_system_backup_restores');
  }

  private function resolveRestoredBackupReferenceId(?SystemBackup $backup): ?int
  {
    if (! $backup instanceof SystemBackup || ! $backup->getKey()) {
      return null;
    }

    if (! Schema::hasTable('wbcms_system_backups')) {
      return null;
    }

    return SystemBackup::query()->whereKey($backup->getKey())->where('archive_path', $backup->archive_path)->exists()
      ? $backup->getKey()
      : null;
  }

  private function sanitizeFailureDetail(string $message): string
  {
    $sanitized = preg_replace('/([?&](?:password|passwd|pwd|token|api[_-]?key|secret)=)[^&\s]+/i', '$1[redacted]', $message) ?? $message;
    $sanitized = preg_replace('/\b(password|passwd|pwd|token|api[_-]?key|secret)=\S+/i', '$1=[redacted]', $sanitized) ?? $sanitized;
    $sanitized = preg_replace('/--defaults-extra-file=\S+/i', '--defaults-extra-file=[redacted]', $sanitized) ?? $sanitized;
    $sanitized = preg_replace('/\b([A-Z_]*(?:PASSWORD|TOKEN|SECRET|APP_KEY))=[^\s]+/i', '$1=[redacted]', $sanitized) ?? $sanitized;
    $sanitized = str_replace(storage_path(), '[storage_path]', $sanitized);
    $sanitized = str_replace(base_path(), '[base_path]', $sanitized);

    return trim($sanitized) !== '' ? $sanitized : 'Restore failed for an unknown reason.';
  }
}
