<?php

namespace WebBlocks\Cms\Support\Revisions;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\PageRevision;
use WebBlocks\Cms\Models\PageRevisionCandidate;
use WebBlocks\Cms\Models\SharedSlot;
use WebBlocks\Cms\Models\SharedSlotRevision;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Support\System\SystemSettings;

final class RevisionRetention
{
  public const COUNT = 'count_limit';

  public const LEGACY = 'legacy_age_and_floor';

  public const MODE_KEYS = ['page' => 'system.cleanup_page_revision_mode', 'shared_slot' => 'system.cleanup_shared_slot_revision_mode'];

  public static function kind(Page|SharedSlot $owner): string
  {
    return $owner instanceof Page ? 'page' : 'shared_slot';
  }

  public function mode(string $kind): string
  {
    if (! app(RevisionGraphStore::class)->available()) {
      return app(SystemSettings::class)->get(self::MODE_KEYS[$kind], self::LEGACY) === self::COUNT ? self::COUNT : self::LEGACY;
    }

    return DB::table('wbcms_system_settings')->where('key', self::MODE_KEYS[$kind])->sharedLock()->value('value') === self::COUNT ? self::COUNT : self::LEGACY;
  }

  public function limit(Page|SharedSlot $owner): ?int
  {
    $kind = self::kind($owner);
    if ($this->mode($kind) !== self::COUNT) {
      return null;
    }
    $key = $kind === 'page' ? SystemSettings::CLEANUP_KEEP_LATEST_PAGE_REVISIONS : SystemSettings::CLEANUP_KEEP_LATEST_SHARED_SLOT_REVISIONS;
    $value = DB::table('wbcms_system_settings')->where('key', $key)->sharedLock()->value('value');

    return max(1, min(1000, filter_var($value, FILTER_VALIDATE_INT) === false ? 3 : (int) $value));
  }

  public function nextSequence(Page|SharedSlot $owner): int
  {
    $identity = RevisionGraphStore::ownerIdentity($owner);
    $state = DB::table('wbcms_revision_owner_states')->where($identity)->lockForUpdate()->first();
    if ($state === null) {
      $class = $owner instanceof Page ? PageRevision::class : SharedSlotRevision::class;
      $sequence = (int) $class::query()->where($identity)->max('id') + 1;
      DB::table('wbcms_revision_owner_states')->insert($identity + ['last_sequence' => $sequence]);
    } else {
      $sequence = (int) $state->last_sequence + 1;
      DB::table('wbcms_revision_owner_states')->where('id', $state->id)->update(['last_sequence' => $sequence]);
    }

    return $sequence;
  }

  public function enforce(Page|SharedSlot $owner): void
  {
    if (($limit = $this->limit($owner)) !== null) {
      $this->keep($owner, $limit);
    }
  }

  public function keep(Page|SharedSlot $owner, int $keep): int
  {
    if ($keep < 0 || $keep > 1000) {
      throw new \InvalidArgumentException('Invalid revision limit.');
    }
    $class = $owner instanceof Page ? PageRevision::class : SharedSlotRevision::class;
    $ids = $class::query()->where(RevisionGraphStore::ownerIdentity($owner))->orderByDesc('revision_sequence')->orderByDesc('created_at')->orderByDesc('id')->lockForUpdate()->pluck('id')->slice($keep);

    return $this->delete($owner, $ids->all());
  }

  public function delete(Page|SharedSlot $owner, array $ids): int
  {
    if ($ids === []) {
      if (app(RevisionGraphStore::class)->available()) {
        app(RevisionGraphStore::class)->collect($owner);
      }

      return 0;
    }
    if ($owner instanceof Page && Schema::hasTable('wbcms_page_revision_candidates')) {
      foreach (PageRevisionCandidate::query()->where('page_id', $owner->id)->whereIn('page_revision_id', $ids)->where('status', PageRevisionCandidate::STATUS_READY)->lockForUpdate()->get() as $candidate) {
        $preview = $candidate->candidatePage;
        $candidate->update(['status' => PageRevisionCandidate::STATUS_EXPIRED, 'candidate_page_id' => null, 'discarded_at' => now()]);
        if ($preview && (int) $preview->setting('revision_restore_candidate.candidate_id') === (int) $candidate->id) {
          $preview->delete();
        }
      }
    }
    $class = $owner instanceof Page ? PageRevision::class : SharedSlotRevision::class;
    $deleted = $class::query()->where(RevisionGraphStore::ownerIdentity($owner))->whereIn('id', $ids)->delete();
    if (app(RevisionGraphStore::class)->available()) {
      app(RevisionGraphStore::class)->collect($owner);
    }

    return $deleted;
  }

  public function deleteOwner(Page|SharedSlot|Site $owner, \Closure $delete): mixed
  {
    return DB::transaction(function () use ($owner, $delete): mixed {
      if (! $owner->newQueryWithoutScopes()->whereKey($owner->id)->lockForUpdate()->first(['id'])) {
        return null;
      }
      $owners = $owner instanceof Site
        ? [...SharedSlot::query()->where('site_id', $owner->id)->orderBy('id')->lockForUpdate()->get(), ...Page::query()->where('site_id', $owner->id)->orderBy('id')->lockForUpdate()->get()]
        : [$owner];
      foreach ($owners as $content) {
        $content instanceof Page ? app(RevisionMaintenance::class)->admitPage($content) : app(RevisionMaintenance::class)->admit($content);
        $this->keep($content, 0);
      }

      return $delete();
    });
  }
}
