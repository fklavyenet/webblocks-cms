<?php

namespace WebBlocks\Cms\Console;

use Illuminate\Console\Command;
use WebBlocks\Cms\Support\System\Updates\DependencySecurityVerification;

class VerifyDependencySecurityCommand extends Command
{
  protected $signature = 'webblocks:dependencies:verify {check}';

  protected $hidden = true;

  public function handle(): int
  {
    if (! ctype_digit((string) $this->argument('check'))) {
      return self::FAILURE;
    }
    try {
      app(DependencySecurityVerification::class)->installed((int) $this->argument('check'));

      return self::SUCCESS;
    } catch (\Throwable) {
      $this->error(__('webblocks-cms::dependency_security.unverified'));

      return self::FAILURE;
    }
  }
}
