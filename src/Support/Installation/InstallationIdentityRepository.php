<?php

namespace WebBlocks\Cms\Support\Installation;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use WebBlocks\Cms\Support\Install\InstallState;

/** The UUID has one authority: the existing scalar system setting. Reads never create it. */
final class InstallationIdentityRepository
{
  public const KEY = 'telemetry.installation_id';

  public function record(): ?object
  {
    if (! Schema::hasTable('wbcms_system_settings')) {
      return null;
    }
    $setting = DB::table('wbcms_system_settings')->where('key', self::KEY)->first();
    if ($setting === null) {
      return null;
    }
    $day = DB::table('wbcms_system_settings')->where('key', InstallState::FIRST_INSTALLATION_DAY)->value('value');

    return (object) ['installation_id' => $setting->value, 'installed_at' => null,
      'installed_on' => self::validDay($day) ? $day : null, 'adopted_at' => null, 'revision' => null];
  }

  public static function validDay(mixed $day): bool
  {
    if (! is_string($day)) {
      return false;
    }
    $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $day, new \DateTimeZone('UTC'));

    return $date !== false && $date->format('Y-m-d') === $day && $day <= now('UTC')->toDateString();
  }

  public function id(): ?string
  {
    $id = $this->record()?->installation_id;

    return is_string($id) && Str::isUuid($id) ? $id : null;
  }

  public function environmentState(): string
  {
    if (app()->isDownForMaintenance()) {
      return 'restore_pending';
    }
    if ($this->id() !== null) {
      return 'bound';
    }

    return $this->record() === null ? 'missing' : 'needs_review';
  }

  public function mayReport(): bool
  {
    return $this->environmentState() === 'bound';
  }

  public function mayUseConnection(string $service): bool
  {
    if (app()->isDownForMaintenance()) {
      return false;
    }
    if ($service === 'private-catalog' && Schema::hasTable('wbcms_system_settings')
      && DB::table('wbcms_system_settings')->where('key', 'private_catalog.status')->value('value') === 'installation_mismatch') {
      return false;
    }

    // Existing service credentials keep their own authorization; no environment fingerprinting.
    return $this->record() === null || $this->mayReport();
  }

  public function role(): string
  {
    $role = config('webblocks-updates.identity.environment') ?: app()->environment();

    return match ($role) {
      'production' => 'production', 'staging' => 'staging',
      'local', 'development' => 'development', 'testing', 'test' => 'test',
      default => 'unknown',
    };
  }

  public function status(): array
  {
    $record = $this->record();

    // Retain response fields for existing clients; retired tracking has no fabricated values.
    return [
      'installation_id' => $this->id(), 'state' => $this->environmentState(), 'environment' => $this->role(),
      'installed_at' => null, 'installed_on' => $record?->installed_on,
      'adopted_at' => null, 'revision' => null, 'deliveries' => [], 'connections' => [],
    ];
  }
}
