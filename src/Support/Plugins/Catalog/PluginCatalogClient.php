<?php

namespace WebBlocks\Cms\Support\Plugins\Catalog;

use Illuminate\Foundation\Application;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Promises\LazyPromise;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use WebBlocks\Cms\Support\ExtensionsCatalog;
use WebBlocks\Cms\Support\WebBlocks;

class PluginCatalogClient
{
  public function installedReleases(array $handles): ?array
  {
    $public = $this->publicInstalledReleases($handles);
    if (! app(PrivateCatalogConnection::class)->configured()) {
      return $public;
    }
    $private = [];
    try {
      foreach (app(PrivatePluginCatalog::class)->browse() as $plugin) {
        if (in_array($plugin->handle, $handles, true) && $plugin->latestCompatibleRelease !== null) {
          $private[$plugin->handle] = $plugin->latestCompatibleRelease;
        }
      }
    } catch (PrivateCatalogException) {
      // Private availability never prevents public updates.
    }

    return $public === null ? ($private === [] ? null : $private) : array_replace($public, $private);
  }

  public function browse(): PluginCatalogResult
  {
    $public = $this->browsePublic();
    $privateAvailable = null;
    $plugins = $public->plugins;
    if (app(PrivateCatalogConnection::class)->configured()) {
      try {
        $private = app(PrivatePluginCatalog::class)->browse();
        $byHandle = [];
        foreach ([...$plugins, ...$private] as $plugin) {
          $byHandle[$plugin->handle] = $plugin;
        }
        $plugins = array_values($byHandle);
        $privateAvailable = true;
      } catch (PrivateCatalogException) {
        $privateAvailable = false;
      }
    }

    return new PluginCatalogResult($public->available || $privateAvailable === true, $plugins, $public->baseUrl, $public->cmsVersion, $public->message, $privateAvailable, $public->available);
  }

  public function show(string $handle): PluginCatalogDetailResult
  {
    $privateAvailable = null;
    if (app(PrivateCatalogConnection::class)->configured()) {
      try {
        $plugin = app(PrivatePluginCatalog::class)->show($handle);
        if ($plugin !== null) {
          return new PluginCatalogDetailResult(true, $plugin, PrivateCatalogHttp::origin(), $this->cmsVersion(), privateAvailable: true);
        }
        $privateAvailable = true;
      } catch (PrivateCatalogException) {
        // Public metadata and installations remain usable independently.
        $privateAvailable = false;
      }
    }

    $public = $this->showPublic($handle);

    return new PluginCatalogDetailResult($public->available, $public->plugin, $public->baseUrl, $public->cmsVersion,
      ! $public->available && $privateAvailable === false ? __('webblocks-cms::catalog-connection.unavailable') : $public->message, $privateAvailable);
  }

  /**
   * @param  list<string>  $handles
   * @return array<string, CatalogRelease>|null
   */
  private function publicInstalledReleases(array $handles): ?array
  {
    $baseUrl = ExtensionsCatalog::pluginBaseUrl();
    $cmsVersion = $this->cmsVersion();
    $responses = Http::pool(function (Pool $pool) use ($handles, $baseUrl, $cmsVersion): void {
      foreach ($handles as $handle) {
        $this->requestLatestRelease($pool->as($handle), $baseUrl, $handle, $cmsVersion);
      }
    }, concurrency: 5);

    $releases = [];
    foreach ($responses as $handle => $response) {
      if ($response instanceof Response && $response->notFound()) {
        continue;
      }
      $release = $response instanceof Response ? $this->parseLatestRelease($response) : null;
      if ($release === null || $release->version === null) {
        return null;
      }
      $releases[$handle] = $release;
    }

    return $releases;
  }

