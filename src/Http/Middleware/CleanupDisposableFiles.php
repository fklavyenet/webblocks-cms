<?php

namespace WebBlocks\Cms\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use WebBlocks\Cms\Support\System\DisposableCleanup;

final class CleanupDisposableFiles
{
  public function handle(Request $request, Closure $next): Response
  {
    return $next($request);
  }

  public function terminate(Request $request, Response $response): void
  {
    app(DisposableCleanup::class)->afterResponse($request, $response);
  }
}
