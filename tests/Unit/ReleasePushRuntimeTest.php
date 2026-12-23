<?php

namespace WebBlocks\Cms\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

class ReleasePushRuntimeTest extends TestCase
{
  public static function invalidTimeouts(): array
  {
    return array_map(fn ($value) => [$value], ['0', '-1', '899', '3601', 'unlimited']);
  }

  #[DataProvider('invalidTimeouts')]
  public function test_an_invalid_timeout_stops_before_reading_or_pushing_remote_refs(string $timeout): void
  {
    $this->fixture('fresh', function ($run, $calls) {
      $process = $run();
      $this->assertFalse($process->isSuccessful());
      $this->assertStringContainsString('must be an integer from 900 to 3600', $process->getErrorOutput());
      $this->assertSame([], $calls());
    }, timeout: $timeout);
  }

  public function test_a_bounded_longer_timeout_retains_the_normal_primary_and_backup_flow(): void
  {
    $this->fixture('fresh', function ($run, $calls) {
      $this->assertTrue($run()->isSuccessful());
      $pushes = array_values(array_filter($calls(), fn ($call) => $call['args'][0] === 'push'));
      $this->assertCount(2, $pushes);
      $this->assertNotContains('--no-verify', $pushes[0]['args']);
    }, timeout: '1800');
  }

  public static function transports(): array
  {
    return ['default SSH' => [false], 'operator transport' => ['fixture-custom-ssh']];
  }

  #[DataProvider('transports')]
  public function test_a_fresh_release_has_one_normal_primary_push_followed_by_an_exact_backup(string|false $transport): void
  {
    $this->fixture('fresh', function ($run, $calls) use ($transport) {
      $process = $run();
      $this->assertTrue($process->isSuccessful(), $process->getErrorOutput().$process->getOutput());
      $pushes = array_values(array_filter($calls(), fn ($call) => $call['args'][0] === 'push'));
      $this->assertCount(2, $pushes);
      $this->assertSame(['push', 'fixture-origin', 'refs/heads/main:refs/heads/main'], array_slice($pushes[0]['args'], 0, 3));
      $this->assertSame(['push', '--no-verify', 'fixture-backup'], array_slice($pushes[1]['args'], 0, 3));
      $this->assertSame($pushes[0]['args'][3], $pushes[1]['args'][4]);
      foreach ($pushes as $push) {
        $this->assertSame(['push.followTags=false'], $push['configuration']);
        $this->assertSame($transport ?: 'ssh -o ServerAliveInterval=15 -o ServerAliveCountMax=4', $push['ssh']);
        $this->assertNotContains('--force', $push['args']);
      }
      $this->assertContains(['fetch', '--no-tags', 'fixture-origin', 'refs/heads/main'], array_column($calls(), 'args'));
    }, $transport);
  }

  public function test_a_backup_failure_can_resume_without_repeating_the_primary_push(): void
  {
    $this->fixture('backup-retry', function ($run, $calls) {
      $this->assertFalse($run()->isSuccessful());
      $this->assertTrue($run()->isSuccessful());
      $pushes = array_values(array_filter($calls(), fn ($call) => $call['args'][0] === 'push'));
      $this->assertCount(3, $pushes);
      $this->assertSame('fixture-origin', $pushes[0]['args'][1]);
      $this->assertSame('fixture-backup', $pushes[1]['args'][2]);
      $this->assertSame('fixture-backup', $pushes[2]['args'][2]);
    });
  }

  public function test_matching_remote_refs_do_not_start_any_push_or_duplicate_hook(): void
  {
    $this->fixture('complete', function ($run, $calls) {
      $this->assertTrue($run()->isSuccessful());
      $this->assertSame([], array_values(array_filter($calls(), fn ($call) => $call['args'][0] === 'push')));
      $this->assertCount(4, array_filter($calls(), fn ($call) => $call['args'][0] === 'ls-remote'));
    });
  }

  public static function unsafeReleases(): array
  {
    return array_map(fn ($value) => [$value], ['feature-branch', 'dirty', 'lightweight', 'unintegrated', 'tag-conflict', 'read-failure', 'primary-failure', 'primary-mismatch', 'local-change', 'dirty-after-primary']);
  }

  #[DataProvider('unsafeReleases')]
  public function test_invalid_or_unverified_primary_releases_never_reach_backup(string $scenario): void
  {
    $this->fixture($scenario, function ($run, $calls) {
      $this->assertFalse($run()->isSuccessful());
      foreach ($calls() as $call) {
        if ($call['args'][0] === 'push') {
          $this->assertNotContains('fixture-backup', $call['args']);
        }
      }
    });
  }

