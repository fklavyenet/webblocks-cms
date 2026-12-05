<?php

namespace WebBlocks\Cms\Policies\Plugins;

use Illuminate\Http\Request;
use WebBlocks\Cms\Models\CmsApiToken;
use WebBlocks\Cms\Support\InternalApiTokens\CmsApiTokenCapabilities;

final class PrivateCatalogPolicy
{
  public function manage(Request $request): bool
  {
    $token = $request->attributes->get('cms_api_token');
    if ($token instanceof CmsApiToken) {
      return $token->token_type === 'system' && $token->allowed_site_ids === null
        && ! $token->isRevoked() && ! $token->isExpired()
        && $token->creator !== null && ($token->creator->is_active ?? true)
        && $token->creator->isSuperAdmin()
        && app(CmsApiTokenCapabilities::class)->has($token, CmsApiTokenCapabilities::PLUGINS_MANAGE);
    }

    return app(PluginRecoveryPolicy::class)->manage($request->user());
  }
}
