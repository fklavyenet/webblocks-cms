<?php

namespace WebBlocks\Cms\Support\Appearance;

use Illuminate\Support\ViewErrorBag;
use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Models\BlockType;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Support\Blocks\CoreBlockTypeCatalogSyncer;
use WebBlocks\Cms\Support\Locales\LocaleResolver;
use WebBlocks\Cms\Support\Pages\PublicPagePresenter;
use WebBlocks\Cms\Support\Search\SearchablePageResolver;
use WebBlocks\Cms\Support\Theme\PublicThemes;

/** Use published public structure; never run providers or executable blocks. */
final class SiteAppearancePreview
{
  public function render(Site $site, array $candidate, string $mode): ?string
  {
    $locales = app(LocaleResolver::class)->enabledForSite($site);
    $locale = $locales->firstWhere('id', app(LocaleResolver::class)->default()->id) ?? $locales->first();
    if (! $locale) {
      return null;
    }
    $query = app(SearchablePageResolver::class)->query($site)
      ->whereHas('translations', fn ($query) => $query->where('locale_id', $locale->id))->orderBy('id');
    $page = (clone $query)->whereHas('translations', fn ($query) => $query->where('locale_id', $locale->id)->where('path', '/'))->first() ?? $query->first();
    if (! $page) {
      return null;
    }
    $presenter = app(PublicPagePresenter::class);
    $presenter->loadPreviewRelations($page);
    $page->setRelation('site', $site);
    $page->setRelation('currentTranslation', $page->translations->firstWhere('locale_id', $locale->id));
    $blocks = $page->blocks->where('status', 'published')->values();
    foreach ($blocks as $block) {
      $block->setRelation('children', $blocks->where('parent_id', $block->id)->values());
    }
    $page->setRelation('blocks', $blocks);
    foreach ($page->slots as $slot) {
      $slot->setRelation('page', $page);
    }
    $native = collect((new CoreBlockTypeCatalogSyncer)->definitions())->where('status', 'published')->pluck('slug')->all();
    $data = $presenter->present($page, locale: $locale, blockTransform: fn (Block $block) => $this->block($block, $site, $native));

    return view('webblocks-cms::admin.appearance.site-preview', $data + [
      'appearancePreview' => true,
      'themePreview' => ['theme' => app(PublicThemes::class)->render($site, $page), 'mode' => $mode, 'omit_site_css' => false],
      'slotColorCandidate' => $candidate, 'errors' => new ViewErrorBag,
    ])->render();
  }

  private function block(Block $source, Site $site, array $native): Block
  {
    if (! in_array($source->typeSlug(), $native, true)
      || in_array($source->typeSlug(), ['html', 'application', 'external-content', 'contact_form', 'comments', 'rating', 'cookie-settings'], true)
      || $source->setting('content_collection') || $source->setting('content_bindings')) {
      $block = app(BlockStylePreviewBuilder::class)->block($site, BlockType::query()->where('slug', 'plain_text')->firstOrFail());
      $block->content = __('webblocks-cms::appearance.preview_omitted');

      return $block;
    }
    $copy = new SitePreviewBlock;
    $copy->setTable($source->getTable())->setConnection($source->getConnectionName());
    $copy->setRawAttributes($source->getAttributes(), true);
    $copy->sampleSettings = $source->decodedSettings();
    $copy->setRelations($source->getRelations());
    $copy->setRelation('parent', null);
    $children = $source->children->where('status', 'published')->map(function (Block $child) use ($site, $native, $copy): Block {
      $child = $this->block($child, $site, $native);
      $child->setRelation('parent', $copy);

      return $child;
    })->values();
    $copy->setRelation('children', $children);

    return $copy;
  }
}
