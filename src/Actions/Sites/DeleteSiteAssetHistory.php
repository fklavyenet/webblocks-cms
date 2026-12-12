<?php

namespace WebBlocks\Cms\Actions\Sites;

use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Support\Sites\SiteAssetStore;

final class DeleteSiteAssetHistory
{
  public function execute(Site $site, string $type, array $ids): int
  {
    return app(SiteAssetStore::class)->deleteRevisions($site, $type, $ids);
  }
}
