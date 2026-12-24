<?php

/** Execute an actual prepared dependency operation only in a marked disposable host. */
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use WebBlocks\Cms\Actions\System\StartDependencySecurityUpdate;
use WebBlocks\Cms\Support\System\Updates\DependencyInventory;
use WebBlocks\Cms\Support\System\Updates\RunDependencySecurityUpdate;
use WebBlocks\Cms\Support\System\Updates\UpdateCommandRunner;
use WebBlocks\Cms\Support\System\Updates\UpdateException;
use WebBlocks\Cms\Support\Updates\CmsUpdateMaintenance;
use WebBlocks\Cms\Support\WebBlocks;

[$script, $consumer, $mode] = array_pad($argv, 3, null);
if (! is_string($consumer) || ! is_file($consumer.'/.webblocks-consumer-fixture') || ! in_array($mode, ['repair', 'rollback', 'receipt-failure', 'blocked', 'noop', 'drift'], true)) {
  throw new RuntimeException('Usage: script MARKED_DISPOSABLE_CONSUMER repair|rollback|receipt-failure|blocked|noop|drift');
}
try {
require $consumer.'/vendor/autoload.php';
$app = require $consumer.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$assert = static function (bool $ok, string $message): void {
  if (! $ok) {
    throw new RuntimeException($message);
  }
};
$before = DependencyInventory::lock($consumer);
$manifest = file_get_contents($consumer.'/composer.json');
$lock = file_get_contents($consumer.'/composer.lock');
$dev = DependencyInventory::document($consumer.'/vendor/composer/installed.json')['dev'];
$version = WebBlocks::version();
$backups = DB::table('wbcms_system_backups')->count();
$content = DB::table('wbcms_pages')->orderBy('id')->get()->toJson();
$operation = app(StartDependencySecurityUpdate::class)->execute(null, false);
if ($mode === 'rollback') {
  $app->instance(UpdateCommandRunner::class, new class extends UpdateCommandRunner
  {
    public function run(array $command, string $directory, array &$output): void
    {
      if (in_array('webblocks:dependencies:verify', $command, true)) {
        throw new UpdateException('Synthetic final verification failure.');
      }
      parent::run($command, $directory, $output);
    }
  });
}
if ($mode === 'drift') {
  file_put_contents($consumer.'/composer.lock', $lock.PHP_EOL);
}
if ($mode === 'receipt-failure') {
  $assert(DB::connection()->getDriverName() === 'sqlite', 'Receipt injection requires the disposable SQLite fixture.');
  DB::unprepared("CREATE TRIGGER wbcms_dep_test_receipt_fail BEFORE INSERT ON wbcms_dependency_checks WHEN NEW.stage='lock-final' BEGIN SELECT RAISE(FAIL, 'Synthetic receipt unavailable'); END");
}
try {
  $success = app(RunDependencySecurityUpdate::class)->run($operation);
} finally {
  if ($mode === 'receipt-failure') {
    DB::unprepared('DROP TRIGGER wbcms_dep_test_receipt_fail');
  }
}
$operation->refresh();
if ($mode === 'drift') {
  $assert(! $success && $operation->status === 'failed', 'Changed input was accepted.');
  $assert(DB::table('wbcms_dependency_checks')->where('operation_id', $operation->id)->count() === 0, 'Drift reached audit.');
  $assert(file_get_contents($consumer.'/composer.lock') === $lock.PHP_EOL, 'Worker overwrote external input.');
  file_put_contents($consumer.'/composer.lock', $lock);
} elseif ($mode === 'blocked') {
  $assert(! $success && $operation->status === 'failed' && ! $operation->recovery_required, 'Incompatible pin was accepted.');
  $assert(file_get_contents($consumer.'/composer.lock') === $lock, 'Blocked plan rewrote the lock.');
  $assert(DB::table('wbcms_system_backups')->count() === $backups, 'Blocked plan created a backup.');
  $output = DB::table('wbcms_system_update_runs')->where('id', $operation->system_update_run_id)->value('output');
  $assert(str_contains($output, 'guzzlehttp/guzzle') && str_contains($output, '8.7.0'), 'Blocked package/pin is missing from saved diagnostics.');
} elseif (in_array($mode, ['rollback', 'receipt-failure'], true)) {
  $assert(! $success && $operation->status === 'restored' && ! $operation->recovery_required, 'Failed verification was not fully restored.');
  $assert(file_get_contents($consumer.'/composer.lock') === $lock, 'Recovery changed the original lock.');
  $assert(DependencyInventory::lock($consumer) === $before, 'Recovery changed the original inventory.');
} else {
  $assert($success && in_array($operation->status, ['success', 'success_with_warnings'], true), 'Operation did not succeed.');
  $checks = DB::table('wbcms_dependency_checks')->where('operation_id', $operation->id)->get()->keyBy('stage');
  foreach (['candidate', 'installed', 'lock-final'] as $stage) {
    $assert(isset($checks[$stage]) && $checks[$stage]->status === 'clean', 'Missing complete clean '.$stage.' audit.');
  }
  if ($mode === 'repair') {
    $assert($checks['before']->status === 'issues' && $checks['before']->finding_count > 0, 'The fixture was not vulnerable.');
    $assert(DB::table('wbcms_dependency_changes')->where('check_id', $checks['candidate']->id)->where('reason', 'security')->exists(), 'No security target was repaired.');
  } else {
    $assert(file_get_contents($consumer.'/composer.lock') === $lock, 'No-op rewrote the lock.');
    $assert(DB::table('wbcms_system_backups')->count() === $backups, 'No-op created a backup.');
  }
}
DependencyInventory::assertInstalled($consumer);
$after = DependencyInventory::lock($consumer);
$assert($before['fklavyenet/webblocks-cms'] === $after['fklavyenet/webblocks-cms'], 'Dependency operation changed the CMS package identity.');
$assert(WebBlocks::version() === $version && file_get_contents($consumer.'/composer.json') === $manifest, 'Operation changed the CMS version or host manifest.');
$assert(DependencyInventory::document($consumer.'/vendor/composer/installed.json')['dev'] === $dev, 'Operation changed development mode.');
$assert(DB::table('wbcms_pages')->orderBy('id')->get()->toJson() === $content, 'Operation changed editorial content.');
$assert(! CmsUpdateMaintenance::active() && ! $operation->maintenance_owned, 'Verified operation retained maintenance.');
$assert(glob($consumer.'/.publisher-recovery-dependencies-*') === [], 'Verified operation retained an unreported recovery tree.');
echo 'PASS '.$mode.'; actual Composer operation, unchanged host/CMS/dev mode/content, saved audit stages and verified recovery boundary.'.PHP_EOL;
} catch (Throwable $failure) {
  fwrite(STDERR, $failure->getMessage().PHP_EOL);
  if (isset($operation)) {
    fwrite(STDERR, (string) $operation->fresh()?->summary.PHP_EOL);
    $run = $operation->system_update_run_id ? DB::table('wbcms_system_update_runs')->find($operation->system_update_run_id) : null;
    if ($run) {
      fwrite(STDERR, (string) $run->output.PHP_EOL);
    }
  }
  exit(1);
}
