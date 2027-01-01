<?php

namespace WebBlocks\Cms\Http\Controllers\Public;

use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use WebBlocks\Cms\Models\EmbeddedApplication;
use WebBlocks\Cms\Queries\ApplicationReleases;
use WebBlocks\Cms\Support\Applications\ApplicationArchive;
use WebBlocks\Cms\Support\Applications\ApplicationCatalog;
use WebBlocks\Cms\Support\Applications\ApplicationPackageStore;
use WebBlocks\Cms\Support\Sites\SiteResolver;

class EmbeddedApplicationPackageController extends Controller
{
  public function __invoke(string $application, string $version, string $path, SiteResolver $sites, ApplicationPackageStore $packages): BinaryFileResponse|Response
  {
    $record = EmbeddedApplication::query()->where('handle', $application)->where('is_enabled', true)->firstOrFail();

    try {
      $site = $sites->current();
      if (ApplicationCatalog::enabled()) {
        $releases = app(ApplicationReleases::class);
        $release = $releases->installed($site, $record)->where('version', $version)->first();
        if ($release) {
          abort_unless($release->activated_at && $record->render_mode === 'iframe' && $record->entry_url === $releases->entry($record, $version), 404);
          [$contents, $type] = app(ApplicationArchive::class)->member($release, $path);
          $origin = request()->getSchemeAndHttpHost();
          $root = $origin.'/webblocks-applications/'.$application.'/'.$version.'/';

          return response($contents, 200, [
            'Content-Type' => $type, 'Cache-Control' => 'no-store', 'Access-Control-Allow-Origin' => '*',
            'X-Content-Type-Options' => 'nosniff', 'Referrer-Policy' => 'no-referrer',
            'Content-Security-Policy' => "sandbox allow-scripts; default-src 'none'; script-src 'unsafe-inline' {$root}; style-src 'unsafe-inline' {$root}; img-src {$root} data: blob:; media-src {$root} blob:; connect-src {$root}; font-src {$root} data:; base-uri 'none'; form-action 'none'; frame-ancestors {$origin}",
          ]);
        }
      }
      $asset = $packages->read($site, $record, $version, $path);
    } catch (RuntimeException) {
      abort(404);
    }

    $response = response()->file($asset['absolute_path'], [
      'Cache-Control' => 'public, max-age=31536000, immutable',
      'ETag' => '"'.$asset['checksum'].'"',
      'Access-Control-Allow-Origin' => '*',
      'Cross-Origin-Resource-Policy' => 'cross-origin',
      'X-Content-Type-Options' => 'nosniff',
      'Referrer-Policy' => 'no-referrer',
    ]);

    if ($path === 'index.html') {
      $origin = request()->getSchemeAndHttpHost();
      $response->headers->set('Cache-Control', 'no-cache');
      $response->headers->set('Content-Security-Policy', "default-src 'none'; script-src 'unsafe-inline' {$origin}; style-src 'unsafe-inline' {$origin}; img-src {$origin} data: blob:; media-src {$origin} blob:; connect-src {$origin}; font-src {$origin} data:; object-src 'none'; base-uri {$origin}; form-action 'none'; frame-ancestors {$origin}");
    }

    return $response;
  }
}
