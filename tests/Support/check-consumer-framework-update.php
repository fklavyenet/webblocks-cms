<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use WebBlocks\Cms\Models\AdminUpdateOperation;
use WebBlocks\Cms\Models\SystemUpdateRun;
use WebBlocks\Cms\Support\Database\CmsTableCompatibilityViews;
use WebBlocks\Cms\Support\System\Updates\CmsPublisherClientConfigurator;
use WebBlocks\Cms\Support\System\Updates\CmsUpdateAdmissionContext;
use WebBlocks\Cms\Support\System\Updates\CmsUpdateProgress;
use WebBlocks\Cms\Support\Updates\Client\Contracts\PostApplyRunner;
use WebBlocks\Cms\Support\Updates\Client\Updates\SystemUpdater;

[$script, $consumer, $source, $mode] = array_pad($argv, 4, null);
if (! is_string($consumer) || ! is_file($consumer.'/.webblocks-consumer-fixture') || ! is_string($source)) {
  throw new RuntimeException('A marked disposable consumer is required.');
}
require $consumer.'/vendor/autoload.php';

if (in_array($mode, ['apply', 'apply-failure'], true)) {
  try {
    $app = require $consumer.'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    // A real panel retry first visits System Updates, which removes temporary
    // legacy bridge views left for the previous request's final receipt.
    app(CmsTableCompatibilityViews::class)->dropLegacyUpdateBridgeViews();
    app(CmsPublisherClientConfigurator::class)->configure();
    $fixture = require $source.'/fixture.php';
    $bytes = file_get_contents($source.'/security.zip');
    $digest = hash('sha256', $bytes);
    config(['publisher-client.signature.public_key' => $fixture['public_key'], 'publisher-client.telemetry.enabled' => false]);
    $operation = AdminUpdateOperation::create(['id' => (string) Str::uuid(), 'from_version' => $fixture['initial'],
      'target_version' => $fixture['target'], 'checksum_sha256' => $digest, 'status' => 'running', 'started_at' => now()]);
    app(CmsUpdateAdmissionContext::class)->operationId = $operation->id;
    app(CmsUpdateProgress::class)->operation($operation->id);
    $failure = $mode === 'apply-failure';
    if ($failure) {
      $delegate = app(PostApplyRunner::class);
      app()->instance(PostApplyRunner::class, new class($delegate) implements PostApplyRunner
      {
        public function __construct(private readonly PostApplyRunner $delegate) {}

        public function run(string $directory, array &$output): void
        {
          $this->delegate->run($directory, $output);
          throw new RuntimeException('Synthetic failure after real framework upgrade.');
        }
      });
    }
    Http::preventStrayRequests();
    Http::fake(['*/api/updates/latest*' => Http::response(['data' => ['version' => $fixture['target'],
      'artifact_url' => 'https://framework-fixture.example.test/security.zip', 'checksum_sha256' => $digest,
      'signature' => $fixture['signature']]]),
      'https://framework-fixture.example.test/security.zip' => Http::response($bytes)]);
    try {
      $result = app(SystemUpdater::class)->run();
    } catch (Throwable $exception) {
      if (! $failure || ! str_contains($exception->getMessage(), 'Synthetic failure after real framework upgrade.')
        || SystemUpdateRun::latest('id')->value('status') !== 'restored') {
        throw $exception;
      }
      echo "Real framework failure checkpoint restored.\n";
      exit(0);
    }
    if ($failure || ! in_array($result->status, ['success', 'success_with_warnings'], true)) {
      throw new RuntimeException('Unexpected framework update outcome.');
    }
    echo "Real framework update completed.\n";
    exit(0);
  } catch (Throwable $exception) {
    for ($cause = $exception; $cause !== null; $cause = $cause->getPrevious()) {
      fwrite(STDERR, get_class($cause).': '.$cause->getMessage().PHP_EOL);
    }
    try {
      fwrite(STDERR, (string) SystemUpdateRun::latest('id')->value('output').PHP_EOL);
    } catch (Throwable) {
      // The fixture may fail before its journal is bootable.
    }
    exit(1);
  }
}

