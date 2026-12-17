<?php

namespace WebBlocks\Cms\Support\Blocks;

use WebBlocks\Cms\Models\BlockType;

final class BlockTypePreviews
{
  private array $coreSlugs;

  private array $urls = [];

  public function __construct(CoreBlockTypeCatalogSyncer $catalog)
  {
    $this->coreSlugs = $catalog->slugs();
  }

  public function nativeView(BlockType $blockType): ?string
  {
    return in_array($blockType->slug, ['accordion', 'accordion-item'], true)
      ? 'webblocks-cms::admin.blocks.partials.accordion-preview' : null;
  }

  public function url(BlockType $blockType): string
  {
    $name = $this->frame($blockType)[0];

    return $this->urls[$name] ??= $this->assetUrl($name);
  }

  public function key(BlockType $blockType): string
  {
    return $this->nativeView($blockType) ? $blockType->slug : $this->frame($blockType)[1];
  }

  private function frame(BlockType $blockType): array
  {
    if (in_array($blockType->slug, $this->coreSlugs, true) && isset(BlockPreviewScenes::FRAMES[$blockType->slug])) {
      return BlockPreviewScenes::FRAMES[$blockType->slug];
    }

    // Authored slugs and categories never become filesystem paths or URLs.
    $category = $blockType->is_system ? 'system' : strtolower((string) $blockType->category);
    $slug = match ($category) {
      'layout' => 'container',
      'navigation' => 'navbar-navigation',
      'system' => 'application',
      'advanced' => 'html',
      'form' => 'contact_form',
      default => 'plain_text',
    };

    return BlockPreviewScenes::FRAMES[$slug];
  }

  private function assetUrl(string $name): string
  {
    $path = 'cms/block-previews/scenes/'.$name.'.webp';
    $hash = substr(hash_file('sha256', dirname(__DIR__, 3).'/public/'.$path), 0, 12);

    return '/'.$path.'?v='.$hash;
  }
}
