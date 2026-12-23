<?php

namespace WebBlocks\Cms\Support\System;

final class CountRetentionSettings
{
  public const BACKUPS = 'system.retained_backup_count';

  public const REVISIONS = 'system.retained_revision_count';

  public function backups(): int
  {
    $settings = app(SystemSettings::class);

    return $this->bounded($settings->get(self::BACKUPS, $settings->get(SystemSettings::BACKUP_CLEANUP_KEEP_LATEST_PRE_UPDATE, 3)));
  }

  public function revisions(): int
  {
    $settings = app(SystemSettings::class);
    $previous = max((int) $settings->get(SystemSettings::CLEANUP_KEEP_LATEST_PAGE_REVISIONS, 3), (int) $settings->get(SystemSettings::CLEANUP_KEEP_LATEST_SHARED_SLOT_REVISIONS, 3));

    return $this->bounded($settings->get(self::REVISIONS, $previous));
  }

  private function bounded(mixed $value): int
  {
    return max(1, min(1000, filter_var($value, FILTER_VALIDATE_INT) === false ? 3 : (int) $value));
  }
}
