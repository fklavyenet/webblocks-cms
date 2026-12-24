<?php

namespace WebBlocks\Cms\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use WebBlocks\Cms\Support\System\Updates\DependencyAuditResult;
use WebBlocks\Cms\Support\System\Updates\UpdateException;
use WebBlocks\Cms\Tests\TestCase;

class DependencyAuditResultTest extends TestCase
{
  private function packages(): array
  {
    return ['example/runtime' => ['version' => '1.0.0', 'scope' => 'production']];
  }

  private function clean(): array
  {
    return ['advisories' => [], 'abandoned' => [], 'filter' => [], 'cooldown' => []];
  }

  public function test_a_complete_clean_result_has_no_vulnerable_packages(): void
  {
    $result = DependencyAuditResult::parse(json_encode($this->clean()), '', 0, $this->packages(), '2.11.4');
    $result->assertClean();
    $this->assertSame([], $result->vulnerablePackages());
  }

  public function test_report_policy_exit_zero_does_not_hide_advisories(): void
  {
    $data = $this->clean();
    $data['advisories']['example/runtime'][] = ['advisoryId' => 'PKSA-test-1234', 'packageName' => 'example/runtime', 'affectedVersions' => '<1.0.1', 'severity' => 'high'];
    $result = DependencyAuditResult::parse(json_encode($data), '', 0, $this->packages(), '2.11.4');
    $this->assertSame(['example/runtime'], $result->vulnerablePackages());
    $this->assertSame('high', $result->findings[0]['severity']);
    $this->expectException(UpdateException::class);
    $result->assertClean();
  }

  #[DataProvider('incomplete')]
  public function test_incomplete_or_suppressed_checks_cannot_claim_clean(string $change): void
  {
    $data = $this->clean();
    $stderr = '';
    $code = 0;
    if ($change === 'disabled') {
      $stderr = 'Dependency policies are disabled';
    } elseif ($change === 'missing') {
      unset($data['advisories']);
    } elseif ($change === 'exit') {
      $code = 1;
    } elseif ($change !== 'json') {
      $data[$change] = ['unexpected'];
    }
    $this->expectException(UpdateException::class);
    DependencyAuditResult::parse($change === 'json' ? '{}' : json_encode($data), $stderr, $code, $this->packages(), '2.11.4');
  }

  public static function incomplete(): array
  {
    return array_map(fn ($v) => [$v], ['disabled', 'missing', 'exit', 'json', 'ignored-advisories', 'unreachable-repositories', 'filter', 'cooldown']);
  }
}
