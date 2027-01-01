<?php

namespace WebBlocks\Cms\Actions\Jobs;

use Illuminate\Support\Facades\DB;
use WebBlocks\Cms\Support\Jobs\JobRegistry;
use WebBlocks\Cms\Support\System\SystemSettings;

/** One explicit write path; historical disagreements are never enabled by a read. */
final class UpdateAutomationSettings
{
  public static function maintenanceKeys(): array
  {
    return []; // Backup and revision retention runs on creation, never on a clock.
  }

  public function maintenance(array $values): void
  {
    DB::transaction(fn () => app(SystemSettings::class)->save($values));
  }

  public function job(string $key, bool $enabled): void
  {
    DB::transaction(function () use ($key, $enabled): void {
      DB::table('wbcms_job_automation')->where('id', 1)->lockForUpdate()->first();
      if (str_contains($key, ':')) {
        abort_unless(app(JobRegistry::class)->get($key), 409);
      }
      DB::table('wbcms_job_settings')->updateOrInsert(['job_key' => $key], ['automatic' => $enabled]);
    });
  }
}
