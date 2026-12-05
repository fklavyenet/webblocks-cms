<?php

namespace WebBlocks\Cms\Http\Controllers\InternalContentApi;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use RuntimeException;
use Throwable;
use WebBlocks\Cms\Actions\Plugins\EnablePlugin;
use WebBlocks\Cms\Support\Extensions\ExtensionOperation;
use WebBlocks\Cms\Support\Plugins\Catalog\CatalogPlugin;
use WebBlocks\Cms\Support\Plugins\Catalog\CatalogPluginInstallBridge;
use WebBlocks\Cms\Support\Plugins\Catalog\CatalogRelease;
use WebBlocks\Cms\Support\Plugins\Catalog\PluginCatalogClient;
use WebBlocks\Cms\Support\Plugins\InstalledPluginRepository;
use WebBlocks\Cms\Support\Plugins\PluginCompatibility;
use WebBlocks\Cms\Support\Plugins\PluginDatabaseSetup;
use WebBlocks\Cms\Support\Plugins\PluginDefinition;
use WebBlocks\Cms\Support\Plugins\PluginMigrationRunner;
use WebBlocks\Cms\Support\Plugins\PluginRegistry;
use WebBlocks\Cms\Support\Plugins\PluginRuntimeRefresher;
use WebBlocks\Cms\Support\Plugins\PluginZipInstaller;

class InternalPluginController extends Controller
{
  public function __construct(
    private readonly PluginRegistry $registry,
    private readonly InstalledPluginRepository $plugins,
    private readonly PluginZipInstaller $installer,
    private readonly PluginMigrationRunner $migrations,
    private readonly PluginRuntimeRefresher $runtime,
    private readonly PluginCatalogClient $catalog,
    private readonly CatalogPluginInstallBridge $catalogInstaller,
  ) {}

  public function index(): JsonResponse
  {
    return $this->ok([
      'plugins' => collect($this->registry->summaries())
        ->map(fn (array $plugin): array => $this->publicPlugin($plugin))
        ->values()
        ->all(),
      '_links' => [
        'install' => '/webadmin/api/plugins/install',
      ],
    ]);
  }

  public function install(Request $request): JsonResponse
  {
    $operation = new ExtensionOperation('plugin', 'install');
    $validated = $operation->validate(fn () => $request->validate([
      'plugin_zip' => ['required', 'file', 'mimes:zip', 'max:20480'],
    ]), 'plugin_zip');

    try {
      $result = $this->installer->install($validated['plugin_zip']->getRealPath(), $operation);
      $operation->during('runtime');
      $this->runtime->refresh(registerRoutes: true);
    } catch (Throwable) {
      return $this->diagnosticError('invalid_plugin_package', $operation);
    }

    $summary = $this->freshPluginSummary((string) $result['handle']);

    return response()->json([
      'ok' => true,
      'plugin' => $summary,
      'installed' => [
        'handle' => $result['handle'],
        'version' => $result['version'],
        'database_setup' => $result['database_setup'],
      ],
      'warnings' => [],
      'errors' => [],
    ], 201);
  }

  public function catalog(): JsonResponse
  {
    $result = $this->catalog->browse();

    if (! $result->available) {
      return $this->apiError('plugin_catalog_unavailable', $result->message ?? 'Plugin Catalog is not available right now.', 503);
    }

    return $this->ok([
      'plugins' => array_map($this->publicCatalogPlugin(...), $result->plugins),
      'cms_version' => $result->cmsVersion,
      'sources' => ['public_available' => $result->publicAvailable ?? $result->available, 'private_available' => $result->privateAvailable],
      'source_warnings' => $result->privateAvailable === false ? ['private_catalog_unavailable'] : [],
      '_links' => ['self' => '/webadmin/api/plugins/catalog'],
    ]);
  }

