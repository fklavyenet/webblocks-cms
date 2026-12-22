<?php

namespace WebBlocks\Cms\Support\Installation;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;

/** In-process restore state; interrupted imports are recovered from the full safety archive. */
final class InstallationRestoreContext
{
  public const CREDENTIAL_KEYS = ['installation_id', 'credential', 'expires_at', 'name', 'status', 'checked_at', 'remote_disconnect_confirmed'];

  public function prepare(string $mode, string $checksum, ?string $sourceUuid = null): object
  {
    if (! in_array($mode, ['recover', 'replace-content', 'clone'], true)
      || ! preg_match('/\A[a-f0-9]{64}\z/', $checksum)
      || ($sourceUuid !== null && ! Str::isUuid($sourceUuid))) {
      throw new RuntimeException(__('webblocks-cms::installation.conflict'));
    }
    if (config('app.maintenance.driver', 'file') !== 'file') {
      throw new RuntimeException(__('webblocks-cms::installation.restore_requires_file_maintenance'));
    }
    InstallationSchema::migrate();
    $id = app(InstallationIdentityRepository::class)->id();
    if (($mode === 'replace-content' && $id === null)
      || ($mode !== 'recover' && app()->isDownForMaintenance())
      || ($mode === 'clone' && config('webblocks-updates.test.installation_key'))) {
      throw new RuntimeException(__('webblocks-cms::installation.conflict'));
    }

    return (object) [
      'mode' => $mode, 'source_checksum' => $checksum, 'destination_uuid' => $id,
      'selected_uuid' => match ($mode) {
        'clone' => (string) Str::uuid(), 'recover' => $sourceUuid, default => $id,
      },
      'credentials' => $mode === 'replace-content'
        ? DB::table('wbcms_system_settings')->whereIn('key', array_map(fn ($key) => 'private_catalog.'.$key, self::CREDENTIAL_KEYS))->pluck('value', 'key')->all() : [],
      'owns_maintenance' => false, 'completed' => false,
    ];
  }

  public function importing(object $context, string $safetyArchive): void
  {
    if (! app()->isDownForMaintenance()) {
      File::ensureDirectoryExists(storage_path('framework'));
      app()->maintenanceMode()->activate(['time' => time(), 'retry' => 60, 'status' => 503]);
      $context->owns_maintenance = true;
    }
    // Missing identity data in a legacy archive must not inherit the destination UUID.
    DB::table('wbcms_system_settings')->where('key', InstallationIdentityRepository::KEY)->delete();
  }

  public function finish(object $context): void
  {
    if ($context->completed) {
      return;
    }
    // Old archives may reintroduce the retired tables; adopt their UUID before removing them.
    InstallationSchema::migrate();
    $identity = app(InstallationIdentityRepository::class);
    $source = $identity->id();
    if ($identity->record() !== null && $source === null) {
      throw new RuntimeException(__('webblocks-cms::installation.conflict'));
    }
    if ($context->mode === 'recover') {
      if ($source !== null && $context->selected_uuid !== null && $source !== $context->selected_uuid) {
        throw new RuntimeException(__('webblocks-cms::installation.conflict'));
      }
      $context->selected_uuid ??= $source;
      if ($context->selected_uuid === null && $context->destination_uuid !== null) {
        throw new RuntimeException(__('webblocks-cms::installation.conflict'));
      }
    }
    DB::transaction(function () use ($context): void {
      if ($context->selected_uuid !== null) {
        DB::table('wbcms_system_settings')->updateOrInsert(['key' => InstallationIdentityRepository::KEY], ['value' => $context->selected_uuid]);
      }
      if ($context->mode === 'replace-content') {
        DB::table('wbcms_system_settings')->whereIn('key', array_map(fn ($key) => 'private_catalog.'.$key, self::CREDENTIAL_KEYS))->delete();
        foreach ($context->credentials as $key => $value) {
          DB::table('wbcms_system_settings')->insert(['key' => $key, 'value' => $value]);
        }
      } elseif ($context->mode === 'clone') {
        // Keep inherited credentials for explicit repair; pairing must occur before reuse.
        DB::table('wbcms_system_settings')->updateOrInsert(['key' => 'private_catalog.status'], ['value' => 'installation_mismatch']);
      }
    });
    $context->completed = true;
  }

  public function completed(object $context): void
  {
    if ($context->completed && $context->owns_maintenance) {
      app()->maintenanceMode()->deactivate();
    }
  }
}
