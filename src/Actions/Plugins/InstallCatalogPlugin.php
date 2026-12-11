<?php

namespace WebBlocks\Cms\Actions\Plugins;

use WebBlocks\Cms\Support\Extensions\ExtensionOperation;
use WebBlocks\Cms\Support\Plugins\Catalog\CatalogPluginInstallBridge;
use WebBlocks\Cms\Support\Plugins\Catalog\CatalogPluginUnavailable;
use WebBlocks\Cms\Support\Plugins\Catalog\PluginCatalogClient;
use WebBlocks\Cms\Support\Plugins\PluginRuntimeRefresher;

final class InstallCatalogPlugin
{
  public function __construct(
    private readonly PluginCatalogClient $catalog,
    private readonly CatalogPluginInstallBridge $installer,
    private readonly PluginRuntimeRefresher $runtime,
  ) {}

  public function execute(string $handle, ExtensionOperation $operation, ?string $installedVersion = null, bool $registerRoutes = false): array
  {
    $result = $this->catalog->show($handle);
    if (! $result->available || $result->plugin === null) {
      throw new CatalogPluginUnavailable(str_contains(strtolower((string) $result->message), 'not found') ? 404 : 503);
    }
    $operation->identify($handle, $result->plugin->latestCompatibleRelease?->version, $result->plugin->label);
    $operation->during('compatibility');
    $installed = $installedVersion === null
      ? $this->installer->install($result->plugin, $operation)
      : $this->installer->update($result->plugin, $installedVersion, $operation);
    $operation->during('runtime');
    if ($installedVersion === null) {
      $this->runtime->refresh(registerRoutes: $registerRoutes);
    } else {
      // Every class from the installed version may already be loaded. Never
      // mix old provider classes with new files inside this update request.
      $this->runtime->refreshInstalledPackageAssets($installed['handle'], $installed['version'], $installed['path']);
      $this->runtime->clearCompiledViews();
    }

    return $installed;
  }
}
