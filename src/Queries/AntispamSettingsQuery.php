<?php

namespace WebBlocks\Cms\Queries;

use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Support\Antispam\AntispamInstallationSettings;

final class AntispamSettingsQuery
{
  public function forInstallation(): array
  {
    return ['antispamInstallation' => app(AntispamInstallationSettings::class)->values(),
      'antispamSites' => Site::query()->leftJoin('wbcms_antispam_sites as antispam', 'antispam.site_id', '=', 'wbcms_sites.id')
        ->select(['wbcms_sites.id', 'wbcms_sites.name', 'antispam.origin as antispam_origin', 'antispam.enabled as antispam_connected'])
        ->orderBy('wbcms_sites.name')->orderBy('wbcms_sites.id')->paginate(20, ['*'], 'antispam_sites_page')->appends(['tab' => 'antispam'])];
  }
}
