<?php

namespace WebBlocks\Cms\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use WebBlocks\Cms\Support\System\Updates\CmsPublisherDependencyResolution;
use WebBlocks\Cms\Support\System\Updates\DependencySecurityPolicy;
use WebBlocks\Cms\Support\System\Updates\UpdateException;
use WebBlocks\Cms\Tests\TestCase;

class DependencyPintPolicyTest extends TestCase
{
  private function pint(string $version): array
  {
    return ['name' => 'laravel/pint', 'version' => $version, 'type' => 'project', 'scope' => 'development',
      'source' => ['type' => 'git', 'url' => 'https://github.com/laravel/pint.git', 'reference' => str_repeat('a', 40)],
      'dist' => ['type' => 'zip', 'url' => 'https://api.github.com/repos/laravel/pint/zipball/'.str_repeat('a', 40), 'reference' => str_repeat('a', 40)]];
  }

  public function test_real_pint_version_transition_passes_both_policy_gates(): void
  {
    $left = $this->pint('v1.30.3');
    $right = $this->pint('v1.33.0');
    DependencySecurityPolicy::assertChanges(['laravel/pint' => $left], ['laravel/pint' => $right], ['laravel/pint']);
    $cms = (object) ['name' => 'fklavyenet/webblocks-cms', 'version' => '1.169.5'];
    $before = json_decode(json_encode(['packages' => [$cms], 'packages-dev' => [$left]]));
    $after = json_decode(json_encode(['packages' => [$cms], 'packages-dev' => [$right]]));
    CmsPublisherDependencyResolution::assertScope($before, $after, (object) [], $cms, ['laravel/pint']);
    $this->assertSame(['--with=laravel/pint:>=1.30.3 <2.0.0'], DependencySecurityPolicy::constraints(['laravel/pint' => $left]));
  }

  #[DataProvider('unsafe')]
  public function test_project_support_cannot_admit_unsafe_package_transitions(string $case): void
  {
    $name = 'laravel/pint';
    $left = $this->pint('1.30.3');
    $right = $this->pint('1.33.0');
    match ($case) {
      'production' => $right['scope'] = 'production',
      'plugin' => $right['type'] = 'composer-plugin',
      'other-project' => $name = 'other/project',
      'mirror' => $right['source']['url'] = 'https://untrusted.example.test/pint.git',
      'major' => $right['version'] = '2.0.0',
      'changed-type' => $right['type'] = 'library',
    };
    $this->expectException(UpdateException::class);
    DependencySecurityPolicy::assertChanges([$name => $left], [$name => $right], [$name]);
  }

  public static function unsafe(): array
  {
    return array_map(fn ($value) => [$value], ['production', 'plugin', 'other-project', 'mirror', 'major', 'changed-type']);
  }
}
