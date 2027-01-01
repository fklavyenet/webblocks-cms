<?php

namespace WebBlocks\Cms\Support\Plugins;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use RuntimeException;
use WebBlocks\Cms\Models\PluginLifecycle;
use WebBlocks\Cms\Support\Database\RequestSchema;
use WebBlocks\Cms\Support\Extensions\Ownership\FileObservation;
use WebBlocks\Cms\Support\Extensions\Ownership\OwnershipLedger;
use WebBlocks\Cms\Support\Extensions\Ownership\PilotRemoval;
use WebBlocks\Cms\Support\Jobs\PluginJobs;
use WebBlocks\Cms\Support\PublicRendering\RequestMemo;
use WebBlocks\Cms\Support\Relational\PersistentDocuments;
use WebBlocks\Cms\Support\Relational\PersistentSchema;
use WebBlocks\Cms\Support\Relational\SettingScalar;

class InstalledPluginRepository
{
  private bool $dependencyLockHeld = false;

  public function installedAt(string $handle): ?Carbon
  {
    $value = $this->stateTableExists() ? $this->findState($handle)?->getRawOriginal('installed_at') : null;

    return $value === null ? null : Carbon::parse($value, 'UTC');
  }

  public function recordInstalled(string $handle): void
  {
    // Close any orphaned work left by a removal on a pre-generation host.
    PluginJobs::retire($handle);
    $this->state($handle)->forceFill(['installed_at' => now()->utc()])->save();
    app(RequestMemo::class)->clear();
  }

  private function withDependencyLock(callable $action): void
  {
    if ($this->dependencyLockHeld) {
    $action();

    return;
    }
    Cache::lock('webblocks-plugin-dependencies-'.hash('sha256', $this->rootPath()), 180)->block(5, function () use ($action): void {
      $this->dependencyLockHeld = true;
      try {
      $action();
      } finally {
      $this->dependencyLockHeld = false;
      }
    });
  }

  public function rootPath(): string
  {
    $configured = config('webblocks-plugins.install.root');

    return is_string($configured) && trim($configured) !== ''
      ? rtrim($configured, DIRECTORY_SEPARATOR)
      : storage_path('app/webblocks/plugins');
  }

  /**
   * @return array<int, array{manifest: array<string, mixed>, path: string, enabled: bool}>
   */
  public function installed(): array
  {
    if (! is_dir($this->rootPath())) {
      return [];
    }

    $plugins = [];

    foreach (File::directories($this->rootPath()) as $handlePath) {
      foreach (File::directories($handlePath) as $versionPath) {
        $manifestPath = $versionPath.DIRECTORY_SEPARATOR.'webblocks-plugin.json';

        if (! is_file($manifestPath)) {
          $manifestPath = $versionPath.DIRECTORY_SEPARATOR.'manifest.json';
        }

        if (! is_file($manifestPath)) {
          continue;
        }

        $manifest = json_decode((string) file_get_contents($manifestPath), true);

        if (! is_array($manifest)) {
          continue;
        }

        $plugins[] = [
          'manifest' => $manifest,
          'path' => $versionPath,
          'enabled' => $this->enabledVersion((string) ($manifest['handle'] ?? '')) === (string) ($manifest['version'] ?? ''),
        ];
      }
    }

    $selected = [];
    foreach ($plugins as $plugin) {
      $handle = (string) $plugin['manifest']['handle'];
      $current = $selected[$handle] ?? null;
      if ($current === null || $plugin['enabled'] || (! $current['enabled'] && version_compare((string) $plugin['manifest']['version'], (string) $current['manifest']['version'], '>'))) {
        $selected[$handle] = $plugin;
      }
    }
    $plugins = array_values($selected);

    usort($plugins, fn (array $left, array $right): int => strcmp((string) $left['manifest']['label'], (string) $right['manifest']['label']));

    return $plugins;
  }

  public function hasHandle(string $handle): bool
  {
    foreach ($this->installed() as $plugin) {
      if (($plugin['manifest']['handle'] ?? null) === $handle) {
        return true;
      }
    }

    return false;
  }

