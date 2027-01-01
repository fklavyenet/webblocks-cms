<?php

namespace WebBlocks\Cms\Support\Extensions\Ownership;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use WebBlocks\Cms\Support\Database\RequestSchema;
use WebBlocks\Cms\Support\Plugins\InstalledPluginRepository;

/** Append observations only. Neither a declaration nor verified evidence grants a destructive capability. */
final class OwnershipLedger
{
  public static function ready(): bool
  {
    return app(RequestSchema::class)->hasTable('wbcms_ext_steps');
  }

  public static function root(string $kind): string
  {
    if ($kind !== 'plugin') {
      return hash('sha256', 'webblocks-cms/native');
    }
    $root = app(InstalledPluginRepository::class)->rootPath();

    return hash('sha256', realpath($root) ?: $root);
  }

  public static function installs(string $kind, string $handle)
  {
    return DB::table('wbcms_ext_installs')->where(['product' => 'webblocks-cms', 'root_hash' => self::root($kind),
      'kind' => $kind, 'handle' => $handle])->orderByDesc('id');
  }

  public static function begin(string $kind, string $handle, string $version, ?string $checksum, string $action, bool $declared = false): object
  {
    return DB::transaction(function () use ($kind, $handle, $version, $checksum, $action, $declared): object {
      $prior = self::installs($kind, $handle)->where('status', '<>', 'archive')->lockForUpdate()->first();
      if ($action === 'update') {
        $prior = self::installs($kind, $handle)->whereIn('status', ['active', 'installed', 'disabled', 'legacy'])
          ->lockForUpdate()->first() ?? $prior;
      }
      $continue = $prior && in_array($action, ['update', 'retry'], true) && $prior->status !== 'removed';
      $related = $action === 'archive'
        ? self::installs($kind, $handle)->where('version', $version)->where('status', 'legacy')->first()
        : null;
      $id = DB::table('wbcms_ext_installs')->insertGetId([
        'root_hash' => self::root($kind), 'product' => 'webblocks-cms', 'kind' => $kind, 'handle' => $handle,
        'version' => $version, 'zip_sha256' => $checksum, 'manifest_schema' => $declared ? 1 : null,
        'previous_id' => $action === 'archive' ? $related?->id : $prior?->id,
        'generation' => $related?->generation ?? ($continue ? $prior->generation : (string) Str::uuid()),
        'status' => 'observing', 'started_at' => now(),
      ]);
      $install = DB::table('wbcms_ext_installs')->find($id);
      $install->operation = self::operation($id, $action, false);

      return $install;
    });
  }

  public static function operation(int $id, string $action, bool $finished = true): int
  {
    $user = app()->bound('request') ? request()->user() : null;
    $actor = $user instanceof Authenticatable ? $user->getAuthIdentifier() : null;

    return DB::table('wbcms_ext_operations')->insertGetId([
      'install_id' => $id, 'action' => $action, 'actor_id' => is_numeric($actor) ? $actor : null,
      'operation_key' => (string) Str::uuid(), 'started_at' => now(),
      'status' => $finished ? 'complete' : 'running', 'finished_at' => $finished ? now() : null,
    ]);
  }

  public static function finish(object $install, string $status = 'installed'): void
  {
    DB::transaction(function () use ($install, $status): void {
      if (in_array($status, ['installed', 'active'], true) && $install->kind !== 'theme') {
        self::supersede($install);
      }
      DB::table('wbcms_ext_installs')->where('id', $install->id)->update(['status' => $status]);
      DB::table('wbcms_ext_operations')->where('id', $install->operation)->update([
        'status' => $status === 'partial' ? 'failed' : 'complete', 'finished_at' => now(), 'result_code' => $status,
      ]);
    });
  }

  private static function supersede(object $install): void
  {
    $others = self::installs($install->kind, $install->handle)->where('id', '<>', $install->id)
      ->whereIn('status', ['installed', 'disabled', 'active', 'legacy'])->lockForUpdate()->pluck('id');
    DB::table('wbcms_ext_installs')->whereIn('id', $others)->update(['status' => 'superseded', 'ended_at' => now()]);
    DB::table('wbcms_ext_owners')->whereIn('install_id', $others)->whereNull('valid_until')->update(['valid_until' => now()]);
  }

  public static function transition(string $kind, string $handle, ?string $version, string $status): void
  {
    if (! self::ready()) {
      return;
    }
    DB::transaction(function () use ($kind, $handle, $version, $status): void {
      $query = self::installs($kind, $handle)->whereNotIn('status', ['archive', 'removed']);
      if ($version !== null) {
        $query->where('version', $version);
      } else {
        $query->whereIn('status', ['installed', 'active', 'disabled', 'partial', 'legacy']);
      }
      $item = $query->lockForUpdate()->first();
      if (! $item || $item->status === 'observing' || $item->status === $status || ($item->status === 'partial' && $status === 'disabled')) {
        return;
      }
      $action = $status;
      if ($status === 'active') {
        $action = $item->status === 'superseded' ? 'rollback' : 'enable';
        self::supersede($item);
      }
      $ids = [$item->id];
      if ($kind === 'plugin' && $status === 'removed') {
        $ids = self::installs($kind, $handle)->where('generation', $item->generation)->whereNotIn('status', ['partial', 'superseded', 'archive'])->pluck('id')->all();
        $ids[] = $item->id;
      }
      $end = $status === 'removed' ? now() : null;
      DB::table('wbcms_ext_installs')->whereIn('id', $ids)->update(['status' => $status, 'ended_at' => $end]);
      DB::table('wbcms_ext_owners')->whereIn('install_id', $ids)->when($end, fn ($q) => $q->whereNull('valid_until'))
        ->update(['valid_until' => $end]);
      self::operation($item->id, $action);
    });
  }

