<?php

namespace WebBlocks\Cms\Policies;

use Illuminate\Http\Request;
use WebBlocks\Cms\Models\CmsApiToken;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Support\Access\CmsAuthorization;
use WebBlocks\Cms\Support\Users\AdminAuthorization;

final class SiteAssetPolicy
{
  public function manage($user, Site $site): bool
  {
    return app(AdminAuthorization::class)->canMutateSiteSettings($user, $site)
      && app(CmsAuthorization::class)->allows($user, 'cms.legacy.site-assets.write', $site->id);
  }

  public function api(Request $request, Site $site): void
  {
    $token = $request->attributes->get('cms_api_token');
    abort_unless($token instanceof CmsApiToken && ! $token->isPersonal()
      && ! $token->isRevoked() && ! $token->isExpired()
      && $token->creator?->is_active && $token->creator?->isSuperAdmin(), 403);
    abort_unless($token->allowed_site_ids === null || in_array((int) $site->id, array_map('intval', $token->allowed_site_ids), true), 403);
  }
}
