<?php

namespace WebBlocks\Cms\Console;

use Illuminate\Console\Command;
use WebBlocks\Cms\Support\System\Updates\DependencySecurityVerification;
use WebBlocks\Cms\Support\System\Updates\PreparedDependencyVerification;

class VerifyDependencySecurityCommand extends Command
{
  protected $signature = 'webblocks:dependencies:verify {check?} {--prepared}';

  protected $hidden = true;

  public function handle(): int
  {
    if ((! $this->option('prepared') && ! ctype_digit((string) $this->argument('check')))
      || ($this->option('prepared') && $this->argument('check') !== null)) {
      return self::FAILURE;
    }
    try {
      if ($this->option('prepared')) {
        $proof = PreparedDependencyVerification::decode(stream_get_contents(STDIN, 4097));
        app(DependencySecurityVerification::class)->installed($proof);
      } else {
        app(DependencySecurityVerification::class)->legacy((int) $this->argument('check'));
      }

      return self::SUCCESS;
    } catch (\Throwable) {
      $this->error(__('webblocks-cms::dependency_security.unverified'));

      return self::FAILURE;
    }
  }
}