  public function catalogShow(string $plugin): JsonResponse
  {
    $result = $this->catalog->show($plugin);

    if (! $result->available || $result->plugin === null) {
      $status = str_contains(strtolower((string) $result->message), 'not found') ? 404 : 503;

      return $this->apiError(
        $status === 404 ? 'catalog_plugin_not_found' : 'plugin_catalog_unavailable',
        $result->message ?? 'The requested catalog plugin could not be loaded.',
        $status,
      );
    }

    return $this->ok([
      'plugin' => $this->publicCatalogPlugin($result->plugin),
      'sources' => ['private_available' => $result->privateAvailable],
      'source_warnings' => $result->privateAvailable === false ? ['private_catalog_unavailable'] : [],
    ]);
  }

  public function catalogInstall(string $plugin): JsonResponse
  {
    $operation = new ExtensionOperation('plugin', 'install', 'download');
    $operation->identify($plugin);
    try {
      $result = $this->catalog->show($plugin);
      if (! $result->available || $result->plugin === null) {
        $status = str_contains(strtolower((string) $result->message), 'not found') ? 404 : 503;

        return $this->diagnosticError($status === 404 ? 'catalog_plugin_not_found' : 'plugin_catalog_unavailable', $operation, $status);
      }

      $installed = $this->catalogInstaller->install($result->plugin, $operation);
      $operation->during('runtime');
      $this->runtime->refresh(registerRoutes: true);
    } catch (Throwable) {
      return $this->diagnosticError('catalog_plugin_install_failed', $operation);
    }

    return response()->json([
      'ok' => true,
      'plugin' => $this->freshPluginSummary((string) $installed['handle']),
      'installed' => [
        'handle' => $installed['handle'],
        'version' => $installed['version'],
        'enabled' => false,
        'database_setup' => $installed['database_setup'],
      ],
      'warnings' => [],
      'errors' => [],
    ], 201);
  }

  public function catalogUpdate(string $plugin): JsonResponse
  {
    $definition = $this->requirePlugin($plugin);

    if ($definition instanceof JsonResponse) {
      return $definition;
    }

    $installedVersion = $definition->versionText();

    if ($installedVersion === null) {
      return $this->apiError('plugin_version_missing', 'The plugin does not declare an installed version.');
    }

    $operation = new ExtensionOperation('plugin', 'update', 'download');
    $operation->identify($plugin, label: $definition->labelText());
    try {
      $result = $this->catalog->show($plugin);
      if (! $result->available || $result->plugin === null) {
        $status = str_contains(strtolower((string) $result->message), 'not found') ? 404 : 503;

        return $this->diagnosticError($status === 404 ? 'catalog_plugin_not_found' : 'plugin_catalog_unavailable', $operation, $status);
      }

      $installed = $this->catalogInstaller->update($result->plugin, $installedVersion, $operation);
      $operation->during('runtime');
      $this->runtime->refreshInstalledPackageAssets(
        (string) $installed['handle'],
        (string) $installed['version'],
        (string) $installed['path'],
      );
      $this->runtime->clearCompiledViews();
    } catch (Throwable) {
      return $this->diagnosticError('catalog_plugin_update_failed', $operation);
    }

    return $this->ok([
      'updated' => [
        'handle' => $installed['handle'],
        'previous_version' => $installedVersion,
        'version' => $installed['version'],
        'database_setup' => $installed['database_setup'],
      ],
      '_links' => [
        'plugin' => '/webadmin/api/plugins',
        'setup' => '/webadmin/api/plugins/'.rawurlencode((string) $installed['handle']).'/setup',
      ],
    ]);
  }

  public function enable(string $plugin): JsonResponse
  {
    $definition = $this->requirePlugin($plugin);

    if ($definition instanceof JsonResponse) {
      return $definition;
    }

    $operation = ExtensionOperation::plugin('enable', $definition);
    if ($error = $this->cmsCompatibilityError($definition, $operation)) {
      return $error;
    }

    $version = $definition->versionText();

    if ($version === null) {
      return $this->diagnosticError('plugin_version_missing', $operation);
    }

    try {
      app(EnablePlugin::class)->execute($definition, $version, operation: $operation);
      $operation->during('runtime');
      $this->runtime->refresh(registerRoutes: true);
    } catch (Throwable) {
      return $this->diagnosticError('plugin_enable_failed', $operation);
    }

    return $this->ok([
      'plugin' => $this->freshPluginSummary($definition->handle()),
    ]);
  }

