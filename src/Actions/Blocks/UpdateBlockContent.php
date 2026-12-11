<?php

namespace WebBlocks\Cms\Actions\Blocks;

use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\SharedSlot;
use WebBlocks\Cms\Support\Pages\PageRevisionManager;
use WebBlocks\Cms\Support\SharedSlots\SharedSlotRevisionManager;
use WebBlocks\Cms\Support\SharedSlots\SharedSlotSourcePageManager;

final class UpdateBlockContent
{
  public function __construct(
    private readonly PageRevisionManager $pages,
    private readonly SharedSlotRevisionManager $sharedSlots,
    private readonly SharedSlotSourcePageManager $sources,
  ) {}

  /** Channel adapters authorize and validate their payload; this owns the atomic write lifecycle. */
  public function execute(Block $block, Page $page, Closure $write, ?User $actor = null, string $source = 'admin', string $event = 'block_updated', ?string $beforeEvent = null): void
  {
    DB::transaction(function () use ($block, $page, $write, $actor, $source, $event, $beforeEvent): void {
      $shared = $page->isSharedSlotSourcePage()
        ? SharedSlot::query()->lockForUpdate()->findOrFail($page->setting('shared_slot_id')) : null;
      $owner = Page::query()->lockForUpdate()->findOrFail($page->id);
      $locked = Block::query()->lockForUpdate()->findOrFail($block->id);
      abort_unless($locked->page_id === $block->page_id, 409);
      if ($beforeEvent !== null) {
        $this->capture($owner, $shared, $actor, $source, $beforeEvent);
      }
      $write($locked);
      $owner->forceFill(['updated_by_user_id' => $actor?->id])->touch();
      if ($shared) {
        $this->sources->rebuildAssignments($shared);
        $shared->forceFill(['updated_by_user_id' => $actor?->id])->touch();
      }
      $this->capture($owner, $shared, $actor, $source, $event);
    });
    $block->refresh();
  }

  private function capture(Page $page, ?SharedSlot $shared, ?User $actor, string $source, string $event): void
  {
    if ($shared) {
      $this->sharedSlots->capture($shared->fresh(), $actor, sourceEvent: $event, source: $source);
    } else {
      $this->pages->capture($page->fresh(), $actor, event: $event, source: $source);
    }
  }
}
