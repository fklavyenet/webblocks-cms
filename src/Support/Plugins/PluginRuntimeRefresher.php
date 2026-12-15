<?php

namespace WebBlocks\Cms\Support\Plugins;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Throwable;
use WebBlocks\Cms\Support\Appearance\BlockStyleCatalog;
use WebBlocks\Cms\Support\ContentSources\ContentBindingResolver;
use WebBlocks\Cms\Support\ContentSources\ContentCollectionRenderer;
use WebBlocks\Cms\Support\ContentSources\ContentSourceEditor;
use WebBlocks\Cms\Support\ContentSources\ContentSourceRegistry;
use WebBlocks\Cms\Support\PublicRendering\RequestMemo;

class PluginRuntimeRefresher
{
  public function clearCompiledViews(): bool
  {
    try {
      Artisan::call('view:clear');

      return true;
    } catch (Throwable) {
      return false;
    }
  }

  /**
   * Publish one newly installed package without loading its provider classes.
   *
   * Catalog updates run after the old provider has already been loaded in the
   * current request. Building the full registry here could mix that class with
   * the new files, while static assets only need trusted installer coordinates.
   *
   * @return array{published: int, skipped: int}|null
   */
  public function refreshInstalledPackageAssets(string $handle, string $version, string $path): ?array
  {
    app(RequestMemo::class)->clear();
    $plugin = PluginDefinition::make($handle)
      ->version($version)
      ->installPath($path);

    $result = app(PluginAssetPublisher::class)->publish($plugin);

    // Ensure the redirected request rebuilds both the manifest-backed plugin
    // registry and its derived asset registry from the new package version.
    app()->forgetInstance(PluginPublicAssetRegistry::class);
    app()->forgetInstance(PluginRegistry::class);

    return $result;
  }

  /**
   * @return array{optimized_caches_cleared: bool, plugin_block_types: array{created: int, updated: int, unchanged: int, skipped: int}, plugin_assets: array{published: int, skipped: int, plugins: int}}
   */
  public function refresh(bool $clearOptimizedCaches = false, bool $registerRoutes = false): array
  {
    app(RequestMemo::class)->clear();
    foreach ([
      PluginRegistry::class,
      PluginPermissionRegistry::class,
      PluginAuthorizationRegistrar::class,
      PluginAdminExtensionRegistry::class,
      PluginBlockCatalog::class,
      PluginBlockRegistry::class,
      ContentSourceRegistry::class,
      ContentSourceEditor::class,
      ContentBindingResolver::class,
      ContentCollectionRenderer::class,
      PluginPublicAssetRegistry::class,
      PluginHealthMonitor::class,
    ] as $abstract) {
      app()->forgetInstance($abstract);
    }

    $cleared = false;

    if ($clearOptimizedCaches) {
      try {
        Artisan::call('optimize:clear');
        $cleared = true;
      } catch (Throwable) {
        $cleared = false;
      }
    }

    app(PluginAuthorizationRegistrar::class)->register();

    if ($registerRoutes) {
      app(PluginRuntimeRegistrar::class)->register();
    }

    /*
     * Resolved after the forget loop above, so the syncer reads the registry
     * that the lifecycle change just produced rather than the one it replaced.
     * Catalog updates synchronize the incoming package during database setup,
     * before activating it and while the old provider is still in this process.
     */
    $blockTypes = app(PluginBlockTypeCatalogSyncer::class)->sync();
    if (Schema::hasTable('wbcms_style_properties')) {
      app(BlockStyleCatalog::class)->sync();
    }

    /*
     * Catalog updates publish the installed package's assets separately,
     * without loading the provider from the new version here.
     */
    $assets = app(PluginAssetPublisher::class)->publishAll(app(PluginRegistry::class)->all());

    return [
      'optimized_caches_cleared' => $cleared,
      'plugin_block_types' => $blockTypes,
      'plugin_assets' => $assets,
    ];
  }
}