  public function setup(string $plugin): JsonResponse
  {
    $definition = $this->requirePlugin($plugin);

    if ($definition instanceof JsonResponse) {
      return $definition;
    }

    $operation = ExtensionOperation::plugin('setup', $definition);
    if ($error = $this->cmsCompatibilityError($definition, $operation)) {
      return $error;
    }

    if (! $this->registry->isConfiguredEnabled($definition->handle())) {
      return $this->diagnosticError('plugin_not_enabled', $operation, 409);
    }

    $version = $definition->versionText();

    if ($version === null) {
      return $this->diagnosticError('plugin_version_missing', $operation);
    }

    try {
      $result = app(PluginDatabaseSetup::class)->run($definition, operation: $operation);
      $operation->during('runtime');
      $this->runtime->refresh(registerRoutes: true);
    } catch (Throwable) {
      return $this->diagnosticError('plugin_setup_failed', $operation);
    }

    return $this->ok([
      'plugin' => $this->freshPluginSummary($definition->handle()),
      'setup' => $this->publicSetupResult($result),
    ]);
  }

  public function disable(string $plugin): JsonResponse
  {
    $definition = $this->requirePlugin($plugin);

    if ($definition instanceof JsonResponse) {
      return $definition;
    }

    try {
      $this->plugins->disable($definition->handle());
      $this->runtime->refresh(registerRoutes: true);
    } catch (RuntimeException $exception) {
      return $this->apiError('plugin_disable_failed', $exception->getMessage());
    }

    return $this->ok([
      'plugin' => $this->freshPluginSummary($definition->handle()),
    ]);
  }

  public function uninstall(string $plugin): JsonResponse
  {
    $definition = $this->requirePlugin($plugin);

    if ($definition instanceof JsonResponse) {
      return $definition;
    }

    if (! $definition->isManuallyInstalled()) {
      return $this->apiError('plugin_not_manually_uploaded', 'Only manually uploaded plugins can be uninstalled through this API.', 409);
    }

    if ($this->registry->isConfiguredEnabled($definition->handle())) {
      return $this->apiError('plugin_must_be_disabled', 'Disable the plugin before uninstalling it.', 409);
    }

    $version = $definition->versionText();

    if ($version === null) {
      return $this->apiError('plugin_version_missing', 'The plugin does not declare an installable version.');
    }

    try {
      $this->plugins->uninstall($definition->handle(), $version, requireDisabled: true);
      $this->runtime->refresh(registerRoutes: true);
    } catch (RuntimeException $exception) {
      return $this->apiError('plugin_uninstall_failed', $exception->getMessage());
    }

    return $this->ok([
      'uninstalled' => [
        'handle' => $definition->handle(),
        'version' => $version,
      ],
    ]);
  }

  private function cmsCompatibilityError(PluginDefinition $plugin, ExtensionOperation $operation): ?JsonResponse
  {
    try {
      app(PluginCompatibility::class)->assertCompatible($plugin);
    } catch (RuntimeException) {
      $operation->during('compatibility');
      $requirement = app(PluginCompatibility::class)->diagnosticRequirement($plugin);
      if ($requirement !== null) {
        $operation->record();

        return $this->apiError('plugin_incompatible', $requirement, 409, $operation->context());
      }

      return $this->diagnosticError('plugin_incompatible', $operation, 409);
    }

    return null;
  }

  private function requirePlugin(string $handle): PluginDefinition|JsonResponse
  {
    if (! PluginDefinition::isValidHandle($handle)) {
      return $this->apiError('invalid_plugin_handle', 'Plugin handles must be kebab-case.');
    }

    $definition = $this->registry->get($handle);

    if (! $definition) {
      return $this->apiError('plugin_not_found', 'The requested plugin is not installed or registered.', 404);
    }

    return $definition;
  }

  private function freshPluginSummary(string $handle): ?array
  {
    app()->forgetInstance(PluginRegistry::class);
    $registry = app(PluginRegistry::class);

    foreach ($registry->summaries() as $plugin) {
      if (($plugin['handle'] ?? null) === $handle) {
        return $this->publicPlugin($plugin);
      }
    }

    return null;
  }

