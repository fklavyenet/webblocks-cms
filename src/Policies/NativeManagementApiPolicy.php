<?php

namespace WebBlocks\Cms\Policies;

use Illuminate\Http\Request;
use WebBlocks\Cms\Models\CmsApiToken;
use WebBlocks\Cms\Support\Sites\SiteCloneService;

/** Installation administration never inherits a browser session's authority. */
final class NativeManagementApiPolicy
{
  public function allows(?CmsApiToken $token): bool
  {
    return $token !== null && $token->token_type === 'system'
      && $token->allowed_site_ids === null && ! $token->isRevoked() && ! $token->isExpired()
      && $token->creator !== null && (bool) ($token->creator->is_active ?? false)
      && $token->creator->isSuperAdmin() && $token->creator->can('access-system');
  }

  /** Capabilities whose native form fields would otherwise cross operation boundaries. */
  public function additionalCapabilities(Request $request): array
  {
    $name = (string) $request->route()?->getName();
    $caps = [];
    if (in_array($name, ['internal-content-api.sites.store', 'internal-content-api.sites.update'], true)
      && ($request->has('domain') || $request->has('is_primary'))) {
      $caps[] = 'domains.write';
      }
    if ($name === 'internal-content-api.sites.clone.store') {
      if ($request->boolean('overwrite_target')) {
      $caps[] = 'sites.promote';
      }
      if ($request->filled('target_domain')) {
      $caps[] = 'domains.write';
      }
      $identifier = $request->input('target_identifier');
      $target = is_string($identifier) || is_int($identifier)
        ? app(SiteCloneService::class)->resolveSiteIdentifier($identifier) : null;
      if ($target && ! $request->filled('target_domain') && $target->siteDomains()->exists()) {
      $caps[] = 'domains.delete';
      }
    }
    if (in_array($name, ['internal-content-api.site-transfers.imports.run', 'internal-content-api.site-transfers.imports.step'], true)) {
    $caps[] = 'domains.write';
    }

    return array_values(array_unique($caps));
  }
}
