<?php

namespace WebBlocks\Cms\Support\Media;

use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** Exercises the configured storage adapter, without reading application secrets. */
final class MediaWriteCheck
{
  public function run(bool $sharedGroup = false): void
  {
    if ($sharedGroup && (! config('webblocks-cms.media.shared_group_writes', false)
      || config('filesystems.disks.public.driver') !== 'local')) {
      throw new RuntimeException('shared_group_policy_unavailable');
    }
    $disk = Storage::disk('public');
    $path = 'media/transforms/.webblocks-write-probe-'.bin2hex(random_bytes(12));
    try {
      foreach (['first', 'later'] as $name) {
        $bytes = random_bytes(32);
        if (! $disk->put($path.'/'.$name.'/probe', $bytes) || $disk->get($path.'/'.$name.'/probe') !== $bytes) {
          throw new RuntimeException('media_write_failed');
        }
        if ($sharedGroup) {
          foreach ([$path, $path.'/'.$name] as $directory) {
            $mode = fileperms($disk->path($directory));
            if (($mode & 0070) !== 0070 || ($mode & 0002) !== 0
              || (PHP_OS_FAMILY === 'Linux' && ($mode & 02000) !== 02000)) {
              throw new RuntimeException('media_group_write_failed');
            }
          }
          if ((fileperms($disk->path($path.'/'.$name.'/probe')) & 0060) !== 0060
            || (fileperms($disk->path($path.'/'.$name.'/probe')) & 0002) !== 0) {
            throw new RuntimeException('media_group_write_failed');
          }
        }
      }
    } finally {
      if (! $disk->deleteDirectory($path)) {
        throw new RuntimeException('media_probe_cleanup_failed');
      }
    }
  }
}
