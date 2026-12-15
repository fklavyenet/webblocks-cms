<?php

namespace WebBlocks\Cms\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

class ReportRefreshRecoveryTest extends TestCase
{
  #[Test]
  public function early_process_exit_runs_owned_cleanup_once_and_does_not_skip_later_cleanup_after_an_error(): void
  {
    $path = tempnam(sys_get_temp_dir(), 'cms-report-shutdown-');
    $script = <<<'PHP'
require $argv[1];
use WebBlocks\Cms\Support\Jobs\ReportRefreshRecovery;
$path = $argv[2];
$forgotten = ReportRefreshRecovery::watch(fn () => file_put_contents($path, 'forgotten', FILE_APPEND));
ReportRefreshRecovery::forget($forgotten);
ReportRefreshRecovery::watch(fn () => file_put_contents($path, 'first', FILE_APPEND));
ReportRefreshRecovery::watch(fn () => throw new RuntimeException('Synthetic cleanup error'));
ReportRefreshRecovery::watch(fn () => file_put_contents($path, 'last', FILE_APPEND));
exit(1);
PHP;
    try {
      $process = new Process([PHP_BINARY, '-r', $script, dirname(__DIR__, 2).'/vendor/autoload.php', $path]);
      $this->assertSame(1, $process->run());
      $this->assertSame('firstlast', file_get_contents($path));
    } finally {
      unlink($path);
    }
  }
}
