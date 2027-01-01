<?php

namespace WebBlocks\Cms\Policies;

use Illuminate\Http\Request;
use WebBlocks\Cms\Models\CmsApiToken;
use WebBlocks\Cms\Support\InternalApiTokens\CmsApiTokenCapabilities;

final class ApplicationCatalogPolicy
{
  public function allows(Request $request): bool
  {
    if (! $request->routeIs('internal-content-api.*')) {
      return (bool) $request->user()?->can('access-system');
    }

    $token = $request->attributes->get('cms_api_token');
    $ability = $request->isMethod('GET') || $request->isMethod('HEAD')
      ? CmsApiTokenCapabilities::APPLICATIONS_READ : CmsApiTokenCapabilities::APPLICATIONS_WRITE;

    return $token instanceof CmsApiToken && $token->token_type === 'system' && $token->allowed_site_ids === null
      && ! $token->isRevoked() && ! $token->isExpired()
      && app(CmsApiTokenCapabilities::class)->has($token, $ability);
  }
}
