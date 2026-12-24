<?php

namespace WebBlocks\Cms\Support\System\Updates;

use Illuminate\Support\Facades\DB;

class DependencySecurityVerification
{
  public function assertPrepared(?int $id): object
  {
    $check = $id ? DB::table('wbcms_dependency_checks')->find($id) : null;
    $runner = app(UpdateCommandRunner::class);
    if (! $check || $check->stage !== 'candidate' || $check->scope !== 'lock' || $check->status !== 'clean' || ! $check->composer_sha256
      || ! hash_equals($check->composer_sha256, hash_file('sha256', $runner->composerEntryPath()))
      || now()->parse($check->checked_at)->isFuture()
      || now()->parse($check->checked_at)->lt(now()->subSeconds((int) config('webblocks-updates.dependency_security.max_preparation_age', 900)))) {
      throw DependencyAuditResult::unverified();
    }

    return $check;
  }

  public function installed(int $id): void
  {
    $check = $this->assertPrepared($id);
    $run = $check->system_update_run_id ? DB::table('wbcms_system_update_runs')->find($check->system_update_run_id) : null;
    $operation = $check->operation_id ? DB::table('wbcms_admin_update_operations')->find($check->operation_id) : null;
    if (! $run || $run->status !== 'running'
      || ($check->operation_id && (! $operation || $operation->status !== 'running' || (int) $operation->system_update_run_id !== (int) $run->id))
      || ! hash_equals($check->manifest_sha256, hash_file('sha256', base_path('composer.json')))
      || ! hash_equals($check->lock_sha256, hash_file('sha256', base_path('composer.lock')))) {
      throw DependencyAuditResult::unverified();
    }
    app(DependencySecurityContext::class)->runId = (int) $check->system_update_run_id;
    app(CmsUpdateAdmissionContext::class)->operationId = $check->operation_id;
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
