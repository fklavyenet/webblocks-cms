<?php

namespace WebBlocks\Cms\Actions\Extensions;

use WebBlocks\Cms\Support\Extensions\ExtensionOperation;
use WebBlocks\Cms\Support\Extensions\PackageCatalogUpdates;
use WebBlocks\Cms\Support\Theme\ThemeCatalog;
use WebBlocks\Cms\Support\Translations\LanguagePackCatalog;
use WebBlocks\Cms\Support\WebBlocks;

final class UpdateInstalledCatalogPackage
{
  public function __construct(
    private readonly PackageCatalogUpdates $updates,
    private readonly ThemeCatalog $themes,
    private readonly LanguagePackCatalog $languages,
  ) {}

  public function execute(string $type, string $identifier, string $version, string $checksum): void
  {
    $operation = new ExtensionOperation($type, 'update', 'download');
    $operation->identify($identifier, $version);
    if ($type === 'language_pack') {
      $operation->targetCms(WebBlocks::VERSION);
    }
    $operation->validate(function () use ($operation, $type, $identifier, $version, $checksum): void {
      $operation->during('compatibility');
      $this->updates->selection($type, $identifier, $version, $checksum);
      $operation->during('download');
      if ($type === 'theme') {
        $this->themes->install($identifier, $version, $operation, $checksum);
      } else {
        $this->languages->install($identifier, $version, $checksum, $operation);
      }
    }, 'catalog');
  }
}
