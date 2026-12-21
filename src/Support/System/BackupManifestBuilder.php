<?php

namespace WebBlocks\Cms\Support\System;

use WebBlocks\Cms\Models\SystemBackup;
use WebBlocks\Cms\Support\Installation\InstallationIdentityRepository;
use WebBlocks\Cms\Support\WebBlocks;

class BackupManifestBuilder
{
  public function build(SystemBackup $backup, array $databaseMeta, string $archiveFilename): array
  {
    return [
      'product' => SystemBackupArchivePackage::PRODUCT,
      'package_type' => SystemBackupArchivePackage::PACKAGE_TYPE,
      'feature_version' => SystemBackupArchivePackage::FEATURE_VERSION,
      'format_version' => SystemBackupArchivePackage::FORMAT_VERSION,
      'app_name' => config('app.name'),
      'app_version' => WebBlocks::version(),
      'installation_id' => app(InstallationIdentityRepository::class)->id(),
      'backup_id' => $backup->id,
      'backup_type' => $backup->type,
      'created_at' => $backup->started_at?->toIso8601String(),
      'db_driver' => $databaseMeta['driver'] ?? config('database.default'),
      'database_dump_strategy' => $databaseMeta['strategy'] ?? 'unknown',
      'included_parts' => [
        'database' => $backup->includes_database,
        'uploads' => $backup->includes_uploads,
        'site_public' => true,
      ],
      'uploads_root' => 'storage/app/public',
      'excluded_upload_paths' => ['media/transforms/'],
      'site_public_root' => 'public/site',
      'archive_format' => 'zip',
      'archive_filename' => $archiveFilename,
    ];
  }
}
