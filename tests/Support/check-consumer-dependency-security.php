<?php

/** Execute an actual prepared dependency operation only in a marked disposable host. */
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use WebBlocks\Cms\Actions\System\StartDependencySecurityUpdate;
use WebBlocks\Cms\Support\System\Updates\DependencyInventory;
use WebBlocks\Cms\Support\System\Updates\DependencySecurityAudit;
use WebBlocks\Cms\Support\System\Updates\PreparedDependencyVerification;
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
$beforeAudit = app(DependencySecurityAudit::class)->check($consumer);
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
    public function verifyDependencies(PreparedDependencyVerification $proof, string $directory, array &$output): void
    {
      throw new UpdateException('Synthetic final verification failure.');
    }
  });
}
if ($mode === 'drift') {
  file_put_contents($consumer.'/composer.lock', $lock.PHP_EOL);
}
if ($mode === 'receipt-failure') {
  $assert(DB::connection()->getDriverName() === 'sqlite', 'Receipt injection requires the disposable SQLite fixture.');
  DB::unprepared("CREATE TRIGGER wbcms_dep_test_receipt_fail BEFORE UPDATE ON wbcms_system_update_runs WHEN NEW.status='success' BEGIN SELECT RAISE(FAIL, 'Synthetic receipt unavailable'); END");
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
  $assert(DB::table('wbcms_system_backups')->count() === $backups, 'Drift reached apply.');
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
  app(DependencySecurityAudit::class)->check($consumer)->assertClean();
  app(DependencySecurityAudit::class)->check($consumer, false)->assertClean();
  if ($mode === 'repair') {
    $assert($beforeAudit->findings !== [], 'The fixture was not vulnerable.');
    $assert(DependencyInventory::lock($consumer) !== $before, 'No vulnerable dependency was repaired.');
  } else {
    $assert(file_get_contents($consumer.'/composer.lock') === $lock, 'No-op rewrote the lock.');
    $assert(DB::table('wbcms_system_backups')->count() === $backups, 'No-op created a backup.');
  }
}
foreach (['wbcms_dependency_checks', 'wbcms_dependency_findings', 'wbcms_dependency_changes'] as $table) {
  $assert(! Schema::hasTable($table) || DB::table($table)->count() === 0, 'A transient audit persisted detail rows.');
}
DependencyInventory::assertInstalled($consumer);
$after = DependencyInventory::lock($consumer);
$assert($before['fklavyenet/webblocks-cms'] === $after['fklavyenet/webblocks-cms'], 'Dependency operation changed the CMS package identity.');
$assert(WebBlocks::version() === $version && file_get_contents($consumer.'/composer.json') === $manifest, 'Operation changed the CMS version or host manifest.');
$assert(DependencyInventory::document($consumer.'/vendor/composer/installed.json')['dev'] === $dev, 'Operation changed development mode.');
$assert(DB::table('wbcms_pages')->orderBy('id')->get()->toJson() === $content, 'Operation changed editorial content.');
$assert(! CmsUpdateMaintenance::active() && ! $operation->maintenance_owned, 'Verified operation retained maintenance.');
$assert(glob($consumer.'/.publisher-recovery-dependencies-*') === [], 'Verified operation retained an unreported recovery tree.');
echo 'PASS '.$mode.'; actual Composer operation, unchanged host/CMS/dev mode/content, transient complete-scope audits and verified recovery boundary.'.PHP_EOL;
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
