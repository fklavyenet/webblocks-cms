<?php

/** Signed source preparation + immutable 1.169.5 updater, only in a marked disposable host. */
declare(strict_types=1);

use Composer\InstalledVersions;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use WebBlocks\Cms\Actions\System\StartCmsUpdateChain;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\PageRevision;
use WebBlocks\Cms\Models\SystemBackup;
use WebBlocks\Cms\Models\SystemUpdateRun;
use WebBlocks\Cms\Support\Installation\InstallationIdentityRepository;
use WebBlocks\Cms\Support\Pages\PageRevisionManager;
use WebBlocks\Cms\Support\System\Updates\CmsPublisherClientConfigurator;
use WebBlocks\Cms\Support\System\Updates\RunCmsUpdateChain;
use WebBlocks\Cms\Support\Updates\Client\Contracts\PostApplyRunner;
use WebBlocks\Cms\Support\Updates\Client\Updates\SystemUpdater;
use WebBlocks\Cms\Support\Updates\Client\Updates\UpdateServerClient;
use WebBlocks\Cms\Support\WebBlocks;
use WebBlocks\Cms\Tests\Support\LegacyInstallationSchema;

[$script, $consumer, $source, $mode] = array_pad($argv, 4, null);
if (! is_string($consumer) || ! is_file($consumer.'/.webblocks-consumer-fixture') || ! is_string($source)) {
  throw new RuntimeException('An explicit marked disposable consumer is required.');
}
require $consumer.'/vendor/autoload.php';
$panel = getenv('WEBBLOCKS_CMS_SOURCE_PANEL_PROBE') === '1';

