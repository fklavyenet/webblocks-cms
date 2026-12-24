<?php

namespace WebBlocks\Cms\Tests\Feature;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use WebBlocks\Cms\Models\SystemBackup;
use WebBlocks\Cms\Models\SystemUpdateRun;
use WebBlocks\Cms\Support\System\Updates\CmsPackageRollback;
use WebBlocks\Cms\Support\System\Updates\CmsPublisherArtifact;
use WebBlocks\Cms\Support\System\Updates\CmsPublisherComposerPlan;
use WebBlocks\Cms\Support\System\Updates\CmsUpdateExtractor;
use WebBlocks\Cms\Support\System\Updates\DependencyAuditResult;
use WebBlocks\Cms\Support\System\Updates\DependencySecurityAudit;
use WebBlocks\Cms\Support\System\Updates\DependencySecurityContext;
use WebBlocks\Cms\Support\System\Updates\UpdateCommandRunner;
use WebBlocks\Cms\Support\Updates\Client\Contracts\ApplyStrategy;
use WebBlocks\Cms\Support\Updates\Client\Contracts\BackupManager;
use WebBlocks\Cms\Support\Updates\Client\Contracts\PostApplyRunner;
use WebBlocks\Cms\Support\Updates\Client\Updates\SystemUpdater;
use WebBlocks\Cms\Support\Updates\Client\Updates\UpdateException;
use WebBlocks\Cms\Tests\TestCase;
use ZipArchive;

final class CmsPublisherPackageApplyTest extends TestCase
{
  private const PACKAGE = CmsPublisherComposerPlan::PACKAGE;

  private string $temporary;

  private string $host;

  private string $base;

  private string $commit = '1234567890abcdef1234567890abcdef12345678';

  protected function setUp(): void
  {
    parent::setUp();
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
    $this->base = base_path();
    $this->temporary = sys_get_temp_dir().'/cms-publisher-package-'.Str::uuid();
    $this->host = $this->temporary.'/host';
    File::ensureDirectoryExists($this->host);
    $peer = $this->zip('other/peer', '1.0.0', []);
    $previous = $this->zip(self::PACKAGE, '1.0.0', ['other/peer' => '^1']);
    $this->writeJsonFile($this->host.'/composer.json', [
      'name' => 'tests/host',
      'require' => [self::PACKAGE => '1.0.0'],
      'repositories' => [
        ['packagist.org' => false],
        ['type' => 'package', 'package' => $this->package(self::PACKAGE, '1.0.0', ['other/peer' => '^1'], 'file://'.$previous)],
        ['type' => 'package', 'package' => $this->package('other/peer', '1.0.0', [], 'file://'.$peer)],
      ],
    ]);
    $this->composer($this->host, ['update', '--no-audit']);
    $this->app->setBasePath(realpath($this->host));
    $this->app->useStoragePath($this->temporary.'/storage');
    config([
      'publisher-client.apply.target_path' => realpath($this->host).'/vendor/'.self::PACKAGE,
      'publisher-client.channel' => 'test',
      'publisher-client.server_url' => 'https://publisher.example.test',
    ]);
    File::ensureDirectoryExists($this->host.'/bootstrap/cache');
    File::ensureDirectoryExists($this->host.'/public/cms');
    File::put($this->host.'/bootstrap/cache/health.php', 'old-cache');
    File::put($this->host.'/public/cms/asset.css', 'old-asset');
    // These are offline synthetic Composer packages with no advisory service.
    // Parser/tool/network behavior is exercised separately, not fabricated here.
    $this->mock(DependencySecurityAudit::class)
      ->shouldReceive('check')->andReturnUsing(function () {
        app(DependencySecurityContext::class)->toolHash = hash_file('sha256', app(UpdateCommandRunner::class)->composerEntryPath());

        return new DependencyAuditResult([], [], gmdate('c'), '2.11.4');
      });
  }

  protected function tearDown(): void
  {
    if (isset($this->temporary)) {
      $this->app->setBasePath($this->base);
      File::deleteDirectory($this->temporary);
    }
    parent::tearDown();
  }

