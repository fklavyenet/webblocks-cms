<?php

namespace WebBlocks\Cms\Support\Installation;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use WebBlocks\Cms\Actions\Installation\AdoptInstallationIdentity;
use WebBlocks\Cms\Actions\Installation\ResolveInstallationEnvironment;

/** Local SQL control plane: excluded from portable dumps and protected on import. */
final class InstallationRestoreContext
{
  public const CREDENTIAL_KEYS = ['installation_id', 'credential', 'expires_at', 'name', 'status', 'checked_at', 'remote_disconnect_confirmed'];

  public function protectedArchive(): ?string
  {
    if (! Schema::hasTable(InstallationSchema::RECOVERY)) {
    return null;
    }
    $row = DB::table(InstallationSchema::RECOVERY)->find(1);

    return $row && ($row->completed_at === null || $row->completed_at >= now('UTC')->subDays(7)->toDateTimeString()) ? $row->safety_archive : null;
  }

  public function pruneCompleted(): void
  {
    DB::transaction(function (): void {
      $row = DB::table(InstallationSchema::RECOVERY)->where('id', 1)->lockForUpdate()->first();
      if (! $row || $row->completed_at === null || $row->completed_at >= now('UTC')->subDays(7)->toDateTimeString()) {
      return;
      }
      foreach (InstallationSchema::protectedTables() as $table) {
      DB::table($table)->delete();
      }
    }, 3);
  }

  public function prepare(string $mode, string $checksum, ?string $sourceUuid = null): ?object
  {
    if (! Schema::hasTable(InstallationSchema::RECOVERY)) {
    return null;
    }
    if (! in_array($mode, ['recover', 'replace-content', 'clone'], true)) {
      throw new RuntimeException(__('webblocks-cms::installation.conflict'));
    }

    return DB::transaction(function () use ($mode, $checksum, $sourceUuid): ?object {
      $pending = DB::table(InstallationSchema::RECOVERY)->where('id', 1)->lockForUpdate()->first();
      if ($pending && $pending->completed_at === null) {
        if ($pending->source_checksum !== $checksum || $pending->mode !== $mode) {
          throw new RuntimeException(__('webblocks-cms::installation.restore_pending'));
        }

        return $pending;
      }
      $identity = app(InstallationIdentityRepository::class);
      if ($identity->record() === null) {
      return null;
      }
      if ($identity->id() === null) {
      throw new RuntimeException(__('webblocks-cms::installation.conflict'));
      }
      foreach (InstallationSchema::TABLES as $name) {
        $copy = InstallationSchema::recoveryTable($name);
        DB::table($copy)->delete();
        DB::table(InstallationSchema::table($name))->orderBy('id')->chunk(250, function ($rows) use ($copy): void {
          if ($rows->isNotEmpty()) {
            DB::table($copy)->insert($rows->map(fn ($r) => (array) $r)->all());
          }
        });
      }
      DB::table('wbcms_ir_credentials')->delete();
      $keys = array_map(fn ($k) => 'private_catalog.'.$k, self::CREDENTIAL_KEYS);
      foreach (DB::table('wbcms_system_settings')->whereIn('key', $keys)->get(['key', 'value']) as $row) {
        DB::table('wbcms_ir_credentials')->insert((array) $row);
      }
      $uuid = match ($mode) {
        'clone' => (string) Str::uuid(),
        'recover' => is_string($sourceUuid) && Str::isUuid($sourceUuid) ? $sourceUuid : null,
        default => $identity->id(),
      };
      DB::table(InstallationSchema::RECOVERY)->updateOrInsert(['id' => 1], ['operation_id' => (string) Str::uuid(),
        'mode' => $mode, 'source_checksum' => $checksum, 'selected_uuid' => $uuid, 'stage' => 'prepared',
        'prepared_at' => now('UTC'), 'completed_at' => null, 'safety_archive' => null]);

      return DB::table(InstallationSchema::RECOVERY)->find(1);
    }, 3);
  }

