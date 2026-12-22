<?php

namespace WebBlocks\Cms\Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use WebBlocks\Cms\Support\System\Updates\CmsPublisherDependencyResolution;
use WebBlocks\Cms\Support\Updates\Client\Updates\UpdateException;
use WebBlocks\Cms\Tests\TestCase;

final class CmsPublisherDependencyResolutionTest extends TestCase
{
  public function test_repository_metadata_refresh_keeps_the_complete_unchanged_installed_record(): void
  {
    $package = (object) ['name' => 'other/runtime', 'version' => 'v1.0.0',
      'source' => (object) ['type' => 'git', 'url' => 'https://old.example.test/runtime.git', 'reference' => str_repeat('a', 40)],
      'dist' => (object) ['type' => 'zip', 'url' => 'https://old.example.test/runtime.zip', 'reference' => str_repeat('a', 40), 'shasum' => ''],
      'require' => (object) ['php' => '^8.3'],
    ];
    $before = (object) ['packages' => [$package], 'packages-dev' => [clone $package]];
    $after = unserialize(serialize($before));
    foreach (['packages', 'packages-dev'] as $group) {
      $after->{$group}[0]->source->url = 'https://canonical.example.test/runtime.git';
      $after->{$group}[0]->dist->url = 'https://canonical.example.test/runtime.zip';
      $after->{$group}[0]->support = (object) ['issues' => 'https://canonical.example.test/issues'];
    }
    CmsPublisherDependencyResolution::retainUnchangedPackages($before, $after);
    $this->assertEquals($before, $after);
  }

  #[DataProvider('changedIdentities')]
  public function test_changed_code_identity_and_the_signed_cms_candidate_are_never_replaced(string $change): void
  {
    $package = (object) ['name' => 'other/runtime', 'version' => '1.0.0',
      'source' => (object) ['type' => 'git', 'reference' => str_repeat('a', 40)],
      'dist' => (object) ['type' => 'zip', 'reference' => str_repeat('a', 40)],
    ];
    if ($change === 'cms') {
      $package->name = 'fklavyenet/webblocks-cms';
    }
    $before = (object) ['packages' => [$package]];
    $after = unserialize(serialize($before));
    if ($change === 'version') {
      $after->packages[0]->version = '1.0.1';
    } elseif ($change === 'cms') {
      $after->packages[0]->description = 'Changed candidate';
    } else {
      [$kind, $field] = explode('-', $change);
      $after->packages[0]->{$kind}->{$field} = $field === 'type' ? 'different' : str_repeat('b', 40);
    }
    $expected = unserialize(serialize($after));
    CmsPublisherDependencyResolution::retainUnchangedPackages($before, $after);
    $this->assertEquals($expected, $after);
  }

  public static function changedIdentities(): array
  {
    return [['version'], ['source-reference'], ['dist-reference'], ['source-type'], ['dist-type'], ['cms']];
  }

  #[DataProvider('outsideScope')]
  public function test_resolution_refuses_changes_outside_the_candidate_scope(string $change): void
  {
    $cms = (object) ['name' => 'fklavyenet/webblocks-cms', 'version' => '1.0.1', 'require' => (object) ['laravel/framework' => '^13']];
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
    } elseif ($change === 'framework-major') {
      $after->packages[1]->version = '14.0.0';
    } else {
      $after->packages[2]->version = '8.7.0';
      $after->packages[2]->type = 'composer-plugin';
    }
    $this->expectException(UpdateException::class);
    CmsPublisherDependencyResolution::retainUnchangedPackages($before, $after);
    CmsPublisherDependencyResolution::assertScope($before, $after, $host, $cms);
  }

  public function test_candidate_virtual_conflict_allows_its_provider_but_preserves_unrelated_packages(): void
  {
    $cms = (object) ['name' => 'fklavyenet/webblocks-cms', 'version' => '1.0.1',
      'conflict' => (object) ['virtual/parser' => '<2']];
    $before = (object) ['packages' => [$cms,
      (object) ['name' => 'other/parser', 'version' => '1.0.0', 'provide' => (object) ['virtual/parser' => 'self.version']],
      (object) ['name' => 'other/peer', 'version' => '1.0.0']]];
    $after = unserialize(serialize($before));
    $after->packages[1]->version = '2.0.0';
    CmsPublisherDependencyResolution::assertScope($before, $after, (object) [], $cms);
    $this->assertSame('1.0.0', $after->packages[2]->version);
  }

  public static function outsideScope(): array
  {
    return [['peer'], ['platform'], ['unrelated-package'], ['framework-major'], ['installer-type']];
  }
}
