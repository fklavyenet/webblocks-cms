<?php

namespace WebBlocks\Cms\Support\System\Updates;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Called only by the second release's cutover migration. */
final class DependencyAuditRetirement
{
  public const TABLES = ['wbcms_dependency_findings', 'wbcms_dependency_changes', 'wbcms_dependency_checks'];

  public function execute(): void
  {
    $current = (string) getenv('WEBBLOCKS_UPDATE_RUN_ID');
    if (Schema::hasTable('wbcms_system_update_runs')) {
      $runs = DB::table('wbcms_system_update_runs')->whereIn('status', ['pending', 'queued', 'running', 'interrupted'])->get();
      foreach ($runs as $run) {
        if ($current !== (string) $run->id || (int) ($run->dependency_verification_protocol ?? 0) !== 2
          || $run->status !== 'running' || ($run->recovery_required ?? false)) {
          throw DependencyAuditResult::unverified('schema_required');
        }
      }
      if (Schema::hasColumn('wbcms_system_update_runs', 'recovery_required')
        && DB::table('wbcms_system_update_runs')->where('recovery_required', true)->exists()) {
        throw DependencyAuditResult::unverified('schema_required');
      }
    }
    if (Schema::hasTable('wbcms_admin_update_operations')) {
      foreach (DB::table('wbcms_admin_update_operations')->get() as $operation) {
        if (($operation->recovery_required ?? false)
          || (($operation->operation_kind ?? null) === 'dependencies'
            && is_dir(base_path('.publisher-recovery-dependencies-'.$operation->id)))) {
          throw DependencyAuditResult::unverified('schema_required');
        }
        if (in_array($operation->status, ['pending', 'queued', 'running', 'interrupted'], true)
          && ($operation->status !== 'running' || $current === '' || $current !== (string) ($operation->system_update_run_id ?? '')
            || (int) DB::table('wbcms_system_update_runs')->where('id', $current)->value('dependency_verification_protocol') !== 2)) {
          throw DependencyAuditResult::unverified('schema_required');
        }
      }
    }
    foreach (self::TABLES as $table) {
      Schema::dropIfExists($table);
    }
  }
}
