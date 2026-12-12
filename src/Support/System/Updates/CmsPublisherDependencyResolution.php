<?php

namespace WebBlocks\Cms\Support\System\Updates;

use WebBlocks\Cms\Support\Updates\Client\Updates\UpdateException;

/** Limits an isolated Composer resolution to the required framework dependency graph. */
final class CmsPublisherDependencyResolution
{
  public static function assertScope(object $before, object $after, object $host, object $candidate): void
  {
    $left = array_column([...$before->packages, ...($before->{'packages-dev'} ?? [])], null, 'name');
    $right = array_column([...($after->packages ?? []), ...($after->{'packages-dev'} ?? [])], null, 'name');
    self::require(($right[CmsPublisherComposerPlan::PACKAGE] ?? null) == $candidate);
    foreach (['aliases', 'minimum-stability', 'stability-flags', 'prefer-stable', 'prefer-lowest', 'platform', 'platform-dev', 'platform-overrides'] as $key) {
      self::require(($before->{$key} ?? null) == ($after->{$key} ?? null));
    }
    $allowed = [];
    $pending = ['laravel/framework'];
    while (($name = array_pop($pending)) !== null) {
      if (isset($allowed[$name])) {
        continue;
      }
      $allowed[$name] = true;
      foreach ([$left[$name] ?? null, $right[$name] ?? null] as $entry) {
        foreach (array_keys((array) ($entry->require ?? [])) as $dependency) {
          if (str_contains($dependency, '/')) {
            $pending[] = $dependency;
          }
        }
      }
    }
    // Root requirements other than Laravel retain their exact locked package metadata.
    foreach (array_keys((array) ($host->require ?? []) + (array) ($host->{'require-dev'} ?? [])) as $name) {
      if ($name !== 'laravel/framework') {
        unset($allowed[$name]);
      }
    }
    foreach (array_unique([...array_keys($left), ...array_keys($right)]) as $name) {
      if ($name !== CmsPublisherComposerPlan::PACKAGE && ! isset($allowed[$name])) {
        self::require(($left[$name] ?? null) == ($right[$name] ?? null));
      }
    }
  }

  private static function require(bool $valid): void
  {
    if (! $valid) {
      throw new UpdateException(__('webblocks-cms::admin.update_cli.publisher_composer_incompatible'),
        'The framework resolution changed packages or platform settings outside the permitted CMS dependency scope.');
    }
  }
}
