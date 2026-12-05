<?php

namespace WebBlocks\Cms\Support\Plugins\Catalog;

use Illuminate\Support\Facades\Crypt;
use Throwable;

final class PrivatePluginCatalog
{
  public function __construct(private readonly PrivateCatalogConnection $connection, private readonly PrivateCatalogHttp $http) {}

  /** @return list<CatalogPlugin> */
  public function browse(): array
  {
    [$data, $credential] = $this->fetch('plugins');
    if (! is_array($data['plugins'] ?? null) || ! array_is_list($data['plugins'])
      || ($data['consumer']['installation_id'] ?? null) !== $this->connection->installationId()) {
      $this->connection->observe($credential, ['status' => 'unavailable']);
      throw new PrivateCatalogException;
    }
    try {
      $plugins = array_map(fn ($item) => is_array($item) ? $this->http->validatePlugin($item) : throw new PrivateCatalogException, $data['plugins']);
    } catch (Throwable) {
      $this->connection->observe($credential, ['status' => 'unavailable']);
      throw new PrivateCatalogException;
    }
    $this->connection->observe($credential, ['status' => 'connected']);

    return $plugins;
  }

  public function show(string $handle): ?CatalogPlugin
  {
    $credential = $this->connection->value('credential');
    try {
      [$data, $credential] = $this->fetch('plugins/'.rawurlencode($handle));
      $plugin = $this->http->validatePlugin($data);
      if ($plugin->handle !== $handle) {
        throw new PrivateCatalogException;
      }

      return $plugin;
    } catch (PrivateCatalogException $exception) {
      if ($exception->reason === 'not_found') {
        return null;
      }
      if ($exception->reason === 'unavailable') {
        $this->connection->observe($credential, ['status' => 'unavailable']);
      }
      throw $exception;
    }
  }

  private function fetch(string $path): array
  {
    $credential = $this->connection->value('credential');
    try {
      $token = $credential === null ? null : Crypt::decryptString($credential);
      if ($token === null) {
        throw new PrivateCatalogException('disconnected');
      }
      $data = $this->http->request('GET', $path, token: $token, installation: $this->connection->installationId());
      $this->connection->observe($credential, ['status' => 'connected', 'checked_at' => now()->toIso8601String()]);

      return [$data, $credential];
    } catch (Throwable $exception) {
      $reason = $exception instanceof PrivateCatalogException ? $exception->reason : 'unavailable';
      if ($reason !== 'not_found') {
        $this->connection->observe($credential, ['status' => in_array($reason, ['unauthorized', 'installation_mismatch'], true) ? $reason : 'unavailable', 'checked_at' => now()->toIso8601String()]);
      }
      throw new PrivateCatalogException($reason);
    }
  }
}
