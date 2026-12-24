<?php

namespace WebBlocks\Cms\Support\System\Updates;

use WebBlocks\Cms\Support\Updates\Client\Updates\UpdateException;

/** Limits Composer resolution to the candidate's dependency and conflict graph. */
final class CmsPublisherDependencyResolution
{
  public static function retainUnchangedPackages(object $before, object $after): void
  {
    $previous = array_column([...$before->packages, ...($before->{'packages-dev'} ?? [])], null, 'name');
    foreach (['packages', 'packages-dev'] as $group) {
      foreach ($after->{$group} ?? [] as $index => $package) {
        $old = $previous[$package->name] ?? null;
        if ($package->name !== CmsPublisherComposerPlan::PACKAGE && $old !== null
          && $old->version === $package->version
          && ($old->source->type ?? null) === ($package->source->type ?? null)
          && ($old->source->reference ?? null) === ($package->source->reference ?? null)
          && ($old->dist->type ?? null) === ($package->dist->type ?? null)
          && ($old->dist->reference ?? null) === ($package->dist->reference ?? null)) {
          // Composer keeps installed metadata for unchanged code, even when its
          // resolver refreshes repository URLs. Keep the existing lock record,
          // then validate the resulting graph and exact installed metadata.
          $after->{$group}[$index] = $old;
        }
      }
    }
  }

  public static function assertScope(object $before, object $after, object $host, object $candidate, array $securityTargets = [], bool $includeCmsGraph = true): void
  {
    $left = array_column([...$before->packages, ...($before->{'packages-dev'} ?? [])], null, 'name');
    $right = array_column([...($after->packages ?? []), ...($after->{'packages-dev'} ?? [])], null, 'name');
    self::require(($right[CmsPublisherComposerPlan::PACKAGE] ?? null) == $candidate);
    foreach (['aliases', 'minimum-stability', 'stability-flags', 'prefer-stable', 'prefer-lowest', 'platform', 'platform-dev', 'platform-overrides'] as $key) {
      self::require(($before->{$key} ?? null) == ($after->{$key} ?? null));
    }
    $allowed = [];
    $pending = $includeCmsGraph ? [CmsPublisherComposerPlan::PACKAGE, ...$securityTargets, ...array_keys((array) ($candidate->conflict ?? []))] : $securityTargets;
    while (($name = array_pop($pending)) !== null) {
      if (isset($allowed[$name])) {
        continue;
      }
      $allowed[$name] = true;
      // A conflict may name a virtual package supplied by an installed provider.
      foreach ([...$left, ...$right] as $provider) {
        if (isset($provider->provide->{$name}) || isset($provider->replace->{$name})) {
          $pending[] = $provider->name;
        }
      }
      foreach ([$left[$name] ?? null, $right[$name] ?? null] as $entry) {
        foreach (array_keys((array) ($entry->require ?? [])) as $dependency) {
          if (str_contains($dependency, '/')) {
            $pending[] = $dependency;
            foreach ([...$left, ...$right] as $provider) {
              if (isset($provider->provide->{$dependency}) || isset($provider->replace->{$dependency})) {
                $pending[] = $provider->name;
              }
            }
          }
        }
      }
    }
    // Composer must satisfy host root ranges unchanged, including shared dependencies.
    $oldFramework = $left['laravel/framework']->version ?? null;
    $newFramework = $right['laravel/framework']->version ?? null;
    if ($oldFramework !== null && $newFramework !== null) {
      self::require((int) ltrim($oldFramework, 'v') === (int) ltrim($newFramework, 'v'));
    }
    foreach (array_unique([...array_keys($left), ...array_keys($right)]) as $name) {
      if ($name !== CmsPublisherComposerPlan::PACKAGE && ! isset($allowed[$name])) {
        self::require(($left[$name] ?? null) == ($right[$name] ?? null));
      }
      if (($left[$name] ?? null) != ($right[$name] ?? null) && isset($right[$name])) {
        $entry = json_decode(json_encode($right[$name], JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);
        $entry['scope'] = collect($after->{'packages-dev'} ?? [])->contains(fn ($package) => $package->name === $name) ? 'development' : 'production';
        self::require(DependencyPackagePolicy::supported($name, $entry));
      }
    }
  }

  private static function require(bool $valid): void
  {
    if (! $valid) {
      throw new UpdateException(__('webblocks-cms::admin.update_cli.publisher_composer_incompatible'),
        'Dependency resolution requires changes outside the permitted CMS scope or an unsupported framework/installer transition.');
    }
  }
}
