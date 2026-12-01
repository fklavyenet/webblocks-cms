<?php

namespace WebBlocks\Cms\Queries;

use Illuminate\Pagination\LengthAwarePaginator;
use WebBlocks\Cms\Models\EmbeddedApplication;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Support\Applications\ApplicationPackageStore;

class EmbeddedApplicationPackageQuery
{
  public function __construct(private readonly ApplicationPackageStore $packages) {}

  public function listing(?Site $site, EmbeddedApplication $application, mixed $version): array
  {
    $packages = collect($site ? $this->packages->installed($site, $application) : []);
    // The activated entry, not an edited version field, determines the default installed release.
    $package = $packages->first(fn (array $release): bool => is_string($version) && $release['version'] === $version)
      ?? $packages->firstWhere('active', true) ?? $packages->first();
    $files = collect($package ? $this->packages->files($site, $application, $package['version']) : []);
    $page = LengthAwarePaginator::resolveCurrentPage('package_page');

    return [
      'packages' => $packages,
      'package' => $package,
      'packageSize' => $files->sum('size'),
      'packageFiles' => (new LengthAwarePaginator($files->forPage($page, 50)->values(), $files->count(), 50, $page, [
        'path' => LengthAwarePaginator::resolveCurrentPath(), 'pageName' => 'package_page',
      ]))->withQueryString()->appends(['site' => $site?->getKey(), 'package_version' => $package['version'] ?? null]),
    ];
  }
}
