<?php

namespace WebBlocks\Cms\Support\Extensions;

use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Throwable;
use WebBlocks\Cms\Support\ExtensionsCatalog;
use WebBlocks\Cms\Support\Theme\PublicThemes;
use WebBlocks\Cms\Support\Theme\ThemeCatalog;
use WebBlocks\Cms\Support\Translations\LanguagePackCatalog;
use WebBlocks\Cms\Support\Translations\NativeLanguagePacks;
use WebBlocks\Cms\Support\Translations\NativeLanguageSource;
use WebBlocks\Cms\Support\WebBlocks;

final class PackageCatalogUpdates
{
  public function __construct(
    private readonly PublicThemes $themes,
    private readonly ThemeCatalog $themeCatalog,
    private readonly NativeLanguagePacks $languages,
    private readonly LanguagePackCatalog $languageCatalog,
    private readonly NativeLanguageSource $source,
  ) {}

  public function snapshot(string $type): array
  {
    $installed = $this->installed($type);
    $key = $this->key($type);
    $cached = Cache::get($key, []);
    $checked = $cached['checked_at'] ?? null;

    return [
      'available' => $this->enabled($type),
      'current' => array_map(function (array $versions): string {
        $numbers = array_keys($versions);
        usort($numbers, 'version_compare');

        return (string) end($numbers);
      }, $installed),
      'updates' => $this->candidates($installed, $cached['releases'] ?? []),
      'checked_at' => $checked,
      'due' => $installed !== [] && ($checked === null || Cache::has($key.':failed') || now()->timestamp - $checked >= 3600 || ($cached['installed'] ?? []) !== $installed),
      'retry_pending' => Cache::has($key.':retry'),
    ];
  }

  public function refreshIfDue(string $type): array
  {
    $status = $this->snapshot($type);
    if ($status['available'] && $status['due'] && ! $status['retry_pending']) {
      $this->refresh($type, false);
    }

    return $this->snapshot($type);
  }

  public function checkNow(string $type): string
  {
    return $this->refresh($type, true);
  }

  /** Recheck the approved version and checksum without trusting cached metadata. */
  public function selection(string $type, string $identifier, string $version, string $checksum): array
  {
    $installed = $this->installed($type);
    if (! isset($installed[$identifier]) || ! $this->enabled($type)) {
      $this->changed();
    }
    $candidate = $this->candidates([$identifier => $installed[$identifier]], $this->releases($type, [$identifier]))[$identifier] ?? null;
    if ($candidate === null || $candidate['version'] !== $version || ! hash_equals($candidate['sha256'], $checksum)) {
      $this->changed();
    }

    return $candidate;
  }

  private function refresh(string $type, bool $force): string
  {
    $key = $this->key($type);
    if (! $this->enabled($type)) {
      return 'unavailable';
    }
    $lock = Cache::lock($key.':refresh', 120);
    if (! $lock->get()) {
      return 'in_progress';
    }
    try {
      $status = $this->snapshot($type);
      if (! $force && (! $status['due'] || $status['retry_pending'])) {
        return 'cached';
      }
      $installed = $this->installed($type);
      if ($installed === []) {
        return 'no_packages';
      }
      try {
        $releases = $this->releases($type, array_keys($installed));
      } catch (Throwable) {
        Cache::put($key.':retry', true, now()->addMinutes(5));
        Cache::put($key.':failed', true, now()->addDay());

        return 'unavailable';
      }
      // A bounded cache is derived metadata, never the installed-package authority.
      Cache::put($key, ['releases' => $releases, 'installed' => $installed, 'checked_at' => now()->timestamp], now()->addDay());
      Cache::forget($key.':retry');
      Cache::forget($key.':failed');

      return 'checked';
    } finally {
      $lock->release();
    }
  }

  private function installed(string $type): array
  {
    if ($type === 'theme') {
      $installed = $this->themes->ready() ? $this->themes->installedCatalogChecksums() : [];
    } elseif ($type === 'language_pack') {
      $installed = $this->languages->installed()->mapWithKeys(fn (object $pack) => [$pack->code => [$pack->release_version => $pack->checksum]])->all();
    } else {
      throw new InvalidArgumentException('Unsupported catalog package type.');
    }
    ksort($installed);
    foreach ($installed as &$versions) {
      ksort($versions);
    }

    return $installed;
  }

  private function candidates(array $installed, array $releases): array
  {
    $updates = [];
    foreach ($installed as $identifier => $versions) {
      $release = $releases[$identifier] ?? null;
      if ($release === null || isset($versions[$release['version']])
        || (isset($versions['']) && hash_equals($versions[''], $release['sha256']))
        || collect(array_keys($versions))->contains(fn ($version) => $version !== '' && version_compare($version, $release['version'], '>='))) {
        continue;
      }
      $updates[$identifier] = $release;
    }

    return $updates;
  }

  private function releases(string $type, array $identifiers): array
  {
    $releases = $type === 'theme'
      ? $this->themeCatalog->installedReleases($identifiers)
      : array_filter($this->languageCatalog->browse(), fn (array $release, string $code) => in_array($code, $identifiers, true)
        && $release['compatibility']['status'] === 'compatible', ARRAY_FILTER_USE_BOTH);

    return array_map(static function (array $release): array {
      $text = static fn (string $key, int $limit): string => is_string($release[$key] ?? null) && mb_strlen($release[$key]) <= $limit ? $release[$key] : '';

      return ['version' => $release['version'], 'sha256' => $release['sha256'],
        'summary' => $text('summary', 2000), 'notes' => $text('notes', 20000)];
    }, $releases);
  }

  private function enabled(string $type): bool
  {
    return $type === 'theme' ? $this->themeCatalog->enabled() : $this->languageCatalog->enabled();
  }

  private function key(string $type): string
  {
    return 'webblocks-cms:package-catalog-updates:'.hash('sha256', implode('|', [
      $type, ExtensionsCatalog::secureBaseUrl() ?? '', WebBlocks::VERSION, WebBlocks::UI_VERSION,
      $type === 'language_pack' ? $this->source->fingerprint() : '',
    ]));
  }

  private function changed(): never
  {
    throw ValidationException::withMessages(['catalog' => __('webblocks-cms::admin.extensions_ui.catalog_selection_changed')]);
  }
}
