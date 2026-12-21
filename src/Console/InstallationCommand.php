<?php

namespace WebBlocks\Cms\Console;

use Illuminate\Console\Command;
use Throwable;
use WebBlocks\Cms\Actions\Installation\AdoptInstallationIdentity;
use WebBlocks\Cms\Actions\Installation\CleanupInstallationIdentitySources;
use WebBlocks\Cms\Actions\Installation\ResolveInstallationEnvironment;
use WebBlocks\Cms\Support\Installation\InstallationHistoryClient;
use WebBlocks\Cms\Support\Installation\InstallationIdentityRepository;

final class InstallationCommand extends Command
{
  protected $signature = 'webblocks:installation {operation=show}
    {--mode=} {--expected=} {--operation-id=} {--output=} {--grant-file=} {--request=}';

  public function getDescription(): string
  {
    return __('webblocks-cms::installation.command_description');
  }

  public function handle(): int
  {
    try {
      $operation = $this->argument('operation');
      if ($operation === 'show') {
        $this->line(json_encode(app(InstallationIdentityRepository::class)->status(), JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
      } elseif ($operation === 'adopt') {
        if (app(AdoptInstallationIdentity::class)->execute() === null) {
          throw new \RuntimeException;
        }
        $this->info(__('webblocks-cms::installation.saved'));
      } elseif ($operation === 'resolve') {
        app(ResolveInstallationEnvironment::class)->execute((string) $this->option('mode'), (string) $this->option('expected'), (string) $this->option('operation-id'));
        $this->info(__('webblocks-cms::installation.saved'));
      } elseif ($operation === 'cleanup') {
        $result = app(CleanupInstallationIdentitySources::class)->execute();
        $this->info(__('webblocks-cms::installation.cleaned', ['count' => $result['retired_sources']]));
      } elseif ($operation === 'export-history') {
        $data = app(InstallationHistoryClient::class)->preview();
        $path = (string) $this->option('output');
        $file = $path !== '' ? @fopen($path, 'xb') : false;
        if ($file === false) {
        throw new \RuntimeException;
        }
        try {
          chmod($path, 0600);
          $body = json_encode($data, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
          if (fwrite($file, $body) !== strlen($body)) {
          throw new \RuntimeException;
          }
        } finally {
        fclose($file);
        }
        $this->info(__('webblocks-cms::installation.exported'));
      } elseif ($operation === 'complete-history') {
        $grantFile = (string) $this->option('grant-file');
        $request = (string) $this->option('request');
        if ($grantFile !== '') {
          if (is_link($grantFile) || ! is_file($grantFile) || filesize($grantFile) > 16384 || (fileperms($grantFile) & 0077) !== 0) {
          throw new \RuntimeException;
          }
          $grant = json_decode(file_get_contents($grantFile), true, 8, JSON_THROW_ON_ERROR);
          if (! is_array($grant) || ! is_string($grant['request_id'] ?? null) || ! is_string($grant['authorization'] ?? null)) {
          throw new \RuntimeException;
          }
          if ($request !== '' && $request !== ($grant['request_id'] ?? null)) {
          throw new \RuntimeException;
          }
          $request = $grant['request_id'] ?? '';
          $authorization = $grant['authorization'] ?? '';
        } else {
          $authorization = $this->secret(__('webblocks-cms::installation.authorization'));
        }
        if (! is_string($authorization) || ! preg_match('/\A[A-Za-z0-9]{64}\z/', $authorization)) {
        throw new \RuntimeException;
        }
        app(InstallationHistoryClient::class)->complete($request, $authorization);
        $this->info(__('webblocks-cms::installation.saved'));
      } else {
        throw new \RuntimeException;
      }

      return self::SUCCESS;
    } catch (Throwable) {
      $this->error(__('webblocks-cms::installation.conflict'));

      return self::FAILURE;
    }
  }
}
