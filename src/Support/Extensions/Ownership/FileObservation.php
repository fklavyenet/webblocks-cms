<?php

namespace WebBlocks\Cms\Support\Extensions\Ownership;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/** Only a literal path under the local plugin directory is observable. No file content is persisted. */
final class FileObservation
{
  public static function media(string $key): array
  {
    return Schema::hasTable('wbcms_media')
      ? DB::table('wbcms_media')->where('disk', 'local')->where('path', substr($key, strlen('local/')))->pluck('id')->all()
      : [];
  }

  /** Revisit only previously observed file identities. Never persist or return the physical path. */
  public static function recheck(string $handle, string $version, array $manifest): void
  {
    if (! isset($manifest['removal']) || ! OwnershipLedger::ready()) {
      return;
    }
    $install = OwnershipLedger::installs('plugin', $handle)->where('version', $version)
      ->whereNotIn('status', ['archive', 'removed'])->where('manifest_schema', 1)->first();
    if (! $install) {
      return;
    }
    $operation = null;
    foreach (RemovalManifest::read(json_encode($manifest, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $handle, $version) as $file) {
      if ($file['type'] !== 'file') {
        continue;
      }
      [$key, $state, $hash] = self::inspect($handle, $file);
      $claim = DB::table('wbcms_ext_owners as o')->join('wbcms_ext_resources as r', 'r.id', '=', 'o.resource_id')
        ->where('o.install_id', $install->id)->where('o.declaration_id', $file['id'])
        ->where('r.identity_hash', hash('sha256', "file\0".$key))->first(['o.id', 'o.resource_id']);
      if (! $claim) {
        continue;
      }
      $expected = DB::table('wbcms_ext_steps as s')->join('wbcms_ext_operations as op', 's.operation_id', '=', 'op.id')
        ->where('op.install_id', $install->id)->where('s.resource_id', $claim->resource_id)->where('s.stage', 'observe')
        ->value('s.observed_hash');
      $media = self::media($key);
      $result = match (true) {
        $media !== [] => 'shared',
        $state === 'unreadable' => 'unreadable',
        $expected !== $hash => 'mismatch',
        $state === 'absent' => 'missing',
        default => 'unchanged',
      };
      $operation ??= OwnershipLedger::operation($install->id, 'recheck');
      foreach ($media as $id) {
        DB::table('wbcms_ext_bindings')->insertOrIgnore(['owner_id' => $claim->id, 'kind' => 'media', 'reference' => $id]);
      }
      DB::table('wbcms_ext_resources')->where('id', $claim->resource_id)
        ->whereNotIn('verification', ['conflict', 'shared'])->update(['last_seen_at' => now()] +
          ($result === 'unchanged' ? [] : ['verification' => $result]));
      OwnershipLedger::step($operation, 'recheck', $file['id'], $result, $claim->resource_id, $expected, $hash);
    }
  }

  public static function inspect(string $handle, array $file): array
  {
    $relative = 'plugins/'.$handle.'/'.$file['directory'].'/'.$file['file_id'];
    $key = 'local/'.$relative;
    $unknown = [$key, 'unreadable', null];
    if (config('filesystems.disks.local.driver') !== 'local') {
      return $unknown;
    }
    try {
      clearstatcache(true);
      $base = Storage::disk('local')->path('');
      $path = rtrim($base, DIRECTORY_SEPARATOR);
      if (is_link($path) || ! is_dir($path) || ! is_readable($path)) {
        return $unknown;
      }
      foreach (explode('/', $relative) as $part) {
        if (! preg_match('/\A[a-z0-9_-]+(?:\.[a-z0-9]{1,10})?\z/', $part) || ! is_dir($path) || ! is_readable($path)) {
          return $unknown;
        }
        $path .= DIRECTORY_SEPARATOR.$part;
        if (is_link($path)) {
          return $unknown;
        }
        if (! file_exists($path)) {
          return [$key, 'absent', null];
        }
      }
      $stat = lstat($path);
      if (! is_file($path) || ! is_readable($path) || ! $stat || $stat['nlink'] !== 1 || $stat['size'] > 16777216) {
        return $unknown;
      }
      $digest = hash_file('sha256', $path);

      return $digest ? [$key, 'present', $digest] : $unknown;
    } catch (\Throwable) {
      return $unknown;
    }
  }
}
