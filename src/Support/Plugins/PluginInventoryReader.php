<?php

declare(strict_types=1);

namespace WebBlocks\Cms\Support\Plugins;

use FilesystemIterator;
use RuntimeException;
use WebBlocks\Cms\Models\PluginLifecycle;

/** A complete observation, never the best-effort list used by the panel. */
final class PluginInventoryReader
{
  public function read(): array
  {
    $root = app(InstalledPluginRepository::class)->rootPath();
    $handles = is_dir($root) ? $this->directories($root) : [];
    $states = PluginLifecycle::query()->where('root_hash', hash('sha256', realpath($root) ?: $root))
      ->where('version', '')->where(fn ($query) => $query->whereIn('handle', $handles)->orWhereNotNull('enabled_version'))
      ->limit(513)->toBase()->get(['handle', 'enabled_version', 'disabled_at'])->keyBy('handle');
    if ($states->count() > 512) {
      throw new RuntimeException('Plugin state exceeds inventory bounds.');
    }
    if (! is_dir($root)) {
      if (file_exists($root) || ! is_readable(dirname($root)) || $states->contains(fn ($state) => $state->enabled_version !== null && $state->disabled_at === null)) {
        throw new RuntimeException('Plugin inventory unavailable.');
      }

      return [];
    }

    $plugins = [];
    $versionsRead = 0;
    $bytesRead = 0;
    foreach ($handles as $handle) {
      if (strlen($handle) > 100 || ! PluginDefinition::isValidHandle($handle)) {
        throw new RuntimeException('Invalid inventory coordinates.');
      }
      $directory = $root.'/'.$handle;
      $state = $states->get($handle);
      $enabled = $state !== null && $state->disabled_at === null && ! is_file($directory.'/.disabled')
        ? $state->enabled_version : null;
      // Old filesystem-only activation cannot be claimed as a SQL observation.
      if ($state === null && is_file($directory.'/enabled.json')) {
        throw new RuntimeException('Plugin activation is not available in SQL.');
      }
      $selected = null;
      $foundEnabled = $enabled === null;
      foreach ($this->directories($directory) as $version) {
        if (++$versionsRead > 2048 || strlen($version) > 64 || ! preg_match('/\A[vV]?[0-9][0-9A-Za-z.+_-]*\z/', $version)) {
          throw new RuntimeException('Plugin inventory exceeds its bounds.');
        }
        $path = $directory.'/'.$version;
        $manifestPath = is_file($path.'/webblocks-plugin.json') ? $path.'/webblocks-plugin.json' : $path.'/manifest.json';
        if (is_link($manifestPath)) {
          throw new RuntimeException('Plugin manifest is not a regular package file.');
        }
        $contents = @file_get_contents($manifestPath, false, null, 0, 131073);
        if ($contents === false || strlen($contents) > 131072 || ($bytesRead += strlen($contents)) > 4194304) {
          throw new RuntimeException('Plugin manifest unavailable.');
        }
        $manifest = json_decode($contents, true, 64, JSON_THROW_ON_ERROR);
        if (! is_array($manifest) || ($manifest['handle'] ?? null) !== $handle || ($manifest['version'] ?? null) !== $version) {
          throw new RuntimeException('Invalid plugin manifest.');
        }
        $isEnabled = $enabled === $version;
        $foundEnabled = $foundEnabled || $isEnabled;
        $candidate = ['handle' => $handle, 'version' => $version, 'enabled' => $isEnabled];
        if ($selected === null || $isEnabled || (! $selected['enabled'] && version_compare($version, $selected['version'], '>'))) {
          $selected = $candidate;
        }
      }
      if (! $foundEnabled) {
        throw new RuntimeException('Enabled plugin package is missing.');
      }
      if ($selected !== null) {
        $plugins[$handle] = $selected;
      }
      if (count($plugins) > 256) {
        throw new RuntimeException('Plugin inventory exceeds its bounds.');
      }
    }
    foreach ($states as $handle => $state) {
      if ($state->enabled_version !== null && $state->disabled_at === null && ! isset($plugins[$handle]) && ! is_file($root.'/'.$handle.'/.disabled')) {
        throw new RuntimeException('Enabled plugin package is missing.');
      }
    }
    ksort($plugins, SORT_STRING);

    return array_values($plugins);
  }

  private function directories(string $path): array
  {
    $directories = [];
    $count = 0;
    foreach (new FilesystemIterator($path, FilesystemIterator::SKIP_DOTS) as $entry) {
      if (++$count > 2048) {
        throw new RuntimeException('Plugin directory exceeds inventory bounds.');
      }
      if ($entry->isLink()) {
        throw new RuntimeException('Plugin directory contains a symbolic link.');
      }
      if ($entry->isDir()) {
        $directories[] = $entry->getFilename();
      }
    }

    return $directories;
  }
}
