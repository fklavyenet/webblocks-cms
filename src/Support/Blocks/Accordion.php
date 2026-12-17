<?php

namespace WebBlocks\Cms\Support\Blocks;

use Illuminate\Support\Str;
use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Support\Plugins\PluginBlockCatalog;
use WebBlocks\Cms\Support\PublicRendering\RequestMemo;

final class Accordion
{
  private const BODY_CATEGORIES = ['content', 'layout', 'form', 'pattern'];

  /** Regions/items belong inside their owning composition rather than directly in a body. */
  private const CHILD_ONLY_TYPES = [
    'accordion-item', 'slide', 'card_media', 'card_header', 'card_body', 'card_footer',
    'column_item', 'feature-item',
  ];

  public static function bodyTypes(): array
  {
    static $core;
    $core ??= array_values(array_column(array_filter((new CoreBlockTypeCatalogSyncer)->definitions(),
      fn (array $type): bool => $type['status'] === 'published'
        && ! in_array($type['slug'], self::CHILD_ONLY_TYPES, true)
        && (in_array($type['category'], self::BODY_CATEGORIES, true) || $type['slug'] === 'link-list')
    ), 'slug'));

    // Product inventory can inspect the immutable core contract without booting an installation.
    if (! app()->bound(PluginBlockCatalog::class)) {
      return $core;
    }

    return app(RequestMemo::class)->remember('accordion.body-types', [], function () use ($core): array {
      $types = $core;
      $catalog = app(PluginBlockCatalog::class);
      $coreSlugs = (new CoreBlockTypeCatalogSyncer)->slugs();
      foreach ($catalog->enabledCatalogSlugs() as $slug) {
        if (in_array($slug, $coreSlugs, true)) {
          continue;
        }
        $definition = $catalog->enabledDefinitionForCatalogSlug($slug);
        $category = $definition?->metadataValues()['category'] ?? null;
        $category = (is_string($category) ? trim($category) : '') ?: 'content';
        if ($definition && in_array($category, self::BODY_CATEGORIES, true)) {
          $types[] = $slug;
        }
      }

      return array_values(array_unique($types));
    });
  }

  /** Distinct groups for each render, including repeated placements of one source. */
  public static function group(Block $block): ?string
  {
    return filter_var($block->setting('single_open', true), FILTER_VALIDATE_BOOLEAN)
      ? 'cms-accordion-'.Str::uuid() : null;
  }
}
