<?php

namespace WebBlocks\Cms\Policies;

use Illuminate\Http\Request;

final class InstallationPolicy
{
  public function manage(Request $request): bool
  {
    if ($request->routeIs('internal-content-api.*')) {
      return app(NativeManagementApiPolicy::class)->allows($request->attributes->get('cms_api_token'));
    }
    $user = $request->user();

    return $user !== null && (bool) ($user->is_active ?? false) && $user->isSuperAdmin() && $user->can('access-system');
  }
}
