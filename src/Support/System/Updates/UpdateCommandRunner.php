<?php

namespace WebBlocks\Cms\Support\System\Updates;

use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Symfony\Component\Process\ExecutableFinder;
use WebBlocks\Cms\Support\Updates\Client\Updates\RunHeartbeat;

class UpdateCommandRunner
{
  public function run(array $command, string $workingDirectory, array &$output): void
  {
    $this->runWithEnvironment($command, $workingDirectory, $output, []);
  }

  public function runOffline(array $command, string $workingDirectory, array &$output): void
  {
    $this->runWithEnvironment($command, $workingDirectory, $output, [
      'COMPOSER_DISABLE_NETWORK' => '1',
      'COMPOSER_IGNORE_PLATFORM_REQ' => false,
      'COMPOSER_IGNORE_PLATFORM_REQS' => false,
      'COMPOSER_NO_DEV' => false,
    ]);
  }

  public function runComposerPlan(array $command, string $workingDirectory, array &$output, string $cache, bool $offline): void
  {
    $this->runWithEnvironment($command, $workingDirectory, $output, [
      'COMPOSER_CACHE_DIR' => $cache,
      'COMPOSER_VENDOR_DIR' => 'vendor',
      'COMPOSER_BIN_DIR' => 'vendor/bin',
      'COMPOSER_DISABLE_NETWORK' => $offline ? '1' : false,
      'COMPOSER_IGNORE_PLATFORM_REQ' => false,
      'COMPOSER_IGNORE_PLATFORM_REQS' => false,
      'COMPOSER_NO_DEV' => false,
    ]);
  }

  /** Capture structured tool output without adding raw repository data to logs. */
  public function captureComposer(array $arguments, string $directory): ProcessResult
  {
    $output = [];

    return $this->runWithEnvironment($this->composerCommand([...$arguments, '--no-ansi', '--no-interaction', '--no-plugins']), $directory, $output, ['COMPOSER_VENDOR_DIR' => 'vendor', 'COMPOSER_BIN_DIR' => 'vendor/bin'], true);
  }

  public function verifyDependencies(PreparedDependencyVerification $proof, string $directory, array &$output): void
  {
    $this->runWithEnvironment($this->artisanCommand(['webblocks:dependencies:verify', '--prepared']), $directory, $output, [], input: $proof->encode());
  }

  private function runWithEnvironment(array $command, string $workingDirectory, array &$output, array $environment, bool $capture = false, ?string $input = null): ProcessResult
  {
    $output[] = '$ '.$this->formatCommand($command);
    $environment['WEBBLOCKS_UPDATE_RUN_ID'] = (string) (app(DependencySecurityContext::class)->runId ?? '');
    if (! isset($environment['COMPOSER_CACHE_DIR']) && ! getenv('COMPOSER_CACHE_DIR')) {
      $cache = storage_path('app/private/system-updates/composer-cache');
      File::ensureDirectoryExists($cache, 0700);
      $environment['COMPOSER_CACHE_DIR'] = $cache;
    }

    // PHP-FPM may clear both variables Composer requires, including for dump-autoload.
    if (! getenv('HOME') && ! getenv('COMPOSER_HOME')) {
      $directory = storage_path('app/private/system-updates/composer-home');
      File::ensureDirectoryExists($directory, 0700);
      $environment['COMPOSER_HOME'] = $directory;
    }
    $pending = Process::path($workingDirectory)
      ->env($environment)
      ->timeout($capture ? 120 : max(1, min(86400, (int) config('webblocks-updates.installer.command_timeout_seconds', 3600))));
    if ($input !== null) {
      $pending->input($input);
    }
    $process = $pending->start($command);
    while ($process->running()) {
      $process->ensureNotTimedOut();
      try {
        app(RunHeartbeat::class)->beat();
        app(CmsUpdateProgress::class)->beat();
      } catch (\Throwable $exception) {
        // A database restore can briefly lock the supervisor's heartbeat store.
        // Keep observing its child; the child's durable receipt decides recovery.
        if (! app(CmsChainContext::class)->supervising) {
          throw $exception;
        }
      }
      usleep(100000);
    }
    $result = $process->wait();

    if ($capture) {
      return $result;
    }
    $this->appendProcessOutput($result, $output);

    if (! $result->successful()) {
      throw new UpdateException(
        'The update command sequence failed. Review the latest update log for details.',
        'Command failed: '.$this->formatCommand($command),
      );
    }

    return $result;
  }

