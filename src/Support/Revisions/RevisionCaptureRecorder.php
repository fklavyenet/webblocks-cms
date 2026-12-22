<?php

namespace WebBlocks\Cms\Support\Revisions;

use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use WebBlocks\Cms\Models\CmsModel;
use WebBlocks\Cms\Models\PageRevision;
use WebBlocks\Cms\Models\RevisionCaptureEvent;

class RevisionCaptureRecorder
{
  public function record(CmsModel $owner, string $revisionModel, string $ownerKey, Closure $snapshot, array $metadata, bool $force = false): CmsModel
  {
    return DB::transaction(function () use ($owner, $revisionModel, $ownerKey, $snapshot, $metadata, $force): CmsModel {
      // Serialize capture/deduplication with editing and restore-candidate preparation.
      $owner = $owner->newQuery()->lockForUpdate()->findOrFail($owner->getKey());
      app(RevisionMaintenance::class)->admit($owner);
      $payload = $snapshot($owner);
      $table = (new $revisionModel)->getTable();
      $ready = Schema::hasColumn($table, 'snapshot_hash') && Schema::hasColumn($table, 'snapshot_bytes') && Schema::hasTable('wbcms_revision_capture_events');
      $hash = SnapshotContent::hash($payload);
      $revision = null;

      if ($ready && ! $force) {
        $latest = $revisionModel::query()->where($ownerKey, $owner->getKey())->latest('id')->lockForUpdate()->first(['id', 'snapshot_hash']);
        if ($latest) {
          if ($latest->snapshot_hash === null) {
            $latest = (new $revisionModel)->newFromBuilder((array) DB::table($table)->where('id', $latest->id)->lockForUpdate()->first());
            $this->measure($latest, SnapshotContent::hash($latest->snapshot ?? []));
          }
          if (hash_equals($hash, $latest->snapshot_hash)) {
            $revision = (new $revisionModel)->newFromBuilder((array) DB::table($table)->where('id', $latest->id)->lockForUpdate()->first());
          }
        }
      }

      $created = $revision === null;
      if ($created) {
        $sequence = app(RevisionGraphStore::class)->available() ? app(RevisionRetention::class)->nextSequence($owner) : null;
        foreach (['restored_from_page_revision_id', 'restored_from_shared_slot_revision_id'] as $reference) {
          if (($metadata[$reference] ?? null) !== null && ! $revisionModel::query()->whereKey($metadata[$reference])->sharedLock()->first(['id'])) {
            $metadata[$reference] = null;
          }
        }
        $revision = $revisionModel::query()->create([
          ...$metadata,
          ...($sequence === null ? [] : ['revision_sequence' => $sequence]),
          $ownerKey => $owner->getKey(),
          'site_id' => $owner->site_id,
          'snapshot' => $payload,
        ]);
        if ($ready) {
          $this->measure($revision, $hash);
        }
      }

      if ($ready) {
        RevisionCaptureEvent::query()->create([
          'page_revision_id' => $revision instanceof PageRevision ? $revision->id : null,
          'shared_slot_revision_id' => $revision instanceof PageRevision ? null : $revision->id,
          'created_by_user_id' => $metadata['created_by_user_id'] ?? null,
          'source' => $metadata['source'] ?? null,
          'event' => $metadata['event'] ?? null,
          'label' => $metadata['label'] ?? null,
          'reason' => $metadata['reason'] ?? $metadata['summary'] ?? null,
          'snapshot_created' => $created,
        ]);
        $eventKey = $revision instanceof PageRevision ? 'page_revision_id' : 'shared_slot_revision_id';
        $boundary = RevisionCaptureEvent::query()->where($eventKey, $revision->id)->latest('id')->skip(199)->lockForUpdate()->value('id');
        if ($boundary !== null) {
          RevisionCaptureEvent::query()->where($eventKey, $revision->id)->where('id', '<', $boundary)->delete();
        }
      }
      if (app(RevisionGraphStore::class)->available()) {
        app(RevisionRetention::class)->enforce($owner);
      }

      return $revision;
    });
  }

  private function measure(CmsModel $revision, string $hash): void
  {
    // Measure the database representation once, outside any ordered query.
    $bytes = (int) (RevisionPayloadSizes::forIds($revision->getTable(), [$revision->id])[$revision->id] ?? 0);
    $attributes = ['snapshot_hash' => $hash, 'snapshot_bytes' => $bytes, 'updated_at' => $revision->freshTimestampString()];
    // These metadata columns do not require reading and rewriting the snapshot.
    $revision->newQuery()->whereKey($revision->getKey())->update($attributes);
    $revision->forceFill($attributes)->syncOriginalAttributes(array_keys($attributes));
  }
}
