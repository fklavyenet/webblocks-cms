<?php

declare(strict_types=1);

namespace WebBlocks\Cms\Support\Pages;

use Illuminate\Database\Eloquent\Collection;
use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Models\BlockButtonTranslation;
use WebBlocks\Cms\Models\BlockContactFormTranslation;
use WebBlocks\Cms\Models\BlockImageTranslation;
use WebBlocks\Cms\Models\BlockMedia;
use WebBlocks\Cms\Models\BlockPluginTranslation;
use WebBlocks\Cms\Models\BlockTextTranslation;
use WebBlocks\Cms\Models\BlockType;
use WebBlocks\Cms\Models\Media;
use WebBlocks\Cms\Models\SharedSlot;
use WebBlocks\Cms\Models\SharedSlotBlock;
use WebBlocks\Cms\Models\SlotType;
use WebBlocks\Cms\Support\Blocks\BlockTranslationRegistry;

/** Load public relationships once across page-owned and shared blocks. */
final class PublicBlockRelations
{
  public function canBatch(): bool
  {
    foreach ([Block::class, SharedSlot::class, SharedSlotBlock::class, BlockType::class, Media::class,
      BlockMedia::class, BlockTextTranslation::class, BlockButtonTranslation::class, BlockImageTranslation::class,
      BlockContactFormTranslation::class, BlockPluginTranslation::class, SlotType::class] as $class) {
      if ((new $class)->getGlobalScopes() !== [] || app('events')->hasListeners('eloquent.retrieved: '.$class)) {
        return false;
      }
    }

    return true;
  }

  public function legacyRelations(): array
  {
    return ['blockType', 'asset', 'blockAssets.asset', 'textTranslations', 'buttonTranslations', 'imageTranslations', 'contactFormTranslations'];
  }

  public function load(Collection $blocks): void
  {
    $registry = app(BlockTranslationRegistry::class);
    if (! $this->canBatch() || $registry::class !== BlockTranslationRegistry::class
      || $blocks->contains(fn (Block $block) => $block::class !== Block::class)) {
      $blocks->loadMissing($this->legacyRelations());

      return;
    }
    $blocks->loadMissing(['blockType', 'asset', 'blockAssets.asset']);
    $families = $blocks->groupBy(fn (Block $block) => $registry->familyFor($block) ?? '');
    foreach (['text' => 'textTranslations', 'button' => 'buttonTranslations', 'image' => 'imageTranslations',
      'contact_form' => 'contactFormTranslations', BlockTranslationRegistry::PLUGIN_FAMILY => 'pluginTranslations'] as $family => $relation) {
      $models = $families->get($family);
      if ($models?->isNotEmpty()) {
        $models->loadMissing($relation);
      }
    }
    $images = $blocks->filter(fn (Block $block) => $registry->supportsImageTranslations($block));
    $images->loadMissing('imageTranslations');
    foreach ($blocks as $block) {
      if ($block::class === Block::class && ! $block->relationLoaded('blockMedia')) {
        $block->setRelation('blockMedia', $block->getRelation('blockAssets'));
      }
    }
  }
}
