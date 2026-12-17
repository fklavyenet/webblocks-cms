<?php

use Symfony\Component\Process\Process;

// Composer's default subprocess timeout is shorter than the complete test gate.
// Disable only that outer limit in this script's alias, then retain a finite
// bound around the single-hook push, idempotent mirror and ref verification.
require dirname(__DIR__, 2).'/vendor/autoload.php';

$configuredTimeout = getenv('WEBBLOCKS_RELEASE_PUSH_TIMEOUT');
$timeout = filter_var($configuredTimeout === false || $configuredTimeout === '' ? 900 : $configuredTimeout,
  FILTER_VALIDATE_INT, ['options' => ['min_range' => 900, 'max_range' => 3600]]);
if ($timeout === false) {
  fwrite(STDERR, "[webblocks-release-push] WEBBLOCKS_RELEASE_PUSH_TIMEOUT must be an integer from 900 to 3600 seconds.\n");
  exit(1);
}

$process = new Process(
  ['bash', __DIR__.'/push.sh'], dirname(__DIR__, 2), timeout: $timeout,
);
exit($process->run(static function (string $type, string $buffer): void {
  fwrite($type === Process::ERR ? STDERR : STDOUT, $buffer);
}));