  public function enabledVersion(string $handle): ?string
  {
    if (is_file($this->rootPath().'/'.$handle.'/.disabled')) {
      return null;
    }
    try {
      if ($this->stateTableExists()) {
        $state = $this->findStatus($handle);
        if ($state !== null) {
          return $state->disabled_at ? null : ($state->enabled_version ?: null);
        }
      }
    } catch (\Throwable) {
      return null; // A database outage must never reactivate plugin code.
    }
    $path = $this->rootPath().'/'.$handle.'/enabled.json';
    $state = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;
    $version = is_array($state) ? ($state['version'] ?? null) : null;

    return is_string($version) && $version !== '' ? $version : null;
  }

  public function enable(string $handle, string $version): void
  {
    $this->withDependencyLock(fn () => $this->enableUnlocked($handle, $version));
  }

  private function enableUnlocked(string $handle, string $version): void
  {
    PilotRemoval::fence($handle);
    $this->assertValidCoordinates($handle, $version);
    $candidate = $this->findVersion($handle, $version);
    if ($candidate !== null) {
      app(PluginDependencyManager::class)->assertEnable($candidate['manifest']);
    }
    File::ensureDirectoryExists($this->rootPath().'/'.$handle);
    $state = $this->state($handle);
    $state->forceFill(['enabled_version' => $version, 'enabled_at' => $state->enabled_at ?? now()->toIso8601String(), 'disabled_at' => null])->save();
    $this->state($handle, $version)->forceFill(['failed_at' => null])->save();
    PluginJobs::enable($handle);
    File::delete([$this->rootPath().'/'.$handle.'/.disabled', $this->rootPath().'/'.$handle.'/'.$version.'/.runtime-failure']);
    OwnershipLedger::transition('plugin', $handle, $version, 'active');
  }

  /**
   * @param  array<string, mixed>  $result
   */
  public function recordSetupResult(string $handle, string $version, array $result): void
  {
    $this->assertValidCoordinates($handle, $version);
    $this->state($handle, $version)->forceFill(['setup_result' => array_merge($result, ['ran_at' => now()->toIso8601String()])])->save();
  }

  /** @return array<string, mixed> */
  public function setupResult(string $handle, string $version): array
  {
    $this->assertValidCoordinates($handle, $version);
    if ($this->stateTableExists()) {
      $state = $this->findState($handle, $version);
      if ($state !== null) {
        return is_array($state->setup_result) ? $state->setup_result : [];
      }
    }
    $path = $this->rootPath().'/'.$handle.'/'.$version.'/setup.json';
    $state = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

    return is_array($state['setup'] ?? null) ? $state['setup'] : [];
  }

  /** Read the native boot gate without hydrating setup details or rollback history. */
  public function setupBlocksBoot(string $handle, string $version): bool
  {
    $this->assertValidCoordinates($handle, $version);
    $model = new PluginLifecycle;
    $query = $model->newQuery();
    $schema = app(RequestSchema::class);
    if (get_class($this) !== self::class
      || PluginLifecycle::getEventDispatcher() !== app('events')
      || (PluginLifecycle::getAllGlobalScopes()[PluginLifecycle::class] ?? []) !== []
      || app('events')->hasListeners('eloquent.retrieved: '.PluginLifecycle::class)
      || ! $this->stateTableExists()
      || ! $schema->hasTable('wbcms_persistent_documents', $model->getConnection())
      || ! $schema->hasTable('wbcms_persistent_nodes', $model->getConnection())
      || ! $schema->hasTable('wbcms_persistent_metadata', $model->getConnection())) {
      return in_array($this->setupResult($handle, $version)['status'] ?? null, ['running', 'failed'], true);
    }

    $state = app(RequestMemo::class)->remember('plugin.setup-status', $this->stateIdentity($handle, $version), function () use ($query, $handle, $version): ?object {
      $rows = $query->where('wbcms_plugin_lifecycles.root_hash', $this->rootHash())
        ->where('wbcms_plugin_lifecycles.handle', $handle)->where('wbcms_plugin_lifecycles.version', $version)
        ->leftJoin('wbcms_persistent_documents as setup_document', fn ($join) => $join
          ->on('setup_document.plugin_lifecycle_id', '=', 'wbcms_plugin_lifecycles.id')->where('setup_document.attribute', 'setup_result'))
        ->leftJoin('wbcms_persistent_nodes as setup_root', fn ($join) => $join
          ->on('setup_root.document_id', '=', 'setup_document.id')->where('setup_root.node_index', 0)->whereNull('setup_root.parent_index'))
        ->leftJoin('wbcms_persistent_nodes as setup_status', fn ($join) => $join
          ->on('setup_status.document_id', '=', 'setup_document.id')->where('setup_status.parent_index', 0)
          ->where('setup_status.key_kind', 'string')->where('setup_status.key_text', 'status'))
        ->leftJoin('wbcms_persistent_metadata as setup_metadata', fn ($join) => $join
          ->on('setup_metadata.document_id', '=', 'setup_status.document_id')->where('setup_metadata.item_index', 0)
          ->where('setup_status.kind', 'column')->where('setup_status.ref_table', 'persistent_metadata')
          ->where('setup_status.ref_index', 0)->where('setup_status.ref_field', 'status'))
        ->toBase()->limit(2)->get(['wbcms_plugin_lifecycles.id', 'enabled_version', 'disabled_at', 'failed_at',
          'setup_document.id as setup_document_id', 'setup_document.format', 'setup_root.kind',
          'setup_status.node_index as status_node_index', 'setup_metadata.document_id as status_document_id',
          'setup_metadata.status', 'setup_metadata.status_kind', 'setup_metadata.status_text']);

      // Non-native duplicate status/root rows must use the complete decoder.
      return $rows->count() === 1 ? $rows->first() : null;
    });
    if ($state === null || $state->setup_document_id === null || $state->format !== 'value' || $state->kind !== 'array'
      || ($state->status_node_index !== null && $state->status_document_id === null)) {
      // Historical JSON/file state and unusual document shapes retain native decoding.
      return in_array($this->setupResult($handle, $version)['status'] ?? null, ['running', 'failed'], true);
    }
    app(RequestMemo::class)->put('plugin.status', $this->stateIdentity($handle, $version), (object) [
      'id' => $state->id, 'enabled_version' => $state->enabled_version,
      'disabled_at' => $state->disabled_at, 'failed_at' => $state->failed_at,
    ]);

    return in_array(SettingScalar::unpack($state, 'status', 'text'), ['running', 'failed'], true);
  }

