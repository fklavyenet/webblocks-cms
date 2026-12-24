<?php

namespace WebBlocks\Cms\Support\System\Updates;

use Illuminate\Support\Facades\File;

/** A host-library transaction; it never invents or changes a CMS release. */
final class DependencySecurityPlan
{
  public string $fingerprint;

  public string $lock;

  public string $cache;

  public PreparedDependencyVerification $verification;

  public int $warnings = 0;

  public bool $changed;

  public bool $dev;

  public function __construct(public readonly string $root, public readonly string $workspace) {}

  public function prepare(array &$output): void
  {
    $host = DependencyInventory::document($this->root.'/composer.json');
    if ((getenv('COMPOSER') ?: 'composer.json') !== 'composer.json'
      || ! in_array(getenv('COMPOSER_VENDOR_DIR') ?: 'vendor', ['vendor', $this->root.'/vendor'], true)
      || ! in_array(getenv('COMPOSER_BIN_DIR') ?: 'vendor/bin', ['vendor/bin', $this->root.'/vendor/bin'], true)
      || ($host['config']['vendor-dir'] ?? 'vendor') !== 'vendor'
      || ! in_array($host['config']['bin-dir'] ?? 'vendor/bin', ['vendor/bin', $this->root.'/vendor/bin'], true)) {
      throw new DependencySecurityException(__('webblocks-cms::dependency_security.unsupported'));
    }
    foreach ([app()->getCachedConfigPath(), app()->getCachedServicesPath(), app()->getCachedPackagesPath(), app()->getCachedRoutesPath(), app()->getCachedEventsPath()] as $path) {
      if (! str_starts_with($path, $this->root.'/bootstrap/cache/') || is_link($path)) {
        throw new DependencySecurityException(__('webblocks-cms::dependency_security.unsupported'));
      }
    }
    foreach (['composer.json', 'composer.lock', 'vendor', 'vendor/composer', 'vendor/autoload.php', 'bootstrap/cache'] as $path) {
      $file = $this->root.'/'.$path;
      if (is_link($file) || realpath($file) !== $file || ! is_writable($file)) {
        throw new CmsUpdatePermissionsException(__('webblocks-cms::dependency_security.permissions'));
      }
    }
    DependencyInventory::assertInstalled($this->root);
    DependencyDiskSpace::assertAvailable($this->root);
    $this->fingerprint = DependencyInventory::fingerprint($this->root);
    $before = DependencyInventory::lock($this->root);
    $this->dev = DependencyInventory::document($this->root.'/vendor/composer/installed.json')['dev'];
    [$audit] = app(DependencyAuditStore::class)->check('before', $this->root);
    app(DependencyAuditStore::class)->check('before-installed', $this->root, false);
    $targets = $audit->vulnerablePackages();
    if (in_array(CmsPublisherComposerPlan::PACKAGE, $targets, true)) {
      throw new DependencySecurityException(__('webblocks-cms::dependency_security.cms_required'));
    }
    DependencySecurityPolicy::assertChanges($before, $before, $targets);
    $preflight = $this->workspace.'/preflight';
    $this->cache = $this->workspace.'/cache';
    File::ensureDirectoryExists($preflight, 0700);
    File::ensureDirectoryExists($this->cache, 0700);
    foreach (['composer.json', 'composer.lock', 'auth.json'] as $file) {
      if (File::isFile($this->root.'/'.$file)) {
        if (is_link($this->root.'/'.$file) || ! File::copy($this->root.'/'.$file, $preflight.'/'.$file)) {
          throw DependencyAuditResult::unverified();
        }
        chmod($preflight.'/'.$file, 0600);
      }
    }
    $runner = app(UpdateCommandRunner::class);
    $runner->runOffline($runner->composerCommand(['validate', '--no-check-publish', '--no-plugins']), $preflight, $output);
    if ($targets !== []) {
      $arguments = ['update', ...$targets, '--with-all-dependencies', '--minimal-changes', '--no-install',
        '--no-scripts', '--no-plugins', '--no-interaction', '--no-progress',
        ...DependencySecurityPolicy::constraints($before), ...($this->dev ? [] : ['--no-dev'])];
      $runner->runComposerPlan($runner->composerCommand($arguments), $preflight, $output, $this->cache, false);
    }
    if (File::get($preflight.'/composer.json') !== File::get($this->root.'/composer.json')) {
      throw DependencyAuditResult::unverified();
    }
    $this->lock = File::get($preflight.'/composer.lock');
    $left = json_decode(File::get($this->root.'/composer.lock'), flags: JSON_THROW_ON_ERROR);
    $right = json_decode($this->lock, flags: JSON_THROW_ON_ERROR);
    CmsPublisherDependencyResolution::retainUnchangedPackages($left, $right);
    $candidate = collect($left->packages)->firstWhere('name', CmsPublisherComposerPlan::PACKAGE);
    if ($candidate === null) {
      throw DependencyAuditResult::unverified();
    }
    CmsPublisherDependencyResolution::assertScope($left, $right, json_decode(File::get($this->root.'/composer.json')), $candidate, $targets, false);
    // Keep byte-identical locks for a genuine no-op; otherwise normalize only
    // the prepared Composer document, retaining unchanged package identities.
    if ($left != $right) {
      $this->lock = json_encode($right, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR).PHP_EOL;
      File::replace($preflight.'/composer.lock', $this->lock);
    }
    $after = DependencyInventory::lock($preflight);
    DependencySecurityPolicy::assertChanges($before, $after, $targets);
    foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $name) {
      if (($before[$name] ?? null) === ($after[$name] ?? null)) {
        continue;
      }
      $path = $this->root.'/vendor/'.$name;
      if (is_link(dirname($path)) || is_link($path)) {
        throw new CmsUpdatePermissionsException(__('webblocks-cms::dependency_security.permissions'));
      }
      if (is_dir($path)) {
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::SELF_FIRST) as $entry) {
          if ($entry->isLink() || ! $entry->isWritable()) {
            throw new CmsUpdatePermissionsException(__('webblocks-cms::dependency_security.permissions'));
          }
        }
      }
    }
    [$candidateAudit] = app(DependencyAuditStore::class)->check('candidate', $preflight);
    $candidateAudit->assertClean();
    $this->warnings = count($candidateAudit->abandoned);
    $this->verification = PreparedDependencyVerification::capture(File::get($this->root.'/composer.json'), $this->lock);
    $this->changed = $this->lock !== File::get($this->root.'/composer.lock');
    File::ensureDirectoryExists($preflight.'/vendor/composer', 0700);
    File::copy($this->root.'/vendor/composer/installed.json', $preflight.'/vendor/composer/installed.json');
    $runner->runComposerPlan($runner->composerCommand(['check-platform-reqs', '--lock', '--no-plugins', ...($this->dev ? [] : ['--no-dev'])]), $preflight, $output, $this->cache, true);
    if ($this->changed) {
      $runner->runComposerPlan($runner->composerCommand([...$this->installArguments(), '--download-only']), $preflight, $output, $this->cache, false);
    }
    $this->assertCurrent();
  }

  public function assertCurrent(): void
  {
    if (! hash_equals($this->fingerprint, DependencyInventory::fingerprint($this->root))) {
      throw DependencyAuditResult::unverified();
    }
    app(DependencySecurityVerification::class)->assertPrepared($this->verification);
  }

  public function installArguments(): array
  {
    return ['install', '--prefer-dist', '--no-interaction', '--no-progress', '--no-scripts', '--no-plugins', '--optimize-autoloader', ...($this->dev ? [] : ['--no-dev'])];
  }
}
