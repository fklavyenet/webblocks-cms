<?php

namespace WebBlocks\Cms\Support\Revisions;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use stdClass;
use WebBlocks\Cms\Models\CmsModel;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\PageRevision;
use WebBlocks\Cms\Models\SharedSlot;
use WebBlocks\Cms\Models\SharedSlotRevision;
use WebBlocks\Cms\Support\Relational\SettingScalar;
use WebBlocks\Cms\Support\Relational\SnapshotFields;

final class RevisionGraphStore
{
  private ?\WeakMap $availability = null;

  public function available(): bool
  {
    $this->availability ??= new \WeakMap;
    $connection = DB::connection();

    if (isset($this->availability[$connection])) {
      return true;
    }
    if (! Schema::hasTable('wbcms_revision_manifests')) {
      return false;
    }
    $this->availability[$connection] = true;

    return true;
  }

  public function clear(): void
  {
    $this->availability = new \WeakMap;
  }

  public static function revisionKey(CmsModel $revision): string
  {
    return $revision instanceof PageRevision ? 'page_revision_id' : 'shared_slot_revision_id';
  }

  public static function owner(CmsModel $revision): Page|SharedSlot
  {
    return $revision instanceof PageRevision
      ? Page::query()->lockForUpdate()->findOrFail($revision->page_id)
      : SharedSlot::query()->lockForUpdate()->findOrFail($revision->shared_slot_id);
  }

  public static function ownerIdentity(Page|SharedSlot $owner): array
  {
    return [$owner instanceof Page ? 'page_id' : 'shared_slot_id' => $owner->id];
  }

  public function supports(CmsModel $model, string $attribute): bool
  {
    return $attribute === 'snapshot' && ($model instanceof PageRevision || $model instanceof SharedSlotRevision) && $this->available();
  }

  public function read(CmsModel $revision): array
  {
    return DB::transaction(function () use ($revision): array {
      $manifest = DB::table('wbcms_revision_manifests')->where(self::revisionKey($revision), $revision->id)->sharedLock()->first();
      if ($manifest === null) {
        return [false, null];
      }

      return [true, $this->roots([$manifest->root_id])[(int) $manifest->root_id]];
    });
  }

  public function prime(Collection $models): void
  {
    $models = $models->filter(fn ($model) => ! $model->persistentDocumentsPrimed() && array_key_exists('site_id', $model->getAttributes()));
    if ($models->isEmpty() || ! ($models->first() instanceof PageRevision || $models->first() instanceof SharedSlotRevision) || ! $this->available()) {
      return;
    }
    DB::transaction(function () use ($models): void {
      $key = self::revisionKey($models->first());
      foreach ($models->chunk(50) as $chunk) {
        $manifests = DB::table('wbcms_revision_manifests')->whereIn($key, $chunk->modelKeys())->sharedLock()->get()->keyBy($key);
        $values = $this->roots($manifests->pluck('root_id')->all());
        foreach ($chunk as $model) {
          if ($manifest = $manifests->get($model->id)) {
            $model->seedRelationalValue('snapshot', $values[(int) $manifest->root_id]);
            $model->markPersistentDocumentsPrimed();
          }
        }
      }
    });
  }

  public function write(CmsModel $revision, mixed $snapshot): void
  {
    if (! is_array($snapshot)) {
      throw new RuntimeException('A revision snapshot must be an array.');
    }
    $owner = self::owner($revision);
    $identity = self::ownerIdentity($owner);
    $known = [];
    foreach (DB::table('wbcms_revision_components')->where($identity)->sharedLock()->get(['id', 'identity_key', 'content_hash']) as $row) {
      $known[$row->identity_key.':'.$row->content_hash] = (int) $row->id;
    }
    $root = $this->encode($snapshot, [], [], [], $identity, $known);
    $bytes = strlen(json_encode($snapshot, JSON_THROW_ON_ERROR));
    DB::table('wbcms_revision_manifests')->updateOrInsert([self::revisionKey($revision) => $revision->id], [
      'root_id' => $root, 'format_version' => 1, 'payload_bytes' => $bytes,
    ]);
    // Conversion replaces its old representation only after the new graph is complete.
    DB::table('wbcms_persistent_documents')->where(self::revisionKey($revision), $revision->id)->where('attribute', 'snapshot')->delete();
    $this->collect($owner);
  }

