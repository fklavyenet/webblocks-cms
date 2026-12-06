<?php

namespace WebBlocks\Cms\Support\System\Updates;

use WebBlocks\Cms\Support\Updates\Client\Updates\UpdateCheckResult;
use WebBlocks\Cms\Support\Updates\Client\Updates\UpdateServerClient;

/** CMS adapter; the generated Publisher Client remains unchanged. */
class InventoryReportingUpdateClient extends UpdateServerClient
{
  private array $inventoryReport = ['state' => 'not_attempted'];

  public function checkForVersion(string $installedVersion): UpdateCheckResult
  {
    $this->inventoryReport = ['state' => 'not_attempted'];
    $result = parent::checkForVersion($installedVersion);
    $this->inventoryReport = app(PluginInventoryTelemetry::class)->afterCheck($result);

    return $result;
  }

  public function inventoryReport(): array
  {
    return $this->inventoryReport;
  }
}
