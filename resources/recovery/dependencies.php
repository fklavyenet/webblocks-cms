<?php

/** Copied into the private recovery tree before a dependency transaction writes. */
declare(strict_types=1);
use Illuminate\Contracts\Console\Kernel;
use WebBlocks\Cms\Support\System\Updates\RecoverDependencySecurityUpdate;

if (PHP_SAPI !== 'cli') {
  http_response_code(404);
  exit;
}
if (($argv[1] ?? null) !== '--force' || trim($argv[2] ?? '') === '') {
  fwrite(STDERR, "Usage: php <private recovery directory>/recover.php --force 'recovery reason'\n");
  exit(1);
}
$root = dirname(__DIR__);
$prefix = '.publisher-recovery-dependencies-';
$id = substr(basename(__DIR__), strlen($prefix));
if (! str_starts_with(basename(__DIR__), $prefix)
  || ! preg_match('/\A[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}\z/', $id)
  || realpath(__DIR__) !== __DIR__ || realpath($root) !== $root) {
  fwrite(STDERR, "Recovery must run from its original private directory.\n");
  exit(1);
}
// A damaged live vendor tree must not prevent loading the original, complete
// recovery code. A partial copy cannot authorize any installed-package write.
$ready = is_file(__DIR__.'/READY') && ! is_link(__DIR__.'/READY') && trim(file_get_contents(__DIR__.'/READY')) === $id;
$vendor = $ready && is_file(__DIR__.'/vendor/autoload.php') ? __DIR__.'/vendor' : $root.'/vendor';
$cache = $ready && is_dir(__DIR__.'/bootstrap-cache') ? __DIR__.'/bootstrap-cache' : $root.'/bootstrap/cache';
if (! is_file($vendor.'/autoload.php') || is_link($vendor)) {
  fwrite(STDERR, "The original dependency recovery copy is unavailable.\n");
  exit(1);
}
foreach (['SERVICES' => 'services.php', 'PACKAGES' => 'packages.php', 'CONFIG' => 'config.php', 'ROUTES' => 'routes-v7.php', 'EVENTS' => 'events.php'] as $name => $file) {
  putenv('APP_'.$name.'_CACHE='.$cache.'/'.$file);
}
try {
  require $vendor.'/autoload.php';
  $app = require $root.'/bootstrap/app.php';
  $app->make(Kernel::class)->bootstrap();
  app(RecoverDependencySecurityUpdate::class)->execute($id, null, mb_substr(trim($argv[2]), 0, 1000));
  fwrite(STDOUT, "Dependency recovery verified.\n");
  exit(0);
} catch (Throwable) {
  fwrite(STDERR, "Recovery could not be verified. Preserve the recovery copy and maintenance state.\n");
  exit(1);
}
