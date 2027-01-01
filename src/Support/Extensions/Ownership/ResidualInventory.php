<?php

namespace WebBlocks\Cms\Support\Extensions\Ownership;

use Illuminate\Database\QueryException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use WebBlocks\Cms\Support\Admin\AdminPagination;

/** Read the ledger and native metadata. No installed definition, archived code or package callback is loaded. */
final class ResidualInventory
{
  public const FILTERS = [
    'kind' => ['plugin', 'theme', 'language'],
    'removed' => ['yes', 'no'],
    'size' => ['unknown', 'small', 'large'],
    'verification' => ['verified', 'unverified', 'conflict', 'shared', 'missing'],
    'blocker' => ['any', 'none', 'dependency', 'history', 'ownership', 'manual'],
  ];

  public const SCOPES = ['all', 'installation', 'site', 'user', 'external'];

  private const KINDS = ['table', 'migration', 'file', 'block', 'setting', 'content_source', 'permission', 'system_page', 'job', 'external', 'theme', 'language'];

  public static function rules(bool $detail): array
  {
    if ($detail) {
      return ['scope' => ['sometimes', 'required', Rule::in(self::SCOPES)], 'measure' => ['sometimes', 'boolean']];
    }
    $rules = [
      'package' => ['nullable', 'string', 'max:190', 'regex:/\A[a-zA-Z0-9._-]+\z/'],
      'version' => ['nullable', 'string', 'max:190', 'regex:/\A[a-zA-Z0-9._+-]+\z/'],
      'site' => ['nullable', 'integer', 'min:1'],
      'since' => ['nullable', 'date_format:Y-m-d'],
      'page' => ['nullable', 'integer', 'min:1', 'max:1000000'],
    ];
    foreach (self::FILTERS as $field => $values) {
      $rules[$field] = ['nullable', Rule::in($values)];
    }

    return $rules;
  }

  private function installations()
  {
    return DB::table('wbcms_ext_installs')->where('product', 'webblocks-cms')
      ->where(function ($query): void {
        $query->where(['kind' => 'plugin', 'root_hash' => OwnershipLedger::root('plugin')])
          ->orWhere(fn ($q) => $q->whereIn('kind', ['theme', 'language'])->where('root_hash', OwnershipLedger::root('theme')));
      })->orderByDesc('id');
  }

  public function listing(array $filters): LengthAwarePaginator
  {
    abort_unless(OwnershipLedger::ready(), 503);
    $query = $this->installations();
    if ($filters['kind'] ?? null) {
      $query->where('kind', $filters['kind']);
    }
    if (isset($filters['package'])) {
      $query->whereLike('handle', '%'.$filters['package'].'%');
    }
    $rows = $this->reports($query->get(), false)->pluck('summary')
      ->filter(function (array $row) use ($filters): bool {
        foreach (array_filter($filters, fn ($v) => $v !== null && $v !== '') as $field => $value) {
          $match = match ($field) {
            'package' => str_contains(strtolower($row['package']), strtolower($value)),
            'version' => in_array($value, $row['versions'], true),
            'site' => in_array((int) $value, $row['site_ids'], true),
            'since' => $row['removed_at'] && substr($row['removed_at'], 0, 10) >= $value,
            'removed' => ($row['removed_at'] !== null) === ($value === 'yes'),
            'size' => $value === ($row['estimated_bytes'] === null ? 'unknown' : ($row['estimated_bytes'] < 1048576 ? 'small' : 'large')),
            'verification' => in_array($value, $row['verification'], true),
            'blocker' => match ($value) {
              'any' => $row['blockers'] !== [], 'none' => $row['blockers'] === [],
              default => in_array($value, $row['blockers'], true),
            },
            default => true,
          };
          if (! $match) {
            return false;
          }
        }

        return true;
      })->values();
    $page = (int) ($filters['page'] ?? 1);
    $limit = AdminPagination::perPage();

    return new LengthAwarePaginator($rows->forPage($page, $limit)->values(), $rows->count(), $limit, $page,
      ['path' => request()->url(), 'query' => array_diff_key($filters, ['page' => true])]);
  }

