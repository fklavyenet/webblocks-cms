<?php

namespace WebBlocks\Cms\Support\Translations;

use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Support\Extensions\ExtensionOperation;
use WebBlocks\Cms\Support\Extensions\Ownership\OwnershipLedger;
use WebBlocks\Cms\Support\PublicRendering\RequestMemo;
use WebBlocks\Cms\Support\WebBlocks;

final class NativeLanguagePacks
{
  private const PACKS = 'wbcms_native_language_packs';

  private const LINES = 'wbcms_native_language_lines';

  public function __construct(
    private readonly RequestMemo $memo,
    private readonly NativeLanguageSource $source,
    private readonly NativeLanguageArchive $archive,
  ) {}

  public function ready(): bool
  {
    return $this->memo->remember('native.languages.ready', [], function (): bool {
      try {
        return Schema::hasTable(self::PACKS) && Schema::hasTable(self::LINES);
      } catch (QueryException) {
        return false;
      }
    });
  }

  public function installed(): Collection
  {
    return $this->memo->remember('native.languages.installed', [], function (): Collection {
      try {
        return $this->ready() ? DB::table(self::PACKS)->orderBy('code')->get()->keyBy('code') : collect();
      } catch (QueryException) {
        return collect();
      }
    });
  }

  public function removalBlocked(string $code): bool
  {
    if (in_array($code, AdminLocaleResolver::SUPPORTED_LOCALES, true)
      || $code === app(AdminLocaleResolver::class)->defaultLocale()
      || Locale::query()->where('code', $code)->where('is_enabled', true)->exists()) {
      return true;
    }

    return app(AdminLocaleResolver::class)->userPreferencesAvailable()
      && DB::table('users')->whereRaw("LOWER(REPLACE(admin_locale, '_', '-')) = ?", [$code])->exists();
  }

  public function remove(string $code, string $checksum, string $releaseVersion): void
  {
    DB::transaction(function () use ($code, $checksum, $releaseVersion): void {
      $pack = DB::table(self::PACKS)->where('code', $code)->lockForUpdate()->first();
      if ($pack === null || $pack->release_version !== $releaseVersion || ! hash_equals($pack->checksum, $checksum)) {
        throw ValidationException::withMessages(['package_remove' => __('webblocks-cms::admin.extensions_ui.package_selection_changed')]);
      }
      if ($this->removalBlocked($code)) {
        throw ValidationException::withMessages(['package_remove' => __('webblocks-cms::admin.extensions_ui.language_pack_remove_blocked')]);
      }
      DB::table(self::LINES)->where('language_code', $code)->delete();
      DB::table(self::PACKS)->where('code', $code)->delete();
      OwnershipLedger::transition('language', $code, null, 'removed');
    });
    $this->memo->clear();
  }

  public function lines(string $locale, string $group): array
  {
    if (in_array($locale, AdminLocaleResolver::SUPPORTED_LOCALES, true) || ! $this->installed()->has($locale)) {
      return [];
    }

    return $this->memo->remember('native.languages.lines', [$locale, $group], function () use ($locale, $group): array {
      $source = $this->source->group($group);
      if ($source === []) {
        return [];
      }

      $translations = [];
      foreach (DB::table(self::LINES)->where('language_code', $locale)->where('catalog_group', $group)->get() as $line) {
        $key = $line->translation_key;
        if (isset($source[$key]) && hash_equals($line->source_hash, hash('sha256', $source[$key]))) {
          $translations[$key] = $line->translation;
        }
      }

      return Arr::undot($translations);
    });
  }

  public function sourceMatches(string $code): bool
  {
    if (! $this->installed()->has($code)) {
      return false;
    }

    return $this->memo->remember('native.languages.source.matches', [$code], function () use ($code): bool {
      $source = $this->memo->remember('native.languages.source.groups', [], fn (): array => $this->source->groups());
      $lines = DB::table(self::LINES)->where('language_code', $code)->get(['catalog_group', 'translation_key', 'source_hash']);
      if ($lines->count() !== array_sum(array_map('count', $source))) {
        return false;
      }
      foreach ($lines as $line) {
        $english = $source[$line->catalog_group][$line->translation_key] ?? null;
        if (! is_string($english) || ! hash_equals(hash('sha256', $english), $line->source_hash)) {
          return false;
        }
      }

      return true;
    });
  }

  public function installArchive(string $path, ?ExtensionOperation $operation = null, ?string $code = null, string $releaseVersion = ''): array
  {
    $operation?->during('translation');
    $package = $this->archive->read($path, $code);
    $checksum = hash_file('sha256', $path);
    if ($checksum === false) {
      throw ValidationException::withMessages(['package' => __('webblocks-cms::panel-languages.extensions_invalid_package')]);
    }
    $operation?->identify($package['code'], $releaseVersion !== '' ? $releaseVersion : null, $package['name']);
    $operation?->targetCms(WebBlocks::VERSION);
    $operation?->during('database');
    $metadata = [
      'code' => $package['code'],
      'name' => $package['name'],
      'source_version' => $package['source_version'],
      // Only the catalog supplies an independent release version.
      'release_version' => $releaseVersion,
      'checksum' => $checksum,
    ];
    $this->install($metadata, $package['lines']);

    return Arr::only((array) $this->installed()->get($package['code']), ['code', 'name', 'source_version', 'release_version']);
  }

  private function install(array $metadata, array $lines): void
  {
    DB::transaction(function () use ($metadata, $lines): void {
      $code = $metadata['code'];
      $created = DB::table(self::PACKS)->insertOrIgnore($metadata + ['installed_at' => now()->utc()]);
      $installed = DB::table(self::PACKS)->where('code', $code)->lockForUpdate()->first();
      if (! $created) {
        // Archive validation already proves source compatibility. Catalog
        // release order remains independent of the CMS version in its manifest.
        $knownReleases = $metadata['release_version'] !== '' && $installed->release_version !== '';
        if ($knownReleases && version_compare($metadata['release_version'], $installed->release_version, '<')) {
          throw ValidationException::withMessages(['package' => __('webblocks-cms::panel-languages.extensions_release_conflict')]);
        }
        if (hash_equals($installed->checksum, $metadata['checksum'])) {
          if ($metadata['release_version'] !== '' && ($installed->release_version === ''
            || version_compare($metadata['release_version'], $installed->release_version, '>'))) {
            DB::table(self::PACKS)->where('code', $code)->update(['release_version' => $metadata['release_version']]);
          }

          OwnershipLedger::native('language', $code, $metadata['release_version'] ?: ($installed->release_version ?: $metadata['source_version']), $metadata['checksum'], $code);

          return;
        }

        if ($knownReleases && version_compare($metadata['release_version'], $installed->release_version, '<=')) {
          throw ValidationException::withMessages(['package' => __('webblocks-cms::panel-languages.extensions_release_conflict')]);
        }

        DB::table(self::PACKS)->where('code', $code)->update($metadata);
        DB::table(self::LINES)->where('language_code', $code)->delete();
      }

      foreach (array_chunk($lines, 150) as $chunk) {
        DB::table(self::LINES)->insert($chunk);
      }
      OwnershipLedger::native('language', $code, $metadata['release_version'] ?: $metadata['source_version'], $metadata['checksum'], $code);
    });
    $this->memo->clear();

    $translator = app('translator');
    foreach (array_unique(array_column($lines, 'catalog_group')) as $name) {
      [$namespace, $group] = explode('::', $name);
      $loaded = $translator->getLoader()->load($metadata['code'], $group, $namespace);
      $translator->addLines(Arr::dot([$group => $loaded]), $metadata['code'], $namespace);
    }
  }
}
