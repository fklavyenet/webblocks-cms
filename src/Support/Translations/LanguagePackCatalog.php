<?php

namespace WebBlocks\Cms\Support\Translations;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use WebBlocks\Cms\Support\Extensions\ExtensionOperation;
use WebBlocks\Cms\Support\ExtensionsCatalog;
use WebBlocks\Cms\Support\ExtensionsCatalogHttp;
use WebBlocks\Cms\Support\WebBlocks;

final class LanguagePackCatalog
{
  public const VERSION_PATTERN = '(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)';

  public const FORMAT = 'native';

  public function __construct(
    private readonly PanelLanguageSource $source,
    private readonly NativeLanguagePacks $nativePacks,
    private readonly ExtensionsCatalogHttp $http,
    private readonly NativeLanguageSource $nativeSource,
  ) {}

  public function enabled(): bool
  {
    return ExtensionsCatalog::secureBaseUrl() !== null && $this->nativePacks->ready();
  }

  public function browse(): array
  {
    try {
      $legacy = ['cms' => WebBlocks::VERSION];
      $fingerprint = $this->nativeSource->fingerprint();
      $result = $this->http->json('/api/language-packs', $legacy + [
        'compatibility' => 'source-v1', 'source_catalog_sha256' => $fingerprint,
      ], 131072, $legacy);
      $data = $result['data'] ?? null;
    } catch (ConnectionException|RuntimeException) {
      $this->invalid('extensions_unavailable');
    }

    if (! is_array($data) || ! array_is_list($data) || count($data) > 250) {
      $this->invalid('extensions_unavailable');
    }

    $releases = [];
    foreach ($data as $row) {
      // Older catalog servers can include retired panel-only artifacts.
      if (is_array($row) && ($row['format'] ?? null) === 'panel') {
        continue;
      }
      if (! is_array($row) || ! $this->validRelease($row)) {
        $this->invalid('extensions_unavailable');
      }

      $row['artwork'] = $this->artwork($row);
      $row['compatibility'] = $this->compatibility($row, $fingerprint);
      $row += ['source_catalog_format' => null, 'source_catalog_sha256' => null];
      $code = $row['code'];
      if (! in_array($code, AdminLocaleResolver::SUPPORTED_LOCALES, true)
        && (! isset($releases[$code]) || $this->preferred($row, $releases[$code]))) {
        $releases[$code] = $row;
      }
    }

    return $releases;
  }

  public function install(string $code, string $version, string $checksum, ?ExtensionOperation $operation = null): void
  {
    $current = $this->nativePacks->installed()->get($code);
    if ($current !== null) {
      $operation?->operation('update');
      $operation?->preserved($current->release_version !== '' ? $current->release_version : null);
      if ($current->release_version !== '' && version_compare($version, $current->release_version, '<')) {
        $operation?->during('translation');
        $this->invalid('extensions_release_conflict');
      }
    }
    $release = $this->browse()[$code] ?? null;
    if ($release === null || $release['version'] !== $version || ! hash_equals($release['sha256'], $checksum)) {
      $operation?->during('integrity');
      $this->invalid('extensions_release_changed');
    }

    $operation?->identify($code, $version, $release['name']);
    if ($release['compatibility']['status'] !== 'compatible') {
      $operation?->during('translation');
      $this->invalid('extensions_translation_update_required');
    }
    $file = tmpfile();
    if ($file === false) {
      $this->invalid('extensions_download_failed');
    }

    try {
      $this->download('/language-packs/'.$code.'/releases/'.$version.'/'.self::FORMAT.'/download', $file, $release);
      $this->nativePacks->installArchive(stream_get_meta_data($file)['uri'], $operation, $code, $version);
    } finally {
      fclose($file);
    }
  }

  private function download(string $path, mixed $file, array $release): void
  {
    try {
      $this->http->download($path, $file, $release['size'], $release['sha256']);
    } catch (ConnectionException|RuntimeException) {
      $this->invalid('extensions_download_failed');
    }
  }