  private function browsePublic(): PluginCatalogResult
  {
    $baseUrl = ExtensionsCatalog::pluginBaseUrl();
    $cmsVersion = $this->cmsVersion();

    $request = Http::acceptJson()
      ->timeout((int) config('webblocks-plugins.catalog.timeout_seconds', 5))
      ->connectTimeout((int) config('webblocks-plugins.catalog.connect_timeout_seconds', 3))
      ->withHeaders([
        'User-Agent' => 'WebBlocks-CMS-Plugin-Catalog/'.$cmsVersion,
      ]);

    try {
      $response = $request->get($baseUrl.'/api/plugins', [
        'host_product' => 'webblocks-cms',
        'version' => $cmsVersion,
        'cms_version' => $cmsVersion,
        'listed' => '1',
        'visibility' => 'public',
        'include' => 'latest_compatible_release',
      ]);
    } catch (ConnectionException $exception) {
      Log::warning('Plugin Catalog unavailable.', [
        'base_url' => $baseUrl,
        'host_product' => 'webblocks-cms',
        'cms_version' => $cmsVersion,
        'error' => $exception->getMessage(),
      ]);

      return new PluginCatalogResult(false, [], $baseUrl, $cmsVersion, 'Plugin Catalog is not available right now. Please try again later.');
    }

    $payload = $response->json();

    if (! $response->successful() || ! is_array($payload)) {
      Log::warning('Plugin Catalog returned an invalid response.', [
        'base_url' => $baseUrl,
        'host_product' => 'webblocks-cms',
        'cms_version' => $cmsVersion,
        'status' => $response->status(),
      ]);

      return new PluginCatalogResult(false, [], $baseUrl, $cmsVersion, 'Plugin Catalog is not available right now. Please try again later.');
    }

    $plugins = $this->pluginsFromPayload($payload, $baseUrl, $cmsVersion);

    return new PluginCatalogResult(true, $plugins, $baseUrl, $cmsVersion);
  }

  private function showPublic(string $handle): PluginCatalogDetailResult
  {
    $baseUrl = ExtensionsCatalog::pluginBaseUrl();
    $cmsVersion = $this->cmsVersion();
    $handle = trim($handle);

    if ($handle === '') {
      return new PluginCatalogDetailResult(false, null, $baseUrl, $cmsVersion, 'Select a catalog plugin before opening details.');
    }

    $request = Http::acceptJson()
      ->timeout((int) config('webblocks-plugins.catalog.timeout_seconds', 5))
      ->connectTimeout((int) config('webblocks-plugins.catalog.connect_timeout_seconds', 3))
      ->withHeaders([
        'User-Agent' => 'WebBlocks-CMS-Plugin-Catalog/'.$cmsVersion,
      ]);

    try {
      $response = $request->get($baseUrl.'/api/plugins/'.rawurlencode($handle), [
        'host_product' => 'webblocks-cms',
        'version' => $cmsVersion,
        'cms_version' => $cmsVersion,
        'include' => 'latest_compatible_release',
      ]);
    } catch (ConnectionException $exception) {
      Log::warning('Plugin Catalog detail unavailable.', [
        'base_url' => $baseUrl,
        'host_product' => 'webblocks-cms',
        'handle' => $handle,
        'cms_version' => $cmsVersion,
        'error' => $exception->getMessage(),
      ]);

      return new PluginCatalogDetailResult(false, null, $baseUrl, $cmsVersion, 'Plugin Catalog is not available right now. Please try again later.');
    }

    $payload = $response->json();

    if ($response->status() === 404) {
      return new PluginCatalogDetailResult(false, null, $baseUrl, $cmsVersion, 'The requested catalog plugin was not found.');
    }

    if (! $response->successful() || ! is_array($payload)) {
      Log::warning('Plugin Catalog detail returned an invalid response.', [
        'base_url' => $baseUrl,
        'host_product' => 'webblocks-cms',
        'handle' => $handle,
        'cms_version' => $cmsVersion,
        'status' => $response->status(),
      ]);

      return new PluginCatalogDetailResult(false, null, $baseUrl, $cmsVersion, 'Plugin Catalog is not available right now. Please try again later.');
    }

    $pluginPayload = $this->pluginPayloadFromDetail($payload);

    if (! is_array($pluginPayload)) {
      return new PluginCatalogDetailResult(false, null, $baseUrl, $cmsVersion, 'The Plugin Catalog detail returned no plugin metadata.');
    }

    $latestRelease = $this->latestCompatibleRelease($baseUrl, $handle, $cmsVersion);
    $plugin = CatalogPlugin::fromArray($pluginPayload, $latestRelease);

    if ($plugin === null) {
      return new PluginCatalogDetailResult(false, null, $baseUrl, $cmsVersion, 'The Plugin Catalog detail returned incomplete plugin metadata.');
    }

    return new PluginCatalogDetailResult(true, $plugin, $baseUrl, $cmsVersion);
  }

