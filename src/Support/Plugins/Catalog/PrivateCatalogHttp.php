<?php

namespace WebBlocks\Cms\Support\Plugins\Catalog;

use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Http;
use Throwable;
use WebBlocks\Cms\Support\Installation\InstallationIdentityRepository;
use WebBlocks\Cms\Support\WebBlocks;

final class PrivateCatalogHttp
{
  public static function origin(): string
  {
    $override = config('webblocks-plugins.catalog.private_development_origin');
    if (app()->environment('local', 'testing') && is_string($override) && $override !== '') {
      if (! preg_match('~^http://127\.0\.0\.1(?::[1-9][0-9]{0,4})?$~D', $override)
        || filter_var($override, FILTER_VALIDATE_URL) === false) {
        throw new PrivateCatalogException;
      }

      return $override;
    }

    return 'https://extensions.webblocksui.com';
  }

  public static function installationUrl(): string
  {
    $url = trim((string) config('app.url'));
    $parts = parse_url($url);
    $scheme = strtolower($parts['scheme'] ?? '');
    $host = strtolower($parts['host'] ?? '');
    if (! is_array($parts) || array_diff(array_keys($parts), ['scheme', 'host', 'port', 'path']) !== []
      || ! in_array($parts['path'] ?? '', ['', '/'], true) || $host === '' || filter_var($url, FILTER_VALIDATE_URL) === false
      || ($scheme !== 'https' && ! (app()->environment('local', 'testing') && $scheme === 'http' && $host === '127.0.0.1'))) {
      throw new PrivateCatalogException('installation_url_invalid');
    }

    $port = $parts['port'] ?? null;

    return $scheme.'://'.$host.($port !== null && ! ($scheme === 'https' && $port === 443) ? ':'.$port : '');
  }

  public function request(string $method, string $path, array $data = [], ?string $token = null, ?string $installation = null): array
  {
    if (! ($path === 'pair' && app(InstallationIdentityRepository::class)->mayReport()) && ! app(InstallationIdentityRepository::class)->mayUseConnection('private-catalog')) {
      throw new PrivateCatalogException('installation_mismatch');
    }
    try {
      $request = Http::acceptJson()->asJson()->connectTimeout(3)->timeout(10)->withoutRedirecting()
        ->withOptions(['progress' => static function ($total, $downloaded): void {
          if ($total > 2097152 || $downloaded > 2097152) {
            throw new PrivateCatalogException;
          }
        }]);
      if ($token !== null) {
        $request = $request->withToken($token)->withHeaders(['X-WebBlocks-Installation' => $installation]);
      }
      if ($method === 'GET') {
        $data += ['cms_version' => WebBlocks::version(), 'php_version' => PHP_VERSION, 'laravel_version' => Application::VERSION];
      }
      $response = $request->send($method, self::origin().'/api/private/catalog/'.$path, [$method === 'GET' ? 'query' : 'json' => $data]);
      if (! $response->successful()) {
        throw new PrivateCatalogException(match ($response->status()) {
          401 => 'unauthorized', 403 => 'installation_mismatch', 404 => 'not_found', 422 => 'pairing_invalid', default => 'unavailable',
        });
      }
      $payload = strlen($response->body()) <= 2097152 ? $response->json('data') : null;
      if (! is_array($payload)) {
        throw new PrivateCatalogException;
      }

      return $payload;
    } catch (PrivateCatalogException $exception) {
      throw $exception;
    } catch (Throwable) {
      // Transport exceptions can contain request headers/URLs. Never expose them.
      throw new PrivateCatalogException;
    }
  }

  public function validatePlugin(array $payload): CatalogPlugin
  {
    if (! is_string($payload['handle'] ?? null) || ! preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $payload['handle'])
      || ($payload['status'] ?? null) !== 'unlisted' || ! array_key_exists('latest_compatible_release', $payload)
      || ! in_array($payload['compatibility_status'] ?? null, ['compatible', 'incompatible'], true)) {
      throw new PrivateCatalogException;
    }
    $release = $payload['latest_compatible_release'];
    if ($release !== null) {
      $artifact = is_array($release) ? ($release['artifact'] ?? []) : [];
      $url = $artifact['download_url'] ?? '';
      if (! is_array($release) || ! is_string($release['version'] ?? null)
        || ($release['channel'] ?? null) !== 'stable' || ($release['status'] ?? null) !== 'published'
        || ! is_string($url) || ! str_starts_with($url, self::origin().'/api/private/catalog/artifacts/')
        || ! preg_match('/^[a-f0-9]{64}$/D', $artifact['checksum_sha256'] ?? '')
        || ($artifact['validation_status'] ?? null) !== 'passed'
        || ! is_int($artifact['size_bytes'] ?? null) || $artifact['size_bytes'] < 1
        || ! is_string($artifact['file_name'] ?? null) || ! str_ends_with($artifact['file_name'], '.zip')) {
        throw new PrivateCatalogException;
      }
    }

    return CatalogPlugin::fromArray($payload) ?? throw new PrivateCatalogException;
  }
}