  private function artwork(array $row): ?array
  {
    $artwork = $row['artwork'] ?? null;
    $url = is_array($artwork) ? ($artwork['card_url'] ?? null) : null;
    if (! is_string($url) || strlen($url) > 2048 || preg_match('/[\\x00-\\x20\\x7f]/', $url)
      || filter_var($url, FILTER_VALIDATE_URL) === false) {
      return null;
    }

    $parts = parse_url($url);
    if (($parts['scheme'] ?? null) !== 'https' || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
      return null;
    }

    $alt = $artwork['alt'] ?? null;

    return ['card_url' => $url, 'alt' => is_string($alt) && trim($alt) !== '' && mb_strlen($alt) <= 500 && $this->source->plainText($alt)
      ? $alt : $row['name']];
  }

  private function validRelease(array $row): bool
  {
    return ($row['format'] ?? null) === self::FORMAT && is_string($row['code'] ?? null) && $this->source->validCode($row['code'])
      && is_string($row['name'] ?? null) && trim($row['name']) !== '' && mb_strlen($row['name']) <= 100 && $this->source->plainText($row['name'])
      && is_string($row['version'] ?? null) && strlen($row['version']) <= 32 && preg_match('/\A'.self::VERSION_PATTERN.'\z/', $row['version'])
      && is_string($row['cms'] ?? null) && strlen($row['cms']) <= 32 && preg_match('/\A'.self::VERSION_PATTERN.'\z/', $row['cms'])
      && $this->validCompatibility($row)
      && is_string($row['sha256'] ?? null) && preg_match('/\A[a-f0-9]{64}\z/', $row['sha256'])
      && is_int($row['size'] ?? null) && $row['size'] > 0
      && $row['size'] <= NativeLanguageArchive::MAX_BYTES;
  }

  private function validCompatibility(array $row): bool
  {
    $hasFormat = array_key_exists('source_catalog_format', $row);
    $hasHash = array_key_exists('source_catalog_sha256', $row);
    if ($hasFormat !== $hasHash) {
      return false;
    }
    if ($hasFormat && ! (($row['source_catalog_format'] === null && $row['source_catalog_sha256'] === null)
      || ($row['source_catalog_format'] === NativeLanguageSource::CATALOG_FORMAT
        && is_string($row['source_catalog_sha256']) && preg_match('/\A[a-f0-9]{64}\z/', $row['source_catalog_sha256'])))) {
      return false;
    }

    return ! array_key_exists('compatibility', $row) || (is_array($row['compatibility'])
      && in_array($row['compatibility']['status'] ?? null, ['compatible', 'translation_update_required'], true)
      && in_array($row['compatibility']['reason'] ?? null, ['source_match', 'source_changed', 'legacy_exact_version', 'source_unknown'], true));
  }

  private function compatibility(array $row, string $fingerprint): array
  {
    // Recompute locally; a catalog's optimistic status never bypasses the
    // archive's source check, including a wrong hash on an exact CMS version.
    if (($row['source_catalog_format'] ?? null) === NativeLanguageSource::CATALOG_FORMAT) {
      $matches = hash_equals($fingerprint, $row['source_catalog_sha256']);

      return ['status' => $matches ? 'compatible' : 'translation_update_required', 'reason' => $matches ? 'source_match' : 'source_changed'];
    }
    $matches = $row['cms'] === WebBlocks::VERSION;

    return ['status' => $matches ? 'compatible' : 'translation_update_required', 'reason' => $matches ? 'legacy_exact_version' : 'source_unknown'];
  }

  private function preferred(array $release, array $current): bool
  {
    $priority = static fn (array $row): int => match ($row['compatibility']['reason']) {
      'source_match' => 2,
      'legacy_exact_version' => 1,
      default => 0,
    };
    $candidatePriority = $priority($release);
    $currentPriority = $priority($current);

    return $candidatePriority !== $currentPriority ? $candidatePriority > $currentPriority : version_compare($release['version'], $current['version'], '>');
  }

  private function invalid(string $key): never
  {
    throw ValidationException::withMessages(['package' => __('webblocks-cms::panel-languages.'.$key)]);
  }
}
