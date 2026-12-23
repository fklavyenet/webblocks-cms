<?php

namespace WebBlocks\Cms\Support\System;

use Illuminate\Validation\Rule;
use WebBlocks\Cms\Support\Revisions\RevisionRetention;

final class CleanupSettingsFields
{
  private const MAINTENANCE = [
    'asset_revision_days' => [SystemSettings::CLEANUP_ASSET_REVISION_DAYS, 3650],
    'keep_latest_asset_revisions' => [SystemSettings::CLEANUP_KEEP_LATEST_ASSET_REVISIONS, 1000],
    'page_revision_days' => [SystemSettings::CLEANUP_PAGE_REVISION_DAYS, 3650],
    'keep_latest_page_revisions' => [SystemSettings::CLEANUP_KEEP_LATEST_PAGE_REVISIONS, 1000],
    'shared_slot_revision_days' => [SystemSettings::CLEANUP_SHARED_SLOT_REVISION_DAYS, 3650],
    'keep_latest_shared_slot_revisions' => [SystemSettings::CLEANUP_KEEP_LATEST_SHARED_SLOT_REVISIONS, 1000],
  ];

  private const BACKUPS = [
    'enabled' => [SystemSettings::BACKUP_CLEANUP_ENABLED, null],
    'pre_update_days' => [SystemSettings::BACKUP_CLEANUP_PRE_UPDATE_DAYS, 3650],
    'keep_latest_pre_update' => [SystemSettings::BACKUP_CLEANUP_KEEP_LATEST_PRE_UPDATE, 100],
    'restore_safety_days' => [SystemSettings::BACKUP_CLEANUP_RESTORE_SAFETY_DAYS, 3650],
    'content_apply_days' => [SystemSettings::BACKUP_CLEANUP_CONTENT_APPLY_DAYS, 3650],
  ];

  public static function maintenanceRules(): array
  {
    return [
      'page_revision_mode' => ['sometimes', 'required', Rule::in([RevisionRetention::COUNT, RevisionRetention::LEGACY])],
      'shared_slot_revision_mode' => ['sometimes', 'required', Rule::in([RevisionRetention::COUNT, RevisionRetention::LEGACY])],
      'automatic' => ['sometimes', 'array:'.implode(',', array_keys(SystemSettings::CLEANUP_AUTOMATIC_KEYS))],
      'automatic.*' => ['required', 'boolean'],
      // Accepted for older clients, but no longer controls the runtime.
      'temporary_workspace_hours' => ['sometimes', 'integer', 'min:1', 'max:8760'],
      ...self::rules(self::MAINTENANCE),
    ];
  }

  public static function backupRules(string $prefix = ''): array
  {
    return self::rules(self::BACKUPS, $prefix);
  }

  public static function maintenancePayload(array $input): array
  {
    if (array_key_exists('revision_count', $input)) {
      return [CountRetentionSettings::REVISIONS => $input['revision_count']];
    }
    $values = self::payload(self::MAINTENANCE, $input);
    foreach (['page' => 'page_revision_mode', 'shared_slot' => 'shared_slot_revision_mode'] as $kind => $field) {
      if (array_key_exists($field, $input)) {
        $values[RevisionRetention::MODE_KEYS[$kind]] = $input[$field];
      }
    }
    foreach ($input['automatic'] ?? [] as $category => $enabled) {
      if (in_array($category, MaintenanceCleanup::DISPOSABLE, true)) {
        continue;
      }
      $values[SystemSettings::CLEANUP_AUTOMATIC_KEYS[$category]] = $enabled;
    }

    return $values;
  }

  public static function backupPayload(array $input, string $prefix = ''): array
  {
    if (array_key_exists('backup_count', $input)) {
      return [CountRetentionSettings::BACKUPS => $input['backup_count']];
    }

    return BackupRetentionSettings::payload($input) + self::payload(self::BACKUPS, $input, $prefix);
  }

  private static function rules(array $fields, string $prefix = ''): array
  {
    $rules = [];
    foreach ($fields as $field => [, $max]) {
      $rules[$prefix.$field] = $max === null ? ['required', 'boolean'] : ['required', 'integer', 'min:1', 'max:'.$max];
    }

    return $rules;
  }

  private static function payload(array $fields, array $input, string $prefix = ''): array
  {
    $values = [];
    foreach ($fields as $field => [$setting]) {
      $values[$setting] = $input[$prefix.$field];
    }

    return $values;
  }
}
