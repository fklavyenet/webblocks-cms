<?php

namespace WebBlocks\Cms\Actions\Installation;

/** Kept for older callers. Cleanup must never delete the canonical setting. */
final class CleanupInstallationIdentitySources
{
  public function execute(): array
  {
    return ['retired_sources' => 0];
  }
}
