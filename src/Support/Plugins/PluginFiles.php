<?php

namespace WebBlocks\Cms\Support\Plugins;

use FilesystemIterator;
use Illuminate\Support\Facades\File;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

final class PluginFiles
{
  public static function digest(string $path): ?string
  {
    clearstatcache(true);
    self::check(! is_link($path));
    if (! file_exists($path)) {
      return null;
    }
    self::check(is_dir($path) && is_readable($path) && is_writable($path));
    $files = [];
    $iterator = new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS);
    foreach (new RecursiveIteratorIterator($iterator, RecursiveIteratorIterator::SELF_FIRST) as $entry) {
      self::check(! $entry->isLink() && $entry->isReadable());
      if ($entry->isDir()) {
        self::check($entry->isWritable());

        continue;
      }
      self::check($entry->isFile());
      $name = substr($entry->getPathname(), strlen($path) + 1);
      if ($name !== '.runtime-failure') {
        $files[$name] = hash_file('sha256', $entry->getPathname());
        self::check(is_string($files[$name]));
      }
    }
    ksort($files);

    return hash('sha256', serialize($files));
  }

  public static function remove(string $path, ?string $expected): void
  {
    $digest = self::digest($path);
    if ($digest !== null) {
      self::check($expected === null || hash_equals($expected, $digest));
      self::check(File::deleteDirectory($path));
    }
    clearstatcache(true);
    self::check(! file_exists($path) && ! is_link($path));
  }

  public static function check(bool $valid): void
  {
    if (! $valid) {
      throw new RuntimeException(__('webblocks-cms::plugin-removal.files'));
    }
  }
}
