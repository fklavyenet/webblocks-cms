<?php

namespace WebBlocks\Cms\Policies;

use Illuminate\Http\Request;
use WebBlocks\Cms\Models\CmsApiToken;
use WebBlocks\Cms\Models\Site;

final class SiteAssetPolicy
{
  public function api(Request $request, Site $site): void
  {
    $token = $request->attributes->get('cms_api_token');
    abort_unless($token instanceof CmsApiToken && ! $token->isPersonal()
      && ! $token->isRevoked() && ! $token->isExpired()
      && $token->creator?->is_active && $token->creator?->isSuperAdmin(), 403);
    abort_unless($token->allowed_site_ids === null || in_array((int) $site->id, array_map('intval', $token->allowed_site_ids), true), 403);
  }
}
