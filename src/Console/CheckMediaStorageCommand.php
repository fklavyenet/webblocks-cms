<?php

namespace WebBlocks\Cms\Console;

use Illuminate\Console\Command;
use Throwable;
use WebBlocks\Cms\Support\Media\MediaWriteCheck;

class CheckMediaStorageCommand extends Command
{
  protected $signature = 'webblocks:media:check {--shared-group} {--json}';

  protected $description = 'Check media storage writes and optional shared-group permissions';

  public function handle(MediaWriteCheck $check): int
  {
    try {
      $check->run((bool) $this->option('shared-group'));
      $report = ['writable' => true, 'shared_group' => (bool) $this->option('shared-group')];
      $status = self::SUCCESS;
    } catch (Throwable) {
      // Do not export disk paths, driver messages, credentials or application data.
      $report = ['writable' => false, 'code' => 'media_storage_check_failed'];
      $status = self::FAILURE;
    }
    $this->line(json_encode($report, JSON_THROW_ON_ERROR | ($this->option('json') ? 0 : JSON_PRETTY_PRINT)));

    return $status;
  }
}