  public function disable(string $handle, bool $force = false): void
  {
    if ($force) {
      $this->disableUnlocked($handle, true);

      return;
    }
    $this->withDependencyLock(fn () => $this->disableUnlocked($handle, false));
  }

  private function disableUnlocked(string $handle, bool $force): void
  {
    if (! PluginDefinition::isValidHandle($handle)) {
      throw PluginException::invalidHandle($handle);
    }
    if (! $force) {
      app(PluginDependencyManager::class)->assertRemoval($handle);
    }
    $directory = $this->rootPath().'/'.$handle;
    PluginFiles::check(! is_link($directory) && ! is_link($directory.'/.disabled'));
    if (! $force) {
      PluginJobs::retire($handle);
    }
    File::ensureDirectoryExists($directory);
    // Minimal plain-text emergency switch also works without a database.
    PluginFiles::check(File::put($directory.'/.disabled', now()->toIso8601String()) !== false);
    try {
      $this->state($handle)->forceFill(['enabled_version' => null, 'disabled_at' => now()->toIso8601String()])->save();
      if (! $force) {
        OwnershipLedger::transition('plugin', $handle, null, 'disabled');
      }
    } catch (\Throwable) {
      // The durable emergency switch already prevents booting this plugin.
    }
  }

  public function uninstall(string $handle, string $version, bool $requireDisabled = false): void
  {
    $this->assertValidCoordinates($handle, $version);
    $lock = Cache::lock('webblocks-plugin-install-'.hash('sha256', $this->rootPath().'/'.$handle), 180);
    if (! $lock->get()) {
      throw new RuntimeException(__('webblocks-cms::admin.system_plugins_show.database_update_busy'));
    }
    try {
      $this->withDependencyLock(function () use ($handle, $version, $requireDisabled): void {
        if ($requireDisabled && $this->enabledVersion($handle) !== null) {
          throw new RuntimeException('Disable the plugin before uninstalling it.');
        }
        $this->uninstallUnlocked($handle, $version);
      });
    } finally {
      $lock->release();
    }
  }

  public function rememberDigest(string $handle, string $version, string $path): void
  {
    if (PluginJobs::ready()) {
      $this->state($handle, $version)->forceFill(['package_digest' => PluginFiles::digest($path)])->save();
    }
  }

  public function digest(string $handle, string $version = ''): ?string
  {
    return PluginJobs::ready() ? $this->findState($handle, $version)?->package_digest : null;
  }

