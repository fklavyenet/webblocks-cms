<?php

declare(strict_types=1);

namespace WebBlocks\Cms\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use WebBlocks\Cms\Support\Visitors\VisitorEventLogger;

/** Flush prepared events after rendering and native session persistence. */
final class RecordPublicPageViews
{
  public function handle(Request $request, Closure $next): Response
  {
    return app(VisitorEventLogger::class)->afterRendering($request, fn () => $next($request));
  }
}
