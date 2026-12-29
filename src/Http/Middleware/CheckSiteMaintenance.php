<?php

namespace WebBlocks\Cms\Http\Middleware;

use Closure;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use WebBlocks\Cms\Support\Database\RequestSchema;
use WebBlocks\Cms\Support\Locales\LocaleResolver;
use WebBlocks\Cms\Support\Sites\SiteResolver;
use WebBlocks\Cms\Support\SystemPages\SystemPageRenderer;
use WebBlocks\Cms\Support\Translations\CmsTranslator;

final class CheckSiteMaintenance
{
  public function handle(Request $request, Closure $next): Response
  {
    try {
      $site = app(RequestSchema::class)->hasTable('wbcms_sites')
        ? app(SiteResolver::class)->current($request) : null;
    } catch (NotFoundHttpException|ModelNotFoundException) {
      // Leave unmatched hosts to the owning route's existing policy.
      $site = null;
    }

    if (! $site?->maintenance_mode) {
      return $next($request);
    }

    $locale = app(LocaleResolver::class)->forError($request, $site)->code;
    $headers = ['Retry-After' => '60', 'Cache-Control' => 'private, no-store'];
    if ($request->expectsJson() || $request->routeIs('search.json', 'localized.search.json')) {
      return response()->json([
        'message' => app(CmsTranslator::class)->public('errors.maintenance.title', $locale),
      ], 503, $headers);
    }

    $html = app(SystemPageRenderer::class)->maintenance($site, $locale)
      ?? view('webblocks-cms::errors.503', ['maintenanceSite' => $site, 'maintenanceLocale' => $locale])->render();

    return response($html, 503, $headers);
  }
}
