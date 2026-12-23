<?php

namespace WebBlocks\Cms\Actions\Jobs;

use WebBlocks\Cms\Support\System\SystemSettings;

/** Compatibility writes update the count without an immediate maintenance pass. */
final class UpdateRevisionRetentionSettings
{
  public function execute(array $values): ?array
  {
    app(SystemSettings::class)->save($values);

    return null;
  }
}
