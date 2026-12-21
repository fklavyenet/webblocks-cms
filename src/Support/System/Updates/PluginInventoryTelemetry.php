<?php

namespace WebBlocks\Cms\Support\System\Updates;

use WebBlocks\Cms\Actions\Installation\ReportInstallation;

/** Both update paths use one canonical, independently acknowledged report. */
final class PluginInventoryTelemetry
{
  public const SEQUENCE_KEY = 'telemetry.plugin_inventory_sequence';

  public const MAX_SEQUENCE = 9007199254740991;

  public function afterCheck(object $result): array
  {
    return app(ReportInstallation::class)->afterCheck($result);
  }
}
