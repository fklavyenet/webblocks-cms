<?php

namespace WebBlocks\Cms\Support\Installation;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;

/** Compatibility migration for the retired 1.168 identity tables. Never creates tables. */
final class InstallationSchema
{
  public const TABLES = ['installations', 'installation_aliases', 'installation_bindings', 'installation_events', 'installation_connections', 'installation_deliveries'];

  public const RECOVERY = 'wbcms_identity_recovery';

  public static function table(string $name): string
  {
    return 'wbcms_'.$name;
  }

  public static function recoveryTable(string $name): string
  {
    return 'wbcms_ir_'.str_replace('installation_', '', $name);
  }

  public static function retiredTables(): array
  {
    return [self::RECOVERY, 'wbcms_ir_credentials', ...array_map(self::recoveryTable(...), self::TABLES), ...array_map(self::table(...), self::TABLES)];
  }

  public static function migrate(): void
  {
    if (Schema::hasTable(self::RECOVERY) && DB::table(self::RECOVERY)->whereNull('completed_at')->exists()) {
      throw new RuntimeException(__('webblocks-cms::installation.restore_pending'));
    }
    if (! Schema::hasTable('wbcms_system_settings')) {
      throw new RuntimeException(__('webblocks-cms::installation.conflict'));
    }
    $legacy = Schema::hasTable('wbcms_installations') ? DB::table('wbcms_installations')->find(1) : null;
    $setting = DB::table('wbcms_system_settings')->where('key', InstallationIdentityRepository::KEY)->first();
    if ($legacy !== null) {
      if (! is_string($legacy->installation_id) || ! Str::isUuid($legacy->installation_id)
        || ($setting !== null && $setting->value !== $legacy->installation_id)) {
        throw new RuntimeException(__('webblocks-cms::installation.conflict'));
      }
      DB::table('wbcms_system_settings')->insertOrIgnore(['key' => InstallationIdentityRepository::KEY, 'value' => $legacy->installation_id]);
      if (app(InstallationIdentityRepository::class)->id() !== $legacy->installation_id) {
        throw new RuntimeException(__('webblocks-cms::installation.conflict'));
      }
      // Preserve the already known day in its pre-existing setting, never infer a date.
      if (InstallationIdentityRepository::validDay($legacy->installed_on)) {
        DB::table('wbcms_system_settings')->insertOrIgnore(['key' => 'telemetry.first_installation_day', 'value' => $legacy->installed_on]);
      }
    } elseif ($setting !== null && (! is_string($setting->value) || ! Str::isUuid($setting->value))) {
      throw new RuntimeException(__('webblocks-cms::installation.conflict'));
    }
    if (Schema::hasTable('wbcms_installation_connections')) {
      $connections = DB::table('wbcms_installation_connections');
      if ((clone $connections)->where('service', 'publisher-test')->where('state', 'quarantined')->exists()
        && config('webblocks-updates.test.installation_key')) {
        throw new RuntimeException(__('webblocks-cms::installation.conflict'));
      }
      if ((clone $connections)->where('service', 'private-catalog')->where('state', 'quarantined')->exists()) {
        DB::table('wbcms_system_settings')->updateOrInsert(['key' => 'private_catalog.status'], ['value' => 'installation_mismatch']);
      }
    }
    // MySQL DDL is not transactional. UUID is durable before the first DROP;
    // keep the canonical legacy table until last so a partial failure is retryable.
    foreach (array_diff(self::retiredTables(), ['wbcms_installations']) as $table) {
      Schema::dropIfExists($table);
    }
    Schema::dropIfExists('wbcms_installations');
  }
}
