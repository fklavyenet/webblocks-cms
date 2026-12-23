<?php

namespace WebBlocks\Cms\Actions\Jobs;

use Illuminate\Support\Facades\DB;
use WebBlocks\Cms\Support\Jobs\JobSchema;
use WebBlocks\Cms\Support\System\MaintenanceCleanup;
use WebBlocks\Cms\Support\System\SystemSettings;

/** One explicit write path; historical disagreements are never enabled by a read. */
final class UpdateAutomationSettings
{
  public static function maintenanceKeys(): array
  {
    $keys = ['backups-cleanup' => SystemSettings::BACKUP_CLEANUP_ENABLED];
    foreach (SystemSettings::CLEANUP_AUTOMATIC_KEYS as $category => $setting) {
      if (in_array($category, MaintenanceCleanup::DISPOSABLE, true)) {
        continue;
      }
      $keys['cleanup-'.$category] = $setting;
    }

    return $keys;
  }

  public function maintenance(array $values): void
  {
    DB::transaction(function () use ($values): void {
      if (JobSchema::ready()) {
        DB::table('wbcms_job_automation')->where('id', 1)->lockForUpdate()->first();
        foreach (self::maintenanceKeys() as $key => $setting) {
          if (array_key_exists($setting, $values)) {
            DB::table('wbcms_job_settings')->updateOrInsert(['job_key' => $key], ['automatic' => filter_var($values[$setting], FILTER_VALIDATE_BOOL)]);
          }
        }
      }
      app(SystemSettings::class)->save($values);
    });
  }

  public function job(string $key, bool $enabled): void
  {
    if ($setting = self::maintenanceKeys()[$key] ?? null) {
      $this->maintenance([$setting => $enabled]);

      return;
    }
    DB::transaction(function () use ($key, $enabled): void {
      DB::table('wbcms_job_automation')->where('id', 1)->lockForUpdate()->first();
      DB::table('wbcms_job_settings')->updateOrInsert(['job_key' => $key], ['automatic' => $enabled]);
    });
  }
}
