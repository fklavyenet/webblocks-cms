<?php

namespace WebBlocks\Cms\Support\Extensions\Ownership;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use WebBlocks\Cms\Support\Jobs\PluginJobs;
use WebBlocks\Cms\Support\Plugins\InstalledPluginRepository;
use WebBlocks\Cms\Support\Plugins\PluginRegistry;

/** CMS-reviewed releases. Parent tables precede children. Never infer ownership from a prefix. */
final class PilotPolicy
{
  private const RELEASES = [
    'webblocks-polls' => [
      'version' => '0.2.0',
      'sha' => '6576c47613f012ddbc4006cf8bff552b8b8277d12e1de25fe23684b35fb209e2',
      'runs' => [
        '2026_09_23_100000_create_webblocks_polls_tables' => [
          '2cfc954eb18513375df3728358ded4ccd81a51d5c88b5349b3befc58d24820c7', ['webblocks_polls_polls', 'webblocks_polls_poll_translations', 'webblocks_polls_options', 'webblocks_polls_option_translations', 'webblocks_polls_ballots', 'webblocks_polls_votes']],
      ],
    ],
    'webblocks-forms' => [
      'version' => '0.10.11',
      'sha' => 'c4f7a645ac6bde843bf516a0bb6cdc20f42eb3e8392bb3464c87115619ce753b',
      'runs' => [
        '2026_08_08_100000_create_webblocks_forms_forms_table' => [
          '5e7f5a6d74527b790efebb2297088541f89a88d8ac16d0b63577a0a904e3a408', ['webblocks_forms_forms', 'webblocks_forms_form_translations']],
        '2026_08_08_100001_create_webblocks_forms_fields_table' => [
          '03809685e929823204d002888d9d500b1f50d8e8ad289ae02ee390615d35c373', ['webblocks_forms_fields', 'webblocks_forms_field_translations']],
        '2026_08_08_100002_create_webblocks_forms_submissions_table' => [
          '6ad2935d97baf0c93d48e5c364d20a3d0598c137ae33bec5a920aef3364b46be', ['webblocks_forms_submissions', 'webblocks_forms_submission_values', 'webblocks_forms_files']],
        '2026_08_08_100003_create_webblocks_forms_actions_table' => [
          '1bb9d6c16c3c7f5f47382c15d1ee1eb36c24a9e3737dea091de7be6d1ea4de4f', ['webblocks_forms_actions']],
        '2026_08_08_100004_create_webblocks_forms_settings_table' => [
          '78c3c2804d8e359e3935228e446b0fc4cab7efe5a705adec0cd38a0102626e5f', ['webblocks_forms_settings']],
        '2026_08_09_100000_create_webblocks_forms_deliveries_table' => [
          '2b37d32795128be2d592d12058298f285075e9d07bd8b5565b9a7b3c7be30453', ['webblocks_forms_deliveries']],
        '2026_08_09_150000_add_condition_to_webblocks_forms_fields' => [
          '03f6e89062c2696b602e83ede0c723d1633546d51e7d006783fcbef43012e158', []],
      ],
    ],
  ];

  public static function check(bool $valid, string $reason = 'changed'): void
  {
    if (! $valid) {
      throw new PilotBlocked($reason);
    }
  }

  public static function release(object $item): array
  {
    $spec = self::RELEASES[$item->handle] ?? null;
    self::check($spec && $item->kind === 'plugin' && $item->version === $spec['version']
      && $item->zip_sha256 === $spec['sha'] && $item->manifest_schema === null, 'release');
    $tables = [];
    foreach ($spec['runs'] as $name => [$hash, $created]) {
      foreach ($created as $table) {
        $tables[$table] = $name;
      }
    }

    return [$tables, $spec['runs']];
  }

  public static function digest(mixed $value): string
  {
    return hash('sha256', serialize($value));
  }

  public static function schema(string $table): string
  {
    $ddl = DB::selectOne("SHOW CREATE TABLE `{$table}`", [], false)->{'Create Table'};

    // MySQL expands the implicit charset on re-creation. Keep the exact collation.
    return str_replace(' CHARACTER SET utf8mb4 COLLATE utf8mb4_', ' COLLATE utf8mb4_', $ddl);
  }

  public static function structure(string $table): string
  {
    return hash('sha256', preg_replace('/ AUTO_INCREMENT=\d+/', '', self::schema($table)));
  }