  /**
   * @param  array<string, mixed>  $plugin
   * @return array<string, mixed>
   */
  private function publicPlugin(array $plugin): array
  {
    unset($plugin['install_path']);

    return $plugin;
  }

  /**
   * @return array<string, mixed>
   */
  private function publicCatalogPlugin(CatalogPlugin $plugin): array
  {
    return [
      'handle' => $plugin->handle,
      'label' => $plugin->label,
      'summary' => $plugin->summary,
      'description' => $plugin->description,
      'vendor' => $plugin->vendor,
      'author' => $plugin->author,
      'compatibility_status' => $plugin->compatibilityStatus,
      'required_cms_version' => $plugin->displayRequiredCmsVersion(),
      'channel' => $plugin->displayChannel(),
      'status' => $plugin->displayStatus(),
      'installable' => $plugin->hasInstallableArtifact(),
      'pricing' => [
        'type' => $plugin->pricingType,
        'price_minor' => $plugin->priceMinor,
        'currency' => $plugin->priceCurrency,
        'billing_period' => $plugin->billingPeriod,
      ],
      'downloads' => [
        'total' => $plugin->downloadsTotal,
        'daily' => $plugin->dailyDownloads,
      ],
      'artwork' => [
        'card_url' => $plugin->artworkUrl,
        'alt' => $plugin->artworkAlt,
      ],
      'categories' => $plugin->categories,
      'permissions' => $plugin->declaredPermissions,
      'routes' => $plugin->declaredRoutes,
      'migrations' => $plugin->declaredMigrations,
      'providers' => $plugin->declaredProviders,
      'commands' => $plugin->declaredCommands,
      'urls' => [
        'website' => $plugin->firstWebsiteUrl(),
        'documentation' => $plugin->firstDocumentationUrl(),
        'support' => $plugin->firstSupportUrl(),
        'details' => $plugin->firstDetailsUrl(),
      ],
      'latest_compatible_release' => $this->publicCatalogRelease($plugin->latestCompatibleRelease),
      '_links' => [
        'self' => '/webadmin/api/plugins/catalog/'.rawurlencode($plugin->handle),
        'install' => '/webadmin/api/plugins/catalog/'.rawurlencode($plugin->handle).'/install',
      ],
    ];
  }

  /**
   * @return array<string, mixed>|null
   */
  private function publicCatalogRelease(?CatalogRelease $release): ?array
  {
    if ($release === null) {
      return null;
    }

    return [
      'version' => $release->version,
      'required_cms_version' => $release->requiredCmsVersion,
      'channel' => $release->channel,
      'status' => $release->status,
      'summary' => $release->displaySummary(),
      'highlights' => $release->highlights,
      'artifact' => [
        'filename' => $release->artifactFilename,
        'size' => $release->artifactSize,
        'validation_status' => $release->artifactStatus,
        'scan_status' => $release->scanStatus,
      ],
    ];
  }

  /**
   * @param  array<string, mixed>  $result
   * @return array<string, mixed>
   */
  private function publicSetupResult(array $result): array
  {
    return [
      'ran' => (bool) ($result['ran'] ?? false),
      'paths_count' => $result['paths_count'] ?? count($result['paths'] ?? []),
      'message' => $result['message'] ?? null,
    ];
  }

  private function ok(array $data): JsonResponse
  {
    return response()->json([
      'ok' => true,
      ...$data,
      'warnings' => [],
      'errors' => [],
    ]);
  }

  private function diagnosticError(string $code, ExtensionOperation $operation, int $status = 422): JsonResponse
  {
    return $this->apiError($code, $operation->fail(), $status, $operation->context());
  }

  private function apiError(string $code, string $message, int $status = 422, array $diagnostic = []): JsonResponse
  {
    return response()->json([
      'ok' => false,
      'code' => $code,
      'message' => $message,
      ...($diagnostic !== [] ? ['diagnostic' => $diagnostic] : []),
      'warnings' => [],
      'errors' => [
        [
          'path' => 'plugin',
          'message' => $message,
        ],
      ],
    ], $status);
  }
}
