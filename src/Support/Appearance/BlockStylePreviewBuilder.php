<?php

namespace WebBlocks\Cms\Support\Appearance;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\ViewErrorBag;
use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Models\BlockMedia;
use WebBlocks\Cms\Models\BlockType;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\NavigationItem;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\PageSlot;
use WebBlocks\Cms\Models\PageTranslation;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Support\Plugins\PluginBlockCatalog;
use WebBlocks\Cms\Support\PublicRendering\SlotWrapperResolver;
use WebBlocks\Cms\Support\Theme\PublicThemes;

final class BlockStylePreviewBuilder
{
  public function renderSite(Site $site, array $candidate, string $mode): string
  {
    if ($published = app(SiteAppearancePreview::class)->render($site, $candidate, $mode)) {
      return $published;
    }
    $types = app(SlotColors::class)->slots($site);
    if ($types->isEmpty()) {
      return $this->render($site, BlockType::query()->where('slug', 'card')->firstOrFail(), [], $mode, 'default');
    }
    $textType = BlockType::query()->where('slug', 'plain_text')->firstOrFail();
    $page = new Page(['site_id' => $site->id, 'title' => __('webblocks-cms::appearance.sample_title'), 'settings' => ['public_shell' => 'default']]);
    $page->id = -1;
    $page->setRelation('site', $site)->setRelation('translations', collect());
    $navbarType = BlockType::query()->where('slug', 'sticky-navbar')->first();
    $headingType = BlockType::query()->where('slug', 'header')->first();
    $slots = $types->map(function ($type) use ($site, $page, $textType, $navbarType, $headingType): array {
      $slot = new PageSlot(['slot_type_id' => $type->id]);
      $slot->setRelation('page', $page)->setRelation('slotType', $type);
      $block = $this->block($site, $textType);
      $block->id = -$type->id;
      $block->content = __('webblocks-cms::appearance.slot_sample', ['slot' => $type->name]);

      $blocks = collect([$block]);
      if ($type->slug === 'header' && $navbarType) {
        $navbar = $this->block($site, $navbarType);
        $navbar->setRelation('children', $blocks);
        $blocks = collect([$navbar]);
      }
      if ($type->slug === 'main' && $headingType) {
        $blocks->prepend($this->block($site, $headingType, 'h2'));
      }
      $wrapper = app(SlotWrapperResolver::class)->resolve($page, $slot);
      if ($type->slug === 'header' && $navbarType) {
        $wrapper['element'] = 'nav';
        $wrapper['attributes']['class'] .= ' wb-navbar '.$navbar->navbarPositionClass();
        $wrapper['attributes'] = array_merge($wrapper['attributes'], $navbar->publicStyleAttributeMap());
        $blocks = $navbar->children;
      }
      if ($type->slug !== 'header') {
        $wrapper['start_html'] = '<div class="wb-container wb-py-6">';
        $wrapper['end_html'] = '</div>';
      }

      return ['slug' => $type->slug, 'name' => $type->name, 'wrapper' => $wrapper, 'blocks' => $blocks];
    });

    return view('webblocks-cms::admin.appearance.site-preview', [
      'page' => $page, 'site' => $site, 'slots' => $slots, 'appearancePreview' => true,
      'themePreview' => ['theme' => app(PublicThemes::class)->render($site, null), 'mode' => $mode, 'omit_site_css' => false],
      'slotColorCandidate' => $candidate, 'errors' => new ViewErrorBag,
      'publicLocaleCode' => app()->getLocale(),
    ])->render();
  }