  public function test_verified_local_candidate_keeps_peers_and_reinstalls_at_the_same_commit(): void
  {
    $before = $this->lock()['packages'][1];
    $archive = $this->zip(self::PACKAGE, '1.0.1', ['other/peer' => '^1'], $this->commit);
    $reported = $this->offer($archive, true);
    $this->mock(PostApplyRunner::class)->expects('run')->once();
    $result = app(SystemUpdater::class)->run();
    $this->assertSame('success', $result->status);
    $this->assertSame([true], $reported->health);

    $root = json_decode(File::get($this->host.'/composer.json'), true);
    $this->assertSame('1.0.1', $root['require'][self::PACKAGE]);
    $lock = $this->lock();
    $this->assertSame($before, $lock['packages'][1]);
    $cms = $lock['packages'][0];
    $this->assertSame($this->commit, $cms['source']['reference']);
    $this->assertSame($this->commit, $cms['dist']['reference']);
    $this->assertSame('https://publisher.example.test/test-downloads/123', $cms['dist']['url']);
    $this->assertSame(sha1_file($archive), $cms['dist']['shasum']);
    $this->assertRuntime($this->host, $cms);

    $fresh = $this->temporary.'/fresh';
    File::ensureDirectoryExists($fresh);
    File::copy($this->host.'/composer.json', $fresh.'/composer.json');
    File::copy($this->host.'/composer.lock', $fresh.'/composer.lock');
    // Seed Composer's isolated dist cache with the same authorized download.
    // Keep both root documents byte-for-byte intact for the fresh install.
    $cache = $this->temporary.'/composer-cache/files/'.self::PACKAGE;
    File::ensureDirectoryExists($cache);
    File::copy($archive, $cache.'/'.sha1($cms['dist']['url']).'.zip');
    $this->composer($fresh, ['install']);
    $this->assertRuntime($fresh, $cms);
  }

  public function test_incompatible_locked_dependency_leaves_files_byte_identical(): void
  {
    $before = $this->hostFiles();
    [$staged] = $this->stage(['other/peer' => '^2']);
    $output = [];
    try {
      app(ApplyStrategy::class)->prepare($staged, $output);
      $this->fail('Incompatible locked dependency was accepted.');
    } catch (UpdateException $exception) {
      $this->assertStringContainsString('incompatible', $exception->userMessage());
      $this->assertStringContainsString('other/peer', implode("\n", $output));
    }
    $this->assertSame($before, $this->hostFiles());
  }

  public function test_unsatisfiable_candidate_stops_before_backup_or_maintenance(): void
  {
    $before = $this->hostFiles();
    $archive = $this->zip(self::PACKAGE, '1.0.1', ['other/peer' => '^2'], $this->commit);
    $this->offer($archive, false);
    config(['publisher-client.apply.prepare_before_backup' => true, 'publisher-client.apply.maintenance_mode' => true]);
    $this->mock(BackupManager::class, function ($mock): void {
      $mock->shouldNotReceive('create');
      $mock->shouldNotReceive('restore');
    });
    $this->mock(PostApplyRunner::class)->shouldNotReceive('run');
    try {
      app(SystemUpdater::class)->run();
      $this->fail('An unsatisfiable update reached application.');
    } catch (UpdateException) {
      $this->assertSame($before, $this->hostFiles());
    }
    $run = SystemUpdateRun::latest('id')->firstOrFail();
    $this->assertSame('failed', $run->status);
    $this->assertStringContainsString('other/peer', $run->output);
    $this->assertStringNotContainsString('backup restored', $run->output);
    $this->assertFalse(File::exists($this->host.'/storage/framework/maintenance.php'));
  }

  public function test_stale_prepared_lock_is_refused_before_backup(): void
  {
    [$staged] = $this->stage(['other/peer' => '^1']);
    $output = [];
    app(ApplyStrategy::class)->prepare($staged, $output);
    File::append($this->host.'/composer.lock', "\n");
    $before = $this->hostFiles();
    $count = SystemBackup::count();
    try {
      app(BackupManager::class)->create('Stale plan fixture');
      $this->fail('A stale plan created a database backup.');
    } catch (UpdateException $exception) {
      $this->assertStringContainsString('Composer files changed', $exception->getMessage());
    }
    $this->assertSame($count, SystemBackup::count());
    $this->assertSame($before, $this->hostFiles());
  }

  public function test_stable_lock_uses_public_distribution_for_the_immutable_source_commit(): void
  {
    config(['publisher-client.channel' => 'stable']);
    [$staged] = $this->stage(['other/peer' => '^1']);
    $strategy = app(ApplyStrategy::class);
    $output = [];
    $strategy->prepare($staged, $output);
    $strategy->apply($staged);
    $strategy->commit();
    app(CmsPackageRollback::class)->commit();

    $cms = $this->lock()['packages'][0];
    $this->assertSame('https://api.github.com/repos/fklavyenet/webblocks-cms/zipball/'.$this->commit, $cms['dist']['url']);
    $this->assertSame($this->commit, $cms['source']['reference']);
    $this->assertSame($this->commit, $cms['dist']['reference']);
    $this->assertRuntime($this->host, $cms);
  }

