<?php

namespace WebBlocks\Cms\Support\System\Updates;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use WebBlocks\Cms\Models\AdminUpdateOperation;
use WebBlocks\Cms\Support\System\BackupOperations;
use WebBlocks\Cms\Support\System\SystemBackupManager;
use WebBlocks\Cms\Support\Updates\Client\Contracts\RunRecorder;
use WebBlocks\Cms\Support\Updates\Client\Updates\RunHeartbeat;
use WebBlocks\Cms\Support\Updates\CmsUpdateMaintenance;
use WebBlocks\Cms\Support\WebBlocks;

class RunDependencySecurityUpdate
{
  public function run(AdminUpdateOperation $operation): bool
  {
    $operation->refresh();
    if ($operation->operation_kind !== 'dependencies') {
      return false;
    }
    if ($operation->status !== 'queued') {
      return in_array($operation->status, ['success', 'success_with_warnings'], true);
    }
    app(CmsPublisherClientConfigurator::class)->configure();
    $lock = Cache::lock((string) config('publisher-client.lock.name'), (int) config('publisher-client.lock.ttl_seconds', 7200));
    if (! $lock->get()) {
      AdminUpdateOperation::whereKey($operation->id)->where('status', 'queued')->update([
        'status' => 'failed', 'summary' => __('webblocks-cms::dependency_security.unverified', [], 'en'), 'finished_at' => now(),
      ]);
      throw DependencyAuditResult::unverified();
    }
    $output = [];
    $recorder = app(RunRecorder::class);
    $runner = app(UpdateCommandRunner::class);
    $run = null;
    $snapshot = null;
    $workspace = storage_path('app/system-updates/dependencies-'.$operation->id);
    $started = microtime(true);
    $claimed = false;
    try {
      if (! AdminUpdateOperation::whereKey($operation->id)->where('status', 'queued')->update([
        'status' => 'running', 'worker_pid' => getmypid(), 'heartbeat_at' => now(),
        ...app(UpdateWorkerEvidence::class)->capture($operation->getTable()),
      ])) {
        return false;
      }
      $claimed = true;
      $security = app(DependencySecurityContext::class);
      $security->runId = $security->candidateCheckId = null;
      $security->prepared = false;
      $security->toolHash = null;
      $operation->refresh();
      if ($operation->operation_kind !== 'dependencies'
        || CmsUpdateMaintenance::active() || $operation->from_version !== WebBlocks::version()
        || ! hash_equals($operation->input_fingerprint, DependencyInventory::fingerprint(base_path()))) {
        throw DependencyAuditResult::unverified();
      }
      if ($operation->user_id !== null) {
        $userClass = config('auth.providers.users.model');
        $user = $userClass::find($operation->user_id);
        if (! $user || ! Gate::forUser($user)->allows('access-system')) {
          throw DependencyAuditResult::unverified();
        }
      }
      app(CmsPublisherClientConfigurator::class)->assertUpdatesEnabled();
      app(CmsUpdateAdmissionContext::class)->operationId = $operation->id;
      app(CmsUpdateProgress::class)->operation($operation->id);
      $run = $recorder->start(WebBlocks::version(), WebBlocks::version(), $operation->user_id);
      app(RunHeartbeat::class)->beat();
      app(CmsUpdateProgress::class)->stage('preflight');
      $plan = new DependencySecurityPlan(base_path(), $workspace);
      $plan->prepare($output);
      $snapshot = $plan->changed ? new DependencyRecoverySnapshot($operation) : null;
      app(BackupOperations::class)->run(function () use ($operation, $plan, $runner, $snapshot, &$output): void {
        $plan->assertCurrent();
        if ($plan->changed) {
          if (CmsUpdateMaintenance::active()) {
            throw DependencyAuditResult::unverified();
          }
          // Persist ownership before entering maintenance, as in the CMS chain.
          $operation->update(['maintenance_owned' => true]);
          $runner->run($runner->artisanCommand(CmsUpdateMaintenance::arguments()), base_path(), $output);
          app(CmsUpdateProgress::class)->stage('backup');
          app(SystemBackupManager::class)->createPreUpdateBackup($operation->user_id, 'Dependency security update');
          $plan->assertCurrent();
          $snapshot->capture();
          $operation->update(['dependency_snapshot_state' => 'applying']);
          app(CmsUpdateProgress::class)->stage('dependencies');
          File::replace(base_path('composer.lock'), $plan->lock);
          $runner->runComposerPlan($runner->composerCommand($plan->installArguments()), base_path(), $output, $plan->cache, true);
          $runner->run($runner->artisanCommand(['package:discover', '--no-interaction']), base_path(), $output);
        }
        app(CmsUpdateProgress::class)->stage('verify');
        $runner->run($runner->artisanCommand(['webblocks:dependencies:verify', (string) $plan->checkId]), base_path(), $output);
      });
      $operation->refresh();
      if ($operation->maintenance_owned) {
        $runner->run($runner->artisanCommand(['up']), base_path(), $output);
        $operation->update(['maintenance_owned' => false]);
      }
      $summary = __('webblocks-cms::dependency_security.complete', [], 'en');
      $warnings = (int) DB::table('wbcms_dependency_checks')->where('id', $plan->checkId)->value('abandoned_count');
      $status = $warnings > 0 ? 'success_with_warnings' : 'success';
      $recorder->finish($run, $status, $summary, app(SystemUpdateRunOutputSanitizer::class)->sanitize(implode(PHP_EOL, $output), 100000), $warnings, (int) ((microtime(true) - $started) * 1000));
      $operation->update(['status' => $status, 'summary' => $summary, 'recovery_required' => false, 'finished_at' => now(), 'heartbeat_at' => now()]);
      if ($snapshot) {
        $snapshot->discard('committed');
      }
      $recorder->prune();

      return true;
    } catch (\Throwable $failure) {
      if (! $claimed) {
        return false;
      }
      $operation->refresh();
      // A committed transaction is not undone because temporary-file cleanup
      // failed. Its saved result remains valid; retained recovery files are shown.
      if ($operation->dependency_snapshot_state === 'committed') {
        $operation->update(['status' => 'success_with_warnings', 'recovery_required' => true, 'summary' => __('webblocks-cms::dependency_security.cleanup_required', [], 'en')]);
        $run?->update(['status' => 'success_with_warnings', 'recovery_required' => true, 'summary' => $operation->summary, 'warning_count' => 1]);

        return true;
      }
      $safe = $snapshot === null || $operation->dependency_snapshot_state === null;
      $restored = false;
      try {
        if ($snapshot && $operation->dependency_snapshot_state !== null) {
          app(BackupOperations::class)->run(function () use ($operation, $snapshot, $runner, &$output): void {
            if (! CmsUpdateMaintenance::active()) {
              $operation->update(['maintenance_owned' => true]);
              $runner->run($runner->artisanCommand(CmsUpdateMaintenance::arguments()), base_path(), $output);
            }
            $snapshot->restore();
            $runner->run($runner->artisanCommand(['webblocks:dependencies:checkpoint', $operation->id]), base_path(), $output);
          });
          $snapshot->discard('restored');
          $safe = $restored = true;
        }
        if ($safe && $operation->maintenance_owned) {
          $runner->run($runner->artisanCommand(['up']), base_path(), $output);
          $operation->update(['maintenance_owned' => false]);
        }
      } catch (\Throwable) {
        $safe = false;
      }
      $status = $safe ? ($restored ? 'restored' : 'failed') : 'interrupted';
      $summary = $failure instanceof UpdateException ? $failure->userMessage() : __('webblocks-cms::dependency_security.unverified', [], 'en');
      if ($run) {
        $output[] = $summary;
        $recorder->finish($run, $status, $summary, app(SystemUpdateRunOutputSanitizer::class)->sanitize(implode(PHP_EOL, $output), 100000), 1, (int) ((microtime(true) - $started) * 1000));
        $run->update(['recovery_required' => ! $safe]);
      }
      $operation->update(['status' => $status, 'summary' => $summary, 'recovery_required' => ! $safe,
        'finished_at' => now(), 'heartbeat_at' => now()]);

      return false;
    } finally {
      // An interrupted operation retains its recovery tree and input evidence.
      File::deleteDirectory($workspace);
      app(RunHeartbeat::class)->clear();
      app(CmsUpdateAdmissionContext::class)->operationId = null;
      app(DependencySecurityContext::class)->runId = null;
      $lock->release();
    }
  }
}