if ($mode !== null) {
  try {
  $app = require $consumer.'/bootstrap/app.php';
  $app->make(Kernel::class)->bootstrap();
  $fixture = require $source.'/fixture.php';
  $read = static function (): array {
    $tables = ['wbcms_pages', 'wbcms_blocks', 'wbcms_page_translations', 'wbcms_page_slots',
      'wbcms_page_revisions', 'wbcms_shared_slot_revisions', 'wbcms_persistent_documents',
      'wbcms_persistent_nodes', 'wbcms_snapshot_text_translations', 'wbcms_revision_capture_events'];

    return array_map(static function ($table) {
      $query = DB::table($table);
      if ($table === 'wbcms_persistent_documents') {
        $query->whereNull('backup_restore_id')->whereNull('update_request_id');
      } elseif (in_array($table, ['wbcms_persistent_nodes', 'wbcms_snapshot_text_translations'], true)) {
        $query->whereIn('document_id', DB::table('wbcms_persistent_documents')->whereNull('backup_restore_id')->whereNull('update_request_id')->select('id'));
      }

      return $query->get()->map(static function ($row) use ($table): array {
        $row = (array) $row;
        if ($table === 'wbcms_page_revisions') {
          // The target adds an ordering field; full snapshot meaning is checked
          // independently rather than treating an additive schema as data loss.
          unset($row['revision_sequence']);
        }

        return $row;
      })->sort()->values()->all();
    }, $tables);
  };
  if ($mode === 'seed') {
    if (WebBlocks::version() !== '1.169.5') {
      throw new RuntimeException('The acceptance fixture must execute the real immutable 1.169.5 package.');
    }
    // The fresh schema represents an upgraded historical installation. Its
    // already-shipped migrations must not be replayed as if it were uninstalled.
    $batch = (int) DB::table('migrations')->max('batch') + 1;
    foreach (glob($source.'/historical/database/migrations/updates/*.php') ?: [] as $migration) {
      DB::table('migrations')->insertOrIgnore(['migration' => basename($migration, '.php'), 'batch' => $batch]);
    }
    $page = Page::query()->where('status', 'published')->firstOrFail();
    app(PageRevisionManager::class)->capture($page, source: 'system', event: 'dependency_fixture_one');
    $title = $page->title;
    $page->update(['title' => 'Dependency preservation fixture İ😀']);
    app(PageRevisionManager::class)->capture($page->fresh(), source: 'system', event: 'dependency_fixture_two');
    $page->update(['title' => $title]);
    $uuid = app(InstallationIdentityRepository::class)->id();
    require __DIR__.'/LegacyInstallationSchema.php';
    LegacyInstallationSchema::ensure();
    // Both historical and current authorities describe the same installation.
    // Provisioning a current schema can otherwise retain an unrelated legacy row.
    DB::table('wbcms_installations')->updateOrInsert(['id' => 1], ['installation_id' => $uuid, 'state' => 'bound', 'adopted_at' => now()]);
    DB::table('wbcms_system_settings')->where('key', 'telemetry.installation_id')->update(['value' => $uuid]);
    file_put_contents($source.'/preservation.bin', serialize([$uuid, $read(), PageRevision::query()->orderBy('id')->get()->map(fn ($r) => $r->snapshot)->all()]));
    exit(0);
  }
  $assertPreserved = static function () use ($source, $read): void {
    [$uuid, $rows, $snapshots] = unserialize(file_get_contents($source.'/preservation.bin'));
    // The successful old worker still has the old identity repository loaded,
    // even after target migrations retire that repository's table. Read the
    // preserved UUID through the target's scalar authority, then verify the
    // target repository separately in the fresh-process check.
    $currentUuid = DB::table('wbcms_system_settings')->where('key', 'telemetry.installation_id')->value('value') ?? app(InstallationIdentityRepository::class)->id();
    $canonical = static function ($value) use (&$canonical) {
      if (! is_array($value)) {
        return $value;
      }
      $value = array_map($canonical, $value);
      if (! array_is_list($value)) {
        ksort($value);
      }

      return $value;
    };
    if ($uuid !== $currentUuid || $rows !== $read()
      || $canonical($snapshots) !== $canonical(PageRevision::query()->orderBy('id')->get()->map(fn ($r) => $r->snapshot)->all())) {
      throw new RuntimeException('Preservation: identity='.($uuid === $currentUuid ? 'same' : 'different').', snapshots='.($snapshots === PageRevision::query()->orderBy('id')->get()->map(fn ($r) => $r->snapshot)->all() ? 'same' : 'different').'; changed row groups: '.implode(',', array_keys(array_filter($read(), static fn ($value, $key) => $value !== $rows[$key], ARRAY_FILTER_USE_BOTH))));
    }
  };
  if (in_array($mode, ['verify-bridge', 'verify-final'], true)) {
    if (WebBlocks::version() !== $fixture[$mode === 'verify-bridge' ? 'bridge' : 'future'] || version_compare(ltrim(InstalledVersions::getPrettyVersion('league/commonmark'), 'v'), '2.11.1', '<')) {
      throw new RuntimeException('The fresh process observed unexpected CMS/CommonMark versions.');
    }
    foreach (['wbcms_dependency_findings', 'wbcms_dependency_changes', 'wbcms_dependency_checks'] as $table) {
      if (Schema::hasTable($table) !== ($mode === 'verify-bridge')) {
        throw new RuntimeException('Legacy table lifetime is wrong at '.$mode.': '.$table);
      }
    }
    $assertPreserved();
    echo "Fresh process confirmed CMS/CommonMark versions and preserved UUID, content and full revision snapshots: $mode.\n";
    exit(0);
  }
  app(CmsPublisherClientConfigurator::class)->configure();
  $target = $mode === 'historical-reject' ? 'fix' : (str_starts_with($mode, 'bridge-') ? 'bridge' : 'future');
  $bytes = file_get_contents($source.'/'.$target.'.zip');
  $checksum = hash('sha256', $bytes);
  config(['publisher-client.signature.public_key' => $fixture['public'], 'publisher-client.telemetry.enabled' => false,
    'publisher-client.apply.maintenance_mode' => false]);
  Http::preventStrayRequests();
  Http::fake(['*/api/updates/latest*' => Http::response(['data' => ['version' => $fixture[$target],
    'artifact_url' => 'https://dependency.example.test/candidate.zip', 'checksum_sha256' => $checksum,
    'signature' => $fixture[$target.'_signature']]]),
    'https://dependency.example.test/candidate.zip' => Http::response($bytes)]);
  if ($mode === 'bridge-failure') {
    $delegate = app(PostApplyRunner::class);
    app()->instance(PostApplyRunner::class, new class($delegate) implements PostApplyRunner
    {
      public function __construct(private PostApplyRunner $delegate) {}

      public function run(string $directory, array &$output): void
      {
        $this->delegate->run($directory, $output);
        throw new RuntimeException('Synthetic failure after source preparation.');
      }
    });
  }
  $check = app(UpdateServerClient::class)->check();
  if (! $check->updateAvailable) {
    throw new RuntimeException('Fixture discovery: '.json_encode($check));
  }
  if ($panel && $mode === 'final-failure') {
    $operation = app(StartCmsUpdateChain::class)->execute(null, false);
    $success = app(RunCmsUpdateChain::class)->run($operation);
    $operation->refresh();
    if ($success || $operation->status !== 'restored' || $operation->last_verified_version !== $fixture['bridge'] || $app->isDownForMaintenance()) {
      throw new RuntimeException('Final-step panel recovery did not retain the preparation checkpoint: '.$operation->status);
    }
    foreach (['wbcms_dependency_findings', 'wbcms_dependency_changes', 'wbcms_dependency_checks'] as $table) {
      if (! Schema::hasTable($table)) {
        throw new RuntimeException('Final-step recovery lost the preparation history schema.');
      }
    }
    $assertPreserved();
    echo "Native panel final-step rollback retained the preparation checkpoint, schema and content.\n";
    exit(0);
  }
  $backups = SystemBackup::count();
  try {
    if ($panel) {
      $operation = app(StartCmsUpdateChain::class)->execute(null, false);
      if (! app(RunCmsUpdateChain::class)->run($operation)) {
        $operation->refresh();
        throw new RuntimeException('Panel chain failed: '.$operation->status.' '.$operation->summary.' '.SystemUpdateRun::latest('id')->value('output'));
      }
      $result = (object) ['status' => $operation->fresh()->status];
    } else {
      $result = app(SystemUpdater::class)->run();
    }
    if (! in_array($mode, ['bridge-apply', 'fixed-apply'], true) || ! in_array($result->status, ['success', 'success_with_warnings'], true)) {
      throw new RuntimeException('Expected refusal/recovery did not occur.');
    }
  } catch (Throwable $exception) {
    $run = SystemUpdateRun::latest('id')->first();
    if ($mode === 'historical-reject') {
      if (WebBlocks::version() !== '1.169.5' || ! str_contains($run?->output ?? '', 'missing its source revision')
        || SystemBackup::count() !== $backups) {
        throw $exception;
      }
      echo "Immutable 1.169.5 updater reproduced the published 1.169.6 missing-source-revision failure before backup.\n";
    } elseif ($mode !== 'bridge-failure' || ! str_contains($exception->getMessage(), 'Synthetic failure after source preparation.') || $run?->status !== 'restored') {
      fwrite(STDERR, ($run?->output ?? '').PHP_EOL);
      throw $exception;
    }
  }
  $assertPreserved();
  if ($app->isDownForMaintenance()) {
    throw new RuntimeException('A fully recovered fixture was left in maintenance.');
  }
  if ($mode !== 'historical-reject') {
    echo "Real immutable-engine source application/recovery and preservation passed: $mode.\n";
  }
  exit(0);
  } catch (Throwable $exception) {
    fwrite(STDERR, get_class($exception).': '.$exception->getMessage().PHP_EOL);
    exit(1);
  }
}