  public function test_failed_health_check_restores_the_package_and_host_files(): void
  {
    $before = $this->hostFiles();
    $archive = $this->zip(self::PACKAGE, '1.0.1', ['other/peer' => '^1'], $this->commit);
    $reported = $this->offer($archive, false);
    $this->mock(PostApplyRunner::class)->expects('run')->once()->andReturnUsing(function (): never {
      Schema::create('fixture_candidate_table', fn ($table) => $table->id());
      File::put($this->host.'/bootstrap/cache/health.php', 'new-cache');
      File::put($this->host.'/public/cms/asset.css', 'new-asset');
      File::put($this->host.'/public/cms/candidate.css', 'new-file');
      throw new UpdateException('Fixture failed its final health check.');
    });
    try {
      app(SystemUpdater::class)->run();
      $this->fail('An unhealthy update was reported as successful.');
    } catch (UpdateException $exception) {
      $this->assertSame('Fixture failed its final health check.', $exception->userMessage());
    }

    $this->assertSame($before, $this->hostFiles());
    $this->assertFalse(Schema::hasTable('fixture_candidate_table'));
    $this->assertSame([false], $reported->health);
  }

  public function test_required_framework_upgrade_is_planned_without_changing_host_ranges_or_other_packages(): void
  {
    $this->installFrameworkFixture();
    $before = $this->hostFiles();
    $manifest = json_decode(File::get($this->host.'/composer.json'), true);
    $peer = collect($this->lock()['packages'])->firstWhere('name', 'other/peer');
    [$staged] = $this->stage(['other/peer' => '^1', 'laravel/framework' => '^13.46']);
    $strategy = app(ApplyStrategy::class);
    $output = [];
    $strategy->prepare($staged, $output);
    $this->assertSame($before, $this->hostFiles(), 'Dependency planning must not mutate the host.');
    $strategy->apply($staged);
    $strategy->commit();
    $after = json_decode(File::get($this->host.'/composer.json'), true);
    $manifest['require'][self::PACKAGE] = '1.0.1';
    $this->assertSame($manifest, $after);
    $this->assertSame('13.46.0', collect($this->lock()['packages'])->firstWhere('name', 'laravel/framework')['version']);
    $this->assertSame('1.1.0', collect($this->lock()['packages'])->firstWhere('name', 'other/runtime')['version']);
    $this->assertSame($peer, collect($this->lock()['packages'])->firstWhere('name', 'other/peer'));
    $this->assertRuntime($this->host, collect($this->lock()['packages'])->firstWhere('name', self::PACKAGE));
  }

  public function test_framework_resolution_retains_a_renamed_repository_record_for_unchanged_code(): void
  {
    $this->installFrameworkFixture(metadataRefresh: true);
    $before = collect($this->lock()['packages'])->firstWhere('name', 'other/stable');
    [$staged] = $this->stage(['other/peer' => '^1', 'laravel/framework' => '^13.46']);
    $probe = $this->temporary.'/resolution-probe';
    File::ensureDirectoryExists($probe);
    $plan = new CmsPublisherComposerPlan(realpath($this->host), $staged, '1.0.1', app(CmsPublisherArtifact::class));
    File::put($probe.'/composer.json', $plan->resolutionManifest());
    File::put($probe.'/composer.lock', $plan->localLock);
    $this->composer($probe, $plan->resolutionArguments());
    $resolved = json_decode(File::get($probe.'/composer.lock'), true);
    $canonical = collect($resolved['packages'])->firstWhere('name', 'other/stable');
    $this->assertSame('https://canonical.example.test/stable.git', $canonical['source']['url']);
    $this->assertSame($before['source']['reference'], $canonical['source']['reference']);
    $strategy = app(ApplyStrategy::class);
    $output = [];
    $strategy->prepare($staged, $output);
    $strategy->apply($staged);
    $strategy->commit();
    $this->assertSame($before, collect($this->lock()['packages'])->firstWhere('name', 'other/stable'));
    $installed = json_decode(File::get($this->host.'/vendor/composer/installed.json'), true);
    $this->assertSame($before['source'], collect($installed['packages'])->firstWhere('name', 'other/stable')['source']);
  }

