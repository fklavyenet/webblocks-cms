<?php

namespace WebBlocks\Cms\Tests\Unit;

use WebBlocks\Cms\Support\System\Updates\SystemUpdateRunOutputSanitizer;
use WebBlocks\Cms\Tests\TestCase;

class DependencyOutputPrivacyTest extends TestCase
{
  public function test_repository_locations_and_authentication_are_removed_before_log_storage(): void
  {
    $output = "Failed https://operator:private-pass@private.example.test/repo?secret=hidden\n"
      ."Authorization: Bearer private-bearer\nFetching git@private.example.test:team/private.git\n"
      ."curl error in ssh://operator@internal.example.test/repo\nPackage example/runtime 1.0.0 conflicts with ^2.\n";
    $safe = app(SystemUpdateRunOutputSanitizer::class)->sanitize($output);
    foreach (['private-pass', 'private-bearer', 'private.example.test', 'internal.example.test', 'private.git', 'hidden'] as $private) {
      $this->assertStringNotContainsString($private, $safe);
    }
    $this->assertStringContainsString('example/runtime 1.0.0 conflicts with ^2.', $safe);
  }
}
