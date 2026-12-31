<?php

namespace WebBlocks\Cms\Support\Pages;

use Illuminate\Http\Request;
use Illuminate\Routing\RedirectController;
use Illuminate\Routing\RouteCollection;
use Illuminate\Routing\Router;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Support\Pages\Contracts\PublicRouteDiscoveryProvider;
use WebBlocks\Cms\Support\PublicRendering\RequestMemo;

/** Inspects route metadata only; cannot discover web-server or arbitrary controller redirects. */
class PublicRouteDiscovery
{
  public function redirects(string $url, Site $site): bool
  {
    $request = Request::create($url, 'GET');
    $router = app(Router::class);
    $collection = $router->getRoutes();
    $memo = app(RequestMemo::class);
    $identity = [spl_object_id($collection), count($collection->getRoutes())];
    // Omit only routes whose first literal segment cannot match. Keep dynamic
    // and fallback candidates in their original order, including host routes.
    [$literal, $dynamic] = $memo->remember('discovery.routes', $identity, function () use ($collection) {
      $literal = $dynamic = [];
      foreach ($collection->getRoutes() as $index => $route) {
        $segment = explode('/', $route->uri(), 2)[0];
        if (preg_match('/^[a-zA-Z0-9_-]+$/D', $segment)) {
          $literal[$segment][$index] = $route;
        } else {
          $dynamic[$index] = $route;
        }
      }

      return [$literal, $dynamic];
    });
    $segment = explode('/', ltrim(rawurldecode($request->getPathInfo()), '/'), 2)[0];
    $bucket = isset($literal[$segment]) ? $segment : null;
    $routes = $memo->remember('discovery.candidates', [...$identity, $bucket], function () use ($literal, $dynamic, $bucket) {
      $candidates = $dynamic + ($literal[$bucket] ?? []);
      ksort($candidates);
      $copy = new RouteCollection;
      foreach ($candidates as $route) {
        $copy->add(clone $route);
      }

      return $copy;
    });
    try {
      // Use Laravel's matcher on copies; never bind the live route or construct its controller.
      $route = $routes->match($request);
      $request->setRouteResolver(fn () => $route);
      if (ltrim($route->getActionName(), '\\') === RedirectController::class
        || ltrim($route->getActionName(), '\\') === RedirectController::class.'@__invoke') {
        return true;
      }
    } catch (NotFoundHttpException|MethodNotAllowedHttpException) {
      // Hosts may still provide knowledge for paths outside Laravel's route table.
    }
    foreach (app()->tagged(PublicRouteDiscoveryProvider::class) as $provider) {
      if ($provider instanceof PublicRouteDiscoveryProvider && $provider->redirects($request, $site)) {
        return true;
      }
    }

    return false;
  }
}
