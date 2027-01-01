<?php

namespace WebBlocks\Cms\Actions\Applications;

use Illuminate\Support\Facades\DB;
use WebBlocks\Cms\Models\EmbeddedApplication;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Queries\ApplicationReleases;
use WebBlocks\Cms\Support\Applications\ApplicationArchive;
use WebBlocks\Cms\Support\Applications\ApplicationCatalog;
use WebBlocks\Cms\Support\Applications\ApplicationPackageStore;
use WebBlocks\Cms\Support\Applications\ApplicationReleaseSchema;
use WebBlocks\Cms\Support\Plugins\Catalog\PrivateCatalogException;
use WebBlocks\Cms\Support\WebBlocks;

final class ManageApplicationRelease
{
  public function __construct(
    private ApplicationCatalog $catalog,
    private ApplicationArchive $archive,
    private ApplicationReleases $releases,
    private ApplicationPackageStore $packages,
  ) {}

  public function execute(Site $site, array $input, ?int $actor): array
  {
    if (! ApplicationCatalog::enabled() || Site::count() !== 1) {
      throw new PrivateCatalogException('single_site');
    }
    $handle = $input['handle'];
    $version = $input['version'];
    $sha = $input['sha256'];
    $install = $input['operation'] === 'install';
    $release = null;
    if ($install) {
      $existing = EmbeddedApplication::where('handle', $handle)->first();
      if ($existing) {
        $this->checkAdoption($site, $existing, $input);
        $this->checkVersion($site, $existing, $version, $sha);
      }
      $release = $this->catalog->selected($handle, $version, $sha);
      $this->archive->store($this->catalog, $release);
    }

    return DB::transaction(function () use ($site, $handle, $version, $sha, $actor, $release, $input): array {
      $sites = Site::query()->lockForUpdate()->pluck('id');
      if ($sites->count() !== 1 || $sites->first() !== $site->id) {
        throw new PrivateCatalogException('single_site');
      }
      $app = EmbeddedApplication::where('handle', $handle)->lockForUpdate()->first();
      if ($app && $release) {
        $this->checkAdoption($site, $app, $input);
      }
      if (! $app) {
        if (! $release || isset($input['adopt_application_id'])) {
          throw new PrivateCatalogException('not_found');
        }
        $app = app(CreateEmbeddedApplication::class)->handle([
          'handle' => $handle, 'name' => $release['name'], 'version' => $version,
          'render_mode' => 'iframe', 'is_enabled' => false,
        ], $actor);
      }
      $row = $this->checkVersion($site, $app, $version, $sha);
      if ($release) {
        if (! $row) {
          $fields = [];
          foreach (ApplicationCatalog::FEATURES as $feature => $column) {
            foreach (['optional', 'required'] as $kind) {
              if (in_array($feature, $release['host'][$kind], true)) {
                $fields[$column] = $kind;
              }
            }
          }
          DB::table(ApplicationReleaseSchema::TABLE)->insert($fields + [
            'site_id' => $site->id, 'application_id' => $app->id, 'handle' => $handle,
            'version' => $version, 'cms_version' => WebBlocks::version(), 'sha256' => $sha,
            'size_bytes' => $release['size_bytes'], 'release_notes' => $release['releaseNotes'], 'installed_at' => now('UTC'),
          ]);
        } elseif ($row->cms_version !== WebBlocks::version()) {
          DB::table(ApplicationReleaseSchema::TABLE)->where('id', $row->id)->update(['cms_version' => WebBlocks::version()]);
        }
      } else {
        if ($app->render_mode !== 'iframe' || ! $row || ! $this->releases->compatible($row) || (int) $input['application_id'] !== $app->id) {
          throw new PrivateCatalogException('incompatible');
        }
        $this->archive->validate($this->archive->path($sha), $sha, $row->size_bytes);
        $app->forceFill(['version' => $version, 'render_mode' => 'iframe',
          'entry_url' => $this->releases->entry($app, $version), 'updated_by_user_id' => $actor,
          'is_enabled' => $app->is_enabled || ($input['enable'] ?? false),
        ])->saveOrFail();
        DB::table(ApplicationReleaseSchema::TABLE)->where('id', $row->id)->update(['activated_at' => now('UTC')]);
      }

      return ['application_id' => $app->id, 'handle' => $handle, 'version' => $version, 'sha256' => $sha,
        'entry_url' => $app->entry_url, 'enabled' => $app->is_enabled, 'operation' => $input['operation']];
    });
  }

  private function checkVersion(Site $site, EmbeddedApplication $app, string $version, string $sha): ?object
  {
    $row = $this->releases->installed($site, $app)->where('version', $version)->first();
    if (($row && ! hash_equals($row->sha256, $sha)) || in_array($version, array_column($this->packages->installed($site, $app), 'version'), true)) {
      throw new PrivateCatalogException('conflict');
    }

    return $row;
  }

  private function checkAdoption(Site $site, EmbeddedApplication $app, array $input): void
  {
    if ($app->render_mode !== 'iframe' || $app->handle !== $input['handle']) {
      throw new PrivateCatalogException('conflict');
    }
    if (! $this->releases->installed($site, $app)->exists() && (int) ($input['adopt_application_id'] ?? 0) !== $app->id) {
      throw new PrivateCatalogException('conflict');
    }
  }
}
