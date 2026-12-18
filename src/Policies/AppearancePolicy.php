<?php

namespace WebBlocks\Cms\Policies;

use Illuminate\Http\Request;
use WebBlocks\Cms\Models\CmsApiToken;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Support\Access\CmsAuthorization;

final class AppearancePolicy
{
  public function allows(Request $request, Site $site, bool $write = false): bool
  {
    $token = $request->attributes->get('cms_api_token');
    if ($token instanceof CmsApiToken && ! $token->isPersonal()) {
      return ! $token->isExpired() && ! $token->isRevoked()
        && ($token->allowed_site_ids === null || in_array((int) $site->id, $token->allowed_site_ids, true));
    }

    $group = $token instanceof CmsApiToken ? 'site-settings' : 'appearance';

    return $request->user() !== null && app(CmsAuthorization::class)->allows($request->user(), 'cms.'.$group.'.'.($write ? 'update' : 'read'), $site->id);
  }
}
