<?php

namespace WebBlocks\Cms\Support\System\Updates;

use Composer\Semver\Comparator;

final class DependencySecurityPolicy
{
  public static function constraints(array $packages): array
  {
    $arguments = [];
    foreach ($packages as $name => $package) {
      if ($name === CmsPublisherComposerPlan::PACKAGE) {
        continue;
      }
      $version = $package['version'];
      $constraint = $version;
      if (preg_match('/\Av?(\d+)\.(\d+)\.(\d+)\z/', $version, $m)) {
        $upper = (int) $m[1] > 0 ? ((int) $m[1] + 1).'.0.0' : '0.'.((int) $m[2] + 1).'.0';
        $constraint = '>='.ltrim($version, 'v').' <'.$upper;
      }
      $arguments[] = '--with='.$name.':'.$constraint;
    }

    return $arguments;
  }

  public static function assertChanges(array $before, array $after, array $targets): void
  {
    foreach ($targets as $name) {
      if (! isset($before[$name]) || ! DependencyPackagePolicy::supported($name, $before[$name])) {
        throw new UpdateException(__('webblocks-cms::dependency_security.unsupported'), $name);
      }
    }
    foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $name) {
      if ($name === CmsPublisherComposerPlan::PACKAGE || ($before[$name] ?? null) === ($after[$name] ?? null)) {
        continue;
      }
      $old = $before[$name] ?? null;
      $new = $after[$name] ?? null;
      foreach ([$old, $new] as $entry) {
        if ($entry !== null && ! DependencyPackagePolicy::supported($name, $entry)) {
          throw new UpdateException(__('webblocks-cms::dependency_security.unsupported'), $name);
        }
      }
      if ($old !== null && $new !== null) {
        if (($old['scope'] ?? null) !== ($new['scope'] ?? null)
          || ($old['type'] ?? 'library') !== ($new['type'] ?? 'library')
          || ! preg_match('/\Av?(\d+)\.(\d+)\.(\d+)\z/', $old['version'], $left)
          || ! preg_match('/\Av?(\d+)\.(\d+)\.(\d+)\z/', $new['version'], $right)
          || $left[1] !== $right[1] || ($left[1] === '0' && $left[2] !== $right[2])
          || Comparator::lessThan($new['version'], $old['version'])
          || (Comparator::equalTo($new['version'], $old['version']) && (($old['source']['reference'] ?? null) !== ($new['source']['reference'] ?? null)
            || ($old['dist']['reference'] ?? null) !== ($new['dist']['reference'] ?? null)))) {
          throw new UpdateException(__('webblocks-cms::dependency_security.incompatible'), $name);
        }
      }
    }
  }
}
