<?php

namespace WebBlocks\Cms\Queries;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Models\SiteExport;
use WebBlocks\Cms\Support\Admin\AdminPagination;

final class SiteBackupQuery
{
  public function forSite(Site $site): LengthAwarePaginator
  {
    return SiteExport::query()->where('site_id', $site->id)->latest('id')
      ->paginate(AdminPagination::perPage())->withQueryString();
  }
}
