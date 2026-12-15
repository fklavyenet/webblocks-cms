<?php

namespace WebBlocks\Cms\Http\Controllers\Public;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use WebBlocks\Cms\Support\Appearance\SiteAppearanceStylesheet;

final class AppearanceStylesheetController
{
  public function __invoke(Request $request, SiteAppearanceStylesheet $styles, int $site, string $checksum): Response
  {
    $css = $styles->contents($site, $checksum);
    abort_if($css === null, 404);
    $response = response($css)->withHeaders([
      'Content-Type' => 'text/css; charset=UTF-8',
      'X-Content-Type-Options' => 'nosniff',
      'Cache-Control' => 'public, max-age=31536000, immutable',
    ])->setEtag($checksum);
    $response->isNotModified($request);

    return $response;
  }
}
