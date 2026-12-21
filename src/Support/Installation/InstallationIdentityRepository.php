<?php

namespace WebBlocks\Cms\Support\Installation;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

final class InstallationIdentityRepository
{
  public function record(): ?object
  {
    return Schema::hasTable('wbcms_installations') ? DB::table('wbcms_installations')->find(1) : null;
  }

  public function id(): ?string
  {
    $id = $this->record()?->installation_id;

    return is_string($id) && Str::isUuid($id) ? $id : null;
  }

  /** Read-only: missing schema/identity never creates a replacement. */
  public function environmentState(): string
  {
    if (Schema::hasTable(InstallationSchema::RECOVERY)
      && DB::table(InstallationSchema::RECOVERY)->whereNull('completed_at')->exists()) {
      return 'restore_pending';
    }
    $record = $this->record();
    if ($record === null || $this->id() === null) {
      return $record?->state === 'needs_review' ? 'needs_review' : 'missing';
    }
    $bound = DB::table('wbcms_installation_bindings')->find(1);
    if ($bound === null || (int) $bound->sensor_version !== 1) {
      return 'insufficient_evidence';
    }
    $current = app(InstallationEnvironmentProbe::class)->signals();
    if ($bound->root_digest === null || $current['root_digest'] === null) {
    return 'insufficient_evidence';
    }
    foreach (['machine_digest', 'root_digest'] as $field) {
      if ($bound->$field !== null && $current[$field] === null) {
        return 'insufficient_evidence';
      }
    }
    foreach (['machine_digest', 'root_digest'] as $field) {
      if ($bound->$field !== null && $current[$field] !== null && ! hash_equals($bound->$field, $current[$field])) {
        return 'environment_changed';
      }
    }

    return $record->state === 'bound' ? 'bound' : $record->state;
  }

  public function mayReport(): bool
  {
    return $this->environmentState() === 'bound';
  }

  public function mayUseConnection(string $service): bool
  {
    // Pre-identity installations keep their existing explicit access path until adoption.
    if ($this->record() === null) {
      return true;
    }
    if (! $this->mayReport()) {
      return false;
    }

    return DB::table('wbcms_installation_connections')->where('service', $service)->value('state') !== 'quarantined';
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

    return [
      'installation_id' => $this->id(), 'state' => $this->environmentState(), 'environment' => $this->role(),
      'installed_at' => $record?->installed_at, 'installed_on' => $record?->installed_on,
      'adopted_at' => $record?->adopted_at, 'revision' => $record?->revision,
      'deliveries' => $record ? DB::table('wbcms_installation_deliveries')->get(['stream', 'state', 'accepted_at', 'accepted_sequence'])->toArray() : [],
      'connections' => $record ? DB::table('wbcms_installation_connections')->get(['service', 'remote_id', 'state'])->toArray() : [],
    ];
  }
}
