<?php

namespace WebBlocks\Cms\Policies;

use WebBlocks\Cms\Models\ContactMessage;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Support\Access\CmsAuthorization;

final class ContactAntispamPolicy
{
  public function installation($user): bool
  {
    return $user !== null && (bool) ($user->is_active ?? true) && app(CmsAuthorization::class)->isSuperAdmin($user);
  }

  public function settings($user, Site $site): bool
  {
    return $this->installation($user);
  }

  public function moderate($user, ContactMessage $message): bool
  {
    $siteId = $message->page?->site_id;
    if (! $siteId) {
    return false;
    }
    $acl = app(CmsAuthorization::class);

    return $acl->allows($user, 'cms.messages.read', $siteId) && $acl->allows($user, 'cms.messages.update-status', $siteId);
  }
}
