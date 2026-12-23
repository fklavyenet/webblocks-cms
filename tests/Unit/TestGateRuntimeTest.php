<?php

namespace WebBlocks\Cms\Tests\Unit;

use Illuminate\Filesystem\Filesystem;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

class TestGateRuntimeTest extends TestCase
{
  private string $root;

  protected function setUp(): void
  {
    parent::setUp();
    $this->root = sys_get_temp_dir().'/cms-test-gate-'.bin2hex(random_bytes(8));
    (new Filesystem)->makeDirectory($this->root.'/vendor/bin', 0755, true);
    $source = dirname(__DIR__, 2);
    $scripts = json_decode(file_get_contents($source.'/composer.json'), true, flags: JSON_THROW_ON_ERROR)['scripts'];
    file_put_contents($this->root.'/composer.json', json_encode(['name' => 'fixture/test-gate', 'scripts' => array_intersect_key($scripts, array_flip(['test', 'test:fail-fast']))], JSON_THROW_ON_ERROR));
    $this->writeExecutable('vendor/bin/phpunit', '#!/bin/sh'."\nexec ".escapeshellarg(PHP_BINARY).' '.escapeshellarg($source.'/vendor/bin/phpunit').' "$@"'."\n");
    $bootstrap = htmlspecialchars($source.'/vendor/autoload.php', ENT_XML1);
    file_put_contents($this->root.'/phpunit.xml.dist', <<<XML
<?xml version="1.0"?>
<phpunit bootstrap="{$bootstrap}" failOnWarning="true" failOnRisky="true" failOnDeprecation="true" failOnNotice="true" cacheResult="false">
  <testsuites><testsuite name="fixture"><file>GateFixtureTest.php</file></testsuite></testsuites>
</phpunit>
XML);
    file_put_contents($this->root.'/GateFixtureTest.php', <<<'FIXTURE'
<?php
use PHPUnit\Framework\TestCase;
class GateFixtureTest extends TestCase
{
  public function test_first(): void
  {
    switch (getenv('FIXTURE_DEFECT')) {
      case 'failure': $this->fail('Synthetic failure');
      case 'error': throw new LogicException('Synthetic error');
      case 'warning': trigger_error('Synthetic warning', E_USER_WARNING); break;
      case 'deprecation': trigger_error('Synthetic deprecation', E_USER_DEPRECATED); break;
      case 'notice': trigger_error('Synthetic notice', E_USER_NOTICE); break;
      case 'risky': return;
    }
    $this->assertTrue(true);
  }
  public function test_later(): void
  {
    file_put_contents(__DIR__.'/later-ran', 'yes');
    $this->assertTrue(true);
  }
}
FIXTURE);
  }

  protected function tearDown(): void
  {
    (new Filesystem)->deleteDirectory($this->root);
    parent::tearDown();
  }

  #[DataProvider('defects')]
  public function test_fail_fast_stops_on_each_fatal_issue(string $defect): void
  {
    $process = $this->process(['composer', 'test:fail-fast'], ['FIXTURE_DEFECT' => $defect]);
    $process->run();
    $this->assertNotSame(0, $process->getExitCode(), $process->getOutput().$process->getErrorOutput());
    $this->assertFileDoesNotExist($this->root.'/later-ran');
  }

  public static function defects(): array
  {
    return array_combine($values = ['failure', 'error', 'warning', 'risky', 'deprecation', 'notice'], array_map(fn ($value) => [$value], $values));
  }

  public function test_successful_fail_fast_runs_every_case(): void
  {
    $process = $this->process(['composer', 'test:fail-fast']);
    $process->mustRun();
    $this->assertFileExists($this->root.'/later-ran');
    $this->assertStringContainsString('OK (2 tests, 2 assertions)', $process->getOutput());
  }

  public function test_collect_all_command_still_runs_after_failure(): void
  {
    $process = $this->process(['composer', 'test'], ['FIXTURE_DEFECT' => 'failure']);
    $process->run();
    $this->assertNotSame(0, $process->getExitCode());
    $this->assertFileExists($this->root.'/later-ran');
  }

  #[DataProvider('cheapGateFailures')]
  public function test_pre_push_rejects_bad_metadata_before_starting_tests(string $gate): void
  {
    $this->prepareHook();
    file_put_contents($this->root.($gate === 'docs' ? '/tests/Support/check-docs.php' : '/docs/tools/inventory-snapshot.php'), '<?php exit(1);');
    $process = $this->hookProcess();
    $process->run();
    $this->assertSame(1, $process->getExitCode(), $process->getOutput().$process->getErrorOutput());
    $this->assertStringNotContainsString('pre-push: phpunit', $process->getOutput());
    $this->assertFileDoesNotExist($this->root.'/later-ran');
  }

  public static function cheapGateFailures(): array
  {
    return ['product metadata' => ['docs'], 'documentation snapshot' => ['snapshot']];
  }

  #[DataProvider('runners')]
  public function test_pre_push_keeps_runner_selection_and_stops_after_first_failure(string $runner): void
  {
    $this->prepareHook();
    if ($runner === 'pest') {
      copy($this->root.'/vendor/bin/phpunit', $this->root.'/vendor/bin/pest');
      chmod($this->root.'/vendor/bin/pest', 0755);
    }
    $process = $this->hookProcess(['FIXTURE_DEFECT' => 'failure']);
    $process->run();
    $this->assertNotSame(0, $process->getExitCode());
    $this->assertStringContainsString('pre-push: '.$runner, $process->getOutput());
    $this->assertStringNotContainsString('pre-push: all gates passed', $process->getOutput());
    $this->assertFileDoesNotExist($this->root.'/later-ran');
  }

  public static function runners(): array
  {
    return ['PHPUnit' => ['phpunit'], 'Pest preference' => ['pest']];
  }

  private function prepareHook(): void
  {
    $this->process(['git', 'init', '--quiet'])->mustRun();
    (new Filesystem)->makeDirectory($this->root.'/tests/Support', 0755, true);
    (new Filesystem)->makeDirectory($this->root.'/docs/tools', 0755, true);
    (new Filesystem)->makeDirectory($this->root.'/bin', 0755, true);
    foreach (['check-node-dependencies.php', 'check-docs.php'] as $file) {
      file_put_contents($this->root.'/tests/Support/'.$file, '<?php exit(0);');
    }
    file_put_contents($this->root.'/docs/tools/inventory-snapshot.php', '<?php exit(0);');
    $this->writeExecutable('bin/composer', "#!/bin/sh\nexit 0\n");
  }

  private function hookProcess(array $environment = []): Process
  {
    return $this->process(['/bin/sh', dirname(__DIR__, 2).'/scripts/pre-push'], array_merge([
      'PATH' => $this->root.'/bin:'.getenv('PATH'),
      'WEBBLOCKS_CMS_DOCS_ROOT' => $this->root.'/docs',
    ], $environment));
  }

  private function writeExecutable(string $file, string $content): void
  {
    file_put_contents($this->root.'/'.$file, $content);
    chmod($this->root.'/'.$file, 0755);
  }

  private function process(array $command, array $environment = []): Process
  {
    foreach (array_keys(getenv()) as $key) {
      if (str_starts_with($key, 'GIT_')) {
        $environment[$key] = false;
      }
    }

    return new Process($command, $this->root, array_merge(['COMPOSER' => false, 'COMPOSER_NO_INTERACTION' => '1', 'FIXTURE_DEFECT' => false], $environment));
  }
}