  public function codeVersions(string $handle): array
  {
    $path = $this->rootPath().'/'.$handle;
    if (! PluginDefinition::isValidHandle($handle) || is_link($path) || ! is_dir($path)) {
      return [];
    }

    return array_map('basename', File::directories($path));
  }

  private function uninstallUnlocked(string $handle, string $version): void
  {
    $root = $this->canonicalRootPath();
    $path = $this->rootPath().'/'.$handle;
    $this->assertPathInsideRoot($path, $root);
    PluginFiles::check(! is_link($this->rootPath()) && ! is_link($path) && is_writable($root));
    if (is_dir($path) && scandir($path) === ['.', '..']) {
      // Only a previously removed handle in this root qualifies for empty-directory recovery.
      $state = $this->stateTableExists() ? $this->findState($handle) : null;
      PluginFiles::check($state && $state->disabled_at && ! $state->installed_at);
      $assets = public_path('cms/plugins/'.$handle);
      PluginFiles::check(! file_exists($assets) && ! is_link($assets));
      PluginFiles::check(rmdir($path) && ! is_dir($path));

      return;
    }
    PluginFiles::digest($path);
    $versions = $this->codeVersions($handle);
    PluginFiles::check(in_array($version, $versions, true));
    $selected = collect($this->installed())->firstWhere('manifest.handle', $handle);
    PluginFiles::check(($selected['manifest']['version'] ?? null) === $version);
    foreach ($versions as $code) {
      $installed = $this->findVersion($handle, $code);
      PluginFiles::check($installed !== null);
      $expected = $this->digest($handle, $code);
      PluginFiles::check(! $expected || $expected === PluginFiles::digest($path.'/'.$code));
      if ($expected) {
        FileObservation::recheck($handle, $code, $installed['manifest']);
      }
    }
    PluginFiles::check(array_diff(scandir($path), ['.', '..', '.disabled', 'enabled.json', 'disabled.json', 'previous.json'], $versions) === []);
    $this->disableUnlocked($handle, false);
    $snapshot = PluginFiles::digest($path);
    app(PluginAssetPublisher::class)->unpublish($handle);
    PluginFiles::remove($path, $snapshot);
    OwnershipLedger::transition('plugin', $handle, $version, 'removed');
    if ($this->stateTableExists()) {
      $this->state($handle)->forceFill(['installed_at' => null, 'enabled_version' => null, 'disabled_at' => now()])->save();
      app(RequestMemo::class)->clear();
    }
  }

  public function replaceVersion(string $handle, string $oldVersion, string $newVersion): void
  {
    $this->assertValidCoordinates($handle, $oldVersion);
    $this->assertValidCoordinates($handle, $newVersion);

    $root = $this->canonicalRootPath();
    $pluginPath = $this->rootPath().DIRECTORY_SEPARATOR.$handle;
    $oldVersionPath = $pluginPath.DIRECTORY_SEPARATOR.$oldVersion;
    $newVersionPath = $pluginPath.DIRECTORY_SEPARATOR.$newVersion;
    $enabledVersion = $this->enabledVersion($handle);

    $this->assertPathInsideRoot($newVersionPath, $root);
    $this->assertPathInsideRoot($oldVersionPath, $root);

    if ($enabledVersion === $oldVersion) {
      $this->enable($handle, $newVersion);
    }

    if ($oldVersion !== $newVersion && file_exists($oldVersionPath)) {
      if (! is_dir($oldVersionPath) || is_link($oldVersionPath)) {
        throw new RuntimeException('Plugin install path is not a removable plugin directory.');
      }

      // Keep the last working package available for recovery.
      return;
    }
  }

  public function findVersion(string $handle, string $version): ?array
  {
    $this->assertValidCoordinates($handle, $version);
    $path = $this->rootPath().DIRECTORY_SEPARATOR.$handle.DIRECTORY_SEPARATOR.$version;
    $this->assertPathInsideRoot($path, $this->canonicalRootPath());
    foreach (['webblocks-plugin.json', 'manifest.json'] as $filename) {
      if (! is_file($path.DIRECTORY_SEPARATOR.$filename)) {
        continue;
      }
      $manifest = json_decode((string) file_get_contents($path.DIRECTORY_SEPARATOR.$filename), true);
      if (is_array($manifest) && ($manifest['handle'] ?? null) === $handle && ($manifest['version'] ?? null) === $version) {
        return ['manifest' => $manifest, 'path' => $path];
      }
    }

    return null;
  }

