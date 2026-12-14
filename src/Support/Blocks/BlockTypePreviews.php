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

  public function url(BlockType $blockType): string
  {
    if (in_array($blockType->slug, $this->coreSlugs, true)) {
      $name = str_replace('_', '-', $blockType->slug);
    } else {
      // Unknown and plugin types retain their own names and eligibility. Never
      // interpret a catalog slug or metadata value as a filesystem path or URL.
      $category = $blockType->is_system ? 'system' : strtolower((string) $blockType->category);
      $name = 'fallback-'.(in_array($category, ['layout', 'content', 'navigation', 'system', 'advanced', 'form'], true) ? $category : 'content');
    }

    return $this->urls[$name] ??= $this->assetUrl($name);
  }

  private function assetUrl(string $name): string
  {
    $path = 'cms/block-previews/'.$name.'.svg';
    $hash = substr(hash_file('sha256', dirname(__DIR__, 3).'/public/'.$path), 0, 12);

    // External SVG use references must stay on the document's origin, even
    // when the installation sends ordinary assets to a separate CDN.
    return '/'.$path.'?v='.$hash.'#preview';
  }
}