  public function block(Site $site, BlockType $type, string $variant = 'default'): Block
  {
    $sample = app(PluginBlockCatalog::class)->enabledDefinitionForCatalogSlug($type->slug)?->appearanceSampleClass();
    if ($sample) {
      $block = app($sample)->block($site, $type, $variant);
      abort_unless(! $block->exists && $block->typeSlug() === $type->slug && $block->renderSite()?->id === $site->id, 422);

      return $block;
    }
    $locale = new Locale(['code' => app()->getLocale(), 'name' => app()->getLocale(), 'is_default' => true]);
    $page = new Page(['site_id' => $site->id, 'title' => __('webblocks-cms::appearance.sample_title'), 'slug' => 'appearance-sample']);
    $page->id = -1;
    $page->setRelation('site', $site)->setRelation('translations', collect());
    $translation = new PageTranslation(['name' => $page->title, 'path' => '/appearance-sample']);
    $translation->setRelation('locale', $locale);
    $page->setRelation('currentTranslation', $translation);
    $block = new PreviewBlock;
    $block->forceFill(['id' => -1, 'type' => $type->slug, 'block_type_id' => $type->id, 'page_id' => -1, 'title' => __('webblocks-cms::appearance.sample_title'), 'subtitle' => __('webblocks-cms::appearance.sample_subtitle'), 'content' => __('webblocks-cms::appearance.sample_body'), 'meta' => __('webblocks-cms::appearance.sample_subtitle'), 'url' => '#sample', 'variant' => $variant, 'status' => 'published', 'resolved_locale_code' => app()->getLocale(), 'requested_locale_code' => app()->getLocale()]);
    $block->setRelation('blockType', $type)->setRelation('page', $page)->setRelation('renderPage', $page)->setRelation('children', collect())->setRelation('parent', null);
    foreach (['textTranslations', 'imageTranslations', 'buttonTranslations', 'contactFormTranslations', 'blockMedia', 'blockAssets'] as $relation) {
      $block->setRelation($relation, collect());
    }
    $block->setRelation('media', null)->setRelation('asset', null);
    if (in_array($type->slug, ['download', 'file', 'slide', 'gallery', 'navbar-brand'], true)) {
      $media = new PreviewMedia(['kind' => 'image', 'title' => __('webblocks-cms::appearance.sample_title'), 'visibility' => 'public', 'filename' => 'sample.svg', 'mime_type' => 'image/svg+xml']);
      $media->id = -1;
      $block->setRelation('media', $media)->setRelation('asset', $media);
      if ($type->slug === 'gallery') {
        $item = new BlockMedia(['role' => 'gallery_item', 'position' => 0]);
        $item->id = -1;
        $item->setRelation('media', $media)->setRelation('galleryItemTranslations', collect());
        $block->setRelation('blockMedia', new Collection([$item]));
      }
    }
    $block->sampleSettings = ['anchor' => 'sample-heading', 'show_failure_state' => true, 'recipient_email' => 'sample@example.test', 'url' => '#sample'];
    if ($type->slug === 'table') {
      $block->content = __('webblocks-cms::appearance.sample_title').' | '.__('webblocks-cms::appearance.sample_subtitle')."\n".__('webblocks-cms::appearance.sample_subtitle').' | 24';
    }
    if ($type->slug === 'code') {
      $block->content = 'function greet() { return "Hello"; }';
    }
    if ($type->slug === 'html') {
      $block->content = '<p>'.e(__('webblocks-cms::appearance.sample_body')).'</p>';
    }
    if ($type->slug === 'external-content') {
      $block->url = 'https://www.youtube.com/watch?v=aqz-KE-bpKQ';
    }
    if ($type->slug === 'navbar-brand' || $type->slug === 'sidebar-brand') {
      $block->content = null;
    }
    if ($type->is_container && ! in_array($type->slug, ['html', 'gallery'], true)) {
      $childSlug = match ($type->slug) {
        'slider' => 'slide', 'columns', 'feature-grid' => 'column_item',
        'sidebar-navigation', 'sidebar-nav-group' => 'sidebar-nav-item', 'link-list' => 'link-list-item',
        default => 'plain_text',
      };
      $childType = BlockType::query()->where('slug', $childSlug)->first();
      if ($childType && $childType->id !== $type->id) {
        $child = $this->block($site, $childType);
        $child->id = -2;
        $child->parent_id = $block->id;
        $child->setRelation('parent', $block);
        $block->setRelation('children', collect([$child]));
      }
    }

    return $block;
  }

  public function render(Site $site, BlockType $type, array $candidate, string $mode, string $variant, string $state = 'normal'): string
  {
    $block = $this->block($site, $type, $variant);
    $navigation = new NavigationItem(['title' => __('webblocks-cms::appearance.sample_title'), 'url' => '#sample', 'link_type' => NavigationItem::LINK_CUSTOM_URL, 'visibility' => 'visible']);
    $navigation->id = -1;
    $navigation->setRelation('children', collect())->setRelation('page', null)->setRelation('translations', collect());

    return view('webblocks-cms::admin.appearance.preview', [
      'block' => $block, 'site' => $site, 'appearancePreview' => true,
      'themePreview' => ['theme' => app(PublicThemes::class)->render($site, null), 'mode' => $mode, 'omit_site_css' => false],
      'blockStyleCandidate' => $candidate, 'appearanceNavigationItems' => collect([$navigation]),
      'blockStylePreviewState' => $state,
      'errors' => new ViewErrorBag,
      'publicLocaleCode' => app()->getLocale(),
    ])->render();
  }
}
