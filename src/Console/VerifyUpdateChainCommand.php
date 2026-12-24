<?php

namespace WebBlocks\Cms\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Str;
use WebBlocks\Cms\Models\AdminUpdateOperation;
use WebBlocks\Cms\Models\UpdateChainStep;
use WebBlocks\Cms\Support\System\Updates\CmsComposerState;
use WebBlocks\Cms\Support\System\Updates\FailedBackupUpdateChain;
use WebBlocks\Cms\Support\System\Updates\UpdateChainSchema;
use WebBlocks\Cms\Support\System\Updates\UpdateChainSchemaException;
use WebBlocks\Cms\Support\System\Updates\UpdateInstaller;
use WebBlocks\Cms\Support\System\Updates\UpdateWorkerProcess;
use WebBlocks\Cms\Support\Updates\CmsUpdateMaintenance;
use WebBlocks\Cms\Support\WebBlocks;

/** Always called in a new PHP process while the step's recovery snapshot still exists. */
class VerifyUpdateChainCommand extends Command
{
  protected $signature = 'webblocks:updates:chain-verify {operation} {position} {--checkpoint} {--recover}';

  protected $hidden = true;

  public function handle(): int
  {
    if (! Str::isUuid((string) $this->argument('operation')) || ! ctype_digit((string) $this->argument('position'))) {
      return self::FAILURE;
    }
    try {
      app(UpdateChainSchema::class)->assertReady();
      $operation = AdminUpdateOperation::find($this->argument('operation'));
      $step = UpdateChainStep::where('operation_id', $this->argument('operation'))->where('position', (int) $this->argument('position'))->first();
      $expected = $this->option('checkpoint') ? $step?->from_version : $step?->version;
      if (! $operation || ! $step || $operation->chain_protocol !== 1 || (! in_array($operation->status, $this->option('recover') ? ['running', 'interrupted'] : ['running'], true))
        || WebBlocks::version() !== $expected) {
        return self::FAILURE;
      }
      if ($this->option('recover') && (! $this->option('checkpoint') || ! $operation->maintenance_owned
        || app(FailedBackupUpdateChain::class)->step($operation)?->id !== $step->id
        || app(UpdateWorkerProcess::class)->state($operation->worker_pid, $operation->worker_host) !== 'dead')) {
        return self::FAILURE;
      }
      if (! CmsUpdateMaintenance::active() && ! ($this->option('checkpoint') && ! $operation->maintenance_owned
        && app(FailedBackupUpdateChain::class)->step($operation)?->id === $step->id)) {
        return self::FAILURE;
      }
      app(CmsComposerState::class)->assertCurrent();
      if ($this->option('checkpoint') && $step->system_update_run_id && $step->status === 'failed'
        && app(FailedBackupUpdateChain::class)->step($operation)?->id !== $step->id) {
        return self::FAILURE;
      }
      $output = [];
      app(UpdateInstaller::class)->verifyAppliedVersion($expected, $output);

      return self::SUCCESS;
    } catch (UpdateChainSchemaException $exception) {
      $this->error($exception->userMessage());

      return self::FAILURE;
    } catch (\Throwable) {
      return self::FAILURE;
    }
  }
}
