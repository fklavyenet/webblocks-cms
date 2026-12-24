<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Str;
use WebBlocks\Cms\Support\System\Updates\CmsPublisherClientConfigurator;
use WebBlocks\Cms\Support\System\Updates\DependencySecurityException;
use WebBlocks\Cms\Support\System\Updates\HostingPreApplyCheckpoint;
use WebBlocks\Cms\Support\System\Updates\HostingUpdatePreparation;
use WebBlocks\Cms\Support\System\Updates\RecoverDependencySecurityUpdate;

/** Owner-run entry from a verified preparation release, outside the installed vendor tree. */
if (PHP_SAPI !== 'cli' || ! isset($argv[1]) || realpath($argv[1]) === false) {
  fwrite(STDERR, "Usage: php prepare-host-updates.php /application/root [--apply]\n");
  exit(1);
}
$root = realpath($argv[1]);
if (! is_file($root.'/artisan') || ! is_file($root.'/vendor/autoload.php')
  || ! function_exists('posix_geteuid') || posix_geteuid() === 0
  || posix_geteuid() !== fileowner($root.'/composer.json')) {
  fwrite(STDERR, "Run as the application owner against a standard Composer installation.\n");
  exit(1);
}
chdir($root);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
foreach (['ManagedComposerTool', 'DependencyPackagePolicy', 'HostingPreApplyCheckpoint', 'HostingUpdatePreparation'] as $class) {
  require_once __DIR__.'/../../src/Support/System/Updates/'.$class.'.php';
}
try {
  $operation = null;
  foreach (array_slice($argv, 2) as $argument) {
    if (str_starts_with($argument, '--recover-preparation=')) {
      if (! in_array('--apply', $argv, true)) {
        throw new RuntimeException('Recovery requires --apply.');
      }
      $id = substr($argument, 22);
      if (! Str::isUuid($id) || ! is_file(base_path('.publisher-recovery-dependencies-'.$id.'/host.env'))) {
        throw new RuntimeException('This is not a retained hosting-preparation snapshot.');
      }
      foreach (['DependencyAuditStore', 'RecoverDependencySecurityUpdate'] as $helper) {
        require_once __DIR__.'/../../src/Support/System/Updates/'.$helper.'.php';
      }
      app(RecoverDependencySecurityUpdate::class)->execute($id, null, 'Owner-authorized hosting preparation recovery.');
      echo "Hosting preparation recovery completed.\n";
      exit(0);
    }
    if (str_starts_with($argument, '--verify-operation=')) {
      app(CmsPublisherClientConfigurator::class)->configure();
      (new HostingPreApplyCheckpoint)->verify(substr($argument, 19), true);
      exit(0);
    }
    if (str_starts_with($argument, '--resolve-operation=')) {
      $operation = substr($argument, 20);
    } elseif ($argument !== '--apply') {
      throw new RuntimeException('Unknown preparation option.');
    }
  }
  echo (new HostingUpdatePreparation)->execute(in_array('--apply', $argv, true), $operation, __FILE__).PHP_EOL;
} catch (Throwable $failure) {
  fwrite(STDERR, $failure instanceof DependencySecurityException
    ? "Preparation refused. The existing installation was not certified for update.\n"
    : $failure->getMessage().PHP_EOL);
  exit(1);
}
