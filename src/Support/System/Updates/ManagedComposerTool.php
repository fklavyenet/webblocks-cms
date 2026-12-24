<?php

namespace WebBlocks\Cms\Support\System\Updates;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;

/** Installation-private tool; never replaces a system executable. */
final class ManagedComposerTool
{
  public const VERSION = '2.11.4';

  public const SHA256 = '564e8ef1c09f08d3e3244b652e61379ee5153a8ea014debce0490ac9f81ec8de';

  public const URL = 'https://getcomposer.org/download/'.self::VERSION.'/composer.phar';

  private ?string $selected = null;

  private ?string $selectedHash = null;

  public function resolve(?string $host, string $php): string
  {
    if ($this->selected !== null && is_file($this->selected)) {
      if (! hash_equals($this->selectedHash, hash_file('sha256', $this->selected))) {
        throw DependencyAuditResult::unverified('composer_required');
      }

      return $this->selected;
    }
    if ($host !== null && is_file($host) && is_readable($host) && $this->supported($host, $php)) {
      $this->selectedHash = hash_file('sha256', $host);

      return $this->selected = $host;
    }
    $directory = storage_path('app/private/system-updates/tools');
    $path = $directory.'/composer-'.self::VERSION.'.phar';
    $this->assertDirectory($directory);
    if ($this->verified($path) && $this->supported($path, $php)) {
      $this->selectedHash = self::SHA256;

      return $this->selected = $path;
    }
    $lock = Cache::lock('system-updates:composer-tool:'.hash('sha256', $directory), 120);
    if (! $lock->get()) {
      throw DependencyAuditResult::unverified('composer_required');
    }
    $temporary = null;
    try {
      if (! $this->verified($path)) {
        $response = Http::connectTimeout(10)->timeout(60)->withOptions([
          'allow_redirects' => false,
          'progress' => static function ($total, $downloaded): void {
            if ($total > 8388608 || $downloaded > 8388608) {
              throw DependencyAuditResult::unverified('composer_required');
            }
          },
        ])->get(self::URL);
        if (! $response->successful() || ! hash_equals(self::SHA256, hash('sha256', $response->body()))) {
          throw DependencyAuditResult::unverified('composer_required');
        }
        $temporary = tempnam($directory, '.composer-');
        if ($temporary === false || ! chmod($temporary, 0600)
          || file_put_contents($temporary, $response->body(), LOCK_EX) !== strlen($response->body())
          || ! $this->verified($temporary) || ! $this->supported($temporary, $php)
          || is_link($path) || ! rename($temporary, $path)) {
          throw DependencyAuditResult::unverified('composer_required');
        }
      }
      if (! $this->verified($path) || ! $this->supported($path, $php)) {
        throw DependencyAuditResult::unverified('composer_required');
      }

      $this->selectedHash = self::SHA256;

      return $this->selected = $path;
    } catch (\Throwable $failure) {
      if ($failure instanceof DependencySecurityException) {
        throw $failure;
      }
      throw DependencyAuditResult::unverified('composer_required');
    } finally {
      if ($temporary && is_file($temporary)) {
        unlink($temporary);
      }
      $lock->release();
    }
  }

  private function supported(string $path, string $php): bool
  {
    try {
      $result = Process::timeout(15)->env(['COMPOSER_HOME' => storage_path('app/private/system-updates/composer-home')])
        ->run([$php, $path, '--version', '--no-ansi', '--no-interaction', '--no-plugins']);

      return $result->successful()
        && preg_match('/Composer(?: version)? (2\.\d+\.\d+)(?:\s|$)/', $result->output(), $match)
        && version_compare($match[1], self::VERSION, '>=');
    } catch (\Throwable) {
      return false;
    }
  }

  private function verified(string $path): bool
  {
    return ! is_link($path) && is_file($path) && is_readable($path)
      && hash_equals(self::SHA256, hash_file('sha256', $path));
  }

  private function assertDirectory(string $directory): void
  {
    $storage = rtrim(storage_path(), '/');
    $current = $storage;
    foreach (explode('/', substr($directory, strlen($storage) + 1)) as $component) {
      $current .= '/'.$component;
      if (is_link($current) || (file_exists($current) && ! is_dir($current))) {
        throw DependencyAuditResult::unverified('composer_required');
      }
      File::ensureDirectoryExists($current, 0700);
    }
    if (! is_writable($directory)) {
      throw DependencyAuditResult::unverified('composer_required');
    }
  }
}