  /**
   * @param  array<string, mixed>  $payload
   * @return array<int, CatalogPlugin>
   */
  private function pluginsFromPayload(array $payload, string $baseUrl, string $cmsVersion): array
  {
    $items = Arr::get($payload, 'data.plugins', Arr::get($payload, 'data', Arr::get($payload, 'plugins', [])));

    if (! is_array($items)) {
      return [];
    }

    $plugins = [];

    foreach ($items as $item) {
      if (! is_array($item)) {
        continue;
      }

      $handle = Arr::get($item, 'handle');
      $latestRelease = is_string($handle) && $handle !== ''
        ? $this->latestCompatibleRelease($baseUrl, $handle, $cmsVersion)
        : null;
      $plugin = CatalogPlugin::fromArray($item, $latestRelease);

      if ($plugin !== null) {
        $plugins[] = $plugin;
      }
    }

    return $plugins;
  }

  /**
   * @param  array<string, mixed>  $payload
   * @return array<string, mixed>|null
   */
  private function pluginPayloadFromDetail(array $payload): ?array
  {
    $pluginPayload = Arr::get($payload, 'data.plugin', Arr::get($payload, 'data', Arr::get($payload, 'plugin')));

    if (! is_array($pluginPayload)) {
      return null;
    }

    $latestRelease = Arr::get($payload, 'data.latest_release', Arr::get($payload, 'latest_release'));

    if (is_array($latestRelease) && ! array_key_exists('latest_release', $pluginPayload)) {
      $pluginPayload['latest_release'] = $latestRelease;
    }

    return $pluginPayload;
  }

  private function latestCompatibleRelease(string $baseUrl, string $handle, string $cmsVersion): ?CatalogRelease
  {
    try {
      $response = $this->requestLatestRelease(Http::acceptJson(), $baseUrl, $handle, $cmsVersion);
    } catch (ConnectionException $exception) {
      Log::info('Plugin Catalog latest compatible release lookup failed.', [
        'base_url' => $baseUrl,
        'host_product' => 'webblocks-cms',
        'handle' => $handle,
        'cms_version' => $cmsVersion,
        'error' => $exception->getMessage(),
      ]);

      return null;
    }

    return $this->parseLatestRelease($response);
  }

  private function requestLatestRelease(PendingRequest $request, string $baseUrl, string $handle, string $cmsVersion): Response|LazyPromise
  {
    return $request->acceptJson()
      ->timeout((int) config('webblocks-plugins.catalog.timeout_seconds', 5))
      ->connectTimeout((int) config('webblocks-plugins.catalog.connect_timeout_seconds', 3))
      ->withUserAgent('WebBlocks-CMS-Plugin-Catalog/'.$cmsVersion)
      ->get($baseUrl.'/api/plugins/'.rawurlencode($handle).'/latest', [
        'host_product' => 'webblocks-cms',
        'version' => $cmsVersion,
        'cms_version' => $cmsVersion,
        'php_version' => PHP_VERSION,
        'laravel_version' => Application::VERSION,
      ]);
  }

  private function parseLatestRelease(Response $response): ?CatalogRelease
  {
    if (! $response->successful()) {
      return null;
    }

    $payload = $response->json();
    $release = is_array($payload) ? $this->releasePayloadFromLatest($payload) : null;

    return is_array($release) && $release !== [] ? CatalogRelease::fromArray($release) : null;
  }

  /**
   * @param  array<string, mixed>  $payload
   * @return array<string, mixed>|null
   */
  private function releasePayloadFromLatest(array $payload): ?array
  {
    $release = Arr::get($payload, 'data.release', Arr::get($payload, 'data', Arr::get($payload, 'release')));

    if (! is_array($release)) {
      return null;
    }

    $artifact = Arr::get($payload, 'data.artifact', Arr::get($payload, 'artifact'));

    if (is_array($artifact) && ! array_key_exists('artifact', $release)) {
      $release['artifact'] = $artifact;
    }

    return $release;
  }

  private function cmsVersion(): string
  {
    return WebBlocks::version();
  }
}
