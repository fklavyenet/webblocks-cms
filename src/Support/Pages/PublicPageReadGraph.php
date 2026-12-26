<?php

declare(strict_types=1);

namespace WebBlocks\Cms\Support\Pages;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection as SupportCollection;
use WeakMap;
use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\PageSlot;
use WebBlocks\Cms\Models\SharedSlot;
use WebBlocks\Cms\Models\SharedSlotBlock;

final class PublicPageReadGraph
{
  public function load(Page $page): void
  {
    $page->load(['translations.locale', 'slots.slotType', 'pageAssets']);
    if ($page::class !== Page::class || ! app(PublicBlockRelations::class)->canBatch()) {
      $page->load(['blocks' => fn ($query) => $query->where('status', 'published')
        ->with(app(PublicBlockRelations::class)->legacyRelations())->orderBy('sort_order')->orderBy('id')]);
      app(SlotTypeLookup::class)->prime($page->slots->pluck('slotType'));
      app(SlotTypeLookup::class)->hydrate($page->blocks);
      $this->children($page->blocks);

      return;
    }
    foreach ($page->slots as $slot) {
      $slot->setRelation('page', $page);
    }
    $slots = $page->slots->filter(fn (PageSlot $slot) => $slot->runtimeSourceType() === PageSlot::SOURCE_TYPE_SHARED_SLOT);
    $slots->loadMissing('sharedSlot');
    $shared = new Collection($slots->filter(fn (PageSlot $slot) => $slot->sharedSlot instanceof SharedSlot
      && $slot->sharedSlot->isCompatibleWithPageSlot($page, $slot->slotSlug()))->pluck('sharedSlot')->unique('id')->all());
    $shared->loadMissing('slotBlocks');
    $assignments = new Collection($shared->flatMap(fn (SharedSlot $slot) => $slot->slotBlocks)->all());
    $ids = $assignments->reject(fn (SharedSlotBlock $assignment) => $assignment->relationLoaded('block'))->pluck('block_id')->unique()->all();
    $blocks = $page->blocks()->getRelated()->newQuery()
      ->where(fn ($query) => $query->where(fn ($query) => $query->where('page_id', $page->getKey())->where('status', 'published'))
        ->when($ids !== [], fn ($query) => $query->orWhereIntegerInRaw('id', $ids)))
      ->orderBy('sort_order')->orderBy('id')->get();
    app(PublicBlockRelations::class)->load($blocks);
    app(SlotTypeLookup::class)->prime($page->slots->pluck('slotType'));
    app(SlotTypeLookup::class)->hydrate($blocks);
    $byId = $blocks->keyBy('id');
    $copies = [];
    foreach ($assignments as $assignment) {
      if (! $assignment->relationLoaded('block')) {
        $block = $byId->get($assignment->block_id);
        $copyMap = $copies[$assignment->shared_slot_id] ??= new WeakMap;
        $assignment->setRelation('block', $block === null ? null : $this->copyRelations($block, $copyMap));
      }
    }
    $owned = $blocks->filter(fn (Block $block) => (int) $block->getRawOriginal('page_id') === (int) $page->getKey()
      && $block->getRawOriginal('status') === 'published')->values();
    $page->setRelation('blocks', $owned);
    $this->children($owned);
  }

  /** Separate source render graphs while retaining aliases inside each source. */
  private function copyRelations(mixed $value, WeakMap $copies): mixed
  {
    if (! $value instanceof Model && ! $value instanceof SupportCollection) {
      return $value;
    }
    if (isset($copies[$value])) {
      return $copies[$value];
    }
    $copy = clone $value;
    $copies[$value] = $copy;
    if ($value instanceof Model) {
      foreach ($value->getRelations() as $name => $relation) {
        $copy->setRelation($name, $this->copyRelations($relation, $copies));
      }
    } else {
      foreach ($value as $key => $item) {
        $copy->put($key, $this->copyRelations($item, $copies));
      }
    }

    return $copy;
  }

  private function children(Collection $owned): void
  {
    $children = $owned->groupBy('parent_id');
    foreach ($owned as $block) {
      $block->setRelation('children', $children->get($block->id, collect())->values());
    }
  }
}
