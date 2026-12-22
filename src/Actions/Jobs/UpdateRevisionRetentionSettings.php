<?php

namespace WebBlocks\Cms\Actions\Jobs;

use WebBlocks\Cms\Support\Revisions\RevisionRetention;
use WebBlocks\Cms\Support\System\SystemSettings;

/** Limit changes become effective only after their explicitly confirmed maintenance pass. */
final class UpdateRevisionRetentionSettings
{
  public function execute(array $values): ?array
  {
    $current = app(SystemSettings::class)->maintenanceCleanupSettings();
    $changes = [];
    foreach (['page' => ['page_revision_mode', 'keep_latest_page_revisions', SystemSettings::CLEANUP_KEEP_LATEST_PAGE_REVISIONS],
      'shared_slot' => ['shared_slot_revision_mode', 'keep_latest_shared_slot_revisions', SystemSettings::CLEANUP_KEEP_LATEST_SHARED_SLOT_REVISIONS]] as $kind => [$modeField, $limitField, $limitKey]) {
      $modeKey = RevisionRetention::MODE_KEYS[$kind];
      $mode = $values[$modeKey] ?? $current[$modeField];
      $limit = (int) ($values[$limitKey] ?? $current[$limitField]);
      abort_if($current[$modeField] === RevisionRetention::COUNT && $mode !== RevisionRetention::COUNT, 409, __('webblocks-cms::revision-storage.policy_preview_required'));
      if ($mode === RevisionRetention::COUNT && ($current[$modeField] !== $mode || $current[$limitField] !== $limit)) {
        $changes[$kind] = $limit;
        unset($values[$modeKey], $values[$limitKey]);
      }
    }
    app(UpdateAutomationSettings::class)->maintenance($values);
    if ($changes === []) {
      return null;
    }

    return ['scope_type' => 'installation', 'owner_kind' => count($changes) === 2 ? 'both' : array_key_first($changes),
      'action' => 'activate', 'page_keep' => $changes['page'] ?? $current['keep_latest_page_revisions'],
      'shared_keep' => $changes['shared_slot'] ?? $current['keep_latest_shared_slot_revisions']];
  }
}
