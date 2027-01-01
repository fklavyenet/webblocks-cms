<?php

namespace WebBlocks\Cms\Support\Applications;

use Illuminate\Support\Facades\Http;
use Throwable;
use WebBlocks\Cms\Support\Plugins\Catalog\PrivateCatalogConnection;
use WebBlocks\Cms\Support\Plugins\Catalog\PrivateCatalogException;
use WebBlocks\Cms\Support\Plugins\Catalog\PrivateCatalogHttp;
use WebBlocks\Cms\Support\WebBlocks;

final class ApplicationCatalog
{
  public const HANDLE = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/D';

  public const VERSION = '/^(?:0|[1-9][0-9]{0,8})\.(?:0|[1-9][0-9]{0,8})\.(?:0|[1-9][0-9]{0,8})$/D';

  public const MAX_BYTES = 52428800;

  public const FEATURES = ['locale.v1' => 'locale', 'resize.v1' => 'resize', 'navigation.v1' => 'navigation', 'guest-progress.v1' => 'guest_progress'];

  public function __construct(private PrivateCatalogConnection $connection, private PrivateCatalogHttp $http) {}

  public static function enabled(): bool
  {
    return app()->environment('local', 'testing') && config('cms.embedded_apps_pilot') === true;
  }

  public static function capabilities(): array
  {
    return self::enabled() && is_file(public_path('cms/js/public/application-host.js')) ? array_keys(self::FEATURES) : [];
  }

  private function credentials(): array
  {
    $status = $this->connection->status();
    // Keep the pilot on the validated development origin, even if a real connection exists.
    if (! self::enabled() || ! str_starts_with(PrivateCatalogHttp::origin(), 'http://127.0.0.1')
      || $status['status'] !== 'connected' || ! $status['installation_id'] || ! ($token = $this->connection->token())) {
      throw new PrivateCatalogException('disconnected');
    }

    return [$token, $status['installation_id']];
  }

  private function query(): array
  {
    return ['cms_version' => WebBlocks::version(), 'host' => self::capabilities()];
  }

  public function browse(): array
  {
    $data = $this->http->request('GET', 'embedded-apps', $this->query(), ...$this->credentials());
    $apps = $data['embedded_apps'] ?? null;
    if (! is_array($apps) || ! array_is_list($apps)) {
      throw new PrivateCatalogException;
    }
    $catalog = [];
    foreach ($apps as $app) {
      $item = $this->application($app);
      if (isset($catalog[$item['handle']])) {
        throw new PrivateCatalogException;
      }
      $catalog[$item['handle']] = $item;
    }

    return $catalog;
  }

  public function selected(string $handle, string $version, string $sha256): array
  {
    if (! preg_match(self::HANDLE, $handle) || ! preg_match(self::VERSION, $version)) {
      throw new PrivateCatalogException;
    }
    $app = $this->application($this->http->request('GET', 'embedded-apps/'.$handle, $this->query(), ...$this->credentials()));
    $release = $app['releases'][$version] ?? null;
    if ($app['handle'] !== $handle || ! $release || ! hash_equals($release['sha256'], $sha256) || ! $release['compatible']) {
      throw new PrivateCatalogException('incompatible');
    }

    return $release;
  }