  public function isDisabled(string $handle): bool
  {
    if (! PluginDefinition::isValidHandle($handle)) {
      return false;
    }
    if (is_file($this->rootPath().'/'.$handle.'/.disabled')) {
      return true;
    }
    try {
      if ($this->stateTableExists()) {
        $state = $this->findStatus($handle);
        if ($state !== null) {
          return $state->disabled_at !== null;
        }
      }
    } catch (\Throwable) {
      return true;
    }

    return is_file($this->rootPath().'/'.$handle.'/disabled.json');
  }

  public function quarantine(string $handle, string $version, ?string $reference = null): void
  {
    $this->assertValidCoordinates($handle, $version);
    $directory = $this->rootPath().'/'.$handle.'/'.$version;
    File::ensureDirectoryExists($directory);
    File::put($directory.'/.runtime-failure', now()->toIso8601String());
    $this->disable($handle, force: true);
    try {
      $state = $this->state($handle, $version);
      $state->forceFill(['failed_at' => now()->toIso8601String()])->save();
      if ($reference !== null) {
        $state->forceFill(['failure_reference' => $reference])->save();
      }
    } catch (\Throwable) {
    } finally {
      app(RequestMemo::class)->clear();
    }
  }

  public function runtimeFailureReference(string $handle, string $version): ?string
  {
    try {
      return $this->findState($handle, $version)?->failure_reference;
    } catch (\Throwable) {
      return null;
    }
  }

  public function runtimeFailed(string $handle, string $version): bool
  {
    $this->assertValidCoordinates($handle, $version);
    if (is_file($this->rootPath().'/'.$handle.'/'.$version.'/.runtime-failure')) {
      return true;
    }
    try {
      if ($this->stateTableExists()) {
        $state = $this->findStatus($handle, $version);
        if ($state !== null) {
          return $state->failed_at !== null;
        }
      }
    } catch (\Throwable) {
      return true;
    }

    return is_file($this->rootPath().'/'.$handle.'/'.$version.'/runtime-failure.json');
  }

  public function recordPrevious(string $handle, string $version, string $replacement, bool $rollbackSafe): void
  {
    $this->assertValidCoordinates($handle, $version);
    $this->assertValidCoordinates($handle, $replacement);
    $this->state($handle)->forceFill(['previous_state' => ['version' => $version, 'replacement' => $replacement, 'rollback_safe' => $rollbackSafe]])->save();
  }

  public function previous(string $handle): array
  {
    if (! PluginDefinition::isValidHandle($handle)) {
      return [];
    }
    if ($this->stateTableExists()) {
      $state = $this->findState($handle);
      if ($state !== null) {
        return is_array($state->previous_state) ? $state->previous_state : [];
      }
    }
    $path = $this->rootPath().'/'.$handle.'/previous.json';
    $value = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

    return is_array($value) ? $value : [];
  }

  private function rootHash(): string
  {
    return hash('sha256', realpath($this->rootPath()) ?: $this->rootPath());
  }

  private function stateIdentity(string $handle = '', string $version = ''): array
  {
    $connection = (new PluginLifecycle)->getConnection();

    return [$connection->getName(), $connection->getDatabaseName(), $this->rootHash(), $handle, $version];
  }

  private function stateTableExists(): bool
  {
    $model = new PluginLifecycle;
    $connection = $model->getConnection();

    return app(RequestSchema::class)->hasTable($model->getTable(), $connection);
  }

  /** Scalar activation checks must not hydrate setup/rollback/legacy documents. */
  private function findStatus(string $handle, string $version = ''): ?object
  {
    return app(RequestMemo::class)->remember('plugin.status', $this->stateIdentity($handle, $version), fn () => PluginLifecycle::query()
      ->where('root_hash', $this->rootHash())->where('handle', $handle)->where('version', $version)
      ->toBase()->first(['id', 'enabled_version', 'disabled_at', 'failed_at']));
  }

  private function findState(string $handle, string $version = ''): ?PluginLifecycle
  {
    $state = app(RequestMemo::class)->remember('plugin.state', $this->stateIdentity($handle, $version), fn () => PluginLifecycle::query()
      ->where('root_hash', $this->rootHash())->where('handle', $handle)->where('version', $version)->first());

    // Writers receive their own model; mutations cannot alter the cached read.
    return $state === null ? null : clone $state;
  }

