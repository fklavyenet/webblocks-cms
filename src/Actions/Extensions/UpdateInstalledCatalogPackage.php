<?php

namespace WebBlocks\Cms\Actions\Extensions;

use WebBlocks\Cms\Support\Extensions\CatalogPackageSelection;
use WebBlocks\Cms\Support\Extensions\ExtensionOperation;
use WebBlocks\Cms\Support\WebBlocks;

final class UpdateInstalledCatalogPackage
{
  public function __construct(private readonly InstallCatalogExtension $installer) {}

  public function execute(string $type, string $identifier, string $version, string $checksum): void
  {
    $operation = new ExtensionOperation($type, 'update', 'download');
    $operation->identify($identifier, $version);
    if ($type === 'language_pack') {
      $operation->targetCms(WebBlocks::VERSION);
    }
    $operation->validate(fn () => $this->installer->execute(
      $type, $identifier, $version, $checksum, $operation, CatalogPackageSelection::InstalledUpdate,
    ), 'catalog');
  }
}