  /** Five-minute signed snapshot, with no executable token or server-side plan record. */
  public function preview(int $id, string $actor, array $options): array
  {
    abort_unless(OwnershipLedger::ready(), 503);
    $selected = $this->installations()->where('id', $id)->first();
    abort_unless($selected, 404);
    $versions = $this->installations()->where(['generation' => $selected->generation, 'kind' => $selected->kind,
      'handle' => $selected->handle])->get();
    $scope = $options['scope'] ?? 'all';
    $measure = (bool) ($options['measure'] ?? false);
    $report = $this->reports($versions, true, $measure, $scope)->first();
    $expires = now()->addMinutes(5);
    $signed = [$actor, $selected->root_hash, $selected->generation, $id, $scope, $measure,
      $expires->timestamp, $versions, $report];
    $signature = hash_hmac('sha256', json_encode($signed, JSON_THROW_ON_ERROR), app('encrypter')->getKey());

    return [
      'preview_id' => $signature, 'expires_at' => $expires->toIso8601String(),
      'scope' => $scope, 'measured_tables' => $report['measured_tables'], 'executable' => false,
      'summary' => $report['summary'], 'groups' => $report['groups'],
    ];
  }

  private function reports(Collection $installs, bool $detail, bool $measure = false, string $scope = 'all'): Collection
  {
    if ($installs->isEmpty()) {
      return collect();
    }
    $claims = DB::table('wbcms_ext_owners as o')->join('wbcms_ext_resources as r', 'r.id', '=', 'o.resource_id')
      ->whereIntegerInRaw('o.install_id', $installs->pluck('id'))->orderByDesc('o.install_id')->orderByDesc('o.id')
      ->get(['o.*', 'r.kind', 'r.locator', 'r.identity_hash', 'r.verification', 'r.last_seen_at']);
    $bindings = DB::table('wbcms_ext_bindings')->whereIntegerInRaw('owner_id', $claims->pluck('id'))->orderBy('id')->get()->groupBy('owner_id');
    $consumers = $this->consumerSites($claims);
    $jobs = $this->activeJobs($claims);
    $removals = DB::table('wbcms_ext_operations')->where('action', 'erase')
      ->whereIntegerInRaw('install_id', $installs->pluck('id'))->orderByDesc('id')
      ->get(['install_id', 'status'])->unique('install_id')->keyBy('install_id');
    $claims = $claims->groupBy('install_id');
    $tables = $this->tableMetadata();
    $blocks = $this->blockSites($installs->where('kind', 'plugin')->pluck('handle')->unique());
    $native = [
      'theme' => Schema::hasTable('wbcms_theme_versions') ? DB::table('wbcms_theme_versions')->pluck('id')->flip() : collect(),
      'language' => Schema::hasTable('wbcms_native_language_packs') ? DB::table('wbcms_native_language_packs')->pluck('code')->flip() : collect(),
      'migration' => Schema::hasTable('migrations') ? DB::table('migrations')->pluck('migration')->flip() : collect(),
    ];

    return $installs->groupBy(fn ($i) => $i->kind.':'.$i->handle.':'.$i->generation)
      ->map(function ($versions) use ($claims, $bindings, $tables, $blocks, $jobs, $consumers, $removals, $native, $detail, $measure, $scope): array {
        $current = $versions->first(fn ($v) => ! in_array($v->status, ['superseded', 'archive', 'partial'], true)) ?? $versions->first();
        $removed = $versions->where('status', 'removed')->max('ended_at');
        $owners = $versions->flatMap(fn ($v) => $claims->get($v->id, collect())->all());
        $relations = $owners->flatMap(fn ($owner) => $bindings->get($owner->id, collect())->all());
        $sites = $relations->where('kind', 'site')->pluck('reference')->filter(fn ($id) => ctype_digit((string) $id))->map(fn ($id) => (int) $id);
        $usage = $current->kind === 'plugin' ? $blocks->get($current->handle, collect()) : collect();
        $pending = $jobs->only($owners->where('kind', 'job')->pluck('locator')->all());
        $linked = $consumers->only($owners->pluck('resource_id')->all());
        $sites = $sites->merge($linked->flatten()->all())->merge($usage->pluck('site_id'))->map(fn ($id) => (int) $id)->filter()->unique()->sort()->values();
        $history = $versions->contains(fn ($i) => in_array($i->status, ['partial', 'observing', 'legacy', 'archive'], true));
        $blockers = $history || $owners->isEmpty() ? ['history'] : [];
        if ($sites->isNotEmpty() || $usage->isNotEmpty()) {
          $blockers[] = 'dependency';
        }
        $groups = ['delete' => [], 'keep' => [], 'blocked' => [], 'external' => []];
        $verification = [];
        $bytes = 0;
        $known = $owners->contains('kind', 'table');
        $measured = 0;
        $byResource = $owners->groupBy('resource_id');
        foreach ($byResource as $id => $items) {
          $owner = $items->first();
          $kind = in_array($owner->kind, self::KINDS, true) ? $owner->kind : 'unknown';
          $table = $kind === 'table' ? ($tables[$owner->locator] ?? null) : null;
          $missing = $kind === 'table' ? ! $table : (isset($native[$kind]) && ! $native[$kind]->has($owner->locator));
          $state = match (true) {
            $owner->verification === 'conflict' => 'conflict',
            $owner->verification === 'shared' || $items->contains('sharing', 'shared') => 'shared',
            $missing => 'missing',
            $kind === 'table' && (! $this->canMeasure($owner) || ! $this->schemaMatches($owner, $bindings)) => 'unverified',
            in_array($owner->verification, ['native', 'created'], true) && $owner->role === 'owner' => 'verified',
            default => 'unverified',
          };
          $links = $items->flatMap(fn ($i) => $bindings->get($i->id, collect())->all());
          $dependency = $linked->has($id) || $links->whereIn('kind', ['media', 'site', 'foreign_table', 'block_type'])->isNotEmpty()
            || ($kind === 'block' && $usage->isNotEmpty())
            || ($kind === 'job' && $pending->has($owner->locator));
          $reason = match (true) {
            $kind === 'external' => 'manual',
            $dependency => 'dependency',
            $state !== 'verified' => 'ownership',
            $history => 'history',
            default => null,
          };
          if ($reason) {
            $blockers[] = $reason;
          }
          $verification[] = $state;
          $size = $state === 'verified' && $kind === 'table' ? ($table['size'] ?? null) : null;
          if ($size === null && ! in_array($kind, ['migration', 'block', 'job', 'permission', 'system_page', 'content_source', 'external'], true)) {
            $known = false;
          }
          $bytes += (int) $size;
          if (! $detail || ($scope !== 'all' && ! $items->contains('scope', $scope))) {
            continue;
          }
          $count = null;
          if ($measure && $measured < 5 && $table && $state === 'verified' && ! $history && ! $dependency) {
            $measured++;
            $count = $this->countRows($owner->locator);
          }
          $group = $kind === 'external' ? 'external' : ($reason ? 'blocked' : 'keep');
          $groups[$group][] = [
            'id' => (int) $id, 'kind' => $kind, 'verification' => $state, 'blocker' => $reason,
            'estimated_bytes' => $size, 'rows' => $count,
            'check' => $this->manualCheck($links), 'responsible' => $this->responsible($links),
          ];
        }
        $versionsList = $versions->pluck('version')->map(fn ($version) => self::version($version))->unique()->values();
        $summary = [
          'id' => (int) $current->id, 'kind' => $current->kind, 'package' => preg_match('/\A[a-zA-Z0-9][a-zA-Z0-9._-]{0,189}\z/', $current->handle) ? $current->handle : 'unknown',
          'version' => self::version($current->version), 'versions' => $versionsList->all(),
          'removal_status' => $removals->get($current->id)?->status,
          'removed_at' => $removed ? Carbon::parse($removed)->toIso8601String() : null,
          'site_ids' => $sites->all(), 'estimated_bytes' => $known ? $bytes : null,
          'verification' => array_values(array_unique($verification ?: ['unverified'])),
          'blockers' => array_values(array_unique($blockers)), 'resource_count' => $byResource->count(),
        ];

        return compact('summary', 'groups') + ['measured_tables' => $measured,
          'evidence' => $detail ? [$owners, $relations, $usage, $pending, $linked] : null];
      })->values();
  }

