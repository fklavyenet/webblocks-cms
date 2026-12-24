<?php

namespace WebBlocks\Cms\Support\System\Updates;

use Composer\Semver\VersionParser;

final class DependencyInventory
{
  public static function lock(string $root): array
  {
    $lock = self::document($root.'/composer.lock');
    $packages = [];
    foreach (['packages' => 'production', 'packages-dev' => 'development'] as $group => $scope) {
      if (! is_array($lock[$group] ?? null)) {
        throw DependencyAuditResult::unverified();
      }
      foreach ($lock[$group] as $entry) {
        $name = $entry['name'] ?? '';
        if (! is_string($name) || strlen($name) > 190 || ! preg_match('~\A[a-z0-9_.-]+/[a-z0-9_.-]+\z~', $name) || isset($packages[$name])
          || ! is_string($entry['version'] ?? null) || strlen($entry['version']) > 80) {
          throw DependencyAuditResult::unverified();
        }
        $packages[$name] = $entry + ['scope' => $scope];
      }
    }
    if ($packages === []) {
      throw DependencyAuditResult::unverified();
    }
    ksort($packages);

    return $packages;
  }

  public static function assertInstalled(string $root): void
  {
    $lock = self::lock($root);
    $document = self::document($root.'/vendor/composer/installed.json');
    if (! is_bool($document['dev'] ?? null) || ! is_array($document['packages'] ?? null)) {
      throw DependencyAuditResult::unverified();
    }
    $expected = array_filter($lock, fn ($p) => $document['dev'] || $p['scope'] === 'production');
    $actual = array_column($document['packages'], null, 'name');
    $names = array_keys($expected);
    $installed = array_keys($actual);
    sort($names);
    sort($installed);
    if ($names !== $installed || count($actual) !== count($document['packages'])) {
      throw DependencyAuditResult::unverified();
    }
    $versions = new VersionParser;
    foreach ($expected as $name => $package) {
      $entry = $actual[$name];
      if ($versions->normalize($package['version']) !== $versions->normalize($entry['version'] ?? '0')
        || ($package['source'] ?? null) != ($entry['source'] ?? null)
        || ($package['dist'] ?? null) != ($entry['dist'] ?? null)) {
        throw DependencyAuditResult::unverified();
      }
    }
  }

  public static function fingerprint(string $root): string
  {
    $files = ['composer.json', 'composer.lock', 'vendor/composer/installed.json'];

    return hash('sha256', implode('|', array_map(fn ($f) => hash_file('sha256', $root.'/'.$f) ?: throw DependencyAuditResult::unverified(), $files)));
  }

  public static function document(string $path): array
  {
    if (! is_file($path) || ! is_readable($path) || is_link($path)) {
      throw DependencyAuditResult::unverified();
    }
    $value = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
    if (! is_array($value)) {
      throw DependencyAuditResult::unverified();
    }

    return $value;
  }
}
