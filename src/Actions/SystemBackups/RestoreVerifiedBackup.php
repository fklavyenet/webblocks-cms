<?php

namespace WebBlocks\Cms\Actions\SystemBackups;

use WebBlocks\Cms\Models\SystemBackup;
use WebBlocks\Cms\Support\System\BackupOperationException;
use WebBlocks\Cms\Support\System\BackupOperations;
use WebBlocks\Cms\Support\System\BackupRestoreResult;
use WebBlocks\Cms\Support\System\SystemBackupManager;
use WebBlocks\Cms\Support\System\SystemBackupRestoreManager;

/** Verified whole-installation recovery, distinct from content authoring. */
final class RestoreVerifiedBackup
{
  public function execute(SystemBackup $backup, string $checksum, ?int $actor, SystemBackupRestoreManager $restores, string $identityMode = 'recover'): BackupRestoreResult
  {
    return app(BackupOperations::class)->run(function () use ($backup, $checksum, $actor, $restores, $identityMode): BackupRestoreResult {
      $backup->refresh();
      $resolution = app(SystemBackupManager::class)->archiveResolution($backup);
      if (! $resolution->isAvailable() || ! hash_equals($checksum, hash_file('sha256', $resolution->absolutePath))) {
        throw new BackupOperationException(__('webblocks-cms::admin-feedback.backup_archive.archive_changed'));
      }

      // The native engine re-enters this same lease, validates the archive,
      // creates a safety backup and retains its normal restore history.
      return $restores->restoreFromBackup($backup, $actor, $identityMode);
    });
  }
}
