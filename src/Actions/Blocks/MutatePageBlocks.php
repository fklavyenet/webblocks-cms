<?php

namespace WebBlocks\Cms\Actions\Blocks;

use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\SharedSlot;
use WebBlocks\Cms\Support\Audit\CurrentActorResolver;
use WebBlocks\Cms\Support\Pages\PageRevisionManager;
use WebBlocks\Cms\Support\Revisions\BlockMutationBatch;
use WebBlocks\Cms\Support\SharedSlots\SharedSlotRevisionManager;
use WebBlocks\Cms\Support\SharedSlots\SharedSlotSourcePageManager;

/** Atomic owner audit, assignments and revisions for authorized block mutations. */
final class MutatePageBlocks
{
  public function execute(Page $page, Closure $write, ?User $actor = null, string $source = 'admin', string $event = 'block_updated', ?string $beforeEvent = null, ?string $label = null, ?string $reason = null): mixed
  {
    $actor = app(CurrentActorResolver::class)->resolve($actor, $source)['user'];

    return DB::transaction(function () use ($page, $write, $actor, $source, $event, $beforeEvent, $label, $reason): mixed {
      $shared = $page->isSharedSlotSourcePage()
        ? SharedSlot::query()->lockForUpdate()->findOrFail($page->setting('shared_slot_id')) : null;
      $owner = Page::query()->lockForUpdate()->findOrFail($page->id);
      if ($beforeEvent !== null) {
        $this->capture($owner, $shared, $actor, $source, $beforeEvent);
      }
      $result = $write($owner);
      if ($result === false) {
        return false;
      }
      $owner->forceFill(['updated_by_user_id' => $actor?->id])->touch();
      if ($shared) {
        app(SharedSlotSourcePageManager::class)->rebuildAssignments($shared);
        $shared->forceFill(['updated_by_user_id' => $actor?->id])->touch();
      }
      $this->capture($owner, $shared, $actor, $source, $event, $label, $reason);

      return $result;
    });
  }

  private function capture(Page $page, ?SharedSlot $shared, ?User $actor, string $source, string $event, ?string $label = null, ?string $reason = null): void
  {
    if (app(BlockMutationBatch::class)->active($page)) {
      return;
    }
    $label ??= match ($event) {
      'block_created' => 'Block created',
      'block_deleted' => 'Block deleted',
      'block_reordered' => 'Block order updated',
      'blocks_reordered' => 'Shared Slot blocks reordered',
      default => null,
    };
    if ($shared) {
      app(SharedSlotRevisionManager::class)->capture($shared->fresh(), $actor, $event, $label, $reason, source: $source);
    } else {
      app(PageRevisionManager::class)->capture($page->fresh(), $actor, $label, $reason, event: $event, source: $source);
    }
  }
}