$files = new Filesystem;
$fixture = sys_get_temp_dir().'/cms-framework-update-'.bin2hex(random_bytes(6));
$files->makeDirectory($fixture, 0700);
try {
  preg_match("/const VERSION = '([^']+)'/", file_get_contents($source.'/src/Support/WebBlocks.php'), $match);
  $initial = $match[1];
  $target = '99.0.1';
  $packages = [];
  foreach (['preparation' => $initial, 'security' => $target] as $label => $version) {
    $manifest = json_decode(file_get_contents($source.'/composer.json'), flags: JSON_THROW_ON_ERROR);
    if ($label === 'security') {
      $manifest->require->{'laravel/framework'} = '^12.77 || ^13.46';
    }
    $archive = new ZipArchive;
    $archive->open($fixture.'/'.$label.'.zip', ZipArchive::CREATE);
    foreach (['composer.json', 'LICENSE', 'src', 'routes', 'resources', 'database', 'config', 'public', 'stubs'] as $root) {
      $path = $source.'/'.$root;
      $entries = is_dir($path) ? new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS)) : [new SplFileInfo($path)];
      foreach ($entries as $entry) {
        if (! $entry->isFile() || $entry->isLink()) {
          continue;
        }
        $relative = substr($entry->getPathname(), strlen($source) + 1);
        $bytes = $relative === 'composer.json' ? json_encode($manifest, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) : file_get_contents($entry->getPathname());
        if ($relative === 'src/Support/WebBlocks.php') {
          $bytes = str_replace("VERSION = '$initial'", "VERSION = '$version'", $bytes);
        }
        $archive->addFromString($relative, $bytes);
      }
    }
    $commit = str_repeat($label === 'security' ? 'a' : 'b', 40);
    $archive->setArchiveComment(json_encode(['product' => 'webblocks-cms', 'source_commit' => $commit], JSON_THROW_ON_ERROR));
    $archive->close();
    $packages[] = (object) ((array) $manifest + ['version' => $version,
      'dist' => (object) ['type' => 'zip', 'url' => 'file://'.$fixture.'/'.$label.'.zip', 'reference' => $commit],
      'source' => (object) ['type' => 'git', 'url' => 'https://fixture.example.test/cms.git', 'reference' => $commit]]);
  }
  $binary = (new ExecutableFinder)->find('composer');
  if (! $binary) {
    throw new RuntimeException('Composer is required.');
  }
  $run = static function (array $command, array $environment = []) use ($consumer): void {
    (new Process($command, $consumer, ['APP_ENV' => 'local'] + $environment, timeout: 600))->mustRun();
  };
  $run([PHP_BINARY, $binary, 'config', '--json', 'repositories.framework-update-fixture', json_encode(['type' => 'package', 'package' => $packages], JSON_THROW_ON_ERROR)]);
  $common = ['--no-scripts', '--no-plugins', '--no-interaction', '--prefer-dist', '--no-progress'];
  $run([PHP_BINARY, $binary, 'require', 'fklavyenet/webblocks-cms:'.$initial, ...$common]);
  $run([PHP_BINARY, $binary, 'reinstall', 'fklavyenet/webblocks-cms', ...$common]);
  // This marked, unserved fixture deliberately provisions a historical framework.
  // The exception is process-local; the updater itself runs normal security checks.
  $manifest = json_decode(file_get_contents($consumer.'/composer.json'), flags: JSON_THROW_ON_ERROR);
  unset($manifest->{'require-dev'});
  $manifest->require->{'laravel/framework'} = '^13.0';
  file_put_contents($consumer.'/composer.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
  $run([PHP_BINARY, $binary, 'update', 'laravel/framework:13.11.2', '-W', '--no-dev', '--no-audit', ...$common], ['COMPOSER_NO_SECURITY_BLOCKING' => '1']);
  $run([PHP_BINARY, $binary, 'reinstall', 'fklavyenet/webblocks-cms', ...$common]);
  foreach (['packages.php', 'services.php'] as $cache) {
    $files->delete($consumer.'/bootstrap/cache/'.$cache);
  }
  $run([PHP_BINARY, $consumer.'/artisan', 'package:discover']);
  $pair = sodium_crypto_sign_keypair();
  $digest = hash_file('sha256', $fixture.'/security.zip');
  file_put_contents($fixture.'/fixture.php', '<?php return '.var_export(['initial' => $initial, 'target' => $target,
    'public_key' => base64_encode(sodium_crypto_sign_publickey($pair)),
    'signature' => base64_encode(sodium_crypto_sign_detached($digest, sodium_crypto_sign_secretkey($pair)))], true).';');
  $before = [file_get_contents($consumer.'/composer.json'), file_get_contents($consumer.'/composer.lock')];
  $run([PHP_BINARY, __FILE__, $consumer, $fixture, 'apply-failure']);
  if ($before !== [file_get_contents($consumer.'/composer.json'), file_get_contents($consumer.'/composer.lock')]) {
    throw new RuntimeException('The real framework rollback changed the host Composer documents.');
  }
  $run([PHP_BINARY, $consumer.'/artisan', 'about', '--only=environment']);
  $run([PHP_BINARY, __FILE__, $consumer, $fixture, 'apply']);
  $run([PHP_BINARY, $consumer.'/artisan', 'about', '--only=environment']);
  $lock = json_decode(file_get_contents($consumer.'/composer.lock'), true, flags: JSON_THROW_ON_ERROR);
  $framework = array_column($lock['packages'], null, 'name')['laravel/framework']['version'];
  if (version_compare(ltrim($framework, 'v'), '13.46.0', '<')) {
    throw new RuntimeException('The framework security baseline was not installed.');
  }
  echo 'Real Laravel 13.11.2 → '.$framework." upgrade and rollback verified in a disposable consumer.\n";
} finally {
  $files->deleteDirectory($fixture);
}
