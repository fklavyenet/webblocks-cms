<?php

namespace WebBlocks\Cms\Tests\Unit;

use WebBlocks\Cms\Tests\TestCase;

class MediaStorageProviderTest extends TestCase
{
  protected function defineEnvironment($app): void
  {
    parent::defineEnvironment($app);
    $app['config']->set('webblocks-cms.media.shared_group_writes', true);
    $app['config']->set('filesystems.disks.public', [
      'driver' => 'local', 'root' => '/unused', 'visibility' => 'public',
    ]);
  }

  public function test_provider_applies_shared_group_defaults_before_the_public_disk_is_resolved(): void
  {
    $this->assertSame(0660, config('filesystems.disks.public.permissions.file.public'));
    $this->assertSame(02770, config('filesystems.disks.public.permissions.dir.public'));
  }
}
