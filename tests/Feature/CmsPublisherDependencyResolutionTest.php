<?php

namespace WebBlocks\Cms\Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use WebBlocks\Cms\Support\System\Updates\CmsPublisherDependencyResolution;
use WebBlocks\Cms\Support\Updates\Client\Updates\UpdateException;
use WebBlocks\Cms\Tests\TestCase;

final class CmsPublisherDependencyResolutionTest extends TestCase
{
  #[DataProvider('outsideScope')]
  public function test_resolution_refuses_changes_outside_the_framework_graph(string $change): void
  {
    $cms = (object) ['name' => 'fklavyenet/webblocks-cms', 'version' => '1.0.1'];
    $before = (object) ['packages' => [$cms,
      (object) ['name' => 'laravel/framework', 'version' => '13.11.2', 'require' => (object) ['guzzlehttp/guzzle' => '^8']],
      (object) ['name' => 'guzzlehttp/guzzle', 'version' => '8.1.0'],
      (object) ['name' => 'other/peer', 'version' => '1.0.0'],
    ]];
    $after = unserialize(serialize($before));
    $after->packages[1]->version = '13.46.0';
    $host = (object) ['require' => (object) ['fklavyenet/webblocks-cms' => '^1', 'laravel/framework' => '^13']];
    if ($change === 'peer') {
      $after->packages[3]->version = '2.0.0';
    } elseif ($change === 'platform') {
      $after->{'platform-overrides'} = (object) ['php' => '99.0.0'];
    } elseif ($change === 'unrelated-package') {
      $after->packages[] = (object) ['name' => 'other/new-package', 'version' => '1.0.0'];
    } else {
      $host->require->{'guzzlehttp/guzzle'} = '^8';
      $after->packages[2]->version = '8.7.0';
    }
    $this->expectException(UpdateException::class);
    CmsPublisherDependencyResolution::assertScope($before, $after, $host, $cms);
  }

  public static function outsideScope(): array
  {
    return [['peer'], ['platform'], ['unrelated-package'], ['another-root-requirement']];
  }
}