  public function test_exact_host_framework_pin_is_refused_before_any_host_change(): void
  {
    $this->installFrameworkFixture(pinned: true);
    $before = $this->hostFiles();
    [$staged] = $this->stage(['other/peer' => '^1', 'laravel/framework' => '^13.46']);
    $output = [];
    try {
      app(ApplyStrategy::class)->prepare($staged, $output);
      $this->fail('A host framework pin was silently widened.');
    } catch (UpdateException) {
      $this->assertSame($before, $this->hostFiles());
    }
  }

  public function test_unwritable_dependency_is_reported_before_host_files_change(): void
  {
    $this->installFrameworkFixture();
    $path = $this->host.'/vendor/laravel/framework/composer.json';
    chmod($path, 0444);
    if (is_writable($path)) {
      chmod($path, 0644);
      $this->markTestSkipped('This runtime does not enforce the fixture file permissions.');
    }
    $before = $this->hostFiles();
    [$staged] = $this->stage(['other/peer' => '^1', 'laravel/framework' => '^13.46']);
    $output = [];
    try {
      app(ApplyStrategy::class)->prepare($staged, $output);
      $this->fail('An unwritable dependency was accepted.');
    } catch (UpdateException $exception) {
      $this->assertStringContainsString('hosting administrator', $exception->userMessage());
      $this->assertSame($before, $this->hostFiles());
    } finally {
      chmod($path, 0644);
    }
  }

  public function test_failed_framework_update_restores_all_dependencies_and_database_checkpoint(): void
  {
    $this->installFrameworkFixture();
    $before = $this->hostFiles();
    $archive = $this->zip(self::PACKAGE, '1.0.1', ['other/peer' => '^1', 'laravel/framework' => '^13.46'], $this->commit);
    $this->offer($archive, false);
    $this->mock(PostApplyRunner::class)->expects('run')->once()->andReturnUsing(function (): never {
      $this->assertSame('13.46.0', collect($this->lock()['packages'])->firstWhere('name', 'laravel/framework')['version']);
      Schema::create('fixture_framework_update', fn ($table) => $table->id());
      throw new UpdateException('Fixture rejected the framework checkpoint.');
    });
    try {
      app(SystemUpdater::class)->run();
      $this->fail('A failed framework update was accepted.');
    } catch (UpdateException $exception) {
      $this->assertSame('Fixture rejected the framework checkpoint.', $exception->userMessage());
    }
    $this->assertSame($before, $this->hostFiles());
    $this->assertFalse(Schema::hasTable('fixture_framework_update'));
  }

  private function installFrameworkFixture(bool $pinned = false, bool $metadataRefresh = false): void
  {
    $root = json_decode(File::get($this->host.'/composer.json'));
    $root->require->{'laravel/framework'} = $pinned ? '13.11.2' : '^13.8';
    $packages = [];
    foreach ([['laravel/framework', '13.11.2', ['other/runtime' => '^1']], ['laravel/framework', '13.46.0', ['other/runtime' => '^1.1']],
      ['other/runtime', '1.0.0', []], ['other/runtime', '1.1.0', []]] as [$name, $version, $require]) {
      if ($metadataRefresh && $name === 'laravel/framework') {
        $require['other/stable'] = '^1';
      }
      $archive = $this->zip($name, $version, $require);
      $packages[] = $this->package($name, $version, $require, 'file://'.$archive);
    }
    if ($metadataRefresh) {
      $archive = $this->zip('other/stable', '1.0.0', []);
      $package = $this->package('other/stable', '1.0.0', [], 'file://'.$archive);
      $package['source'] = ['type' => 'git', 'url' => 'https://old.example.test/stable.git', 'reference' => str_repeat('a', 40)];
      $packages[] = $package;
    }
    $root->repositories[] = ['type' => 'package', 'package' => $packages];
    $this->writeJsonFile($this->host.'/composer.json', (array) $root);
    $this->composer($this->host, ['update', '--with=laravel/framework:13.11.2', '--with-dependencies', '--no-audit']);
    if ($metadataRefresh) {
      $root->repositories[array_key_last($root->repositories)]['package'][array_key_last($packages)]['source']['url'] = 'https://canonical.example.test/stable.git';
      $this->writeJsonFile($this->host.'/composer.json', (array) $root);
    }
  }