  public function artisanCommand(array $arguments): array
  {
    return [
      $this->phpBinary(),
      'artisan',
      ...$arguments,
    ];
  }

  public function phpBinary(): string
  {
    $resolvedBinary = $this->resolveCliPhpBinary(PHP_BINARY);

    if ($resolvedBinary !== null) {
      return $resolvedBinary;
    }

    $fallbackBinary = (new ExecutableFinder)->find('php');

    if (is_string($fallbackBinary) && $fallbackBinary !== '') {
      return $fallbackBinary;
    }

    return 'php';
  }

  /**
   * Runs Composer as `php <entry point>` instead of executing its shim
   * directly. Under php-fpm (clear_env=yes), spawned subprocesses can inherit
   * an empty PATH, so the OS can't resolve the `#!/usr/bin/env php` shebang
   * in Composer's own binary and fails with "env: php: No such file or
   * directory". Invoking the resolved PHP binary directly on Composer's entry
   * file bypasses that shebang/env lookup entirely.
   */
  public function composerCommand(array $arguments): array
  {
    $composerEntryPath = $this->composerEntryPath();

    if ($composerEntryPath === null) {
      throw new UpdateException(
        'The update could not locate a Composer executable to finish installing dependencies.',
        'Unable to resolve a Composer entry point (checked the webblocks-updates.installer.composer_binary config, PATH via ExecutableFinder, and common install locations).',
      );
    }

    return [
      $this->phpBinary(),
      $composerEntryPath,
      ...$arguments,
    ];
  }

  public function composerEntryPath(): ?string
  {
    return app(ManagedComposerTool::class)->resolve($this->hostComposerEntryPath(), $this->phpBinary());
  }

  public function hostComposerEntryPath(): ?string
  {
    $configured = trim((string) config('webblocks-updates.installer.composer_binary', ''));

    if ($configured !== '' && File::isFile($configured)) {
      return $configured;
    }

    $found = (new ExecutableFinder)->find('composer');

    if (is_string($found) && $found !== '' && File::isFile($found)) {
      return $found;
    }

    foreach ([
      base_path('composer.phar'),
      '/usr/local/bin/composer',
      '/usr/bin/composer',
    ] as $candidate) {
      if (File::isFile($candidate)) {
        return $candidate;
      }
    }

    return null;
  }

  public function resolveCliPhpBinary(?string $binary): ?string
  {
    if (! is_string($binary)) {
      return null;
    }

    $binary = trim($binary);

    if ($binary === '') {
      return null;
    }

    $normalizedBinary = str_replace('\\', '/', strtolower($binary));
    $basename = basename($normalizedBinary);

    if (str_contains($normalizedBinary, 'php-fpm') || str_starts_with($basename, 'php-fpm')) {
      return null;
    }

    return $binary;
  }

  private function appendProcessOutput(ProcessResult $result, array &$output): void
  {
    $stdout = trim($result->output());
    $stderr = trim($result->errorOutput());

    if ($stdout !== '') {
      $output[] = $stdout;
    }

    if ($stderr !== '') {
      $output[] = $stderr;
    }
  }

  private function formatCommand(array $command): string
  {
    return implode(' ', array_map(static function (string $part): string {
      if ($part === '' || preg_match('/[^A-Za-z0-9_:\/.=-]/', $part) === 1) {
        return "'".str_replace("'", "'\\''", $part)."'";
      }

      return $part;
    }, $command));
  }
}
