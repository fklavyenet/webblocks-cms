<?php

namespace WebBlocks\Cms\Support\System\Updates;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DependencySecurityVerification
{
  public function assertPrepared(PreparedDependencyVerification $proof): PreparedDependencyVerification
  {
    $runner = app(UpdateCommandRunner::class);
    if (! preg_match('/\\A[a-f0-9]{64}\\z/', $proof->toolHash)
      || ! hash_equals($proof->toolHash, hash_file('sha256', $runner->composerEntryPath()))
      || $proof->preparedAt > time()
      || $proof->preparedAt < time() - (int) config('webblocks-updates.dependency_security.max_preparation_age', 900)) {
      throw DependencyAuditResult::unverified();
    }

    return $proof;
  }

  /** Numeric IDs are a read-only compatibility protocol for the old parent process. */
  public function legacy(int $id): void
  {
    if (! Schema::hasTable('wbcms_dependency_checks')) {
      throw DependencyAuditResult::unverified();
    }
    $row = DB::table('wbcms_dependency_checks')->find($id);
    if (! $row || $row->stage !== 'candidate' || $row->scope !== 'lock' || $row->status !== 'clean') {
      throw DependencyAuditResult::unverified();
    }
    $this->installed(new PreparedDependencyVerification($row->system_update_run_id ? (int) $row->system_update_run_id : null,
      $row->operation_id, $row->manifest_sha256, $row->lock_sha256, $row->composer_sha256 ?? '', strtotime($row->checked_at)));
  }

  public function installed(PreparedDependencyVerification $proof): void
  {
    $this->assertPrepared($proof);
    $run = $proof->runId ? DB::table('wbcms_system_update_runs')->find($proof->runId) : null;
    $operation = $proof->operationId ? DB::table('wbcms_admin_update_operations')->find($proof->operationId) : null;
    if (! $run || $run->status !== 'running'
      || ($proof->operationId && (! $operation || $operation->status !== 'running' || (int) $operation->system_update_run_id !== (int) $run->id))
      || ! hash_equals($proof->manifestHash, hash_file('sha256', base_path('composer.json')))
      || ! hash_equals($proof->lockHash, hash_file('sha256', base_path('composer.lock')))) {
      throw DependencyAuditResult::unverified();
    }
    app(DependencySecurityContext::class)->runId = (int) $proof->runId;
    app(CmsUpdateAdmissionContext::class)->operationId = $proof->operationId;
    DependencyInventory::assertInstalled(base_path());
    $output = [];
    $runner = app(UpdateCommandRunner::class);
    $runner->runOffline($runner->composerCommand(['check-platform-reqs', '--no-interaction', '--no-plugins']), base_path(), $output);
    app(DependencyRuntimeProbe::class)->verify();
    [$installed] = app(DependencyAuditStore::class)->check('installed', base_path(), false);
    $installed->assertClean();
    [$locked] = app(DependencyAuditStore::class)->check('lock-final', base_path());
    $locked->assertClean();
  }
}
