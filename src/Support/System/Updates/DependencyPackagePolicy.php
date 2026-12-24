<?php

namespace WebBlocks\Cms\Support\System\Updates;

/** Ordinary libraries plus the reviewed development-only Pint distribution. */
final class DependencyPackagePolicy
{
  public static function supported(string $name, array $entry): bool
  {
    $type = $entry['type'] ?? 'library';
    if (in_array($type, ['library', 'metapackage'], true)) {
      return true;
    }

    return $name === 'laravel/pint' && $type === 'project'
      && ($entry['scope'] ?? null) === 'development'
      && ($entry['dist']['type'] ?? null) === 'zip'
      && preg_match('~\Ahttps://api\.github\.com/repos/laravel/pint/zipball/[a-f0-9]{40}\z~i', $entry['dist']['url'] ?? '') === 1
      && ($entry['source']['type'] ?? null) === 'git'
      && ($entry['source']['url'] ?? null) === 'https://github.com/laravel/pint.git'
      && preg_match('/\A[a-f0-9]{40}\z/i', $entry['source']['reference'] ?? '') === 1
      && ($entry['dist']['reference'] ?? null) === $entry['source']['reference'];
  }
}
