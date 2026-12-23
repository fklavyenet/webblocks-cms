<?php

namespace WebBlocks\Cms\Console;

use Illuminate\Console\Command;
use WebBlocks\Cms\Support\Jobs\JobCommandBridge;
use WebBlocks\Cms\Support\Jobs\JobRegistry;
use WebBlocks\Cms\Support\Jobs\JobRunner;
use WebBlocks\Cms\Support\Jobs\MaintenanceJobOutcome;
use WebBlocks\Cms\Support\Revisions\RevisionMaintenance;
use WebBlocks\Cms\Support\System\MaintenanceCleanup;

class MaintenanceCleanupCommand extends Command
{
  protected $signature = 'system:cleanup {category? : asset-revisions, media-variants, temporary-workspaces, page-revisions, or shared-slot-revisions} {--dry-run : Preview without deleting} {--scheduled : Run only when this category has automatic maintenance enabled} {--keep-latest= : Keep at most n revisions for this explicit run} {--purge-all : Remove all revisions in the selected scope} {--activate-limit : Apply this revision count automatically after cleanup} {--site= : Restrict revision maintenance to a site} {--owner= : Restrict revision maintenance to one page or Shared Slot} {--confirm : Confirm the displayed revision maintenance scope without a prompt}';

  protected $description = 'Preview or run safe WebBlocks CMS maintenance cleanup categories';

  public function handle(MaintenanceCleanup $cleanup): int
  {
    if ($this->option('keep-latest') !== null || $this->option('purge-all') || $this->option('activate-limit') || $this->option('site') !== null || $this->option('owner') !== null) {
      return $this->revisions();
    }
    if (! $this->argument('category') || $this->option('dry-run')) {
    return $this->work($cleanup);
    }

    $key = 'cleanup-'.(string) $this->argument('category');
    if (! app(JobRegistry::class)->get($key)) {
      return $this->work($cleanup);
    }

    return JobCommandBridge::run($key, fn () => $this->work($cleanup, true));
  }

  private function revisions(): int
  {
    $category = $this->argument('category');
    $limit = $this->option('purge-all') ? 0 : filter_var($this->option('keep-latest'), FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE);
    if (! in_array($category, ['page-revisions', 'shared-slot-revisions'], true) || $this->option('scheduled')
      || $limit === null || $limit < 0 || $limit > 1000 || ($this->option('purge-all') && $this->option('keep-latest') !== null)
      || ($this->option('owner') !== null && $this->option('site') === null)
      || ($this->option('activate-limit') && ($limit === 0 || $this->option('site') !== null || $this->option('owner') !== null))) {
      $this->error(__('webblocks-cms::revision-storage.cli_invalid'));

      return self::INVALID;
    }
    foreach (['site', 'owner'] as $name) {
      if ($this->option($name) !== null && filter_var($this->option($name), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
        $this->error(__('webblocks-cms::revision-storage.cli_invalid'));

        return self::INVALID;
      }
    }
    $kind = $category === 'page-revisions' ? 'page' : 'shared_slot';
    $scope = ['scope_type' => $this->option('owner') !== null ? 'owner' : ($this->option('site') !== null ? 'site' : 'installation'),
      'site_id' => $this->option('site') === null ? null : (int) $this->option('site'), 'owner_kind' => $kind,
      'owner_id' => $this->option('owner') === null ? null : (int) $this->option('owner'),
      'page_keep' => $kind === 'page' ? $limit : null, 'shared_keep' => $kind === 'shared_slot' ? $limit : null,
      'activate_limit' => (bool) $this->option('activate-limit')];
    $service = app(RevisionMaintenance::class);
    $preview = $service->preview($scope);
    $this->line('owners='.$preview['owner_count'].' revisions='.$preview['revision_count'].' keep='.$limit.' logical_bytes='.$preview['logical_bytes']);
    if ($this->option('dry-run')) {
      return self::SUCCESS;
    }
    if (! $this->option('confirm') && ! $this->confirm(__('webblocks-cms::revision-storage.confirmation'), false)) {
      return self::SUCCESS;
    }
    try {
      $run = $service->start($scope, $preview['preview_hash'], null, 'cli');
      while (in_array($run->state, ['queued', 'running'], true)) {
        $run = app(JobRunner::class)->advance($run, 'cli', 40);
      }
      $this->line('run='.$run->id.' state='.$run->state.' processed='.$run->processed);

      return $run->state === 'complete' ? self::SUCCESS : self::FAILURE;
    } catch (\Throwable) {
      $this->error(__('webblocks-cms::storage.execution_failed'));

      return self::FAILURE;
    }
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

    if ($this->option('scheduled') && (! ($job = app(JobRegistry::class)->get('cleanup-'.$category)) || ! app(JobRegistry::class)->automatic($job))) {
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