  public static function database(): void
  {
    self::check(DB::getDriverName() === 'mysql' && DB::getTablePrefix() === '' && DB::connection()->getPdo() === DB::connection()->getReadPdo()
      && DB::transactionLevel() === 0 && str_starts_with(DB::selectOne('SELECT VERSION() v')->v, '8.')
      && (int) DB::selectOne('SELECT @@foreign_key_checks enabled')->enabled === 1, 'database');
  }

  /** Seal only a witnessed fresh install. A failed probe cannot change install behavior. */
  public static function seal(object $item, array $before, array $previousRuns): void
  {
    if (! isset(self::RELEASES[$item->handle])) {
      return;
    }
    try {
      [$tables, $runs] = self::release($item);
      self::database();
      self::check(! array_intersect(array_keys($tables), $before) && ! array_intersect(array_keys($runs), $previousRuns));
      $steps = DB::table('wbcms_ext_steps')->where('operation_id', $item->operation)->get();
      self::check($steps->where('stage', 'migration')->count() === count($runs)
        && $steps->where('stage', 'table_origin')->count() === count($tables));
      foreach ($runs as $name => [$hash]) {
        $run = $steps->where('stage', 'migration')->whereStrict('target', $name)->sole();
        self::check($run->status === 'ran' && $run->observed_hash === $hash);
      }
      foreach ($tables as $table => $name) {
        $origin = $steps->where('stage', 'table_origin')->whereStrict('target', $table)->sole();
        self::check($origin->status === 'matching_prefix' && $origin->expected_hash === hash('sha256', $name)
          && $origin->observed_hash === $runs[$name][0]);
        OwnershipLedger::step($item->operation, 'pilot_schema', $table, 'verified', observed: self::structure($table));
      }
      OwnershipLedger::step($item->operation, 'pilot_origin', $item->generation, 'verified',
        expected: self::digest(self::history($item)), observed: self::environment($item));
    } catch (\Throwable) {
      // No complete seal means report only.
    }
  }

  private static function environment(object $item): string
  {
    return self::digest([$item->zip_sha256, $item->generation, DB::getDatabaseName(), DB::selectOne('SELECT @@server_uuid uuid')->uuid,
      $item->handle === 'webblocks-forms' ? PilotFiles::root() : null]);
  }

  public static function history(object $item, bool $missing = false): array
  {
    [, $runs] = self::release($item);
    $rows = DB::table('migrations')->whereIn('migration', array_keys($runs))->orderBy('migration')->get()
      ->map(fn ($row) => (array) $row)->all();
    self::check(($missing && ! $rows) || array_column($rows, 'migration') === array_keys($runs), 'history');

    return $rows;
  }