  public function importing(?object $context, string $safetyArchive): void
  {
    if ($context) {
      DB::transaction(function () use ($context, $safetyArchive): void {
        $control = DB::table(InstallationSchema::RECOVERY)->where('operation_id', $context->operation_id)->lockForUpdate()->first();
        if (! $control || $control->completed_at !== null) {
        throw new RuntimeException(__('webblocks-cms::installation.conflict'));
        }
        DB::table(InstallationSchema::RECOVERY)->where('operation_id', $context->operation_id)->update([
          'stage' => 'importing', 'safety_archive' => $control->safety_archive ?? $safetyArchive,
        ]);
        // Missing tables in an old dump must never masquerade as the destination identity.
        if (in_array($context->mode, ['recover', 'clone'], true)) {
          foreach (InstallationSchema::TABLES as $name) {
            $table = InstallationSchema::table($name);
            if (Schema::hasTable($table)) {
            DB::table($table)->delete();
            }
          }
        }
      });
    }
  }

  public function finish(?object $context): void
  {
    if ($context === null) {
      return;
    }
    // Schema restoration may have removed newer ordinary tables, never the control plane.
    InstallationSchema::ensure();
    DB::transaction(function () use ($context): void {
      $control = DB::table(InstallationSchema::RECOVERY)->where('id', 1)->lockForUpdate()->first();
      if (! $control || $control->operation_id !== $context->operation_id) {
        throw new RuntimeException(__('webblocks-cms::installation.restore_pending'));
      }
      if ($control->completed_at !== null) {
        return;
      }
      if ($context->mode === 'replace-content') {
        foreach (InstallationSchema::TABLES as $name) {
          $table = InstallationSchema::table($name);
          DB::table($table)->delete();
          DB::table(InstallationSchema::recoveryTable($name))->orderBy('id')->chunk(250, function ($rows) use ($table): void {
            if ($rows->isNotEmpty()) {
              DB::table($table)->insert($rows->map(fn ($r) => (array) $r)->all());
            }
          });
        }
        $keys = array_map(fn ($k) => 'private_catalog.'.$k, self::CREDENTIAL_KEYS);
        DB::table('wbcms_system_settings')->whereIn('key', $keys)->delete();
        foreach (DB::table('wbcms_ir_credentials')->get() as $row) {
          DB::table('wbcms_system_settings')->insert((array) $row);
        }
      }
      if (! DB::table('wbcms_installations')->exists() && $context->mode !== 'replace-content') {
        $legacyUuid = DB::table('wbcms_system_settings')->where('key', 'telemetry.installation_id')->value('value');
        if ($context->mode === 'recover' && (! is_string($legacyUuid) || ! Str::isUuid($legacyUuid))) {
          throw new RuntimeException(__('webblocks-cms::installation.conflict'));
        }
        app(AdoptInstallationIdentity::class)->execute(restored: true);
      }
      $row = DB::table('wbcms_installations')->find(1);
      if (! $row || ! is_string($row->installation_id) || ! Str::isUuid($row->installation_id)) {
        throw new RuntimeException(__('webblocks-cms::installation.conflict'));
      }
      if ($context->mode === 'recover' && $control->selected_uuid === null) {
        DB::table(InstallationSchema::RECOVERY)->where('id', 1)->update(['selected_uuid' => $row->installation_id]);
        $control->selected_uuid = $row->installation_id;
      }
      if ($context->mode === 'clone') {
        app(ResolveInstallationEnvironment::class)->execute('fork', $row->installation_id, $context->operation_id, selected: $context->selected_uuid);
      } else {
        if ($row->installation_id !== $control->selected_uuid) {
          throw new RuntimeException(__('webblocks-cms::installation.conflict'));
        }
        app(ResolveInstallationEnvironment::class)->execute('relocate', $row->installation_id, $context->operation_id);
      }
      DB::table(InstallationSchema::RECOVERY)->where('id', 1)->update(['stage' => 'completed', 'completed_at' => now('UTC')]);
    }, 3);
  }
}
