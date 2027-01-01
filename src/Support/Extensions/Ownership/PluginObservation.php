<?php

namespace WebBlocks\Cms\Support\Extensions\Ownership;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use WebBlocks\Cms\Support\Plugins\InstalledPluginRepository;
use WebBlocks\Cms\Support\Plugins\PluginBlockCatalog;
use WebBlocks\Cms\Support\Plugins\PluginDefinition;
use WebBlocks\Cms\Support\Plugins\PluginFiles;

final class PluginObservation
{
  private array $files = [];

  private function __construct(
    private readonly object $install,
    private readonly array $resources,
    private readonly array $tables,
    private readonly array $migrations,
  ) {}

  public static function start(string $handle, string $version, string $zip, array $resources, bool $update, bool $archive = false): ?self
  {
    if (! OwnershipLedger::ready()) {
      if ($resources) {
        throw new \RuntimeException('Run the CMS ownership migration before installing a removal declaration.');
      }

      return null;
    }

    return self::snapshot($handle, $version, hash_file('sha256', $zip), $resources, $archive ? 'archive' : ($update ? 'update' : 'install'));
  }

  public static function retry(PluginDefinition $plugin): ?self
  {
    if (! OwnershipLedger::ready()) {
      return null;
    }
    $previous = OwnershipLedger::installs('plugin', $plugin->handle())->where('status', '<>', 'archive')->first();
    if (! $previous || $previous->status !== 'partial' || $previous->version !== $plugin->versionText()) {
      return null;
    }
    $repository = app(InstalledPluginRepository::class);
    $installed = $repository->findVersion($previous->handle, $previous->version);
    $expected = $repository->digest($previous->handle, $previous->version);
    if (! $installed || ! $expected || $expected !== PluginFiles::digest($installed['path'])) {
      return null;
    }
    $resources = RemovalManifest::read(json_encode($installed['manifest'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $previous->handle, $previous->version);

    return self::snapshot($previous->handle, $previous->version, $previous->zip_sha256, $resources, 'retry');
  }

  private static function snapshot(string $handle, string $version, string $checksum, array $resources, string $action): self
  {
    $tables = Schema::getTableListing(null, false);
    $runs = self::migrations();
    $install = OwnershipLedger::begin('plugin', $handle, $version, $checksum, $action, (bool) $resources);
    $probe = new self($install, $resources, $tables, $runs);
    foreach ($resources as $id => $item) {
      $digest = null;
      $status = 'declared';
      if ($item['type'] === 'migration') {
        $status = in_array($item['name'], $runs, true) ? 'present' : 'absent';
      } elseif ($item['type'] === 'table') {
        $status = in_array($item['name'], $tables, true) ? 'present' : 'absent';
        $digest = $status === 'present' ? self::columnsHash(Schema::getColumnListing($item['name'])) : null;
      } elseif ($item['type'] === 'file') {
        $probe->files[$id] = FileObservation::inspect($handle, $item);
        [, $status, $digest] = $probe->files[$id];
      }
      OwnershipLedger::step($install->operation, 'before', $id, $status, observed: $digest);
    }

    return $probe;
  }

  /** Read an independently checksum-verified historical ZIP, never extracting or loading its code. */
  public static function archive(string $handle, string $version, string $zip, string $trustedSha256): void
  {
    if (! OwnershipLedger::ready() || ! hash_equals($trustedSha256, hash_file('sha256', $zip))) {
      throw new \RuntimeException('Historical plugin archive cannot be verified.');
    }
    $reader = new \ZipArchive;
    if ($reader->open($zip, \ZipArchive::RDONLY) !== true) {
      throw new \RuntimeException('Historical plugin archive cannot be read.');
    }
    try {
      $files = [];
      $manifest = null;
      for ($i = 0; $i < $reader->numFiles; $i++) {
        $path = (string) $reader->getNameIndex($i);
        if (preg_match('~\A(?:[a-zA-Z0-9._-]+/)?(?:webblocks-plugin|manifest)\.json\z~', $path)) {
          if ($manifest !== null) {
            throw new \RuntimeException('Ambiguous historical manifest.');
          }
          $manifest = $reader->getFromIndex($i, 524289);
        }
        if (preg_match('~(?:^|/)migrations/([0-9][a-zA-Z0-9_]{1,188})\.php\z~', $path, $match)) {
          $files[] = $match[1];
        }
      }
      $data = is_string($manifest) ? json_decode($manifest, true) : null;
      if (($data['handle'] ?? null) !== $handle || ($data['version'] ?? null) !== $version || strlen($manifest) > 524288
        || ! PluginDefinition::isValidHandle($handle) || strlen($handle) > 190 || strlen($version) > 190 || ! preg_match('/\A\d+\.\d+\.\d+(?:[-+][0-9A-Za-z.-]+)?\z/', $version)) {
        throw new \RuntimeException('Historical plugin coordinates do not match.');
      }
      $resources = RemovalManifest::read($manifest, $handle, $version);
    } finally {
      $reader->close();
    }

    DB::transaction(function () use ($handle, $version, $zip, $trustedSha256, $resources, $files): void {
      if (OwnershipLedger::installs('plugin', $handle)->where('version', $version)->where('zip_sha256', $trustedSha256)->exists()) {
        return;
      }
      $probe = self::start($handle, $version, $zip, $resources, false, true);
      if (! hash_equals($trustedSha256, $probe->install->zip_sha256)) {
        throw new \RuntimeException('Historical plugin archive changed.');
      }
      foreach (array_intersect(array_unique($files), $probe->migrations) as $name) {
        OwnershipLedger::observe($probe->install, ['type' => 'migration', 'id' => 'archive:'.hash('sha256', $name)], $name, 'candidate');
      }
      $probe->finish(true, archive: true);
    });
  }

  private static function migrations(): array
  {
    return Schema::hasTable('migrations') ? DB::table('migrations')->pluck('migration')->all() : [];
  }

  private static function columnsHash(array $columns): string
  {
    sort($columns, SORT_STRING);

    return hash('sha256', implode("\0", $columns));
  }

  public function finish(bool $success, bool $enabled = false, bool $archive = false): void
  {
    $install = $this->install;
    $after = Schema::getTableListing(null, false);
    $migrations = self::migrations();
    $steps = DB::table('wbcms_ext_steps')->where('operation_id', $install->operation)->get();
    $origins = $steps->where('stage', 'table_origin')->keyBy('target');
    $ran = $steps->where('stage', 'migration')->keyBy('target');
    $declared = [];
    foreach ($this->resources as $item) {
      $type = $item['type'];
      $bindings = [];
      $expected = $observed = null;
      $key = $item['key'] ?? $item['name'] ?? '';
      if ($type === 'table') {
        $declared[] = $key;
        $migration = $item['migration'];
        $bindings = ['migration' => $migration, 'previous_name' => $item['previous_names'], 'expected_column' => $item['columns']];
        $expected = self::columnsHash($item['columns']);
        $present = in_array($key, $after, true);
        $origin = $origins->get($key);
        if ($present) {
          $observed = self::columnsHash(Schema::getColumnListing($key));
          foreach (Schema::getForeignKeys($key) as $fk) {
            if (preg_match('/\A[a-zA-Z0-9_]{1,64}\z/', $fk['foreign_table'])) {
              $bindings['foreign_table'][] = $fk['foreign_table'];
            }
          }
        }
        $evidence = match (true) {
          ! $present => 'missing',
          str_starts_with($key, 'wbcms_') || in_array($key, ['users', 'migrations', 'jobs', 'sessions'], true) => 'protected',
          in_array($key, $this->tables, true) => 'preexisting',
          $observed !== $expected => 'mismatch',
          ! $success => 'partial',
          ! $origin || $origin->status !== 'matching_prefix' || $origin->expected_hash !== hash('sha256', $migration)
            || ! $ran->has($migration) || ! in_array($migration, $migrations, true)
            || in_array($migration, $this->migrations, true) => 'candidate',
          $steps->where('stage', 'provider_prefix')->where('status', 'registered')->count() !== 1 => 'candidate',
          ! str_starts_with($key, $steps->firstWhere('stage', 'provider_prefix')->target) => 'candidate',
          default => 'created',
        };
      } elseif ($type === 'migration') {
        $observed = $ran->get($key)?->observed_hash;
        $evidence = ! in_array($key, $migrations, true) ? 'missing'
          : ($success && $observed && ! in_array($key, $this->migrations, true) ? 'created' : 'candidate');
      } elseif ($type === 'file') {
        [, $before, $expected] = $this->files[$item['id']];
        [$key, $status, $observed] = FileObservation::inspect($install->handle, $item);
        $bindings = ['media' => FileObservation::media($key), 'producer' => $item['record'], 'disk' => $item['disk'], 'file_identity' => hash('sha256', $item['file_id'])];
        $evidence = match (true) {
          $bindings['media'] !== [] => 'shared',
          $before === 'unreadable' || $status === 'unreadable' => 'unreadable',
          $before === 'present' => $observed === $expected ? 'preexisting' : 'mismatch',
          $status === 'absent' => 'missing',
          default => 'candidate',
        };
      } elseif ($type === 'external') {
        $key = $install->handle.':'.$item['service'];
        $bindings = ['responsible' => $item['responsible'], 'check' => $item['check']];
        $evidence = 'manual';
      } else {
        $matched = DB::table('wbcms_ext_owners')->where('install_id', $install->id)
          ->where('declaration_id', 'provider:'.hash('sha256', $type.':'.$key))->exists();
        $evidence = $matched ? 'reference' : 'unconfirmed';
        $bindings = [$type => $key];
      }
      OwnershipLedger::observe($install, $item, $key, $evidence, $bindings, $expected, $observed);
    }

    // Unattributed changes and legacy prefixes are evidence for review only.
    $prefix = $steps->firstWhere('stage', 'provider_prefix')?->target ?? str_replace('-', '_', $install->handle).'_';
    foreach (array_diff($after, $declared) as $table) {
      if (($origins->has($table) || str_starts_with($table, $prefix) || ! in_array($table, $this->tables, true))
        && ! in_array($table, ['users', 'migrations', 'jobs', 'sessions'], true) && ! str_starts_with($table, 'wbcms_') && preg_match('/\A[a-z][a-z0-9_]{0,63}\z/', $table)) {
        OwnershipLedger::observe($install, ['type' => 'table', 'id' => 'observed:'.$table], $table, $success ? 'candidate' : 'partial');
      }
    }
    foreach ($ran as $name => $entry) {
      if (! collect($this->resources)->where('type', 'migration')->contains('name', $name)) {
        OwnershipLedger::observe($install, ['type' => 'migration', 'id' => 'observed:'.hash('sha256', $name)], $name, 'candidate',
          observed: $entry->observed_hash);
      }
    }
    if ($success && ! $archive) {
      PilotPolicy::seal($install, $this->tables, $this->migrations);
    }
    OwnershipLedger::finish($install, $archive ? 'archive' : ($success ? ($enabled ? 'active' : 'installed') : 'partial'));
  }

  public static function pending(PluginDefinition $plugin): ?object
  {
    if (! OwnershipLedger::ready()) {
      return null;
    }
    $install = OwnershipLedger::installs('plugin', $plugin->handle())
      ->where('version', $plugin->versionText())->where('status', 'observing')->first();
    if (! $install) {
      return null;
    }
    $install->operation = DB::table('wbcms_ext_operations')->where('install_id', $install->id)->where('status', 'running')->value('id');

    return $install->operation ? $install : null;
  }

  public static function registered(PluginDefinition $plugin): void
  {
    $install = self::pending($plugin);
    if (! $install) {
      return;
    }
    if (strlen($plugin->databasePrefixValue()) <= 64) {
      OwnershipLedger::step($install->operation, 'provider_prefix', $plugin->databasePrefixValue(), 'registered');
    }
    $groups = [
      'block' => array_map(fn ($block) => $block->handle(), app(PluginBlockCatalog::class)->blockTypeDefinitionsFor($plugin)),
      'job' => array_map(fn ($job) => $job->key, $plugin->jobsList()),
      'content_source' => array_keys($plugin->contentSourceDefinitions()),
      'system_page' => array_keys($plugin->systemPageDefinitions()),
      'permission' => array_keys($plugin->permissionsList()),
      'setting' => [...array_keys($plugin->quickSettingDefinitions()), ...($plugin->settingsDefinition() ? [$plugin->settingsNamespaceValue()] : [])],
    ];
    foreach ($groups as $kind => $keys) {
      foreach ($keys as $key) {
        if (is_string($key) && preg_match('/\A[a-zA-Z0-9:_.-]{1,190}\z/', $key)) {
          OwnershipLedger::observe($install, ['type' => $kind, 'id' => 'provider:'.hash('sha256', $kind.':'.$key),
            'action' => 'reference'], $key, 'provider', [$kind => $key]);
        }
      }
    }
  }
}
