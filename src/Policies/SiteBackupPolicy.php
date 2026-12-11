<?php

namespace WebBlocks\Cms\Policies;

use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Support\Access\CmsAuthorization;

final class SiteBackupPolicy
{
  public function allows($user, Site $site, string $action = 'read'): bool
  {
    $acl = app(CmsAuthorization::class);

    return $acl->allows($user, 'cms.site-backups.read', $site->id)
      && ($action === 'read' || $acl->allows($user, 'cms.site-backups.create', $site->id));
  }
}
