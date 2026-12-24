<?php

namespace WebBlocks\Cms\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use WebBlocks\Cms\Support\System\Updates\DependencySecurityPolicy;
use WebBlocks\Cms\Support\System\Updates\UpdateException;
use WebBlocks\Cms\Tests\TestCase;

class DependencySecurityPolicyTest extends TestCase
{
  private function packages(string $version = '1.0.0', string $type = 'library'): array
  {
    return ['example/runtime' => ['version' => $version, 'type' => $type, 'scope' => 'production']];
  }

  public function test_solver_is_bounded_to_forward_compatible_lines_without_root_manifest_changes(): void
  {
    $packages = $this->packages('v1.2.3') + ['example/zero' => ['version' => '0.4.5']];
    $this->assertSame(['--with=example/runtime:>=1.2.3 <2.0.0', '--with=example/zero:>=0.4.5 <0.5.0'], DependencySecurityPolicy::constraints($packages));
    DependencySecurityPolicy::assertChanges($this->packages(), $this->packages('1.4.3'), ['example/runtime']);
  }

  #[DataProvider('unsafe')]
  public function test_unsupported_changes_are_refused(string $from, string $to, string $type): void
  {
    $this->expectException(UpdateException::class);
    DependencySecurityPolicy::assertChanges($this->packages($from), $this->packages($to, $type), ['example/runtime']);
  }

  public static function unsafe(): array
  {
    return [['1.0.0', '2.0.0', 'library'], ['0.4.5', '0.5.0', 'library'], ['1.0.1', '1.0.0', 'library'], ['1.0.0', '1.0.1', 'composer-plugin']];
  }
}