  private function state(string $handle, string $version = ''): PluginLifecycle
  {
    if (! app(PersistentDocuments::class)->available()) {
      PersistentSchema::ensure();
    }

    return $this->findState($handle, $version) ?? PluginLifecycle::create(['root_hash' => $this->rootHash(), 'handle' => $handle, 'version' => $version]);
  }

  public function migrateLegacyState(bool $remove = false): void
  {
    if (! is_dir($this->rootPath())) {
      return;
    }
    foreach (File::directories($this->rootPath()) as $directory) {
      $handle = basename($directory);
      if (! PluginDefinition::isValidHandle($handle) || is_link($directory)) {
        continue;
      }
      $main = $this->state($handle);
      $legacy = $main->legacy_state ?? [];
      foreach (['enabled', 'disabled', 'previous'] as $type) {
        $path = $directory.'/'.$type.'.json';
        if (! is_file($path)) {
        continue;
        }
        if (array_key_exists($type, $legacy)) {
          if ($remove) {
          File::delete($path);
          }

          continue;
        }
        $raw = (string) file_get_contents($path);
        $value = json_decode($raw, true);
        $legacy[$type] = json_last_error() === JSON_ERROR_NONE ? $value : $raw;
        if ($type === 'enabled' && is_array($value)) {
          $main->enabled_version = is_string($value['version'] ?? null) ? $value['version'] : null;
          $main->enabled_at = is_string($value['enabled_at'] ?? null) ? $value['enabled_at'] : null;
        } elseif ($type === 'disabled') {
          $main->disabled_at = is_string($value['disabled_at'] ?? null) ? $value['disabled_at'] : now()->toIso8601String();
        } elseif ($type === 'previous') {
          $main->previous_state = is_array($value) ? $value : [];
        }
      }
      $main->legacy_state = $legacy;
      $main->save();
      foreach (File::directories($directory) as $versionPath) {
        if (is_link($versionPath)) {
        continue;
        }
        $version = basename($versionPath);
        if (! preg_match('/^\d+\.\d+\.\d+(?:[-+][0-9A-Za-z.-]+)?$/', $version)) {
        continue;
        }
        foreach (['setup', 'runtime-failure'] as $type) {
          $path = $versionPath.'/'.$type.'.json';
          if (! is_file($path)) {
          continue;
          }
          $raw = (string) file_get_contents($path);
          $value = json_decode($raw, true);
          $state = $this->state($handle, $version);
          if (array_key_exists($type, $state->legacy_state ?? [])) {
            if ($remove) {
            File::delete($path);
            }

            continue;
          }
          $state->legacy_state = array_replace($state->legacy_state ?? [], [$type => json_last_error() === JSON_ERROR_NONE ? $value : $raw]);
          if ($type === 'setup') {
            $state->setup_result = is_array($value['setup'] ?? null) ? $value['setup'] : [];
          } else {
            $state->failed_at = is_string($value['failed_at'] ?? null) ? $value['failed_at'] : now()->toIso8601String();
          }
          $state->save();
          if ($remove) {
          File::delete($path);
          }
        }
      }
      if ($remove) {
        foreach (['enabled', 'disabled', 'previous'] as $type) {
        File::delete($directory.'/'.$type.'.json');
        }
      }
    }
  }

  private function assertValidCoordinates(string $handle, string $version): void
  {
    if (! PluginDefinition::isValidHandle($handle)) {
      throw PluginException::invalidHandle($handle);
    }

    if (! preg_match('/^\d+\.\d+\.\d+(?:[-+][0-9A-Za-z.-]+)?$/', $version)) {
      throw PluginException::invalidVersion($handle, $version);
    }
  }

  private function canonicalRootPath(): string
  {
    File::ensureDirectoryExists($this->rootPath());

    $root = realpath($this->rootPath());

    if ($root === false) {
      throw new RuntimeException('Plugin install root is not available.');
    }

    return rtrim($root, DIRECTORY_SEPARATOR);
  }

  private function assertPathInsideRoot(string $path, string $root): void
  {
    $real = realpath($path);
    $candidate = $real !== false
      ? rtrim($real, DIRECTORY_SEPARATOR)
      : rtrim(realpath(dirname($path)) ?: dirname($path), DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.basename($path);

    if ($candidate !== $root && ! str_starts_with($candidate, $root.DIRECTORY_SEPARATOR)) {
      throw new RuntimeException('Plugin install path is outside the configured plugin root.');
    }
  }
}
