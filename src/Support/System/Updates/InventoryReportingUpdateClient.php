<?php

namespace WebBlocks\Cms\Support\System\Updates;

use WebBlocks\Cms\Support\Updates\Client\Updates\UpdateCheckResult;
use WebBlocks\Cms\Support\Updates\Client\Updates\UpdateServerClient;

/** CMS adapter; the generated Publisher Client remains unchanged. */
class InventoryReportingUpdateClient extends UpdateServerClient
{
  public function checkForVersion(string $installedVersion): UpdateCheckResult
  {
    $result = parent::checkForVersion($installedVersion);
    app(PluginInventoryTelemetry::class)->afterCheck($result);

    return $result;
  }
}
