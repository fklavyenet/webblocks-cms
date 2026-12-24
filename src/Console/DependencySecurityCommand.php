<?php

namespace WebBlocks\Cms\Console;

use Illuminate\Console\Command;
use WebBlocks\Cms\Actions\System\StartDependencySecurityUpdate;
use WebBlocks\Cms\Support\System\Updates\RunDependencySecurityUpdate;
use WebBlocks\Cms\Support\System\Updates\UpdateException;

class DependencySecurityCommand extends Command
{
  protected $signature = 'webblocks:dependencies:run {--force}';

  protected $description = 'Audit installation dependencies and apply compatible security fixes';

  public function handle(): int
  {
    if (! $this->option('force')) {
      $this->error(__('webblocks-cms::dependency_security.force_required'));

      return self::FAILURE;
    }
    try {
      $operation = app(StartDependencySecurityUpdate::class)->execute(null, false);
      $success = app(RunDependencySecurityUpdate::class)->run($operation);
      $message = (string) $operation->fresh()->summary;
      $success ? $this->info($message) : $this->error($message);

      return $success ? self::SUCCESS : self::FAILURE;
    } catch (UpdateException $failure) {
      $this->error($failure->userMessage());

      return self::FAILURE;
    }
  }
}