  public static function guard(object $item): array
  {
    [$tables, $runs] = self::release($item);
    $handle = $item->handle;
    self::check(app()->isDownForMaintenance(), 'maintenance');
    self::check($item->status === 'removed' && $item->ended_at !== null
      && OwnershipLedger::installs('plugin', $handle)->where('status', '<>', 'archive')->first()?->id === $item->id, 'installation');
    $install = DB::table('wbcms_ext_operations')->where(['install_id' => $item->id, 'action' => 'install', 'status' => 'complete'])->sole();
    $steps = DB::table('wbcms_ext_steps')->where('operation_id', $install->id)->where('status', 'verified')->get();
    $origin = $steps->firstWhere('stage', 'pilot_origin');
    self::check($origin && $origin->target === $item->generation && $origin->observed_hash === self::environment($item), 'ownership');
    self::check($steps->where('stage', 'pilot_schema')->count() === count($tables), 'ownership');
    $claims = DB::table('wbcms_ext_owners as o')->join('wbcms_ext_resources as r', 'o.resource_id', '=', 'r.id')
      ->whereIn('r.kind', ['table', 'migration', 'file'])->where('o.install_id', $item->id)
      ->get(['o.*', 'r.kind', 'r.locator', 'r.verification', 'r.identity_hash']);
    self::check($claims->count() === count($tables) + count($runs), 'ownership');
    foreach ($tables + $runs as $name => $_) {
      $type = isset($tables[$name]) ? 'table' : 'migration';
      $claim = $claims->firstWhere('locator', $name);
      self::check($claim && $claim->kind === $type && $claim->identity_hash === hash('sha256', $type."\0".$name)
        && $claim->verification === 'candidate' && $claim->evidence === 'candidate' && $claim->role === 'candidate'
        && $claim->valid_until !== null && $claim->declaration_id === 'observed:'.($type === 'table' ? $name : hash('sha256', $name))
        && $claim->action === 'observe' && $claim->scope === 'installation' && $claim->sharing === 'unknown', 'ownership');
    }
    self::check(! DB::table('wbcms_ext_owners')->whereIn('resource_id', $claims->pluck('resource_id'))
      ->where('install_id', '<>', $item->id)->exists(), 'ownership');
    $repo = app(InstalledPluginRepository::class);
    clearstatcache(true);
    foreach ([$repo->rootPath().'/'.$handle, public_path('cms/plugins/'.$handle)] as $path) {
      self::check(! is_link($path) && ! file_exists($path), 'installation');
    }
    self::check(is_readable($repo->rootPath()) && is_readable(public_path())
      && ! $repo->enabledVersion($handle) && ! $repo->installedAt($handle) && ! config('webblocks-plugins.enabled.'.$handle)
      && ! app(PluginRegistry::class)->has($handle) && ! isset(app(PluginRegistry::class)->permissions()[$handle]), 'installation');
    self::check(! DB::table('wbcms_ext_installs')->where('handle', $handle)->where('id', '<>', $item->id)
      ->whereNotIn('status', ['archive', 'removed', 'superseded'])->exists(), 'installation');
    foreach ($repo->installed() as $plugin) {
      $deps = $plugin['manifest']['dependencies'] ?? [];
      self::check(! isset($deps['required'][$handle]) && ! isset($deps['optional'][$handle]), 'dependency');
    }
    foreach (app(PluginRegistry::class)->all() as $plugin) {
      foreach ($plugin->dependencyDefinitions() as $dependencies) {
        self::check(! isset($dependencies[$handle]), 'dependency');
      }
    }
    self::check(PluginJobs::current($handle) === ''
      && ! DB::table('wbcms_job_runs')->where('job_key', 'like', $handle.':%')
        ->where(fn ($q) => $q->whereIn('state', ['running', 'queued', 'paused'])->orWhereNotNull('lease_token'))->exists()
      && ! DB::table('wbcms_job_settings')->where('job_key', 'like', $handle.':%')->where('automatic', true)->exists(), 'jobs');
    self::check(! DB::table('wbcms_blocks as b')->leftJoin('wbcms_block_types as t', 't.id', '=', 'b.block_type_id')
      ->leftJoin('wbcms_plugin_block_owners as o', 'o.block_type_id', '=', 't.id')
      ->where('o.plugin_handle', $handle)->orWhere('t.slug', 'like', $handle.'-%')
      ->orWhere('b.type', 'like', $handle.'::%')->orWhere('b.type', 'like', $handle.'-%')->exists(), 'blocks');
    foreach (app(PluginRegistry::class)->permissions() as $permissions) {
      foreach (array_keys($permissions) as $key) {
        self::check(! str_starts_with($key, $handle.'.'), 'dependency');
      }
    }
    $names = array_keys($tables);
    $schema = DB::getDatabaseName();
    self::check(! DB::table('information_schema.KEY_COLUMN_USAGE')->where('REFERENCED_TABLE_SCHEMA', $schema)
      ->whereIn('REFERENCED_TABLE_NAME', $names)->where(fn ($q) => $q->where('TABLE_SCHEMA', '<>', $schema)->orWhereNotIn('TABLE_NAME', $names))->exists()
      && ! DB::table('information_schema.TRIGGERS')->where('EVENT_OBJECT_SCHEMA', $schema)->whereIn('EVENT_OBJECT_TABLE', $names)->exists()
      && ! DB::table('information_schema.VIEW_TABLE_USAGE')->where('TABLE_SCHEMA', $schema)->whereIn('TABLE_NAME', $names)->exists(), 'dependency');
    foreach (Schema::getTableListing($schema, false) as $table) {
      if (str_starts_with(strtolower($table), str_replace('-', '_', $handle).'_')) {
        self::check(isset($tables[$table]), 'ownership');
      }
    }

    return [$steps->where('stage', 'pilot_schema')->pluck('observed_hash', 'target')->all(), $origin->expected_hash];
  }
}
