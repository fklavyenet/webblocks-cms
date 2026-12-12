<?php

namespace WebBlocks\Cms\Tests\Unit;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use WebBlocks\Cms\Support\Media\MediaStoragePermissions;
use WebBlocks\Cms\Tests\TestCase;

class MediaStoragePermissionsTest extends TestCase
{
  public function test_default_installations_and_remote_disks_keep_the_host_policy(): void
  {
    $disk = ['driver' => 'local', 'root' => '/unused', 'visibility' => 'public'];
    config(['filesystems.disks.public' => $disk, 'webblocks-cms.media.shared_group_writes' => false]);
    MediaStoragePermissions::configure();
    $this->assertSame($disk, config('filesystems.disks.public'));
    $disk['driver'] = 's3';
    config(['filesystems.disks.public' => $disk, 'webblocks-cms.media.shared_group_writes' => true]);
    MediaStoragePermissions::configure();
    $this->assertSame($disk, config('filesystems.disks.public'));
  }

  public function test_explicit_host_permissions_and_private_visibility_are_preserved(): void
  {
    config(['webblocks-cms.media.shared_group_writes' => true, 'filesystems.disks.public' => [
      'driver' => 'local', 'visibility' => 'private',
      'permissions' => ['file' => ['public' => 0640, 'private' => 0600], 'dir' => ['public' => 02750, 'private' => 0700]],
    ]]);
    MediaStoragePermissions::configure();
    $this->assertSame(0640, config('filesystems.disks.public.permissions.file.public'));
    $this->assertSame(02750, config('filesystems.disks.public.permissions.dir.public'));
    $this->assertSame(0600, config('filesystems.disks.public.permissions.file.private'));
    $this->assertSame(0700, config('filesystems.disks.public.permissions.dir.private'));
    $this->assertSame('private', config('filesystems.disks.public.visibility'));
  }

  public function test_write_check_preserves_existing_media_and_removes_its_probe(): void
  {
    $root = sys_get_temp_dir().'/cms-media-check-'.bin2hex(random_bytes(6));
    $previous = umask(0002);
    try {
      File::ensureDirectoryExists($root, 0770);
      chmod($root, 02770);
      config(['webblocks-cms.media.shared_group_writes' => true, 'filesystems.disks.public' => [
        'driver' => 'local', 'root' => $root, 'visibility' => 'public', 'throw' => true,
      ]]);
      MediaStoragePermissions::configure();
      Storage::forgetDisk('public');
      Storage::disk('public')->put('media/images/keep.txt', 'existing synthetic media');
      $this->artisan('webblocks:media:check', ['--shared-group' => true, '--json' => true])->assertSuccessful();
      $this->assertSame('existing synthetic media', Storage::disk('public')->get('media/images/keep.txt'));
      $this->assertSame([], glob($root.'/media/transforms/.webblocks-write-probe-*'));
    } finally {
      Storage::forgetDisk('public');
      File::deleteDirectory($root);
      umask($previous);
    }
  }

  public function test_shared_group_check_fails_without_an_explicit_policy(): void
  {
    config(['webblocks-cms.media.shared_group_writes' => false]);
    $this->artisan('webblocks:media:check', ['--shared-group' => true, '--json' => true])->assertFailed();
  }

  public function test_new_media_and_later_derivative_directories_keep_private_group_write_access(): void
  {
    if (PHP_OS_FAMILY === 'Windows') {
      $this->markTestSkipped('Unix mode assertions require POSIX storage.');
    }
    $root = sys_get_temp_dir().'/cms-media-permissions-'.bin2hex(random_bytes(6));
    $previous = umask(0002);
    try {
      File::ensureDirectoryExists($root, 0770);
      chmod($root, 02770);
      config(['webblocks-cms.media.shared_group_writes' => true, 'filesystems.disks.public' => [
        'driver' => 'local', 'root' => $root, 'visibility' => 'public', 'throw' => true,
      ]]);
      MediaStoragePermissions::configure();
      Storage::forgetDisk('public');
      $disk = Storage::disk('public');
      $disk->put('media/images/original.txt', 'synthetic original');
      $disk->put('media/transforms/42/first/content.txt', 'first derivative');
      $disk->put('media/transforms/42/later/content.txt', 'later derivative');
      foreach (['media', 'media/images', 'media/transforms', 'media/transforms/42', 'media/transforms/42/first', 'media/transforms/42/later'] as $directory) {
        $mode = fileperms($root.'/'.$directory) & 07777;
        $this->assertSame(0770, $mode & 0777, $directory);
        if (PHP_OS_FAMILY === 'Linux') {
          $this->assertSame(02000, $mode & 02000, $directory);
        }
      }
      foreach (['media/images/original.txt', 'media/transforms/42/first/content.txt', 'media/transforms/42/later/content.txt'] as $file) {
        $this->assertSame(0660, fileperms($root.'/'.$file) & 0777, $file);
      }
    } finally {
      Storage::forgetDisk('public');
      File::deleteDirectory($root);
      umask($previous);
    }
  }
}
