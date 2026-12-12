<?php

namespace WebBlocks\Cms\Support\Media;

/** Host-neutral defaults for installations sharing a private deployment group. */
final class MediaStoragePermissions
{
  public static function configure(): void
  {
    if (! config('webblocks-cms.media.shared_group_writes', false)) {
      return;
    }
    $disk = config('filesystems.disks.public');
    if (! is_array($disk) || ($disk['driver'] ?? null) !== 'local') {
      return;
    }

    // Public is a serving policy, not permission for unrelated Unix accounts.
    // Setgid retains the host's group; never assume a user or change ownership.
    $disk['permissions'] = array_replace_recursive([
      'file' => ['public' => 0660],
      'dir' => ['public' => 02770],
    ], (array) ($disk['permissions'] ?? []));
    config(['filesystems.disks.public' => $disk]);
  }
}
