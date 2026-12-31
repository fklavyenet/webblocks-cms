<?php

namespace WebBlocks\Cms\Support\Pages;

use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;
use WebBlocks\Cms\Http\Middleware\ServeCmsPageBeforeRedirectCatchAll;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Support\ContentSources\AutomaticPageRouter;
use WebBlocks\Cms\Support\Pages\Contracts\PublicRouteDiscoveryProvider;
use WebBlocks\Cms\Support\Plugins\PluginRegistry;
use WebBlocks\Cms\Support\PublicRendering\RequestMemo;
use WebBlocks\Cms\Support\Sites\SiteResolver;

/** Compatibility bridge for Redirect Manager 0.1.32's web-group middleware contract. */
class RedirectManagerDiscovery implements PublicRouteDiscoveryProvider
{
  private const MIDDLEWARE = 'WebBlocks\\RedirectManager\\Http\\Middleware\\PublicRedirectMiddleware';

  public function redirects(Request $request, Site $site): bool
  {
    $registry = app(PluginRegistry::class);
    if ($registry->get('webblocks-redirect-manager')?->versionText() !== '0.1.32'
      || ! $registry->isActive('webblocks-redirect-manager') || ! $request->route()) {
      return false;
    }
    // Route/group middleware only: gatherRouteMiddleware() can construct arbitrary controllers.
    $middleware = app(Router::class)->resolveMiddleware($request->route()->middleware(), $request->route()->excludedMiddleware());
    $position = array_search(self::MIDDLEWARE, $middleware, true);
    if ($position === false) {
      return false;
    }
    $path = '/'.trim($request->path(), '/');
    foreach (['admin', 'api', 'webadmin', 'cms', 'storage', 'assets', 'static', 'build', 'vendor', 'webblocks-ui'] as $prefix) {
      if ($path === '/'.$prefix || str_starts_with($path, '/'.$prefix.'/')) {
        return false;
      }
    }
    $host = strtolower(rtrim($request->getHost(), '.'));
    try {
      $resolved = app(SiteResolver::class)->resolve($request);
      $siteId = $resolved->matchedHost && ! $resolved->usedFallback ? (int) $resolved->site->id : null;
    } catch (Throwable) {
      $siteId = null;
    }
    try {
      $state = app(RequestMemo::class)->remember('discovery.redirect-manager', [$siteId, $host], function () use ($siteId, $host): array {
        $table = 'webblocks_redirect_manager_redirects';
        if (! Schema::hasTable($table)) {
          return ['scoped' => false, 'rows' => collect()];
        }
        // Older schemas retain their legacy non-home, global rules.
        if (! Schema::hasColumns($table, ['scope_type', 'site_id', 'source_host', 'scope_key'])) {
          return ['scoped' => false, 'rows' => DB::table($table)->where('is_enabled', true)->orderBy('id')->get()];
        }

        $keys = [hash('sha256', 'global'), hash('sha256', 'domain:'.$host)];
        if ($siteId !== null) {
          $keys[] = hash('sha256', 'site:'.$siteId);
        }

        return ['scoped' => true, 'rows' => DB::table($table)->where('is_enabled', true)
          ->whereIn('scope_key', $keys)
          ->orderByRaw("CASE scope_type WHEN 'domain' THEN 0 WHEN 'site' THEN 1 ELSE 2 END")
          ->orderBy('id')->get()];
      });
    } catch (Throwable) {
      // The delivery middleware also falls through on an unreadable redirect store.
      return false;
    }
    if ($path === '/' && ! $state['scoped']) {
      return false;
    }
    $candidates = array_unique([$path, ltrim($path, '/'), $path === '/' ? '/' : $path.'/', ltrim($path === '/' ? '/' : $path.'/', '/')]);
    $redirect = $state['rows']->first(fn ($row) => in_array($row->source_path, $candidates, true)
      && ($path !== '/' || ($row->scope_type ?? 'global') !== 'global'));
    if (! $redirect) {
      return false;
    }
    // Only a matching redirect needs a page or automatic-rule precedence check.
    $bridge = array_search(ServeCmsPageBeforeRedirectCatchAll::class, $middleware, true);
    if ($bridge !== false && $bridge < $position) {
      $cmsPath = (string) $request->route('webblocksRedirectManagerPath', '');
      if ($cmsPath !== '' && (app(PageRouteResolver::class)->findPublishedPageByPath($request, $cmsPath)
        || app(AutomaticPageRouter::class)->ownsPath($request, $cmsPath))) {
        return false;
      }
    }
    $target = (string) $redirect->target_url;
    $targetPath = '/'.trim((string) (parse_url($target, PHP_URL_PATH) ?: '/'), '/');

    // Preserve the middleware's self-target fallthrough, including query-only changes.
    return ! ((str_starts_with($target, '/') || strtolower(rtrim((string) parse_url($target, PHP_URL_HOST), '.')) === $host)
      && $targetPath === $path);
  }
}
