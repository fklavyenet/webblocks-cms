<?php

namespace WebBlocks\Cms\Support\System\Updates;

/** Conservative dependency-copy budget; native backup validation remains separate. */
final class DependencyDiskSpace
{
  public static function assertAvailable(string $root): void
  {
    $bytes = 0;
    foreach (['vendor', 'bootstrap/cache'] as $directory) {
      if (! is_dir($root.'/'.$directory)) {
        continue;
      }
      foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root.'/'.$directory, \FilesystemIterator::SKIP_DOTS)) as $entry) {
        if ($entry->isFile() && ! $entry->isLink()) {
          $bytes += $entry->getSize();
        }
      }
    }
    $free = disk_free_space($root);
    if ($free === false || $free < 2 * $bytes + 64 * 1024 * 1024) {
      throw new DependencySecurityException(__('webblocks-cms::dependency_security.disk_space'));
    }
  }
}
