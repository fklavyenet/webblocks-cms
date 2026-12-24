<?php

namespace WebBlocks\Cms\Support\System\Updates;

use Illuminate\Support\Facades\DB;
use WebBlocks\Cms\Models\AdminUpdateOperation;
use WebBlocks\Cms\Support\Updates\CmsUpdateMaintenance;

class DependencySecurityReport
{
  public function summary(): array
  {
    try {
      app(DependencyAuditStore::class)->assertReady();
    } catch (\Throwable) {
      return ['available' => false, 'checks' => collect(), 'recoveries' => collect(), 'state' => 'unverified', 'can_start' => false];
    }
    $checks = DB::table('wbcms_dependency_checks')->latest('id')->paginate(10, ['*'], 'dependency_page')->withQueryString();
    $latest = DB::table('wbcms_dependency_checks')->where('stage', '!=', 'recovery')->latest('id')->first();
    $state = 'unverified';
    if ($latest !== null) {
      $runStatus = $latest->system_update_run_id ? DB::table('wbcms_system_update_runs')->where('id', $latest->system_update_run_id)->value('status') : null;
      $matches = is_readable(base_path('composer.json')) && is_readable(base_path('composer.lock'))
        && hash_equals($latest->manifest_sha256, hash_file('sha256', base_path('composer.json')))
        && hash_equals($latest->lock_sha256, hash_file('sha256', base_path('composer.lock')));
      if ($latest->stage === 'lock-final') {
        $matches = $matches && $latest->inventory_sha256 && is_file(base_path('vendor/composer/installed.json'))
          && hash_equals($latest->inventory_sha256, hash_file('sha256', base_path('vendor/composer/installed.json')));
      }
      $state = $latest->status === 'unverified' ? 'unverified' : (! $matches ? 'stale'
        : ($latest->stage === 'lock-final' && in_array($runStatus, ['success', 'success_with_warnings'], true) ? $latest->status
          : ($latest->status === 'issues' ? 'issues' : (in_array($runStatus, ['failed', 'restored', 'interrupted'], true) ? 'unverified' : 'pending'))));
    }
    $recoveries = AdminUpdateOperation::where('operation_kind', 'dependencies')->where(function ($query): void {
      $query->where('recovery_required', true)->orWhereNotNull('dependency_snapshot_state');
    })->latest('started_at')->limit(20)->get()->filter(fn ($op) => $op->recovery_required || is_dir(base_path('.publisher-recovery-dependencies-'.$op->id)));

    return ['available' => true, 'checks' => $checks, 'recoveries' => $recoveries, 'latest' => $latest, 'state' => $state,
      'can_start' => ! CmsUpdateMaintenance::active() && ! app(CmsChainAdmission::class)->blocked()
        && config('webblocks-updates.enabled', true) && config('publisher-client.enabled', true) && config('publisher-client.web_run_enabled', true)];
  }
}
