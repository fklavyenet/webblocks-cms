<?php

namespace WebBlocks\Cms\Support\System\Updates;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use WebBlocks\Cms\Models\AdminUpdateOperation;
use WebBlocks\Cms\Support\Updates\Client\Updates\RunHeartbeat;

/** Durable, same-filesystem recovery for a dependency-only operation. */
final class DependencyRecoverySnapshot
{
  public readonly string $path;

  public function __construct(private readonly AdminUpdateOperation $operation)
  {
    if (! Str::isUuid($operation->id) || $operation->operation_kind !== 'dependencies') {
      throw DependencyAuditResult::unverified();
    }
    $this->path = base_path('.publisher-recovery-dependencies-'.$operation->id);
    if (is_link($this->path)) {
      throw DependencyAuditResult::unverified();
    }
  }

  public function capture(): void
  {
    DependencyDiskSpace::assertAvailable(base_path());
    if (file_exists($this->path)) {
      throw DependencyAuditResult::unverified();
    }
    $this->operation->update([
      'dependency_snapshot_state' => 'copying',
      'dependency_original_manifest_sha256' => hash_file('sha256', base_path('composer.json')),
      'dependency_original_lock_sha256' => hash_file('sha256', base_path('composer.lock')),
      'dependency_original_installed_sha256' => hash_file('sha256', base_path('vendor/composer/installed.json')),
      'dependency_original_vendor_sha256' => $this->treeHash(base_path('vendor')),
    ]);
    File::ensureDirectoryExists($this->path, 0700);
    foreach (['composer.json', 'composer.lock'] as $file) {
      if (! File::copy(base_path($file), $this->path.'/'.$file)) {
        throw DependencyAuditResult::unverified();
      }
      chmod($this->path.'/'.$file, 0600);
    }
    $this->copyTree(base_path('vendor'), $this->path.'/vendor');
    $this->copyTree(base_path('bootstrap/cache'), $this->path.'/bootstrap-cache');
    if (! hash_equals($this->operation->dependency_original_vendor_sha256, $this->treeHash($this->path.'/vendor'))) {
      throw DependencyAuditResult::unverified();
    }
    if (! File::copy(dirname(__DIR__, 4).'/resources/recovery/dependencies.php', $this->path.'/recover.php')) {
      throw DependencyAuditResult::unverified();
    }
    chmod($this->path.'/recover.php', 0600);
    File::put($this->path.'/READY', $this->operation->id);
    chmod($this->path.'/READY', 0600);
    $this->operation->update(['dependency_snapshot_state' => 'ready']);
  }

  public function restore(): void
  {
    $this->operation->refresh();
    if (in_array($this->operation->dependency_snapshot_state, ['copying', 'restored'], true)) {
      // Copying cannot authorize a live write; prove the original still exists.
      $this->assertOriginal();

      return;
    }
    foreach (['vendor' => 'vendor', 'bootstrap-cache' => 'bootstrap/cache'] as $saved => $relative) {
      $source = $this->path.'/'.$saved;
      $destination = base_path($relative);
      if (is_link($source) || is_link($destination)) {
        throw DependencyAuditResult::unverified();
      }
      if (is_dir($source)) {
        if ((file_exists($destination) && ! rename($destination, $this->path.'/'.$saved.'.failed-'.Str::uuid()))
          || ! rename($source, $destination)) {
          throw DependencyAuditResult::unverified();
        }
      }
    }
    foreach (['composer.json', 'composer.lock'] as $file) {
      if (! is_file($this->path.'/'.$file) || is_link($this->path.'/'.$file)) {
        throw DependencyAuditResult::unverified();
      }
      File::replace(base_path($file), File::get($this->path.'/'.$file));
    }
    $this->assertOriginal();
  }

  public function assertOriginal(): void
  {
    $this->operation->refresh();
    foreach (['composer.json' => 'manifest', 'composer.lock' => 'lock', 'vendor/composer/installed.json' => 'installed'] as $file => $key) {
      $expected = $this->operation->{'dependency_original_'.$key.'_sha256'};
      if (! $expected || ! is_file(base_path($file)) || ! hash_equals($expected, hash_file('sha256', base_path($file)))) {
        throw DependencyAuditResult::unverified();
      }
    }
    if (! $this->operation->dependency_original_vendor_sha256
      || ! hash_equals($this->operation->dependency_original_vendor_sha256, $this->treeHash(base_path('vendor')))) {
      throw DependencyAuditResult::unverified();
    }
    DependencyInventory::assertInstalled(base_path());
  }

  public function discard(string $state): void
  {
    $this->operation->update(['dependency_snapshot_state' => $state]);
    if (is_dir($this->path) && ! File::deleteDirectory($this->path)) {
      throw new DependencySecurityException(__('webblocks-cms::dependency_security.cleanup_required'));
    }
  }

  private function copyTree(string $source, string $target): void
  {
    File::ensureDirectoryExists($target, 0700);
    foreach (new \FilesystemIterator($source, \FilesystemIterator::SKIP_DOTS) as $entry) {
      $destination = $target.'/'.$entry->getFilename();
      if ($entry->isLink()) {
        $copied = symlink(readlink($entry->getPathname()), $destination);
      } elseif ($entry->isDir()) {
        $this->copyTree($entry->getPathname(), $destination);
        $copied = true;
      } elseif ($entry->isFile() && ! ($entry->getPerms() & 06000)) {
        $copied = copy($entry->getPathname(), $destination);
        if ($copied) {
          chmod($destination, $entry->getPerms() & 0777);
        }
      } else {
        $copied = false;
      }
      if (! $copied) {
        throw DependencyAuditResult::unverified();
      }
      app(RunHeartbeat::class)->beat();
    }
    chmod($target, fileperms($source) & 07777);
  }

  private function treeHash(string $root): string
  {
    $files = [];
    foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::SELF_FIRST) as $entry) {
      $relative = substr($entry->getPathname(), strlen($root) + 1);
      $files[$relative] = $entry->isLink() ? 'link:'.readlink($entry->getPathname())
        : ($entry->isFile() ? hash_file('sha256', $entry->getPathname()) : 'directory');
    }
    ksort($files);

    return hash('sha256', serialize($files));
  }
}
