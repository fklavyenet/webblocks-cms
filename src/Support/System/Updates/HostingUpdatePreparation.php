<?php

namespace WebBlocks\Cms\Support\System\Updates;

use Composer\Semver\Comparator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use WebBlocks\Cms\Models\AdminUpdateOperation;
use WebBlocks\Cms\Support\System\BackupOperations;
use WebBlocks\Cms\Support\Updates\Client\Contracts\RunRecorder;
use WebBlocks\Cms\Support\Updates\CmsUpdateMaintenance;
use WebBlocks\Cms\Support\WebBlocks;

/** One explicit owner-run bootstrap for installations whose old engine cannot prepare itself. */
final class HostingUpdatePreparation
{
  public function execute(bool $apply, ?string $operationId = null, ?string $entry = null): string
  {
    $root = realpath(base_path());
    if ($root === false || ! function_exists('posix_geteuid') || posix_geteuid() === 0
      || posix_geteuid() !== fileowner($root.'/composer.json')
      || ! in_array(WebBlocks::version(), ['1.169.4', '1.169.5'], true)) {
      throw new \RuntimeException('Run this adoption tool as the application owner on CMS 1.169.4 or 1.169.5.');
    }
    foreach (['composer.json', 'composer.lock', '.env'] as $file) {
      if (is_link($root.'/'.$file) || ! is_file($root.'/'.$file) || ! is_writable($root.'/'.$file)) {
        throw DependencyAuditResult::unverified();
      }
    }
    app(CmsPublisherClientConfigurator::class)->configure();
    app(CmsPublisherClientConfigurator::class)->assertUpdatesEnabled();
    $runner = app(UpdateCommandRunner::class);
    $binary = (new ManagedComposerTool)->resolve($runner->composerEntryPath(), $runner->phpBinary());
    config(['webblocks-updates.installer.composer_binary' => $binary]);
    if ($operationId !== null) {
      if (! Str::isUuid($operationId) || $entry === null || ! is_file($entry)) {
        throw DependencyAuditResult::unverified();
      }
      (new HostingPreApplyCheckpoint)->execute($operationId, $entry, $apply);
      if (! $apply) {
        return 'Stopped pre-apply checkpoint verified; rerun with --apply to resolve and prepare.';
      }
    }
    $locks = [];
    $workspace = storage_path('app/private/system-updates/host-preparation-'.Str::uuid());
    try {
      foreach (['system-updates:admission', (string) config('publisher-client.lock.name')] as $name) {
        $lock = Cache::lock($name, 3600);
        if (! $lock->get()) {
          throw DependencyAuditResult::unverified();
        }
        $locks[] = $lock;
      }

      return app(BackupOperations::class)->run(function () use ($root, $workspace, $runner, $binary, $apply): string {
        app(CmsChainAdmission::class)->assertAllowed();
        if (CmsUpdateMaintenance::active()) {
          throw DependencyAuditResult::unverified();
        }
        DependencyInventory::assertInstalled($root);
        $original = File::get($root.'/composer.json');
        $env = File::get($root.'/.env');
        $fingerprint = DependencyInventory::fingerprint($root);
        File::ensureDirectoryExists($workspace, 0700);
        foreach (['composer.json', 'composer.lock', 'auth.json'] as $file) {
          if (is_file($root.'/'.$file)) {
            if (is_link($root.'/'.$file) || ! File::copy($root.'/'.$file, $workspace.'/'.$file)) {
              throw DependencyAuditResult::unverified();
            }
            chmod($workspace.'/'.$file, 0600);
          }
        }
        $before = DependencyInventory::lock($root);
        $pint = $before['laravel/pint'] ?? null;
        $output = [];
        if ($pint !== null) {
          if (! DependencyPackagePolicy::supported('laravel/pint', $pint)
            || ! preg_match('/\Av?(\d+)\.\d+\.\d+\z/', $pint['version'], $version)) {
            throw DependencyAuditResult::unverified();
          }
          $runner->runComposerPlan($runner->composerCommand(['update', 'laravel/pint',
            '--with=laravel/pint:>='.ltrim($pint['version'], 'v').' <'.((int) $version[1] + 1).'.0.0',
            '--minimal-changes', '--no-install', '--no-scripts', '--no-plugins', '--no-interaction', '--no-progress']),
            $workspace, $output, $workspace.'/cache', false);
          $after = DependencyInventory::lock($workspace);
          foreach ($before as $name => $package) {
            if ($name !== 'laravel/pint' && (! isset($after[$name]) || $package['version'] !== $after[$name]['version']
              || ($package['source'] ?? null) !== ($after[$name]['source'] ?? null)
              || ($package['dist']['reference'] ?? null) !== ($after[$name]['dist']['reference'] ?? null))) {
              throw DependencyAuditResult::unverified();
            }
          }
          $candidate = $after['laravel/pint'] ?? [];
          if (array_keys($before) !== array_keys($after) || ! DependencyPackagePolicy::supported('laravel/pint', $candidate)
            || explode('.', ltrim($pint['version'], 'v'))[0] !== explode('.', ltrim($candidate['version'], 'v'))[0]
            || Comparator::lessThan($candidate['version'], $pint['version']) || File::get($workspace.'/composer.json') !== $original) {
            throw DependencyAuditResult::unverified();
          }
        }
        $dev = DependencyInventory::document($root.'/vendor/composer/installed.json')['dev'];
        $arguments = ['install', '--prefer-dist', '--no-scripts', '--no-plugins', '--no-interaction', '--no-progress', '--optimize-autoloader', ...($dev ? [] : ['--no-dev'])];
        File::ensureDirectoryExists($workspace.'/vendor/composer', 0700);
        File::copy($root.'/vendor/composer/installed.json', $workspace.'/vendor/composer/installed.json');
        $runner->runComposerPlan($runner->composerCommand([...$arguments, '--download-only']), $workspace, $output, $workspace.'/cache', false);
        $runner->runComposerPlan($runner->composerCommand(['check-platform-reqs', '--lock', '--no-plugins', ...($dev ? [] : ['--no-dev'])]), $workspace, $output, $workspace.'/cache', true);
        if (! $apply) {
          return 'Preparation verified; rerun with --apply to apply this owner-scoped bootstrap.';
        }
        if (! hash_equals($fingerprint, DependencyInventory::fingerprint($root)) || File::get($root.'/.env') !== $env) {
          throw DependencyAuditResult::unverified();
        }
        $operation = AdminUpdateOperation::create(['id' => (string) Str::uuid(), 'operation_kind' => 'dependencies',
          'from_version' => WebBlocks::version(), 'target_version' => WebBlocks::version(), 'status' => 'running',
          'input_fingerprint' => $fingerprint, 'started_at' => now(), 'heartbeat_at' => now(),
          'worker_pid' => getmypid(), ...app(UpdateWorkerEvidence::class)->capture('wbcms_admin_update_operations')]);
        app(CmsUpdateAdmissionContext::class)->operationId = $operation->id;
        app(CmsUpdateProgress::class)->operation($operation->id);
        $recorder = app(RunRecorder::class);
        $run = $recorder->start(WebBlocks::version(), WebBlocks::version(), null);
        $snapshot = new DependencyRecoverySnapshot($operation);
        $committed = false;
        try {
          $snapshot->capture();
          File::put($snapshot->path.'/host.env', $env);
          chmod($snapshot->path.'/host.env', 0600);
          $operation->update(['maintenance_owned' => true]);
          $runner->run($runner->artisanCommand(CmsUpdateMaintenance::arguments()), $root, $output);
          $operation->update(['dependency_snapshot_state' => 'applying']);
          File::replace($root.'/composer.lock', File::get($workspace.'/composer.lock'));
          $runner->runComposerPlan($runner->composerCommand($arguments), $root, $output, $workspace.'/cache', true);
          $value = '"'.str_replace(['\\', '"', '$'], ['\\\\', '\\"', '\\$'], $binary).'"';
          $pattern = '/^(?:export\s+)?WEBBLOCKS_UPDATES_COMPOSER_BINARY\s*=.*$/m';
          if (preg_match_all($pattern, $env) > 1) {
            throw DependencyAuditResult::unverified();
          }
          $nextEnv = preg_match($pattern, $env)
            ? preg_replace_callback($pattern, fn () => 'WEBBLOCKS_UPDATES_COMPOSER_BINARY='.$value, $env)
            : rtrim($env, "\r\n").PHP_EOL.'WEBBLOCKS_UPDATES_COMPOSER_BINARY='.$value.PHP_EOL;
          $mode = fileperms($root.'/.env') & 0777;
          File::replace($root.'/.env', $nextEnv, $mode);
          $runner->run($runner->artisanCommand(['config:clear']), $root, $output);
          $runner->run($runner->artisanCommand(['package:discover', '--no-interaction']), $root, $output);
          DependencyInventory::assertInstalled($root);
          if (File::get($root.'/composer.json') !== $original) {
            throw DependencyAuditResult::unverified();
          }
          app(DependencyRuntimeProbe::class)->verify();
          $recorder->finish($run, 'success', 'Hosting update preparation completed.', '', 0, 0);
          $operation->update(['status' => 'success', 'summary' => 'Hosting update preparation completed.', 'finished_at' => now()]);
          $committed = true;
          $runner->run($runner->artisanCommand(['up']), $root, $output);
          $operation->update(['maintenance_owned' => false]);
          $snapshot->discard('committed');

          return 'Composer and Pint preparation completed. Start the CMS update from the panel.';
        } catch (\Throwable $failure) {
          $operation->update(['recovery_required' => true]);
          $run->update(['recovery_required' => true]);
          if (! $committed) {
            try {
              $snapshot->restore();
              File::replace($root.'/.env', $env);
              $runner->run($runner->artisanCommand(['webblocks:dependencies:checkpoint', $operation->id]), $root, $output);
              $recorder->finish($run, 'restored', 'Hosting preparation restored after failure.', '', 1, 0);
              $operation->update(['status' => 'restored', 'recovery_required' => false, 'finished_at' => now()]);
              $run->update(['recovery_required' => false]);
              $runner->run($runner->artisanCommand(['up']), $root, $output);
              $operation->update(['maintenance_owned' => false]);
              $snapshot->discard('restored');
            } catch (\Throwable) {
              $operation->update(['status' => 'interrupted', 'recovery_required' => true]);
              $run->update(['status' => 'interrupted', 'recovery_required' => true]);
              $runner->run($runner->artisanCommand(CmsUpdateMaintenance::arguments()), $root, $output);
            }
          }
          throw new \RuntimeException('Hosting preparation did not complete; review the native update recovery state.', previous: $failure);
        }
      });
    } finally {
      File::deleteDirectory($workspace);
      foreach (array_reverse($locks) as $lock) {
        $lock->release();
      }
    }
  }
}
