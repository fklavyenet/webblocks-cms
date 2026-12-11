<?php

namespace WebBlocks\Cms\Actions\Sites;

use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Models\SiteExport;
use WebBlocks\Cms\Support\Sites\ExportImport\SiteExportManager;

final class CreateSiteBackup
{
  public function __construct(private readonly SiteExportManager $exports) {}

  public function execute(Site $site, int $userId): SiteExport
  {
    return $this->exports->export($site, true, $userId);
  }
}
