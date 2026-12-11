<?php

namespace WebBlocks\Cms\Actions\Blocks;

use App\Models\User;
use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\SharedSlot;
use WebBlocks\Cms\Support\Contact\ContactConsentRequirements;
use WebBlocks\Cms\Support\SharedSlots\SharedSlotSourcePageManager;

class UpdateBlockStatus
{
  public function execute(Block $block, string $status, Page $page, ?SharedSlot $sharedSlot, ?User $user = null, string $source = 'admin'): void
  {
    app(MutatePageBlocks::class)->execute($page, function (Page $owner) use ($block, $status): void {
      $block = $owner->blocks()->lockForUpdate()->findOrFail($block->id);
      $block->forceFill(['status' => $status])->save();
      if ($status === 'published') {
        app(ContactConsentRequirements::class)->assertBlock($block->fresh(), $owner->fresh());
        app(ContactConsentRequirements::class)->assertPage($owner->fresh());
      }
    }, $user, $source, 'block_status_updated', label: 'Block status updated');
  }

  public function publishSharedSlot(SharedSlot $sharedSlot, ?User $user = null, string $source = 'admin'): int
  {
    $page = app(SharedSlotSourcePageManager::class)->findFor($sharedSlot);
    if (! $page) {
      return 0;
    }
    $result = app(MutatePageBlocks::class)->execute($page, function (Page $owner) use ($sharedSlot): int|false {
      $blocks = $owner->blocks()->whereIn('id', $sharedSlot->slotBlocks()->pluck('block_id'))
        ->where('status', '!=', 'published')->orderBy('id')->lockForUpdate()->get();
      if ($blocks->isEmpty()) {
        return false;
      }
      app(ContactConsentRequirements::class)->assertSharedSlot($sharedSlot->fresh(), true);
      foreach ($blocks as $block) {
        $block->forceFill(['status' => 'published'])->save();
      }

      return $blocks->count();
    }, $user, $source, 'block_status_updated', label: 'Shared Slot blocks published');

    return $result === false ? 0 : $result;
  }
}
