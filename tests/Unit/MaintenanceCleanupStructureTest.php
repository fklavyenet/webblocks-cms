<?php

namespace WebBlocks\Cms\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class MaintenanceCleanupStructureTest extends TestCase
{
  #[Test]
  public function cleanup_uses_one_native_form_and_two_numeric_limits(): void
  {
    $view = (string) file_get_contents(dirname(__DIR__, 2).'/resources/views/admin/system/cleanup.blade.php');
    $this->assertSame(2, substr_count($view, 'type="number"'));
    $this->assertSame(1, substr_count($view, '<form'));
    $this->assertStringContainsString("route('admin.system.cleanup.update')", $view);
    foreach (['role="tablist"', 'type="checkbox"', '<fieldset', '<legend', 'data-wb-toggle="modal"'] as $removed) {
      $this->assertStringNotContainsString($removed, $view);
    }
  }

  #[Test]
  public function system_settings_has_no_duplicate_history_limit(): void
  {
    $view = (string) file_get_contents(dirname(__DIR__, 2).'/resources/views/admin/system/settings.blade.php');
    $this->assertStringNotContainsString('name="site_asset_history_limit"', $view);
  }
}
