<?php

namespace WebBlocks\Cms\Support\System\Updates;

use Dotenv\Dotenv;
use GuzzleHttp\Psr7\Response;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\SerializableClosure\SerializableClosure;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Matcher\UrlMatcher;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use WebBlocks\Cms\Models\PageRevision;

/** Local smoke checks only: no HTTP calls, email delivery or content mutations. */
class DependencyRuntimeProbe
{
  public function verify(): void
  {
    DB::select('SELECT 1');
    $routes = new RouteCollection;
    $routes->add('dependency_probe', new Route('/dependency-probe'));
    $matched = (new UrlMatcher($routes, new RequestContext))->match('/dependency-probe');
    $request = Request::create('/dependency-probe', 'POST', ['probe' => 'ok']);
    $response = new Response(200, [], 'ok');
    $session = new Store('dependency_probe', new ArraySessionHandler(120));
    $session->start();
    $session->put('probe', 'ok');
    $mail = (new Email)->from('probe@example.test')->to('probe@example.test')->subject('Dependency probe')->text('ok')->toString();
    $dotenv = Dotenv::parse('DEPENDENCY_PROBE=ok');
    $markdown = Str::markdown('**Dependency probe**');
    $closure = unserialize(serialize(new SerializableClosure(static fn () => 'ok')));
    if (($matched['_route'] ?? null) !== 'dependency_probe' || $request->request->get('probe') !== 'ok'
      || (string) $response->getBody() !== 'ok' || $session->get('probe') !== 'ok'
      || ! str_contains($mail, 'Dependency probe') || ($dotenv['DEPENDENCY_PROBE'] ?? null) !== 'ok'
      || ! str_contains($markdown, '<strong>Dependency probe</strong>') || $closure() !== 'ok') {
      throw DependencyAuditResult::unverified();
    }
    if (Schema::hasTable('wbcms_page_revisions')) {
      PageRevision::query()->limit(1)->get()->each(fn ($revision) => $revision->snapshot);
    }
  }
}
