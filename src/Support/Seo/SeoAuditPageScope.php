<?php

namespace WebBlocks\Cms\Support\Seo;

use Illuminate\Support\Collection;
use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\PageSlot;
use WebBlocks\Cms\Support\Consent\ConsentPresets;
use WebBlocks\Cms\Support\Pages\PublicSharedSlotResolver;

/** Omit technical records and destinations with no native editorial body. */
final class SeoAuditPageScope
{
  private const LAYOUTS = ['section', 'container', 'stack', 'split', 'cluster', 'grid', 'card', 'card_header', 'card_body', 'card_footer', 'columns', 'column_item'];

  public function excludes(Page $page, array $activeTemplatePageIds = []): bool
  {
    if ($page->isSystemPage() || $page->isSharedSlotSourcePage() || $page->isRevisionRestoreCandidate()
      || $page->isStagedUpdate() || in_array((int) $page->id, $activeTemplatePageIds, true)) {
      return true;
    }
    $page->loadMissing(['slots.slotType', 'blocks.blockType', 'blocks.slotType']);
    $main = $page->slots->first(fn (PageSlot $slot) => $slot->slotSlug() === 'main');
    if (! $main || $main->runtimeSourceType() === PageSlot::SOURCE_TYPE_DISABLED) {
      return false;
    }

    if ($main->runtimeSourceType() === PageSlot::SOURCE_TYPE_SHARED_SLOT) {
      $main->setRelation('page', $page);
      $blocks = app(PublicSharedSlotResolver::class)->resolve($main);

      return $this->nonEditorialTree($blocks);
    }

    $blocks = $page->blocks->filter(fn (Block $block) => $block->slotType?->slug === 'main');

    if ($blocks->isEmpty() || $blocks->contains(fn (Block $block) => ! in_array($block->typeSlug(), [...self::LAYOUTS, 'application', 'external-content'], true))) {
      return false;
    }
    // Load copy only for possible non-editorial destinations, not every article.
    $blocks->loadMissing(['textTranslations', 'blockAssets']);
    $children = $blocks->groupBy('parent_id');

    return $this->nonEditorialTree($blocks->whereNull('parent_id'), $children, $blocks->count());
  }

  private function nonEditorialTree(Collection $roots, ?Collection $children = null, ?int $expectedCount = null): bool
  {
    $pending = $roots->all();
    $seen = [];
    $hasRuntimeContent = false;
    while ($pending !== []) {
      $block = array_pop($pending);
      if (isset($seen[$block->id])) {
        return false;
      }
      $seen[$block->id] = true;
      $type = $block->typeSlug();
      if (! in_array($type, [...self::LAYOUTS, 'application', 'external-content'], true)
        || filled($block->setting('content_collection')) || filled($block->setting('content_bindings'))
        || $block->media_id !== null || $block->blockAssets->isNotEmpty()
        || $this->hasCopy($block)) {
        return false;
      }
      $descendants = $children === null ? $block->children : $children->get($block->id, collect());
      if (in_array($type, ['application', 'external-content'], true)) {
        $embed = $type === 'external-content' ? app(ConsentPresets::class)->embed((string) $block->url) : null;
        if ($descendants->isNotEmpty() || ($type === 'external-content' && ($embed['service'] ?? null) !== 'google-maps')) {
          return false;
        }
        $hasRuntimeContent = true;
      }
      array_push($pending, ...$descendants->all());
    }

    // Empty layouts, orphaned blocks and malformed trees remain inspectable.
    return $hasRuntimeContent && ($expectedCount === null || count($seen) === $expectedCount);
  }

  private function hasCopy(Block $block): bool
  {
    return $block->textTranslations->contains(function ($translation): bool {
      foreach (['title', 'eyebrow', 'subtitle', 'content', 'meta'] as $field) {
        if (filled($translation->{$field})) {
          return true;
        }
      }

      return false;
    });
  }
}
