<?php

namespace WebBlocks\Cms\Queries;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Throwable;
use WebBlocks\Cms\Models\EmbeddedApplication;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Support\Applications\ApplicationCatalog;
use WebBlocks\Cms\Support\Applications\ApplicationDefinition;
use WebBlocks\Cms\Support\Applications\ApplicationPackageStore;
use WebBlocks\Cms\Support\Applications\ApplicationReleaseSchema;
use WebBlocks\Cms\Support\Plugins\Catalog\PrivateCatalogException;
use WebBlocks\Cms\Support\WebBlocks;

final class ApplicationReleases
{
  public function __construct(private ApplicationCatalog $catalog, private ApplicationPackageStore $packages) {}

  public function installed(Site $site, EmbeddedApplication $app): Builder
  {
    return DB::table(ApplicationReleaseSchema::TABLE)->where('site_id', $site->id)
      ->where('application_id', $app->id)->where('handle', $app->handle);
  }

  public function entry(EmbeddedApplication $app, string $version): string
  {
    return $this->packages->publicPath($app, $version, 'index.html');
  }

  public function compatible(object $release): bool
  {
    if ($release->cms_version !== WebBlocks::version()) {
      return false;
    }
    foreach (ApplicationCatalog::FEATURES as $feature => $column) {
      if ($release->$column === 'required' && ! in_array($feature, ApplicationCatalog::capabilities(), true)) {
        return false;
      }
    }

    return true;
  }

  public function host(?Site $site, ApplicationDefinition $definition): ?array
  {
    if (! $site || ! ApplicationCatalog::capabilities() || ! $definition->entry || ! preg_match(ApplicationCatalog::VERSION, $definition->version)) {
      return null;
    }
    $app = EmbeddedApplication::where('handle', $definition->handle)->where('is_enabled', true)->first();
    if (! $app || $app->entry_url !== $definition->entry || $definition->entry !== $this->entry($app, $definition->version)) {
      return null;
    }
    $release = $this->installed($site, $app)->where('version', $definition->version)->whereNotNull('activated_at')->first();
    if (! $release) {
      return null;
    }

    $features = array_keys(array_filter(ApplicationCatalog::FEATURES, fn ($column) => $release->$column !== null));
    if (! $features) {
      return null;
    }

    return [
      'challenge' => bin2hex(random_bytes(16)), 'site' => $site->id, 'application' => $app->id, 'version' => $release->version,
      'features' => $features,
    ];
  }

  public function listing(Site $site): array
  {
    $error = null;
    try {
      $items = $this->catalog->browse();
    } catch (Throwable $e) {
      $items = [];
      $error = $e instanceof PrivateCatalogException ? $e->reason : 'unavailable';
    }
    $local = DB::table(ApplicationReleaseSchema::TABLE)->where('site_id', $site->id)->get()->groupBy('application_id');
    $apps = EmbeddedApplication::whereIn('handle', array_keys($items))->orWhereIn('id', $local->keys())->get()->keyBy('handle');
    foreach ($apps as $app) {
      if (! isset($items[$app->handle]) && ! $local->get($app->id, collect())->contains('handle', $app->handle)) {
        continue;
      }
      $items[$app->handle] ??= ['handle' => $app->handle, 'name' => $app->name, 'releases' => []];
    }
    $usage = DB::table('wbcms_block_application_references as r')->join('wbcms_blocks as b', 'b.id', '=', 'r.block_id')
      ->join('wbcms_pages as p', 'p.id', '=', 'b.page_id')->groupBy('r.application_handle')
      ->selectRaw('r.application_handle, count(distinct p.site_id) as site_count')->pluck('site_count', 'application_handle');

    foreach ($items as $handle => &$item) {
      $app = $apps->get($handle);
      $installed = [];
      foreach ($local->get($app?->id, []) as $row) {
        if ($row->handle !== $app->handle) {
          continue;
        }
        $installed[$row->version] = [
          'version' => $row->version, 'sha256' => $row->sha256, 'releaseNotes' => $row->release_notes,
          'compatible' => $this->compatible($row), 'installed_at' => $row->installed_at,
          'active' => $row->activated_at && $app->render_mode === 'iframe' && $app->entry_url === $this->entry($app, $row->version),
        ];
      }
      $item['direct_versions'] = $app ? array_column($this->packages->installed($site, $app), 'version') : [];
      $item['inline'] = $app && $app->render_mode !== 'iframe';
      $item += [
        'application_id' => $app?->id, 'current_version' => $app?->version, 'entry' => $app?->entry_url,
        'enabled' => (bool) $app?->is_enabled, 'adoption_required' => $app && ! $installed,
        'site_count' => (int) $usage->get($handle, 0), 'installed' => $installed,
      ];
    }

    return ['site_id' => $site->id, 'single_site' => Site::count() === 1, 'cms_version' => WebBlocks::version(),
      'host' => ApplicationCatalog::capabilities(), 'catalog_error' => $error, 'applications' => array_values($items)];
  }
}
