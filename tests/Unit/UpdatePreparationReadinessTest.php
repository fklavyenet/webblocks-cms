<?php

namespace WebBlocks\Cms\Tests\Unit;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use WebBlocks\Cms\Support\System\SystemUpdateInspector;
use WebBlocks\Cms\Tests\TestCase;

class UpdatePreparationReadinessTest extends TestCase
{
  public function test_absent_host_composer_does_not_block_preparation_or_start_work_on_a_passive_check(): void
  {
    Http::fake();
    Process::fake();
    $previous = getenv('PATH');
    putenv('PATH=/nonexistent-composer-readiness-fixture');
    try {
      $method = new \ReflectionMethod(SystemUpdateInspector::class, 'commandExecutionCheck');
      $check = $method->invoke(app(SystemUpdateInspector::class));
      $this->assertSame('pass', $check['status']);
      Http::assertNothingSent();
      Process::assertNothingRan();
    } finally {
      $previous === false ? putenv('PATH') : putenv('PATH='.$previous);
    }
  }
}