  private function application(mixed $app): array
  {
    $handle = $app['handle'] ?? null;
    if (! is_string($handle) || strlen($handle) > 63 || ! preg_match(self::HANDLE, $handle)
      || ! is_string($app['name'] ?? null) || trim($app['name']) === '' || mb_strlen($app['name']) > 255
      || ! is_array($app['releases'] ?? null) || ! array_is_list($app['releases'])) {
      throw new PrivateCatalogException;
    }
    $releases = [];
    foreach ($app['releases'] as $row) {
      if (! is_array($row) || ($row['handle'] ?? null) !== $handle || ($row['schemaVersion'] ?? null) !== 1
        || ($row['type'] ?? null) !== 'embedded-app' || ($row['entry'] ?? null) !== 'index.html'
        || ($row['visibility'] ?? null) !== 'private' || ($row['status'] ?? null) !== 'published'
        || ($row['renderMode'] ?? null) !== 'iframe' || ($row['distributionRights'] ?? null) !== true
        || ! is_string($row['name'] ?? null) || trim($row['name']) === '' || mb_strlen($row['name']) > 100
        || ! is_string($row['license'] ?? null) || trim($row['license']) === ''
        || ! is_string($row['releaseNotes'] ?? null) || trim($row['releaseNotes']) === '' || mb_strlen($row['releaseNotes']) > 10000 || mb_strlen($row['license']) > 255
        || ! is_string($row['version'] ?? null) || strlen($row['version']) > 64 || ! preg_match(self::VERSION, $row['version'])
        || isset($releases[$row['version']]) || ! is_string($row['sha256'] ?? null) || ! preg_match('/^[a-f0-9]{64}$/D', $row['sha256'])
        || ! is_int($row['size_bytes'] ?? null) || $row['size_bytes'] < 1 || $row['size_bytes'] > self::MAX_BYTES
        || ! is_bool($row['compatible'] ?? null)) {
        throw new PrivateCatalogException;
      }
      if (array_diff(array_keys($row), ['schemaVersion', 'type', 'handle', 'name', 'version', 'entry', 'renderMode', 'testedCms', 'visibility', 'status', 'host', 'sha256', 'releaseNotes', 'license', 'distributionRights', 'size_bytes', 'compatible', 'download_url'])
        || ! is_array($row['host'] ?? null) || array_diff(array_keys($row['host']), ['required', 'optional'])) {
        throw new PrivateCatalogException;
      }
      $tested = $this->strings($row['testedCms'] ?? null, self::VERSION);
      $required = $this->strings($row['host']['required'] ?? null);
      $optional = $this->strings($row['host']['optional'] ?? null);
      if (! $tested || count($tested) > 100 || count($optional) > 64 || count($required) > 64 || array_intersect($required, $optional)) {
        throw new PrivateCatalogException;
      }
      $url = $row['download_url'] ?? null;
      if ($url !== null && (! is_string($url) || explode('?', $url, 2)[0] !== $this->endpoint($handle, $row['version']))) {
        throw new PrivateCatalogException;
      }
      $missing = array_values(array_diff($required, self::capabilities()));
      $releases[$row['version']] = [
        'handle' => $handle, 'name' => $row['name'], 'version' => $row['version'], 'sha256' => $row['sha256'],
        'size_bytes' => $row['size_bytes'], 'releaseNotes' => $row['releaseNotes'], 'license' => $row['license'],
        'testedCms' => $tested, 'host' => compact('required', 'optional'), 'missing' => $missing,
        'compatible' => $url !== null && $row['compatible'] && ! $missing && in_array(WebBlocks::version(), $tested, true),
      ];
    }
    uksort($releases, fn ($a, $b) => version_compare($b, $a));

    return ['handle' => $handle, 'name' => $app['name'], 'releases' => $releases];
  }

  private function strings(mixed $list, string $pattern = '/^[a-z][a-z0-9-]*\.v[1-9][0-9]*$/D'): array
  {
    if (! is_array($list) || ! array_is_list($list)) {
      throw new PrivateCatalogException;
    }
    foreach ($list as $value) {
      if (! is_string($value) || strlen($value) > 64 || ! preg_match($pattern, $value)) {
        throw new PrivateCatalogException;
      }
    }
    if (count(array_unique($list)) !== count($list)) {
      throw new PrivateCatalogException;
    }

    return $list;
  }

  private function endpoint(string $handle, string $version): string
  {
    return PrivateCatalogHttp::origin().'/api/private/catalog/embedded-apps/'.$handle.'/releases/'.$version.'/download';
  }

  public function download(array $release, string $destination): void
  {
    // Rebuild the endpoint and query. Never forward a credential to a supplied URL.
    [$token, $id] = $this->credentials();
    $size = $release['size_bytes'];
    try {
      $response = Http::withToken($token)->withHeaders(['X-WebBlocks-Installation' => $id])
        ->accept('application/zip')->withoutRedirecting()->connectTimeout(3)->timeout(30)
        ->withOptions(['decode_content' => false, 'progress' => static function ($total, $received) use ($size): void {
          if ($total > $size || $received > $size) {
            throw new PrivateCatalogException;
          }
        }])->sink($destination)->get($this->endpoint($release['handle'], $release['version']), $this->query());
      if (! $response->ok()) {
        throw new PrivateCatalogException;
      }
    } catch (Throwable) {
      throw new PrivateCatalogException;
    }
  }
}
