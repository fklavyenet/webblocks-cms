<?php

namespace WebBlocks\Cms\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Str;
use WebBlocks\Cms\Models\AdminUpdateOperation;
use WebBlocks\Cms\Support\System\Updates\DependencyRecoverySnapshot;
use WebBlocks\Cms\Support\System\Updates\DependencyRuntimeProbe;

class DependencyCheckpointCommand extends Command
{
  protected $signature = 'webblocks:dependencies:checkpoint {operation}';

  protected $hidden = true;

  public function handle(): int
  {
    if (! Str::isUuid((string) $this->argument('operation'))) {
      return self::FAILURE;
    }
    try {
      $operation = AdminUpdateOperation::findOrFail($this->argument('operation'));
      (new DependencyRecoverySnapshot($operation))->assertOriginal();
      app(DependencyRuntimeProbe::class)->verify();

      return self::SUCCESS;
    } catch (\Throwable) {
      return self::FAILURE;
    }
  }
}
