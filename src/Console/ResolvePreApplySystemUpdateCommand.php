<?php

namespace WebBlocks\Cms\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Str;
use WebBlocks\Cms\Actions\System\ResolvePreApplySystemUpdate;

class ResolvePreApplySystemUpdateCommand extends Command
{
  protected $signature = 'webblocks:updates:resolve-pre-apply {operation} {--reason=} {--force}';

  protected $description = 'Resolve a verified stopped pre-apply operation without replaying it';

  public function handle(): int
  {
    $reason = trim((string) $this->option('reason'));
    if (! $this->option('force') || ! Str::isUuid((string) $this->argument('operation'))
      || mb_strlen($reason) < 10 || mb_strlen($reason) > 500) {
      $this->error(__('webblocks-cms::update_recovery.resolve_refused'));

      return self::FAILURE;
    }
    try {
      app(ResolvePreApplySystemUpdate::class)->execute('operation', (string) $this->argument('operation'), null, $reason);
      $this->info(__('webblocks-cms::update_recovery.chain_resolved_note'));

      return self::SUCCESS;
    } catch (\Throwable) {
      $this->error(__('webblocks-cms::update_recovery.resolve_refused'));

      return self::FAILURE;
    }
  }
}