  private function fixture(string $scenario, callable $assertions, string|false $transport = false, string $timeout = '900'): void
  {
    $directory = sys_get_temp_dir().'/cms-release-fixture-'.bin2hex(random_bytes(6));
    mkdir($directory);
    $git = <<<'GIT'
#!/usr/bin/env php
<?php
$args = array_slice($argv, 1);
$configuration = [];
while (($args[0] ?? '') === '-c') {
  array_shift($args);
  $configuration[] = array_shift($args);
}
$sha = str_repeat('a', 40);
$scenario = getenv('CMS_TEST_SCENARIO');
$statePath = getenv('CMS_TEST_GIT_STATE');
$state = is_file($statePath) ? json_decode(file_get_contents($statePath), true) : ['primary' => $scenario === 'complete', 'backup' => $scenario === 'complete', 'backup_attempts' => 0];
file_put_contents(getenv('CMS_TEST_GIT_LOG'), json_encode(['args' => $args, 'configuration' => $configuration, 'ssh' => getenv('GIT_SSH_COMMAND')])."\n", FILE_APPEND);
switch ($args[0]) {
  case 'symbolic-ref': echo $scenario === 'feature-branch' ? "codex/fixture\n" : "main\n"; break;
  case 'diff': exit($scenario === 'dirty' || ($scenario === 'dirty-after-primary' && $state['primary']) ? 1 : 0);
  case 'cat-file': echo $scenario === 'lightweight' ? "commit\n" : "tag\n"; break;
  case 'merge-base': exit($scenario === 'unintegrated' ? 1 : 0);
  case 'rev-parse': echo (str_starts_with(end($args), 'refs/tags/') ? str_repeat('c', 40) : ($scenario === 'local-change' && $state['primary'] ? str_repeat('d', 40) : $sha))."\n"; break;
  case 'rev-list': echo $sha."\n"; break;
  case 'ls-remote':
    if ($scenario === 'read-failure') exit(2);
    $current = $state[$args[1] === 'fixture-origin' ? 'primary' : 'backup'];
    foreach (array_slice($args, 2) as $ref) {
      if ($ref === 'refs/heads/main') {
        echo ($current ? $sha : str_repeat('b', 40))."\t".$ref."\n";
      } elseif ($current) {
        echo (str_ends_with($ref, '^{}') ? $sha : str_repeat('c', 40))."\t".$ref."\n";
      } elseif ($scenario === 'tag-conflict' && !str_ends_with($ref, '^{}')) {
        echo str_repeat('d', 40)."\t".$ref."\n";
      }
    }
    break;
  case 'push':
    $backup = in_array('fixture-backup', $args, true);
    if (!$backup && $scenario === 'primary-failure') exit(1);
    if ($backup) {
      $state['backup_attempts']++;
      if ($scenario === 'backup-retry' && $state['backup_attempts'] === 1) {
        file_put_contents($statePath, json_encode($state));
        exit(1);
      }
      $state['backup'] = true;
    } elseif ($scenario !== 'primary-mismatch') {
      $state['primary'] = true;
    }
    file_put_contents($statePath, json_encode($state));
    break;
}
GIT;
    // This synthetic Git executable uses only PHP core/JSON. Keep real release
    // entrypoints on the normal runtime; avoid loading extensions per fake call.
    file_put_contents($directory.'/git.php', substr($git, strpos($git, '<?php')));
    file_put_contents($directory.'/git', "#!/bin/sh\nexec ".escapeshellarg(PHP_BINARY).' -n '.escapeshellarg($directory.'/git.php').' "$@"'."\n");
    chmod($directory.'/git', 0755);
    $log = $directory.'/calls';
    $run = function () use ($directory, $scenario, $transport, $log, $timeout) {
      $process = new Process([PHP_BINARY, dirname(__DIR__, 2).'/scripts/release/push.php'], dirname(__DIR__, 2), [
        'PATH' => $directory.PATH_SEPARATOR.getenv('PATH'), 'GIT_SSH_COMMAND' => $transport, 'GIT_SSH' => false,
        'CMS_TEST_SCENARIO' => $scenario, 'CMS_TEST_GIT_STATE' => $directory.'/state', 'CMS_TEST_GIT_LOG' => $log,
        'WEBBLOCKS_RELEASE_PRIMARY_REMOTE' => 'fixture-origin', 'WEBBLOCKS_RELEASE_BACKUP_REMOTE' => 'fixture-backup',
        'WEBBLOCKS_RELEASE_PUSH_TIMEOUT' => $timeout,
      ], timeout: 10);
      $process->run();

      return $process;
    };
    try {
      $assertions($run, fn () => is_file($log) ? array_map(fn ($line) => json_decode($line, true), file($log, FILE_IGNORE_NEW_LINES)) : []);
    } finally {
      foreach ([$directory.'/git', $directory.'/git.php', $directory.'/state', $log] as $path) {
        if (is_file($path)) {
          unlink($path);
        }
      }
      rmdir($directory);
    }
  }
}
