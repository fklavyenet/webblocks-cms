<?php

namespace WebBlocks\Cms\Support\Pages\Contracts;

use Illuminate\Http\Request;
use WebBlocks\Cms\Models\Site;

/** Read-only knowledge of an effective redirect, never a request dispatcher. */
interface PublicRouteDiscoveryProvider
{
  /** False also means unknown. Never execute middleware, HTTP requests or hit writes. */
  public function redirects(Request $request, Site $site): bool;
}
