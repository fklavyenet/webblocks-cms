<?php

namespace WebBlocks\Cms\Support\System\Updates;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Arr;
use WebBlocks\Cms\Support\Updates\Client\Apply\ComposerPackageApplyStrategy;
use WebBlocks\Cms\Support\Updates\Client\Apply\PackageApplyStrategy;
use WebBlocks\Cms\Support\Updates\Client\Contracts\TelemetryProvider;
use WebBlocks\Cms\Support\Updates\Client\Contracts\UpdateRequestAuthorizer;
use WebBlocks\Cms\Support\Updates\Client\Support\Version\ConfigVersionResolver;
use WebBlocks\Cms\Support\Updates\Client\Updates\UpdateServerClient;
use WebBlocks\Cms\Support\WebBlocks;
use WebBlocks\Cms\WebBlocksCmsServiceProvider;

final class CmsPublisherClientConfigurator
{
  public function __construct(private readonly Application $app) {}

  public function configure(): void
  {
    $this->configureTranslations();
    $this->app->bind(PackageApplyStrategy::class, CmsPackageApplyStrategy::class);
    $this->app->bind(ComposerPackageApplyStrategy::class, CmsPublisherPackageApplyStrategy::class);
    $this->app->bind(UpdateRequestAuthorizer::class, CmsPublisherTestAccess::class);
    $this->app->bind(TelemetryProvider::class, InstallationTelemetry::class);
    $this->app->bindIf(UpdateServerClient::class, InventoryReportingUpdateClient::class);
    $config = $this->app['config'];
    $runtimeRoot = dirname(__DIR__, 4);

    $config->set('publisher-client.product', 'webblocks-cms');
    $config->set('publisher-client.product_name', 'WebBlocks CMS');
    $config->set('publisher-client.channel', (string) config('webblocks-updates.channel', 'stable'));
    $config->set('publisher-client.server_url', (string) config('webblocks-updates.server_url'));
    $config->set('publisher-client.latest_path', (string) config('webblocks-updates.latest_path', '/api/updates/latest'));
    $config->set('publisher-client.apply.workspace_root', (string) config('webblocks-updates.installer.workspace_root', 'app/system-updates'));
    $config->set('publisher-client.apply.download_timeout_seconds', (int) config('webblocks-updates.installer.download_timeout_seconds', 120));
    $config->set('publisher-client.lock.name', (string) config('webblocks-updates.installer.lock_name', 'system-updates:run'));
    $config->set('publisher-client.lock.ttl_seconds', (int) config('webblocks-updates.installer.lock_ttl_seconds', 7200));
    $config->set('publisher-client.apply.strategy', 'composer-package');
    $config->set('publisher-client.apply.target_path', $runtimeRoot);
    $config->set('publisher-client.apply.enforce_active_runtime_target', true);
    $config->set('publisher-client.apply.composer_install', false);
    $config->set('publisher-client.apply.prepare_before_backup', true);
    $config->set('publisher-client.apply.sync_composer_metadata', false);
    $config->set('publisher-client.signature.required', true);
    $config->set('publisher-client.checksum_required', true);
    $config->set('publisher-client.apply.composer_advance_exact_pin', true);
    $config->set('publisher-client.apply.composer_update_dependencies', true);
    $config->set('publisher-client.apply.composer_lock_only', false);
    $config->set('publisher-client.apply.package_validation.allowed_roots', [
      'composer.json', 'LICENSE', 'src', 'routes', 'resources', 'database', 'config', 'public', 'stubs',
    ]);
    $config->set('publisher-client.apply.package_validation.forbidden_content_patterns', []);
    $config->set('publisher-client.apply.package_validation.content_scan_excluded_paths', []);
    $config->set('publisher-client.apply.package_validation.required_paths', ['src', 'composer.json', 'LICENSE']);
    $config->set('publisher-client.apply.package_file_promotions', []);
    $config->set('publisher-client.package.name', 'fklavyenet/webblocks-cms');
    $config->set('publisher-client.package.service_provider', WebBlocksCmsServiceProvider::class);
    $config->set('publisher-client.version.resolver', ConfigVersionResolver::class);
    $config->set('publisher-client.version.source', WebBlocks::VERSION);
    $config->set('publisher-client.version.const_file', 'src/Support/WebBlocks.php');
    $config->set('publisher-client.version.const_name', 'VERSION');
    $config->set('publisher-client.migrations.enabled', false);
    $config->set('publisher-client.commands.allowed', []);
    $config->set('publisher-client.commands.post_apply', []);
  }

  public function assertUpdatesEnabled(): void
  {
    foreach ([
      'webblocks-updates.enabled' => 'WEBBLOCKS_UPDATES_ENABLED',
      'publisher-client.enabled' => 'PUBLISHER_CLIENT_ENABLED',
      'publisher-client.web_run_enabled' => 'PUBLISHER_CLIENT_WEB_RUN_ENABLED',
    ] as $configKey => $setting) {
      if (! $this->app['config']->get($configKey, true)) {
        throw new UpdateException(__('webblocks-cms::admin.update_chain.disabled', ['setting' => $setting]));
      }
    }
  }

  private function configureTranslations(): void
  {
    $directory = dirname(__DIR__, 2).'/Updates/Client/Resources/lang';
    $translator = $this->app['translator'];
    $translator->addNamespace('publisher-client', $directory);

    foreach (glob($directory.'/*/updates.php') ?: [] as $path) {
      $locale = basename(dirname($path));
      $lines = $translator->getLoader()->load($locale, 'updates', 'publisher-client');
      // Rebinding alone leaves another client's previously loaded group cached.
      // Reload only update messages, retaining host overrides and other groups.
      $translator->addLines(Arr::dot(['updates' => $lines]), $locale, 'publisher-client');
    }
  }
}
