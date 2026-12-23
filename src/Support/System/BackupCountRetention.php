<?php

namespace WebBlocks\Cms\Support\System;

/** Called after successful archive creation, under the existing operation lease. */
final class BackupCountRetention
{
  public function enforce(array $completedPaths): void
  {
    // Persist deletion failures in maintenance health without failing the new archive.
    app(SystemBackupCleanup::class)->run(force: true, source: 'creation', refreshReport: false, newestPaths: $completedPaths);
  }
}