$files = new Filesystem;
$fixture = sys_get_temp_dir().'/cms-dependency-upgrade-'.bin2hex(random_bytes(6));
$files->makeDirectory($fixture, 0700);
try {
  $run = static function (array $command, array $env = []) use ($consumer): void {
    $process = new Process($command, $consumer, ['APP_ENV' => 'local'] + $env, timeout: 600);
    $process->mustRun();
    if (isset($command[1]) && $command[1] === __FILE__) {
    echo $process->getOutput();
    }
  };
  $composer = (new ExecutableFinder)->find('composer');
  if (! $composer) {
  throw new RuntimeException('Composer is required.');
  }
  $historical = $fixture.'/historical';
  $files->makeDirectory($historical);
  (new Process(['git', '-C', dirname(__DIR__, 2), 'archive', '--format=tar', '--output='.$fixture.'/historical.tar', 'v1.169.5']))->mustRun();
  (new Process(['tar', '-xf', $fixture.'/historical.tar', '-C', $historical]))->mustRun();
  preg_match("/const VERSION = '([^']+)'/", file_get_contents($source.'/src/Support/WebBlocks.php'), $match);
  $preparation = $source;
  if (version_compare($match[1], '1.169.8', '>')) {
    $preparation = $fixture.'/preparation';
    $files->makeDirectory($preparation);
    (new Process(['git', '-C', dirname(__DIR__, 2), 'archive', '--format=tar', '--output='.$fixture.'/preparation.tar', 'v1.169.8']))->mustRun();
    (new Process(['tar', '-xf', $fixture.'/preparation.tar', '-C', $preparation]))->mustRun();
  }
  $versions = ['historical' => '1.169.5', 'fix' => '1.169.6', 'bridge' => '1.169.8',
    'future' => version_compare($match[1], '1.169.8', '>') ? $match[1] : '1.169.9'];
  $packages = [];
  foreach ($versions as $label => $version) {
    $tree = $label === 'historical' ? $historical : ($label === 'bridge' ? $preparation : $source);
    $manifest = json_decode(file_get_contents($tree.'/composer.json'), flags: JSON_THROW_ON_ERROR);
    $zip = new ZipArchive;
    $zip->open($fixture.'/'.$label.'.zip', ZipArchive::CREATE);
    foreach (['composer.json', 'LICENSE', 'src', 'routes', 'resources', 'database', 'config', 'public', 'stubs'] as $root) {
      $path = $tree.'/'.$root;
      $entries = is_dir($path) ? new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS)) : [new SplFileInfo($path)];
      foreach ($entries as $entry) {
        if (! $entry->isFile() || $entry->isLink()) {
        continue;
        }
        $relative = substr($entry->getPathname(), strlen($tree) + 1);
        if (preg_match('~(^|/)\.~', $relative)) {
        continue;
        }
        $bytes = $relative === 'composer.json' ? json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) : file_get_contents($entry->getPathname());
        if ($relative === 'src/Support/WebBlocks.php' && $label !== 'historical') {
          $bytes = str_replace("VERSION = '$match[1]'", "VERSION = '$version'", $bytes);
        }
        $zip->addFromString($relative, $bytes);
      }
    }
    $commit = substr(hash('sha256', $label.$version), 0, 40);
    if ($label === 'future' && ! is_file($source.'/database/migrations/updates/2026_12_24_150000_retire_dependency_security_history.php')) {
      $retirement = new Process(['git', '-C', dirname(__DIR__, 2), 'show',
        'v1.169.7:database/migrations/updates/2026_12_24_150000_retire_dependency_security_history.php']);
      $retirement->mustRun();
      $zip->addFromString('database/migrations/updates/2026_12_24_150000_retire_dependency_security_history.php', $retirement->getOutput());
      $zip->addFromString('database/migrations/fresh/2026_12_24_150000_retire_dependency_security_history.php',
        "<?php\n\nreturn require __DIR__.'/../updates/2026_12_24_150000_retire_dependency_security_history.php';\n");
    }
    // The broken bridge has no revision. The replacement MUST carry one.
    if ($label !== 'fix') {
      $zip->setArchiveComment(json_encode(['product' => 'webblocks-cms', 'source_commit' => $commit], JSON_THROW_ON_ERROR));
    }
    $zip->close();
    $packages[] = (object) ((array) $manifest + ['version' => $version,
      'dist' => (object) ['type' => 'zip', 'url' => 'file://'.$fixture.'/'.$label.'.zip', 'reference' => $commit],
      'source' => (object) ['type' => 'git', 'url' => 'https://fixture.example.test/cms.git', 'reference' => $commit]]);
  }
  // Reproduce the actual immutable failing envelope, rather than a relabelled source.
  $broken = dirname(__DIR__, 2).'/storage/app/webblocks-cms-release/1.169.6/webblocks-cms-1.169.6.zip';
  if (! is_file($broken) || hash_file('sha256', $broken) !== '38d9bab59cf9e7c7b2ac241669e33bb08c21729bdb54f0868c601887e04b3f8a') {
    throw new RuntimeException('The original published 1.169.6 artifact is required.');
  }
  copy($broken, $fixture.'/fix.zip');
  $keys = sodium_crypto_sign_keypair();
  $data = ['fix' => $versions['fix'], 'bridge' => $versions['bridge'], 'future' => $versions['future'], 'public' => base64_encode(sodium_crypto_sign_publickey($keys))];
  foreach (['fix', 'bridge', 'future'] as $target) {
    $data[$target.'_signature'] = base64_encode(sodium_crypto_sign_detached(hash_file('sha256', $fixture.'/'.$target.'.zip'), sodium_crypto_sign_secretkey($keys)));
  }
  file_put_contents($fixture.'/fixture.php', '<?php return '.var_export($data, true).';');
  if ($panel) {
    file_put_contents($fixture.'/chain-target', 'bridge');
    $provider = file_get_contents(__DIR__.'/Fixtures/source-panel-provider.php.stub');
    file_put_contents($consumer.'/app/Providers/SourcePanelFixtureProvider.php', str_replace('__FIXTURE__', var_export($fixture, true), $provider));
    $providers = file_get_contents($consumer.'/bootstrap/providers.php');
    if (! str_contains($providers, 'SourcePanelFixtureProvider')) {
      file_put_contents($consumer.'/bootstrap/providers.php', str_replace('];', '    App\\Providers\\SourcePanelFixtureProvider::class,'.PHP_EOL.'];', $providers));
    }
  }

  $run([PHP_BINARY, $composer, 'config', '--json', 'repositories.dependency-fixture', json_encode(['type' => 'package', 'package' => $packages], JSON_THROW_ON_ERROR)]);
  $common = ['--with-all-dependencies', '--minimal-changes', '--no-scripts', '--no-plugins', '--no-interaction', '--prefer-dist', '--no-progress'];
  $seedOld = static function (string $cms) use ($consumer, $composer, $common, $run, $files): void {
    $run([PHP_BINARY, $composer, 'remove', 'fklavyenet/webblocks-cms', '--no-scripts', '--no-plugins', '--no-interaction', '--no-progress']);
    $run([PHP_BINARY, $composer, 'require', 'fklavyenet/webblocks-cms:'.$cms, '--no-update', '--no-scripts', '--no-plugins', '--no-interaction']);
    $run([PHP_BINARY, $composer, 'update', 'fklavyenet/webblocks-cms', ...$common]);
    $run([PHP_BINARY, $composer, 'reinstall', 'fklavyenet/webblocks-cms', '--no-scripts', '--no-plugins', '--no-interaction', '--prefer-dist', '--no-progress']);
    $files->delete([$consumer.'/bootstrap/cache/packages.php', $consumer.'/bootstrap/cache/services.php']);
    $run([PHP_BINARY, $consumer.'/artisan', 'package:discover']);
  };
  $seedOld('1.169.5');
  // Start with an actual native 1.169.5 schema, never a current schema with its
  // version relabelled. This reset is restricted to the marked, unserved SQLite
  // fixture; it is not an installation recovery procedure.
  $database = $consumer.'/database/database.sqlite';
  if (is_link($database) || ! is_file($database)
    || ! preg_match('/^DB_CONNECTION=sqlite\s*$/m', file_get_contents($consumer.'/.env'))) {
    throw new RuntimeException('The source preparation probe requires an unserved marked SQLite consumer.');
  }
  file_put_contents($database, '');
  $run([PHP_BINARY, $consumer.'/artisan', 'webblocks:install', '--name=Synthetic Admin', '--email=security-fixture@example.test',
    '--password=Synthetic-test-2026!', '--site-name=Security Fixture', '--site-handle=security-fixture', '--no-interaction']);
  $run([PHP_BINARY, __FILE__, $consumer, $fixture, 'seed']);
  if (! $panel) {
  $run([PHP_BINARY, __FILE__, $consumer, $fixture, 'historical-reject']);
  $before = [file_get_contents($consumer.'/composer.json'), file_get_contents($consumer.'/composer.lock')];
  $run([PHP_BINARY, __FILE__, $consumer, $fixture, 'bridge-failure']);
  if ($before !== [file_get_contents($consumer.'/composer.json'), file_get_contents($consumer.'/composer.lock')]) {
    throw new RuntimeException('Dependency rollback did not restore exact Composer files.');
  }
  }
  $run([PHP_BINARY, __FILE__, $consumer, $fixture, 'bridge-apply']);
  $run([PHP_BINARY, __FILE__, $consumer, $fixture, 'verify-bridge']);
  if ($panel) {
    file_put_contents($fixture.'/chain-target', 'future');
    file_put_contents($fixture.'/fail-chain-verification', 'synthetic');
    $run([PHP_BINARY, __FILE__, $consumer, $fixture, 'final-failure']);
    unlink($fixture.'/fail-chain-verification');
    $run([PHP_BINARY, __FILE__, $consumer, $fixture, 'verify-bridge']);
  }
  $run([PHP_BINARY, __FILE__, $consumer, $fixture, 'fixed-apply']);
  $run([PHP_BINARY, __FILE__, $consumer, $fixture, 'verify-final']);
  $run([PHP_BINARY, $consumer.'/artisan', 'about', '--only=environment']);
  echo "Signed source preparation from immutable 1.169.5, rollback, fresh numeric-proof adoption, following transient verification, table retirement and content preservation passed.\n";
} finally {
  if ($panel) {
    $provider = $consumer.'/app/Providers/SourcePanelFixtureProvider.php';
    if (is_file($provider) && str_contains(file_get_contents($provider), var_export($fixture, true))) {
      unlink($provider);
      $providers = $consumer.'/bootstrap/providers.php';
      file_put_contents($providers, str_replace('    App\\Providers\\SourcePanelFixtureProvider::class,'.PHP_EOL, '', file_get_contents($providers)));
    }
  }
  $files->deleteDirectory($fixture);
}
