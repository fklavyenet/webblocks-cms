<?php

namespace WebBlocks\Cms\Actions\Extensions;

use InvalidArgumentException;
use WebBlocks\Cms\Support\Extensions\CatalogPackageSelection;
use WebBlocks\Cms\Support\Extensions\ExtensionOperation;
use WebBlocks\Cms\Support\Extensions\PackageCatalogUpdates;
use WebBlocks\Cms\Support\Theme\PublicThemes;
use WebBlocks\Cms\Support\Theme\ThemeCatalog;
use WebBlocks\Cms\Support\Translations\LanguagePackCatalog;
use WebBlocks\Cms\Support\Translations\NativeLanguagePacks;

final class InstallCatalogExtension
{
  public function __construct(
    private readonly ThemeCatalog $themes,
    private readonly PublicThemes $installedThemes,
    private readonly LanguagePackCatalog $languages,
    private readonly NativeLanguagePacks $installedLanguages,
    private readonly PackageCatalogUpdates $updates,
  ) {}

  /** Adapters own authorization and feedback; selection and installation run here. */
  public function execute(string $type, string $identifier, string $version, ?string $checksum, ExtensionOperation $operation, CatalogPackageSelection $selection): array
  {
    if (! in_array($type, ['theme', 'language_pack'], true)
      || ($checksum === null && ($type !== 'theme' || $selection !== CatalogPackageSelection::Catalog))) {
      throw new InvalidArgumentException('Unsupported catalog package selection.');
    }

    if ($selection === CatalogPackageSelection::InstalledUpdate) {
      $operation->during('compatibility');
      $this->updates->selection($type, $identifier, $version, $checksum);
    }

    abort_unless($type === 'theme'
      ? $this->themes->enabled() && $this->installedThemes->ready()
      : $this->languages->enabled(), 503);

    if ($selection !== CatalogPackageSelection::Catalog) {
      $versions = $this->installedVersions($type, $identifier);
      $update = $selection !== CatalogPackageSelection::Install;
      if (($versions !== []) !== $update || ($update && collect(array_keys($versions))
        ->contains(fn (string $current) => $current !== '' && version_compare($version, $current, '<=')))) {
        throw new CatalogInstallStateConflict;
      }
    }

    $operation->during('download');
    if ($type === 'theme') {
      return $this->themes->install($identifier, $version, $operation, $checksum) + ['activation_changed' => false];
    }

    $this->languages->install($identifier, $version, $checksum, $operation);

    return ['code' => $identifier, 'version' => $version, 'sha256' => $checksum, 'default_language_changed' => false];
  }

  private function installedVersions(string $type, string $identifier): array
  {
    if ($type === 'theme') {
      return $this->installedThemes->installedCatalogChecksums([$identifier])[$identifier] ?? [];
    }
    $current = $this->installedLanguages->installed()->get($identifier);

    return $current !== null ? [$current->release_version => $current->checksum] : [];
  }

  public function theme(string $handle, string $version, string $checksum, bool $update, ExtensionOperation $operation): array
  {
    return $this->execute('theme', $handle, $version, $checksum, $operation,
      $update ? CatalogPackageSelection::Update : CatalogPackageSelection::Install);
  }

  public function language(string $code, string $version, string $checksum, bool $update, ExtensionOperation $operation): array
  {
    return $this->execute('language_pack', $code, $version, $checksum, $operation,
      $update ? CatalogPackageSelection::Update : CatalogPackageSelection::Install);
  }
}