  private function offer(string $archive, bool $healthy): object
  {
    $keys = sodium_crypto_sign_keypair();
    $digest = hash_file('sha256', $archive);
    $proof = base64_encode(random_bytes(90));
    $reported = (object) ['health' => []];
    config([
      'publisher-client.version.source' => '1.0.0',
      'publisher-client.signature.public_key' => base64_encode(sodium_crypto_sign_publickey($keys)),
      'publisher-client.apply.maintenance_mode' => false,
      'publisher-client.backup.enabled' => true,
      'webblocks-updates.test.console_url' => 'https://console.example.test',
      'webblocks-updates.test.installation_id' => (string) Str::uuid(),
      'webblocks-updates.test.installation_key' => str_repeat('A', 43),
    ]);
    Http::preventStrayRequests();
    Http::fake([
      'https://console.example.test/api/v1/publisher-test/authorize-check' => Http::response(['ok' => true, 'authorization' => 'isolated-check']),
      'https://console.example.test/api/v1/publisher-test/authorize-download' => Http::response(['ok' => true, 'authorization' => 'isolated-download']),
      'https://publisher.example.test/api/updates/latest*' => Http::response(['api_version' => '1', 'data' => [
        'product' => 'webblocks-cms', 'channel' => 'test', 'version' => '1.0.1',
        'artifact_url' => 'https://publisher.example.test/test-downloads/123',
        'checksum_sha256' => $digest,
        'signature' => base64_encode(sodium_crypto_sign_detached($digest, sodium_crypto_sign_secretkey($keys))),
      ]]),
      'https://publisher.example.test/test-downloads/123' => Http::response(File::get($archive), 200, ['X-Publisher-Pilot-Receipt' => $proof]),
      'https://publisher.example.test/api/updates/test/releases/123/receipt' => function ($request) use ($digest, $proof, $healthy, $reported) {
        $this->assertTrue($request->hasHeader('Authorization', 'Bearer isolated-download'));
        $this->assertTrue($request->hasHeader('X-Publisher-Pilot-Receipt', $proof));
        $this->assertSame($digest, $request['checksum_sha256']);
        $this->assertSame('1.0.1', $request['version']);
        $this->assertSame($healthy, $request['healthy']);
        $reported->health[] = $request['healthy'];

        return Http::response(['data' => ['release_id' => 123, 'healthy' => $healthy]], 201);
      },
    ]);

    return $reported;
  }

  #[DataProvider('dependencyChanges')]
  public function test_generic_resolution_updates_required_shared_dependencies_without_a_framework_change(string $name, string $old, string $new, string $mode): void
  {
    $this->installFrameworkFixture();
    $root = json_decode(File::get($this->host.'/composer.json'));
    $packages = [];
    foreach ([$old, $new] as $version) {
      $archive = $this->zip($name, $version, []);
      $packages[] = $this->package($name, $version, [], 'file://'.$archive);
    }
    if ($mode === 'transitive') {
      $archive = $this->zip('other/bridge', '1.0.0', [$name => '>='.$new]);
      $packages[] = $this->package('other/bridge', '1.0.0', [$name => '>='.$new], 'file://'.$archive);
    }
    // This package is also a direct host requirement. Its range must survive.
    $root->require->{$name} = '^'.explode('.', $old)[0];
    $root->repositories[] = ['type' => 'package', 'package' => $packages];
    $this->writeJsonFile($this->host.'/composer.json', (array) $root);
    $this->composer($this->host, ['update', '--with='.$name.':'.$old, '--with-dependencies', '--no-audit']);
    $framework = collect($this->lock()['packages'])->firstWhere('name', 'laravel/framework');
    $peer = collect($this->lock()['packages'])->firstWhere('name', 'other/peer');
    $requirements = ['other/peer' => '^1', 'laravel/framework' => '^13'];
    if ($mode === 'require') {
    $requirements[$name] = '>='.$new;
    }
    if ($mode === 'transitive') {
    $requirements['other/bridge'] = '^1';
    }
    [$staged] = $this->stage($requirements, $mode === 'conflict' ? [$name => '<'.$new] : []);
    $before = $this->hostFiles();
    $strategy = app(ApplyStrategy::class);
    $output = [];
    $strategy->prepare($staged, $output);
    $this->assertSame($before, $this->hostFiles());
    $strategy->apply($staged);
    $strategy->commit();
    $lock = collect($this->lock()['packages']);
    $this->assertSame($new, $lock->firstWhere('name', $name)['version']);
    $this->assertSame($framework, $lock->firstWhere('name', 'laravel/framework'));
    $this->assertSame($peer, $lock->firstWhere('name', 'other/peer'));
    $afterRoot = json_decode(File::get($this->host.'/composer.json'), true);
    $expectedRoot = json_decode(json_encode($root), true);
    $expectedRoot['require'][self::PACKAGE] = '1.0.1';
    $this->assertSame($expectedRoot, $afterRoot);
  }

