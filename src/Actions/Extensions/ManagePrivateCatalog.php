<?php

namespace WebBlocks\Cms\Actions\Extensions;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use WebBlocks\Cms\Policies\Plugins\PrivateCatalogPolicy;
use WebBlocks\Cms\Support\Installation\InstallationIdentityRepository;
use WebBlocks\Cms\Support\Plugins\Catalog\PrivateCatalogConnection;
use WebBlocks\Cms\Support\Plugins\Catalog\PrivateCatalogException;
use WebBlocks\Cms\Support\Plugins\Catalog\PrivateCatalogHttp;
use WebBlocks\Cms\Support\Plugins\Catalog\PrivatePluginCatalog;

final class ManagePrivateCatalog
{
  public function __construct(private readonly PrivateCatalogConnection $connection, private readonly PrivateCatalogHttp $http) {}

  public function execute(Request $request, string $operation, ?string $code = null): array
  {
    abort_unless(app(PrivateCatalogPolicy::class)->manage($request), 403);
    $lock = Cache::lock('webblocks-cms:private-catalog-connection', 60);
    if (! $lock->get()) {
      throw new PrivateCatalogException('in_progress');
    }
    try {
      match ($operation) {
        'pair' => $this->pair($code ?? ''),
        'check' => $this->check(),
        'disconnect' => $this->disconnect(),
        default => throw new PrivateCatalogException,
      };

      return $this->connection->status();
    } finally {
      $lock->release();
    }
  }

  private function pair(string $code): void
  {
    if (! preg_match('/^wbpair_[a-f0-9]{64}$/D', $code)) {
      throw new PrivateCatalogException('pairing_invalid');
    }
    $identity = app(InstallationIdentityRepository::class);
    $quarantined = $identity->record() !== null && DB::table('wbcms_installation_connections')->where('service', 'private-catalog')->value('state') === 'quarantined';
    $id = $quarantined ? $identity->id() : $this->connection->installationId();
    if ($id === null) {
    throw new PrivateCatalogException('installation_mismatch');
    }
    $data = $this->http->request('POST', 'pair', ['code' => $code, 'installation_id' => $id, 'installation_url' => PrivateCatalogHttp::installationUrl()]);
    $token = $data['token'] ?? null;
    $expiry = $data['expires_at'] ?? null;
    try {
      $expires = is_string($expiry) ? Carbon::parse($expiry) : null;
    } catch (\Throwable) {
      throw new PrivateCatalogException;
    }
    if (($data['installation_id'] ?? null) !== $id || ! is_int($data['consumer_id'] ?? null)
      || ! is_string($token) || ! preg_match('/^wbinst_[a-f0-9]{64}$/D', $token)
      || ! $expires?->isFuture() || $expires->greaterThan(now()->addDays(366))
      || ($data['catalog_url'] ?? null) !== PrivateCatalogHttp::origin().'/api/private/catalog/plugins'
      || ! is_string($data['name'] ?? null)) {
      throw new PrivateCatalogException;
    }
    $this->connection->write([
      'installation_id' => $id, 'credential' => Crypt::encryptString($token), 'expires_at' => $expires->toIso8601String(),
      'name' => mb_substr($data['name'], 0, 255), 'status' => 'connected', 'checked_at' => now()->toIso8601String(),
      'remote_disconnect_confirmed' => null,
    ]);
    if ($identity->record() !== null) {
      DB::table('wbcms_installation_connections')->updateOrInsert(['service' => 'private-catalog'], ['remote_id' => $id, 'state' => 'active']);
    }
  }

  private function check(): void
  {
    if (! $this->connection->configured()) {
      throw new PrivateCatalogException('disconnected');
    }
    app(PrivatePluginCatalog::class)->browse();
  }

  private function disconnect(): void
  {
    $configured = $this->connection->configured();
    $confirmed = ! $configured && $this->connection->value('remote_disconnect_confirmed') === '1';
    try {
      if ($configured) {
        $data = $this->http->request('POST', 'disconnect', token: $this->connection->token(), installation: $this->connection->installationId());
        $confirmed = ($data['disconnected'] ?? null) === true;
      }
    } catch (\Throwable) {
      $confirmed = false;
    }
    $this->connection->write([
      'credential' => null, 'expires_at' => null, 'name' => null, 'status' => 'disconnected',
      'checked_at' => now()->toIso8601String(), 'remote_disconnect_confirmed' => $confirmed ? '1' : '0',
    ]);
  }
}
