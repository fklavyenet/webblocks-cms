<?php

namespace WebBlocks\Cms\Actions\Installation;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use WebBlocks\Cms\Support\Installation\InstallationIdentityRepository;

final class AdoptInstallationIdentity
{
  public function execute(bool $fresh = false, bool $restored = false, bool $allowMaintenance = false): ?string
  {
    if (! Schema::hasTable('wbcms_system_settings')) {
      return null;
    }
    // Never invent an identity while an import or a legacy recovery is unresolved.
    if ((! $restored && ! $allowMaintenance && app()->isDownForMaintenance())
      || (Schema::hasTable('wbcms_identity_recovery') && DB::table('wbcms_identity_recovery')->whereNull('completed_at')->exists())) {
      return null;
    }

    return DB::transaction(function () use ($restored): ?string {
      $existing = DB::table('wbcms_system_settings')->where('key', InstallationIdentityRepository::KEY)->lockForUpdate()->first();
      if ($existing !== null) {
        return is_string($existing->value) && Str::isUuid($existing->value) ? $existing->value : null;
      }
      if ($restored) {
        return null;
      }
      $id = null;
      if (Schema::hasTable('wbcms_installations')) {
        $id = DB::table('wbcms_installations')->where('id', 1)->value('installation_id');
        if (! is_string($id) || ! Str::isUuid($id)) {
          return null;
        }
      } else {
        $path = storage_path(trim((string) config('webblocks-updates.installer.workspace_root', 'app/system-updates'), '/').'/installation-id');
        if (file_exists($path) || is_link($path)) {
          if (is_link($path) || ! is_file($path) || ! is_readable($path) || filesize($path) > 1024) {
            return null;
          }
          $value = @file_get_contents($path);
          $id = is_string($value) ? trim($value) : null;
          if (! is_string($id) || ! Str::isUuid($id)) {
            return null;
          }
        }
      }
      $id ??= (string) Str::uuid();
      DB::table('wbcms_system_settings')->insertOrIgnore(['key' => InstallationIdentityRepository::KEY, 'value' => $id]);
      $saved = DB::table('wbcms_system_settings')->where('key', InstallationIdentityRepository::KEY)->value('value');

      return is_string($saved) && Str::isUuid($saved) ? $saved : null;
    }, 3);
  }
}
