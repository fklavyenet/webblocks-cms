<?php

namespace WebBlocks\Cms\Support\Extensions\Ownership;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Only the default private local Forms store is covered. No recursive deletion. */
final class PilotFiles
{
  private const DIRECTORY = 'webblocks-forms/submissions';

  public static function root(): string
  {
    $disk = config('filesystems.disks.local');
    PilotPolicy::check(($disk['driver'] ?? null) === 'local' && ($disk['visibility'] ?? 'private') === 'private'
      && config('webblocks-forms.uploads.disk', 'local') === 'local'
      && config('webblocks-forms.uploads.directory', self::DIRECTORY) === self::DIRECTORY, 'storage');
    $root = rtrim(Storage::disk('local')->path(''), '/');
    self::privateDirectory($root);

    return $root;
  }

  private static function privateDirectory(string $path): void
  {
    clearstatcache(true);
    $public = realpath(public_path());
    PilotPolicy::check($public && realpath($path) === $path && is_dir($path) && is_readable($path) && is_writable($path)
      && ! str_starts_with($path.'/', $public.'/') && ! str_starts_with($path.'/', storage_path('app/public').'/'), 'storage');
  }

  public static function vault(bool $create = false): string
  {
    $path = storage_path('framework/extension-recovery');
    self::privateDirectory(dirname($path));
    if ($create && ! is_dir($path)) {
      PilotPolicy::check(mkdir($path, 0700), 'storage');
    }
    if ($create || file_exists($path) || is_link($path)) {
      self::privateDirectory($path);
      PilotPolicy::check((fileperms($path) & 0077) === 0, 'storage');
    }

    return $path;
  }

  public static function write(string $path, string $bytes): void
  {
    $file = fopen($path, 'xb');
    PilotPolicy::check((bool) $file, 'storage');
    try {
      PilotPolicy::check(chmod($path, 0600) && fwrite($file, $bytes) === strlen($bytes) && fsync($file), 'storage');
      PilotPolicy::check(self::read($path) === $bytes, 'storage');
    } catch (\Throwable $error) {
      // Only remove the incomplete file we exclusively created.
      if (fstat($file)['ino'] === lstat($path)['ino']) {
        unlink($path);
      }
      throw $error;
    } finally {
      fclose($file);
    }
  }

  public static function read(string $path): string
  {
    clearstatcache(true);
    PilotPolicy::check(is_file($path) && realpath($path) === $path && lstat($path)['nlink'] === 1
      && filesize($path) <= 16777216 && is_readable($path), 'storage');
    $data = file_get_contents($path);
    PilotPolicy::check(is_string($data) && strlen($data) === filesize($path), 'storage');

    return $data;
  }

  public static function path(string $relative): string
  {
    PilotPolicy::check(preg_match('~\Awebblocks-forms/submissions/[1-9]\d*/[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}\.[a-z0-9]{1,10}\z~', $relative) === 1, 'storage');
    $path = self::root().'/'.$relative;
    self::privateDirectory(dirname($path));
    PilotPolicy::check(stat(dirname($path))['dev'] === stat(dirname(self::vault()))['dev'], 'storage');
    PilotPolicy::check(! is_link($path) && ! DB::table('wbcms_media')->where('path', $relative)->exists()
      && ! DB::table('wbcms_ext_resources')->where('identity_hash', hash('sha256', "file\0local/".$relative))->exists(), 'storage');

    return $path;
  }

  public static function scan(array $tables, bool $partial): array
  {
    if (! isset($tables['webblocks_forms_files'])) {
      return [];
    }
    $submissions = array_column($tables['webblocks_forms_submissions']['rows'], null, 'id');
    $files = [];
    foreach ($tables['webblocks_forms_files']['rows'] as $row) {
      $relative = $row['path'];
      $id = $submissions[$row['submission_id']]['form_id'] ?? null;
      PilotPolicy::check($id && $row['disk'] === 'local' && dirname($relative) === self::DIRECTORY.'/'.$id
        && ! isset($files[$relative]) && count($files) < 100, 'storage');
      self::path($relative);
      $files[$relative] = $row['size'];
    }
    $base = self::root();
    $root = $base.'/webblocks-forms';
    $result = [];
    if (file_exists($root) || is_link($root)) {
      self::privateDirectory($root);
      $walk = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
        \RecursiveIteratorIterator::SELF_FIRST);
      $bytes = 0;
      foreach ($walk as $file) {
        PilotPolicy::check(! $file->isLink(), 'storage');
        if ($file->isDir()) {
          continue;
        }
        $relative = substr($file->getPathname(), strlen($base) + 1);
        $bytes += $file->getSize();
        PilotPolicy::check(isset($files[$relative]) && $files[$relative] === $file->getSize() && $bytes <= 2097152, 'storage');
        $result[$relative] = self::read(self::path($relative));
      }
    }
    PilotPolicy::check($partial || count($result) === count($files), 'storage');
    ksort($result);

    return $result;
  }
}
