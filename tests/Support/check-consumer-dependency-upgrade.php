<?php

/** Real Composer + historical CMS/CommonMark, only in a marked disposable host. */
declare(strict_types=1);

use Composer\InstalledVersions;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\PageRevision;
use WebBlocks\Cms\Models\SystemBackup;
use WebBlocks\Cms\Models\SystemUpdateRun;
use WebBlocks\Cms\Support\Installation\InstallationIdentityRepository;
use WebBlocks\Cms\Support\Pages\PageRevisionManager;
use WebBlocks\Cms\Support\System\Updates\CmsPublisherClientConfigurator;
use WebBlocks\Cms\Support\Updates\Client\Contracts\PostApplyRunner;
use WebBlocks\Cms\Support\Updates\Client\Updates\SystemUpdater;
use WebBlocks\Cms\Support\WebBlocks;
use WebBlocks\Cms\Tests\Support\LegacyInstallationSchema;

[$script, $consumer, $source, $mode] = array_pad($argv, 4, null);
if (! is_string($consumer) || ! is_file($consumer.'/.webblocks-consumer-fixture') || ! is_string($source)) {
  throw new RuntimeException('An explicit marked disposable consumer is required.');
}
require $consumer.'/vendor/autoload.php';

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

      return $query->get()->map(static fn ($row) => (array) $row)->sort()->values()->all();
    }, $tables);
  };
  if ($mode === 'seed') {
    $page = Page::query()->where('status', 'published')->firstOrFail();
    app(PageRevisionManager::class)->capture($page, source: 'system', event: 'dependency_fixture_one');
    $title = $page->title;
    $page->update(['title' => 'Dependency preservation fixture İ😀']);
    app(PageRevisionManager::class)->capture($page->fresh(), source: 'system', event: 'dependency_fixture_two');
    $page->update(['title' => $title]);
    $uuid = app(InstallationIdentityRepository::class)->id();
    require __DIR__.'/LegacyInstallationSchema.php';
    LegacyInstallationSchema::ensure();
    DB::table('wbcms_installations')->insertOrIgnore(['id' => 1, 'installation_id' => $uuid, 'state' => 'bound', 'adopted_at' => now()]);
    file_put_contents($source.'/preservation.bin', serialize([$uuid, $read(), PageRevision::query()->orderBy('id')->get()->map(fn ($r) => $r->snapshot)->all()]));
    exit(0);
  }
  $assertPreserved = static function () use ($source, $read): void {
    [$uuid, $rows, $snapshots] = unserialize(file_get_contents($source.'/preservation.bin'));
    if ($uuid !== app(InstallationIdentityRepository::class)->id() || $rows !== $read()
      || $snapshots !== PageRevision::query()->orderBy('id')->get()->map(fn ($r) => $r->snapshot)->all()) {
      throw new RuntimeException('UUID, content or revision preservation failed; changed row groups: '.implode(',', array_keys(array_filter($read(), static fn ($value, $key) => $value !== $rows[$key], ARRAY_FILTER_USE_BOTH))));
    }
  };
  if (in_array($mode, ['verify-bootstrap', 'verify-final'], true)) {
    if (WebBlocks::version() !== $fixture[$mode === 'verify-bootstrap' ? 'fix' : 'future'] || ltrim(InstalledVersions::getPrettyVersion('league/commonmark'), 'v') !== '2.11.1') {
      throw new RuntimeException('The fresh process observed unexpected CMS/CommonMark versions.');
    }
    $assertPreserved();
    echo "Fresh process confirmed CMS/CommonMark versions and preserved UUID, content and full revision snapshots: $mode.\n";
    exit(0);
  }
  app(CmsPublisherClientConfigurator::class)->configure();
  $target = $mode === 'historical-reject' ? 'fix' : 'future';
  $bytes = file_get_contents($source.'/'.$target.'.zip');
  $checksum = hash('sha256', $bytes);
  config(['publisher-client.signature.public_key' => $fixture['public'], 'publisher-client.telemetry.enabled' => false,
    'publisher-client.apply.maintenance_mode' => false]);
  Http::preventStrayRequests();
  Http::fake(['*/api/updates/latest*' => Http::response(['data' => ['version' => $fixture[$target],
    'artifact_url' => 'https://dependency.example.test/candidate.zip', 'checksum_sha256' => $checksum,
    'signature' => $fixture[$target.'_signature']]]),
    'https://dependency.example.test/candidate.zip' => Http::response($bytes)]);
  if ($mode === 'fixed-failure') {
    $delegate = app(PostApplyRunner::class);
    app()->instance(PostApplyRunner::class, new class($delegate) implements PostApplyRunner
    {
      public function __construct(private PostApplyRunner $delegate) {}

      public function run(string $directory, array &$output): void
      {
        $this->delegate->run($directory, $output);
        throw new RuntimeException('Synthetic failure after CommonMark upgrade.');
      }
    });
  }
  $backups = SystemBackup::count();
  try {
    $result = app(SystemUpdater::class)->run();
    if ($mode !== 'fixed-apply' || ! in_array($result->status, ['success', 'success_with_warnings'], true)) {
      throw new RuntimeException('Expected refusal/recovery did not occur.');
    }
  } catch (Throwable $exception) {
    $run = SystemUpdateRun::latest('id')->first();
    if ($mode === 'historical-reject') {
      if (WebBlocks::version() !== '1.168.2' || ! str_contains($run?->output ?? '', 'league/commonmark')
        || SystemBackup::count() !== $backups + 1) {
        throw $exception;
      }
      echo "Immutable 1.168.2 updater correctly reproduces the first-transition CommonMark conflict.\n";
    } elseif ($mode !== 'fixed-failure' || ! str_contains($exception->getMessage(), 'Synthetic failure after CommonMark upgrade.') || $run?->status !== 'restored') {
      fwrite(STDERR, ($run?->output ?? '').PHP_EOL);
      throw $exception;
    }
  }
  $assertPreserved();
  if ($app->isDownForMaintenance()) {
    throw new RuntimeException('A fully recovered fixture was left in maintenance.');
  }
  if ($mode !== 'historical-reject') {
    echo "Real CommonMark dependency application/recovery and preservation passed: $mode.\n";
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
  (new Process(['git', '-C', dirname(__DIR__, 2), 'archive', '--format=tar', '--output='.$fixture.'/historical.tar', 'v1.168.2']))->mustRun();
  (new Process(['tar', '-xf', $fixture.'/historical.tar', '-C', $historical]))->mustRun();
  preg_match("/const VERSION = '([^']+)'/", file_get_contents($source.'/src/Support/WebBlocks.php'), $match);
  $versions = ['historical' => '1.168.2', 'fix' => $match[1], 'probe' => '99.0.0', 'future' => '99.0.1'];
  $packages = [];
  foreach ($versions as $label => $version) {
    $tree = $label === 'historical' ? $historical : $source;
    $manifest = json_decode(file_get_contents($tree.'/composer.json'), flags: JSON_THROW_ON_ERROR);
    // The probe is explicitly synthetic fixed-engine code, not an old release.
    // It permits provisioning the real historical parser for the regression.
    if ($label === 'probe') {
    unset($manifest->conflict->{'league/commonmark'});
    if ((array) $manifest->conflict === []) {
    unset($manifest->conflict);
    }
    }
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
    $zip->setArchiveComment(json_encode(['product' => 'webblocks-cms', 'source_commit' => $commit], JSON_THROW_ON_ERROR));
    $zip->close();
    $packages[] = (object) ((array) $manifest + ['version' => $version,
      'dist' => (object) ['type' => 'zip', 'url' => 'file://'.$fixture.'/'.$label.'.zip', 'reference' => $commit],
      'source' => (object) ['type' => 'git', 'url' => 'https://fixture.example.test/cms.git', 'reference' => $commit]]);
  }
  $keys = sodium_crypto_sign_keypair();
  $data = ['fix' => $versions['fix'], 'future' => $versions['future'], 'public' => base64_encode(sodium_crypto_sign_publickey($keys))];
  foreach (['fix', 'future'] as $target) {
    $data[$target.'_signature'] = base64_encode(sodium_crypto_sign_detached(hash_file('sha256', $fixture.'/'.$target.'.zip'), sodium_crypto_sign_secretkey($keys)));
  }
  file_put_contents($fixture.'/fixture.php', '<?php return '.var_export($data, true).';');
  $run([PHP_BINARY, __FILE__, $consumer, $fixture, 'seed']);
  if (! is_file($fixture.'/preservation.bin')) {
  throw new RuntimeException('Preservation fixture was not seeded.');
  }
  $run([PHP_BINARY, $composer, 'config', '--json', 'repositories.dependency-fixture', json_encode(['type' => 'package', 'package' => $packages], JSON_THROW_ON_ERROR)]);
  $common = ['--with-all-dependencies', '--minimal-changes', '--no-scripts', '--no-plugins', '--no-interaction', '--prefer-dist', '--no-progress'];
  $seedOld = static function (string $cms) use ($consumer, $composer, $common, $run, $files): void {
    // Only the explicit unserved fixture seed permits a known vulnerable version.
    // The updater and the actual bootstrap run retain normal security blocking.
    $seedEnv = ['COMPOSER_NO_SECURITY_BLOCKING' => '1'];
    $run([PHP_BINARY, $composer, 'remove', 'fklavyenet/webblocks-cms', '--no-scripts', '--no-plugins', '--no-interaction', '--no-audit', '--no-progress'], $seedEnv);
    $run([PHP_BINARY, $composer, 'require', 'fklavyenet/webblocks-cms:'.$cms, '--no-update', '--no-scripts', '--no-plugins', '--no-interaction']);
    $run([PHP_BINARY, $composer, 'update', 'fklavyenet/webblocks-cms', 'league/commonmark:2.10.12', '--no-audit', ...$common], $seedEnv);
    $run([PHP_BINARY, $composer, 'reinstall', 'fklavyenet/webblocks-cms', '--no-scripts', '--no-plugins', '--no-interaction', '--prefer-dist', '--no-progress']);
    $files->delete([$consumer.'/bootstrap/cache/packages.php', $consumer.'/bootstrap/cache/services.php']);
    $run([PHP_BINARY, $consumer.'/artisan', 'package:discover']);
  };
  $seedOld('1.168.2');
  $run([PHP_BINARY, __FILE__, $consumer, $fixture, 'historical-reject']);
  $run([PHP_BINARY, $composer, 'require', 'fklavyenet/webblocks-cms:'.$versions['fix'], ...$common]);
  $run([PHP_BINARY, $consumer.'/artisan', 'package:discover']);
  $run([PHP_BINARY, $consumer.'/artisan', 'migrate', '--path=vendor/fklavyenet/webblocks-cms/database/migrations/updates', '--force']);
  $run([PHP_BINARY, $consumer.'/artisan', 'optimize:clear']);
  $run([PHP_BINARY, __FILE__, $consumer, $fixture, 'verify-bootstrap']);
  $seedOld($versions['probe']);
  $before = [file_get_contents($consumer.'/composer.json'), file_get_contents($consumer.'/composer.lock')];
  $run([PHP_BINARY, __FILE__, $consumer, $fixture, 'fixed-failure']);
  if ($before !== [file_get_contents($consumer.'/composer.json'), file_get_contents($consumer.'/composer.lock')]) {
    throw new RuntimeException('Dependency rollback did not restore exact Composer files.');
  }
  $run([PHP_BINARY, __FILE__, $consumer, $fixture, 'fixed-apply']);
  $run([PHP_BINARY, __FILE__, $consumer, $fixture, 'verify-final']);
  $run([PHP_BINARY, $consumer.'/artisan', 'about', '--only=environment']);
  echo "Actual historical CMS bootstrap and real CommonMark 2.10.12 → 2.11.1 fixed-engine upgrade/rollback passed.\n";
} finally {
  $files->deleteDirectory($fixture);
}
