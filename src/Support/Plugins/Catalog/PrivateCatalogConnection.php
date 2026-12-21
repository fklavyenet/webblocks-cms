<?php

namespace WebBlocks\Cms\Support\Plugins\Catalog;

use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use WebBlocks\Cms\Models\SystemSetting;
use WebBlocks\Cms\Support\Installation\InstallationIdentityRepository;

/** Fixed scalar SQL records, deliberately outside readable system settings. */
final class PrivateCatalogConnection
{
  private const PREFIX = 'private_catalog.';

  public function installationId(): ?string
  {
    $existing = $this->value('installation_id');
    $id = $existing ?? app(InstallationIdentityRepository::class)->id();

    return is_string($id) && $id !== '' ? $id : null;
  }

  public function value(string $key): ?string
  {
    try {
      return SystemSetting::query()->where('key', self::PREFIX.$key)->value('value');
    } catch (QueryException) {
      // Public catalogs also operate while an installation is being prepared.
      return null;
    }
  }

  public function write(array $values): void
  {
    DB::transaction(function () use ($values): void {
      foreach ($values as $key => $value) {
        SystemSetting::query()->updateOrCreate(['key' => self::PREFIX.$key], ['value' => $value]);
      }
    });
  }

  public function token(): ?string
  {
    $encrypted = $this->value('credential');

    return $encrypted === null ? null : Crypt::decryptString($encrypted);
  }

  public function observe(?string $credential, array $values): void
  {
    DB::transaction(function () use ($credential, $values): void {
      $current = SystemSetting::query()->where('key', self::PREFIX.'credential')->lockForUpdate()->first();
      if ($credential !== null && $current?->value === $credential) {
        $this->write($values);
      }
    });
  }

  public function configured(): bool
  {
    return $this->value('credential') !== null;
  }

  public function fingerprint(): string
  {
    $expiry = $this->value('expires_at');
    $expired = $expiry !== null && Carbon::parse($expiry)->isPast();
    try {
      $origin = PrivateCatalogHttp::origin();
    } catch (PrivateCatalogException) {
      $origin = 'invalid';
    }

    return hash('sha256', ($this->value('credential') ?? '').'|'.$this->value('status').'|'.($expired ? 'expired' : 'active').'|'.$origin);
  }

  public function status(): array
  {
    $configured = $this->configured();
    $state = $configured ? ($this->value('status') ?? 'unchecked') : 'disconnected';
    try {
      $url = PrivateCatalogHttp::installationUrl();
    } catch (PrivateCatalogException) {
      $url = null;
      $state = 'installation_url_invalid';
    }
    $expiry = $this->value('expires_at');
    if ($configured && $expiry !== null && Carbon::parse($expiry)->isPast()) {
      $state = 'unauthorized';
    }

    if (! app(InstallationIdentityRepository::class)->mayUseConnection('private-catalog')) {
    $state = 'installation_mismatch';
    }

    return [
      'installation_id' => $this->installationId(),
      'installation_url' => $url,
      'configured' => $configured,
      'status' => $state,
      'name' => $this->value('name'),
      'expires_at' => $this->value('expires_at'),
      'checked_at' => $this->value('checked_at'),
      'remote_disconnect_confirmed' => $this->value('remote_disconnect_confirmed') === '1',
      'remote_disconnect_pending' => $this->value('remote_disconnect_confirmed') === '0',
    ];
  }
}