  public static function dependencyChanges(): array
  {
    return [
      'CommonMark security conflict' => ['league/commonmark', '2.10.12', '2.11.1', 'conflict'],
      'generic direct dependency' => ['other/parser', '1.0.0', '1.1.0', 'require'],
      'generic transitive dependency' => ['other/parser', '1.0.0', '1.1.0', 'transitive'],
    ];
  }

  private function stage(array $requirements, array $conflicts = []): array
  {
    $archive = $this->zip(self::PACKAGE, '1.0.1', $requirements, $this->commit, $conflicts);
    app(CmsPublisherArtifact::class)->start('https://publisher.example.test/test-downloads/123');
    $staged = app(CmsUpdateExtractor::class)->extract($archive, $this->temporary.'/extracted');

    return [$staged, $archive];
  }

  private function zip(string $name, string $version, array $requirements, ?string $commit = null, array $conflicts = []): string
  {
    $path = $this->temporary.'/'.str_replace('/', '-', $name).'-'.$version.'.zip';
    $archive = new ZipArchive;
    $this->assertTrue($archive->open($path, ZipArchive::CREATE));
    $manifest = $this->package($name, $version, $requirements);
    if ($conflicts !== []) {
    $manifest['conflict'] = (object) $conflicts;
    }
    $archive->addFromString('composer.json', json_encode($manifest, JSON_THROW_ON_ERROR));
    $archive->addFromString('LICENSE', 'MIT');
    $archive->addFromString('src/Support/WebBlocks.php', "<?php namespace WebBlocks\\Cms\\Support; class WebBlocks { public const VERSION = '$version'; }");
    if ($commit !== null) {
      $archive->setArchiveComment(json_encode(['product' => 'webblocks-cms', 'source_commit' => $commit], JSON_THROW_ON_ERROR));
    }
    $this->assertTrue($archive->close());

    return $path;
  }

  private function package(string $name, string $version, array $requirements, ?string $url = null): array
  {
    $data = ['name' => $name, 'version' => $version, 'type' => 'library', 'license' => 'MIT', 'require' => (object) $requirements];
    if ($name === self::PACKAGE) {
      $data['autoload'] = ['psr-4' => ['WebBlocks\\Cms\\' => 'src/']];
    }
    if ($url !== null) {
      $data['dist'] = ['type' => 'zip', 'url' => $url, 'reference' => 'previous'];
    }

    return $data;
  }

  private function writeJsonFile(string $path, array $document): void
  {
    File::put($path, json_encode($document, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));
  }

  private function lock(): array
  {
    return json_decode(File::get($this->host.'/composer.lock'), true, flags: JSON_THROW_ON_ERROR);
  }

  private function composer(string $root, array $arguments): void
  {
    $runner = app(UpdateCommandRunner::class);
    $command = $runner->composerCommand([...$arguments, '--no-interaction', '--no-plugins', '--no-scripts']);
    $process = new Process($command, $root, [
      'COMPOSER_DISABLE_NETWORK' => '1',
      'COMPOSER_CACHE_DIR' => $this->temporary.'/composer-cache',
    ]);
    $process->mustRun();
  }

  private function assertRuntime(string $root, array $package): void
  {
    $installed = json_decode(File::get($root.'/vendor/composer/installed.json'), true, flags: JSON_THROW_ON_ERROR);
    $entry = collect($installed['packages'])->firstWhere('name', self::PACKAGE);
    $this->assertSame($package['version'], $entry['version']);
    $this->assertSame($package['source'], $entry['source']);
    $this->assertSame($package['dist'], $entry['dist']);
    $php = '$loader = require "vendor/autoload.php"; echo $loader->findFile("WebBlocks\\\\Cms\\\\Support\\\\WebBlocks")."\\n".Composer\\InstalledVersions::getReference("'.self::PACKAGE.'");';
    $process = new Process([PHP_BINARY, '-r', $php], $root);
    $process->mustRun();
    $this->assertStringContainsString('/fklavyenet/webblocks-cms/src/Support/WebBlocks.php', $process->getOutput());
    $this->assertStringEndsWith($this->commit, $process->getOutput());
  }

  private function hostFiles(): array
  {
    $files = [];
    foreach (File::allFiles($this->host, true) as $file) {
      $files[$file->getRelativePathname()] = hash_file('sha256', $file->getPathname());
    }
    ksort($files);

    return $files;
  }
}
