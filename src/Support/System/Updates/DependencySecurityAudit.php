<?php

namespace WebBlocks\Cms\Support\System\Updates;

class DependencySecurityAudit
{
  public function __construct(private readonly UpdateCommandRunner $runner) {}

  public function check(string $root, bool $locked = true): DependencyAuditResult
  {
    foreach (['COMPOSER_NO_SECURITY_BLOCKING', 'COMPOSER_NO_BLOCKING', 'COMPOSER_IGNORE_PLATFORM_REQ', 'COMPOSER_IGNORE_PLATFORM_REQS'] as $key) {
      if (getenv($key) && getenv($key) !== '0') {
        throw DependencyAuditResult::unverified();
      }
    }
    $tool = $this->runner->captureComposer(['--version'], $root);
    if (! $tool->successful() || ! preg_match('/Composer(?: version)? (2\.\d+\.\d+)(?:\s|$)/', $tool->output(), $match)
      || version_compare($match[1], '2.11.4', '<')) {
      throw DependencyAuditResult::unverified('composer_required');
    }
    app(DependencySecurityContext::class)->toolHash = hash_file('sha256', $this->runner->composerEntryPath());
    $packages = DependencyInventory::lock($root);
    if (! $locked) {
      DependencyInventory::assertInstalled($root);
      $installed = DependencyInventory::document($root.'/vendor/composer/installed.json');
      $packages = array_intersect_key($packages, array_column($installed['packages'], null, 'name'));
    }
    $process = $this->runner->captureComposer(['audit', '--format=json', ...($locked ? ['--locked'] : [])], $root);

    return DependencyAuditResult::parse($process->output(), $process->errorOutput(), $process->exitCode(), $packages, $match[1]);
  }
}
