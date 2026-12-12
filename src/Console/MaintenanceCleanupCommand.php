<?php

namespace WebBlocks\Cms\Console;

use Illuminate\Console\Command;
use WebBlocks\Cms\Support\Jobs\JobCommandBridge;
use WebBlocks\Cms\Support\Jobs\JobRegistry;
use WebBlocks\Cms\Support\Jobs\MaintenanceJobOutcome;
use WebBlocks\Cms\Support\System\MaintenanceCleanup;

class MaintenanceCleanupCommand extends Command
{
  protected $signature = 'system:cleanup {category? : asset-revisions, media-variants, temporary-workspaces, page-revisions, or shared-slot-revisions} {--dry-run : Preview without deleting} {--scheduled : Run only when this category has automatic maintenance enabled}';

  protected $description = 'Preview or run safe WebBlocks CMS maintenance cleanup categories';

  public function handle(MaintenanceCleanup $cleanup): int
  {
    if (! $this->argument('category') || $this->option('dry-run')) {
    return $this->work($cleanup);
    }

    return JobCommandBridge::run('cleanup-'.(string) $this->argument('category'), fn () => $this->work($cleanup, true));
  }

  private function work(MaintenanceCleanup $cleanup, bool $outcome = false): int|array
  {
    $category = (string) ($this->argument('category') ?: '');
    if ($this->option('scheduled') && $category === '') {
      $this->error(__('webblocks-cms::storage.category_required'));

      return self::INVALID;
    }
    if ($category === '') {
      $failed = false;
      foreach ($cleanup->overview() as $name => $result) {
        if (is_object($result)) {
          $failed = $failed || $result->failures !== [];
          $this->line($name.': candidates='.$result->candidateCount.' bytes='.$result->candidateBytes);
        } else {
          $this->line($name.': retained='.(is_array($result) ? json_encode($result, JSON_THROW_ON_ERROR) : $result));
        }
      }

      return $failed ? self::FAILURE : self::SUCCESS;
    }
    if (! in_array($category, MaintenanceCleanup::RUNNABLE, true)) {
      $this->error('Unsupported cleanup category.');

      return self::INVALID;
    }

    if ($this->option('scheduled') && ! app(JobRegistry::class)->automatic(app(JobRegistry::class)->get('cleanup-'.$category))) {
      $this->line(__('webblocks-cms::storage.automatic_disabled'));

      return $outcome ? MaintenanceJobOutcome::skipped() : self::SUCCESS;
    }
    try {
      $result = $this->option('dry-run') ? $cleanup->preview($category)
        : ($this->option('scheduled') ? $cleanup->run($category, 'scheduled') : $cleanup->run($category));
    } catch (\Throwable) {
      $this->error(__('webblocks-cms::storage.execution_failed'));

      return self::FAILURE;
    }
    $this->line('candidates='.$result->candidateCount.' bytes='.$result->candidateBytes.' deleted='.$result->deletedCount.' freed='.$result->deletedBytes.' failures='.count($result->failures));

    return $outcome ? MaintenanceJobOutcome::cleanup($result) : (count($result->failures) > 0 ? self::FAILURE : self::SUCCESS);
  }
}