  private static function version(string $value): string
  {
    return preg_match('/\A[vV]?[0-9][a-zA-Z0-9._+-]{0,189}\z/', $value) ? $value : 'unknown';
  }

  private function tableMetadata(): array
  {
    if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
      return array_column(Schema::getTables(DB::getDatabaseName()), null, 'name');
    }

    if (DB::getDriverName() === 'sqlite') {
      $names = DB::table('sqlite_master')->where('type', 'table')->pluck('name')->all();

      return array_fill_keys($names, ['size' => null]);
    }

    return array_fill_keys(Schema::getTableListing(null, false), ['size' => null]);
  }

  private function activeJobs(Collection $claims): Collection
  {
    $keys = $claims->where('kind', 'job')->pluck('locator')->unique();
    if ($keys->isEmpty() || ! Schema::hasTable('wbcms_job_runs')) {
      return collect();
    }

    return DB::table('wbcms_job_runs')->whereIn('job_key', $keys->all())
      ->whereIn('state', ['queued', 'running', 'paused'])->orderBy('id')
      ->get(['id', 'job_key', 'state'])->groupBy('job_key');
  }

  /** Join current native consumers by exact provider key, including disabled rules and draft blocks. */
  private function consumerSites(Collection $claims): Collection
  {
    $sites = [];
    foreach (['system_page', 'content_source'] as $kind) {
      $keys = $claims->where('kind', $kind)->filter(fn ($row) => is_string($row->locator)
        && hash_equals($row->identity_hash, hash('sha256', $kind."\0".$row->locator)))->pluck('resource_id', 'locator');
      if ($keys->isEmpty()) {
        continue;
      }
      [$table, $column] = $kind === 'system_page'
        ? ['wbcms_system_pages', 'key'] : ['wbcms_automatic_page_rules', 'source_handle'];
      if (Schema::hasTable($table)) {
        foreach (DB::table($table)->whereIn($column, $keys->keys())->distinct()->get([$column, 'site_id']) as $row) {
          if ($keys->has($row->{$column})) {
            $sites[$keys[$row->{$column}]][] = $row->site_id;
          }
        }
      }
      if ($kind !== 'content_source' || ! Schema::hasTable('wbcms_setting_documents')) {
        continue;
      }
      foreach (['wbcms_block_content_collections', 'wbcms_block_content_bindings'] as $source) {
        if (! Schema::hasTable($source)) {
          continue;
        }
        $rows = DB::table($source.' as c')
          ->join('wbcms_setting_documents as d', 'd.id', '=', 'c.document_id')
          ->join('wbcms_blocks as b', 'b.id', '=', 'd.block_id')
          ->leftJoin('wbcms_pages as p', 'b.page_id', '=', 'p.id')
          ->leftJoin('wbcms_shared_slot_blocks as link', 'link.block_id', '=', 'b.id')
          ->leftJoin('wbcms_shared_slots as slot', 'slot.id', '=', 'link.shared_slot_id')
          ->whereIn('c.source', $keys->keys())->where('c.source_kind', 'string')
          ->selectRaw('c.source, COALESCE(slot.site_id, p.site_id) as site_id')->distinct()->get();
        foreach ($rows as $row) {
          if ($keys->has($row->source)) {
            $sites[$keys[$row->source]][] = $row->site_id;
          }
        }
      }
    }

    return collect($sites)->map(fn ($ids) => collect($ids)->unique()->sort()->values()->all());
  }

  private function blockSites(Collection $handles): Collection
  {
    if ($handles->isEmpty() || ! Schema::hasTable('wbcms_plugin_block_owners')) {
      return collect();
    }

    return DB::table('wbcms_plugin_block_owners as o')
      ->join('wbcms_blocks as b', 'b.block_type_id', '=', 'o.block_type_id')
      ->leftJoin('wbcms_pages as p', 'b.page_id', '=', 'p.id')
      ->leftJoin('wbcms_shared_slot_blocks as link', 'link.block_id', '=', 'b.id')
      ->leftJoin('wbcms_shared_slots as slot', 'slot.id', '=', 'link.shared_slot_id')
      ->whereIn('o.plugin_handle', $handles->all())
      ->selectRaw('o.plugin_handle, COALESCE(slot.site_id, p.site_id) as site_id, b.block_type_id, COUNT(*) as uses_count, MAX(b.id) as last_block')
      ->groupBy('o.plugin_handle', 'slot.site_id', 'p.site_id', 'b.block_type_id')->orderBy('b.block_type_id')
      ->get()->groupBy('plugin_handle');
  }

  private function schemaMatches(object $owner, Collection $bindings): bool
  {
    $expected = $bindings->get($owner->id, collect())->where('kind', 'expected_column')->pluck('reference')->sort()->values()->all();
    if ($expected === []) {
      return false;
    }
    $actual = Schema::getColumnListing($owner->locator);
    sort($actual, SORT_STRING);

    return $expected === $actual;
  }

  private function canMeasure(object $owner): bool
  {
    return $owner->evidence === 'created' && $owner->sharing === 'exclusive'
      && preg_match('/\A[a-z][a-z0-9_]{0,63}\z/', $owner->locator)
      && ! str_starts_with($owner->locator, 'wbcms_')
      && ! in_array($owner->locator, ['users', 'migrations', 'jobs', 'sessions'], true)
      && hash_equals($owner->identity_hash, hash('sha256', "table\0".$owner->locator));
  }

  private function countRows(string $table): ?array
  {
    try {
      $sample = DB::table($table)->selectRaw('1 AS present')->limit(1001);
      $count = DB::query()->fromSub($sample, 'bounded_rows')->count();

      return ['value' => min(1000, $count), 'exact' => $count <= 1000];
    } catch (QueryException) {
      return null;
    }
  }

  private function manualCheck(Collection $links): ?string
  {
    $value = $links->firstWhere('kind', 'check')?->reference;

    return in_array($value, ['review_sessions', 'review_storage', 'review_endpoints', 'review_subscriptions', 'review_access', 'review_workers'], true) ? $value : null;
  }

  private function responsible(Collection $links): ?string
  {
    $value = $links->firstWhere('kind', 'responsible')?->reference;

    return in_array($value, ['operator', 'provider', 'user'], true) ? $value : null;
  }
}