  /** Called under the same owner lock as capture/pruning; never a deferred queue. */
  public function collect(Page|SharedSlot $owner): int
  {
    $removed = 0;
    do {
      $ids = DB::table('wbcms_revision_components as c')->where(array_combine(
        array_map(fn ($column) => 'c.'.$column, array_keys(self::ownerIdentity($owner))), array_values(self::ownerIdentity($owner)),
      ))->whereNotExists(fn ($q) => $q->selectRaw('1')->from('wbcms_revision_manifests as m')->whereColumn('m.root_id', 'c.id')->sharedLock())
        ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('wbcms_revision_component_links as l')->whereColumn('l.child_id', 'c.id')->sharedLock())
        ->orderBy('c.id')->limit(500)->lockForUpdate()->pluck('c.id');
      if ($ids->isEmpty()) {
        break;
      }
      $removed += DB::table('wbcms_revision_components')->whereIn('id', $ids)->delete();
    } while (true);

    return $removed;
  }

  private function encode(mixed $value, array $path, array $positions, array $scope, array $owner, array &$known): int
  {
    $kind = is_array($value) ? 'array' : ($value instanceof stdClass ? 'object' : 'value');
    if (is_string($value) && in_array(end($path), ['settings', 'meta'], true)) {
      $decoded = json_decode($value);
      if (json_last_error() === JSON_ERROR_NONE && (is_array($decoded) || $decoded instanceof stdClass)) {
        $value = $decoded;
        $kind = is_array($decoded) ? 'json_array' : 'json_object';
      }
    }
    $links = $groups = [];
    if ($kind !== 'value') {
      $position = 0;
      foreach ($value as $key => $child) {
        $childPath = [...$path, $key];
        $childPositions = [...$positions, $position];
        $binding = SnapshotFields::binding($childPath, $childPositions, array_fill(0, 30, 0), 0);
        if ($binding !== null && SettingScalar::pack($binding[2], $binding[3], $child) !== null) {
          [$family, , $field, $type] = $binding;
          if ($family === 'snapshot_blocks' && in_array($field, RevisionGraphSchema::PLACEMENT_FIELDS, true)) {
            $family = 'snapshot_placements';
          }
          if (isset($groups[$family][$field])) {
            // Maps such as caption tracks and application values contain several
            // entries of one declared field; each entry remains a typed record.
            $childId = $this->record($family, [$field => ['position' => $position, 'key' => $key, 'value' => $child]], [...$scope, 'entry', $key], $owner, $known);
            $links[] = ['position' => $position, 'child_id' => $childId, 'key_kind' => 'fields', 'key_text' => null, 'key_integer' => null];
          } else {
            $groups[$family][$field] = ['position' => $position, 'key' => $key, 'value' => $child];
          }
        } else {
          $scopeKey = $key;
          if (is_int($key) && is_array($child)) {
            $scopeKey = $child['revision_key'] ?? (isset($child['locale_id']) ? 'locale:'.$child['locale_id'] : ($child['snapshot_id'] ?? $key));
          }
          $childId = $this->encode($child, $childPath, $childPositions, [...$scope, $scopeKey], $owner, $known);
          $links[] = ['position' => $position, 'child_id' => $childId, 'key_kind' => is_int($key) ? 'integer' : 'string', 'key_text' => is_string($key) ? $key : null, 'key_integer' => is_int($key) ? $key : null];
        }
        $position++;
      }
      foreach ($groups as $family => $fields) {
        $childId = $this->record($family, $fields, $scope, $owner, $known);
        $links[] = ['position' => min(array_column($fields, 'position')), 'child_id' => $childId, 'key_kind' => 'fields', 'key_text' => null, 'key_integer' => null];
      }
    }
    $packed = $kind === 'value' ? SettingScalar::pack('value', 'variant', $value) : [];
    if ($packed === null) {
      throw new RuntimeException('Unsupported revision component value.');
    }
    usort($links, fn ($a, $b) => $a['position'] <=> $b['position']);
    $hash = hash('sha256', serialize([$kind, $kind === 'value' ? $value : null, $links]));
    $identity = hash('sha256', serialize($scope));
    $lookup = $identity.':'.$hash;
    if (isset($known[$lookup])) {
      return $known[$lookup];
    }
    $id = (int) DB::table('wbcms_revision_components')->insertGetId($owner + [
      'identity_key' => $identity, 'content_hash' => $hash, 'kind' => $kind, 'record_family' => null,
      'payload_bytes' => $kind === 'value' ? strlen(serialize($value)) : 0,
    ] + $packed);
    if ($links !== []) {
      foreach (array_chunk($links, 250) as $chunk) {
        DB::table('wbcms_revision_component_links')->insert(array_map(fn ($link) => ['parent_id' => $id] + $link, $chunk));
      }
    }

    return $known[$lookup] = $id;
  }

  private function record(string $family, array $fields, array $scope, array $owner, array &$known): int
  {
    $identity = hash('sha256', serialize([...$scope, 'fields:'.$family]));
    $hash = hash('sha256', serialize($fields));
    $lookup = $identity.':'.$hash;
    if (isset($known[$lookup])) {
      return $known[$lookup];
    }
    $id = (int) DB::table('wbcms_revision_components')->insertGetId($owner + [
      'identity_key' => $identity, 'content_hash' => $hash, 'kind' => 'record', 'record_family' => $family,
      'payload_bytes' => strlen(serialize(array_map(fn ($field) => $field['value'], $fields))),
    ]);
    $row = ['component_id' => $id];
    foreach ($fields as $field => $item) {
      $row += SettingScalar::pack($field, RevisionGraphSchema::definitions()[$family][$field], $item['value']);
      $row[$field.'_position'] = $item['position'];
      $row[$field.'_key'] = $item['key'];
    }
    DB::table(RevisionGraphSchema::table($family))->insert($row);

    return $known[$lookup] = $id;
  }

  private function roots(array $roots): array
  {
    $parts = $links = $records = [];
    $pending = array_unique(array_map('intval', $roots));
    while ($pending !== []) {
      $next = [];
      foreach (array_chunk($pending, 300) as $chunk) {
        foreach (DB::table('wbcms_revision_components')->whereIn('id', $chunk)->sharedLock()->get() as $part) {
          $parts[(int) $part->id] = $part;
        }
        foreach (DB::table('wbcms_revision_component_links')->whereIn('parent_id', $chunk)->orderBy('position')->sharedLock()->get() as $link) {
          $links[(int) $link->parent_id][] = $link;
          if (! isset($parts[(int) $link->child_id])) {
            $next[(int) $link->child_id] = (int) $link->child_id;
          }
        }
      }
      $pending = array_values(array_diff($next, array_keys($parts)));
    }
    $families = [];
    foreach ($parts as $part) {
      if ($part->kind === 'record') {
        $families[$part->record_family][] = $part->id;
      }
    }
    foreach ($families as $family => $ids) {
      foreach (array_chunk($ids, 300) as $chunk) {
        foreach (DB::table(RevisionGraphSchema::table($family))->whereIn('component_id', $chunk)->sharedLock()->get() as $record) {
          $records[(int) $record->component_id] = $record;
        }
      }
    }
    $cache = $visiting = [];
    $read = function (int $id) use (&$read, &$cache, &$visiting, $parts, $links, $records): mixed {
      if (array_key_exists($id, $cache)) {
        return $cache[$id];
      }
      if (! isset($parts[$id]) || isset($visiting[$id])) {
        throw new RuntimeException('The revision graph is incomplete or cyclic.');
      }
      $visiting[$id] = true;
      $part = $parts[$id];
      if ($part->kind === 'value') {
        $value = SettingScalar::unpack($part, 'value', 'variant');
      } elseif ($part->kind === 'record') {
        $row = $records[$id] ?? throw new RuntimeException('Revision fields are missing.');
        $value = [];
        foreach (RevisionGraphSchema::definitions()[$part->record_family] as $field => $type) {
          if ($row->{$field.'_position'} !== null) {
            $value[(int) $row->{$field.'_position'}] = [$row->{$field.'_key'}, SettingScalar::unpack($row, $field, $type)];
          }
        }
      } else {
        $items = [];
        foreach ($links[$id] ?? [] as $link) {
          $child = $read((int) $link->child_id);
          if ($link->key_kind === 'fields') {
            $items += $child;
          } else {
            $key = $link->key_kind === 'integer' ? (int) $link->key_integer : $link->key_text;
            $items[(int) $link->position] = [$key, $child];
          }
        }
        ksort($items);
        $value = in_array($part->kind, ['object', 'json_object'], true) ? new stdClass : [];
        foreach ($items as [$key, $child]) {
          if ($value instanceof stdClass) {
            $value->{(string) $key} = $child;
          } else {
            $value[$key] = $child;
          }
        }
        if (in_array($part->kind, ['json_array', 'json_object'], true)) {
          $value = json_encode($value, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        }
      }
      unset($visiting[$id]);

      return $cache[$id] = $value;
    };
    $values = [];
    foreach ($roots as $root) {
      $values[(int) $root] = $read((int) $root);
    }

    return $values;
  }
}
