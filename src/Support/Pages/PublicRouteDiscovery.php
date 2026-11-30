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
    $routes = app(RequestMemo::class)->remember('discovery.routes', [spl_object_id($collection), count($collection->getRoutes())], function () use ($collection) {
      $copy = new RouteCollection;
      foreach ($collection->getRoutes() as $route) {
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
