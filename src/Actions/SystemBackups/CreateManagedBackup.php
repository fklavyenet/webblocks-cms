<?php

namespace WebBlocks\Cms\Actions\SystemBackups;

use WebBlocks\Cms\Models\SystemBackup;
use WebBlocks\Cms\Support\System\SystemBackupManager;

final class CreateManagedBackup
{
  public function execute(array $values, ?int $actorId = null): SystemBackup
  {
    return app(SystemBackupManager::class)->createManagedManualBackup($this->retention($values), $actorId);
  }

  public function retention(array $values): array
  {
    // Legacy request fields remain accepted, but no archive opts out of the count.
    return ['is_protected' => false, 'retention_mode' => 'policy', 'expires_at' => null];
  }
}
