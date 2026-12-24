<?php

namespace WebBlocks\Cms\Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use WebBlocks\Cms\Support\System\Updates\DependencySecurityException;
use WebBlocks\Cms\Support\System\Updates\ManagedComposerTool;
use WebBlocks\Cms\Tests\TestCase;

class ManagedComposerToolTest extends TestCase
{
  private string $originalStorage;

  private string $directory;

  protected function setUp(): void
  {
    parent::setUp();
    $this->originalStorage = storage_path();
    $this->directory = sys_get_temp_dir().'/composer-preparation-'.Str::uuid();
    File::ensureDirectoryExists($this->directory);
    $this->app->useStoragePath($this->directory);
    Http::preventStrayRequests();
  }

  protected function tearDown(): void
  {
    $this->app->useStoragePath($this->originalStorage);
    File::deleteDirectory($this->directory);
    parent::tearDown();
  }

  public function test_a_supported_host_tool_is_preserved_without_network_or_replacement(): void
  {
    $host = $this->directory.'/host-composer';
    File::put($host, 'host tool');
    Process::fake(fn () => Process::result(output: 'Composer version 2.12.0 2027-01-01'));
    $this->assertSame($host, (new ManagedComposerTool)->resolve($host, PHP_BINARY));
    $this->assertSame('host tool', File::get($host));
    Http::assertNothingSent();
  }

  public function test_an_untrusted_download_is_never_executed_or_promoted(): void
  {
    Process::fake();
    Http::fake([ManagedComposerTool::URL => Http::response('<?php malicious();')]);
    try {
      (new ManagedComposerTool)->resolve(null, PHP_BINARY);
      $this->fail('Invalid distribution was accepted.');
    } catch (DependencySecurityException) {
      Process::assertNothingRan();
      $this->assertSame([], File::files(storage_path('app/private/system-updates/tools')));
    }
  }

  public function test_held_preparation_lease_refuses_without_fetching(): void
  {
    $directory = storage_path('app/private/system-updates/tools');
    $lock = Cache::lock('system-updates:composer-tool:'.hash('sha256', $directory), 120);
    $this->assertTrue($lock->get());
    try {
      $this->expectException(DependencySecurityException::class);
      (new ManagedComposerTool)->resolve(null, PHP_BINARY);
    } finally {
      Http::assertNothingSent();
      $lock->release();
    }
  }

  public function test_a_changed_selected_tool_is_refused_before_execution(): void
  {
    $host = $this->directory.'/host-composer';
    File::put($host, 'host tool');
    Process::fake(fn () => Process::result(output: 'Composer version 2.11.4'));
    $tool = new ManagedComposerTool;
    $tool->resolve($host, PHP_BINARY);
    File::put($host, 'changed tool');
    $this->expectException(DependencySecurityException::class);
    $tool->resolve($host, PHP_BINARY);
  }

  public function test_old_host_uses_verified_private_phar_and_fresh_resolver_reuses_it(): void
  {
    $fixture = getenv('WEBBLOCKS_TEST_COMPOSER_PHAR');
    if (! $fixture || ! is_file($fixture)) {
      $this->markTestSkipped('Provide the official pinned PHAR through WEBBLOCKS_TEST_COMPOSER_PHAR.');
    }
    $bytes = File::get($fixture);
    $this->assertSame(ManagedComposerTool::SHA256, hash('sha256', $bytes));
    $host = $this->directory.'/old-composer';
    File::put($host, 'old host');
    Process::fake(fn ($process) => Process::result(output: 'Composer version '.(in_array($host, $process->command, true) ? '2.9.5' : '2.11.4')));
    Http::fake([ManagedComposerTool::URL => Http::response($bytes)]);
    $path = (new ManagedComposerTool)->resolve($host, PHP_BINARY);
    $this->assertSame(storage_path('app/private/system-updates/tools/composer-2.11.4.phar'), $path);
    $this->assertSame(0600, fileperms($path) & 0777);
    $this->assertSame($path, (new ManagedComposerTool)->resolve(null, PHP_BINARY));
    Http::assertSentCount(1);
    $this->assertSame('old host', File::get($host));
  }
}
