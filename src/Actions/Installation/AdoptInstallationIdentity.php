<?php

namespace WebBlocks\Cms\Actions\Installation;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;
use WebBlocks\Cms\Support\Installation\InstallationEnvironmentProbe;
use WebBlocks\Cms\Support\Installation\InstallationIdentityRepository;
use WebBlocks\Cms\Support\Installation\InstallationSchema;

final class AdoptInstallationIdentity
{
  public function execute(bool $fresh = false, bool $restored = false): ?string
  {
    InstallationSchema::ensure();
    if (! $restored && DB::table(InstallationSchema::RECOVERY)->whereNull('completed_at')->exists()) {
      return app(InstallationIdentityRepository::class)->id();
    }
    // Autocommit admission before taking the row lock; avoid shared-insert deadlocks.
    DB::table('wbcms_installations')->insertOrIgnore(['id' => 1, 'adopted_at' => now('UTC'), 'state' => 'initializing']);

    return DB::transaction(function () use ($fresh, $restored): ?string {
      $row = DB::table('wbcms_installations')->where('id', 1)->lockForUpdate()->first();
      if ($row->installation_id !== null) {
        if (! Str::isUuid($row->installation_id)) {
          DB::table('wbcms_installations')->where('id', 1)->update(['state' => 'needs_review']);

          return null;
        }

        return $row->installation_id;
      }
      try {
        $aliases = $this->sources($fresh, $restored);
      } catch (\RuntimeException) {
        DB::table('wbcms_installations')->where('id', 1)->update(['state' => 'needs_review']);

        return null;
      }
      $id = $aliases['legacy_panel_uuid'] ?? $aliases['legacy_client_uuid'] ?? (string) Str::uuid();
      $day = DB::table('wbcms_system_settings')->where('key', 'telemetry.first_installation_day')->value('value');
      DB::table('wbcms_installations')->where('id', 1)->update([
        'installation_id' => $id, 'state' => 'bound', 'revision' => 1,
        'installed_at' => $fresh ? now('UTC') : null,
        'installed_on' => $fresh ? now('UTC')->toDateString() : ($this->validDay($day) ? $day : null),
      ]);
      foreach ($aliases as $kind => $value) {
        DB::table('wbcms_installation_aliases')->insertOrIgnore(['kind' => $kind, 'value' => $value, 'state' => 'pending']);
      }
      DB::table('wbcms_installation_bindings')->updateOrInsert(['id' => 1], [...app(InstallationEnvironmentProbe::class)->signals(), 'bound_at' => now('UTC')]);
      foreach (['private-catalog' => DB::table('wbcms_system_settings')->where('key', 'private_catalog.installation_id')->value('value'),
        'publisher-test' => config('webblocks-updates.test.installation_id')] as $service => $remote) {
        DB::table('wbcms_installation_connections')->insertOrIgnore(['service' => $service, 'remote_id' => is_string($remote) ? $remote : null, 'state' => 'active']);
      }
      DB::table('wbcms_installation_events')->insert(['operation_id' => (string) Str::uuid(), 'kind' => 'adopt', 'result_uuid' => $id, 'occurred_at' => now('UTC')]);

      return $id;
    }, 3);
  }

  private function sources(bool $fresh, bool $restored): array
  {
    $result = [];
    $sql = DB::table('wbcms_system_settings')->where('key', 'telemetry.installation_id')->value('value');
    if ($sql !== null && $sql !== '') {
      $result['legacy_panel_uuid'] = $this->uuid($sql);
    }
    if ($restored) {
    return $result;
    }
    $root = storage_path(trim((string) config('webblocks-updates.installer.workspace_root', 'app/system-updates'), '/'));
    foreach (['legacy_client_uuid' => $root.'/installation-id', 'production_v2' => $root.'/production-identity-'.hash('sha256', 'webblocks-cms')] as $kind => $path) {
      if (! file_exists($path) && ! is_link($path)) {
        continue;
      }
      if (is_link($path) || ! is_file($path) || ! is_readable($path) || filesize($path) > 1024) {
        throw new \RuntimeException('identity_source_unreadable');
      }
      try {
        $value = @file_get_contents($path);
      } catch (Throwable) {
        $value = false;
      }
      if (! is_string($value)) {
        throw new \RuntimeException('identity_source_unreadable');
      }
      $value = trim($value);
      if ($kind === 'production_v2') {
        if (! preg_match('/\A[a-f0-9]{64}\z/', $value)) {
          throw new \RuntimeException('identity_source_invalid');
        }
        $result[$kind] = $value;
      } else {
        $result[$kind] = $this->uuid($value);
      }
    }

    if (! $fresh && ! isset($result['production_v2'])) {
      $key = (string) config('app.key', '');
      if (str_starts_with($key, 'base64:')) {
      $key = base64_decode(substr($key, 7), true) ?: '';
      }
      if (strlen($key) >= 32) {
        // Read-only historical candidate, never the canonical identity or a new file.
        $result['production_v2'] = hash_hmac('sha256', 'webblocks-production-telemetry-v2|webblocks-cms', $key);
      }
    }

    return $result;
  }

  private function validDay(mixed $value): bool
  {
    if (! is_string($value)) {
    return false;
    }
    $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, new \DateTimeZone('UTC'));

    return $date !== false && $date->format('Y-m-d') === $value && $value <= now('UTC')->toDateString();
  }

  private function uuid(mixed $value): string
  {
    if (! is_string($value) || ! Str::isUuid(trim($value))) {
      throw new \RuntimeException('identity_source_invalid');
    }

    return trim($value);
  }
}