  public static function step(int $operation, string $stage, string $target, string $status,
    ?int $resource = null, ?string $expected = null, ?string $observed = null): void
  {
    DB::table('wbcms_ext_steps')->insert([
      'operation_id' => $operation, 'stage' => $stage, 'target' => $target, 'status' => $status, 'resource_id' => $resource,
      'expected_hash' => $expected, 'observed_hash' => $observed, 'observed_at' => now(),
      'error_code' => in_array($status, ['conflict', 'mismatch', 'partial', 'unreadable'], true) ? $status : null,
    ]);
  }

  /** Resource identity belongs to the physical target, independent of the claimant's name. */
  public static function observe(object $install, array $item, string $key, string $evidence, array $bindings = [],
    ?string $expected = null, ?string $observed = null): int
  {
    return DB::transaction(function () use ($install, $item, $key, $evidence, $bindings, $expected, $observed): int {
      $kind = $item['type'];
      $hash = hash('sha256', $kind."\0".$key);
      $resource = DB::table('wbcms_ext_resources');
      $resource->insertOrIgnore(['identity_hash' => $hash, 'kind' => $kind,
        'locator' => $kind === 'file' ? null : $key, 'verification' => 'candidate', 'first_seen_at' => now(), 'last_seen_at' => now()]);
      $row = $resource->where('identity_hash', $hash)->lockForUpdate()->firstOrFail();
      $claims = DB::table('wbcms_ext_owners as o')->join('wbcms_ext_installs as i', 'i.id', '=', 'o.install_id')
        ->where('o.resource_id', $row->id)->where('i.generation', '<>', $install->generation);
      $sharing = $item['sharing'] ?? 'unknown';
      $renamed = DB::table('wbcms_ext_owners as o')->join('wbcms_ext_installs as i', 'i.id', '=', 'o.install_id')
        ->join('wbcms_ext_resources as r', 'r.id', '=', 'o.resource_id')
        ->where('i.generation', $install->generation)->where('o.declaration_id', $item['id'])->where('r.id', '<>', $row->id)
        ->get(['r.kind', 'r.locator']);
      $reused = $renamed->contains(fn ($old) => $kind !== 'table' || $old->kind !== 'table'
        || ! in_array($old->locator, $item['previous_names'] ?? [], true));
      if ($reused || ($claims->exists() && ! in_array($kind, ['theme', 'language'], true))) {
        $evidence = 'conflict';
      } elseif ($sharing === 'shared') {
        $evidence = 'shared';
      } elseif ($sharing !== 'exclusive' && $evidence === 'created') {
        $evidence = 'candidate';
      }
      $state = $evidence === 'conflict' || $row->verification === 'conflict' ? 'conflict'
        : ($row->verification === 'shared' ? 'shared' : $evidence);
      if (in_array($state, ['conflict', 'shared'], true)) {
        DB::table('wbcms_ext_owners')->where('resource_id', $row->id)->where('role', 'owner')->update(['role' => 'candidate']);
      }
      $resource->update(['verification' => $state, 'last_seen_at' => now()]);
      $role = match ($state) {
        'created', 'native' => 'owner',
        'shared', 'reference', 'manual', 'provider' => 'consumer',
        default => 'candidate',
      };
      $claim = ['install_id' => $install->id, 'resource_id' => $row->id, 'declaration_id' => $item['id']];
      DB::table('wbcms_ext_owners')->updateOrInsert($claim, [
        'role' => $role, 'evidence' => $evidence, 'scope' => $item['scope'] ?? 'installation',
        'sensitivity' => $item['sensitivity'] ?? 'unknown', 'retention' => $item['retention'] ?? 'keep',
        'sharing' => $sharing, 'since' => $item['since'] ?? null, 'until' => $item['until'] ?? null,
        'action' => $item['action'] ?? 'observe', 'valid_from' => $install->started_at,
      ]);
      $owner = DB::table('wbcms_ext_owners')->where($claim)->value('id');
      foreach ($bindings as $type => $values) {
        foreach ((array) $values as $value) {
          DB::table('wbcms_ext_bindings')->insertOrIgnore(['owner_id' => $owner, 'kind' => $type, 'reference' => $value]);
        }
      }
      self::step($install->operation, 'observe', $item['id'], $evidence, $row->id, $expected, $observed);

      return $owner;
    });
  }

  public static function native(string $kind, string $handle, string $version, string $checksum, string $identity): void
  {
    if (! self::ready()) {
      return;
    }
    $last = self::installs($kind, $handle)->where('status', 'installed')->where('version', $version)->first();
    if ($last && $last->version === $version && $last->zip_sha256 === $checksum) {
      return;
    }
    $item = self::begin($kind, $handle, $version, $checksum, $kind === 'language' && self::installs($kind, $handle)->where('status', 'installed')->exists() ? 'update' : 'install');
    self::observe($item, ['id' => 'native', 'type' => $kind, 'sharing' => 'exclusive', 'sensitivity' => 'public'],
      $identity, 'native', [$kind === 'theme' ? 'theme_version' : 'language_code' => $identity]);
    self::finish($item);
  }

  public static function bindTheme(int $version, int $site): void
  {
    if (! self::ready()) {
      return;
    }
    $owner = DB::table('wbcms_ext_bindings')->where(['kind' => 'theme_version', 'reference' => (string) $version])->value('owner_id');
    if ($owner) {
      DB::table('wbcms_ext_bindings')->insertOrIgnore(['owner_id' => $owner, 'kind' => 'site', 'reference' => (string) $site]);
    }
  }

  public static function allowsPermanentRemoval(): bool
  {
    return config('webblocks-plugins.removal_pilot') === true;
  }
}
