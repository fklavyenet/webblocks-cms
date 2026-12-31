<?php

namespace WebBlocks\Cms\Support\Pages;

use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\PageSlot;
use WebBlocks\Cms\Support\Applications\ApplicationAssetCollector;
use WebBlocks\Cms\Support\Blocks\BlockTranslationResolver;
use WebBlocks\Cms\Support\Contact\ContactPrivacyNotice;
use WebBlocks\Cms\Support\ContentSources\ContentCollectionRenderer;
use WebBlocks\Cms\Support\PublicRendering\SlotWrapperResolver;

class PublicPagePresenter
{
  public function __construct(
    private readonly BlockTranslationResolver $blockTranslationResolver,
    private readonly PageAssetRenderer $pageAssetRenderer,
    private readonly PublicSharedSlotResolver $publicSharedSlotResolver,
    private readonly SlotWrapperResolver $slotWrapperResolver,
    private readonly PageRouteResolver $pageRouteResolver,
    private readonly ApplicationAssetCollector $applicationAssetCollector,
  ) {}

  public function loadPreviewRelations(Page $page): void
  {
    $page->load([
      'site',
      'translations.locale',
      'slots.slotType',
      'slots.sharedSlot',
      'pageAssets',
      'blocks' => fn ($query) => $query
        ->with($this->previewBlockRelations())
        ->orderBy('sort_order')
        ->orderBy('id'),
    ]);
  }

  private function previewBlockRelations(): array
  {
    return [
      'blockType',
      'slotType',
      'asset',
      'blockAssets.asset',
      'textTranslations',
      'buttonTranslations',
      'imageTranslations',
      'contactFormTranslations',
      'children' => fn ($query) => $query
        ->with($this->previewBlockRelations())
        ->orderBy('sort_order')
        ->orderBy('id'),
    ];
  }

  /**
   * A caller that renders outside the public locale-prefixed route has no route
   * locale for the resolvers to read, so it must say which locale it is
   * rendering. Passing null keeps the public route's behaviour of resolving the
   * locale from the request.
   */
  public function present(Page $page, bool $preview = false, Locale|string|null $locale = null, ?Closure $blockTransform = null): array
  {
    if (! $preview) {
      abort_unless(app(PublicPageAccess::class)->allows($page, request()), 403);
    }
    // The owning page is already resolved. Keep slot/block helpers on this
    // render graph instead of loading the same page and site again per slot.
    foreach ($page->slots as $slot) {
      if ((int) $slot->page_id === (int) $page->getKey()) {
        $slot->setRelation('page', $page);
      }
    }
    foreach ($page->blocks as $block) {
      if ((int) $block->page_id === (int) $page->getKey()) {
        $block->setRelation('page', $page);
      }
    }
    $topLevelBlocks = $page->blocks
      ->whereNull('parent_id')
      ->when(! $preview, fn (Collection $blocks) => $blocks->where('status', 'published'))
      ->sortBy(fn (Block $block) => sprintf('%010d-%010d', (int) $block->sort_order, (int) $block->id))
      ->values();

    $translatedTopLevelBlocks = $this->blockTranslationResolver
      ->resolveCollection($topLevelBlocks, $locale, site: $page->site)
      ->values();

    $slots = $page->slots
      ->sortBy(fn (PageSlot $slot) => sprintf('%010d-%010d', (int) $slot->sort_order, (int) $slot->id))
      ->map(fn (PageSlot $slot) => $this->presentSlot($slot, $translatedTopLevelBlocks, $preview, $locale, $blockTransform))
      ->values();

    $slots = $this->separateHeaderNavbarsFromSiblingBlocks($slots);
    $slots = $this->orderSlotsForLayout($page, $slots);
    $this->prioritySlider($slots)?->setAttribute('render_slider_priority', true);
    $applicationAssets = $this->applicationAssetCollector->collect($slots);
    if ($page->site) {
      $urls = [];
      foreach ($slots as $slot) {
        $this->collectEditorialUrls($slot['blocks'], $urls);
      }
      $this->pageRouteResolver->primeLocalizedUrls($urls, $page->site);
    }

    $meta = $this->publicMeta($page);
    if (! $preview && $meta['canonical_url']) {
      $query = app(ContentCollectionRenderer::class)->paginationQuery($slots);
      if ($query !== '') {
        $meta['canonical_url'] .= '?'.$query;
        $meta['og_url'] = $meta['canonical_url'];
        $meta['pagination_query'] = $query;
      }
    }

    return [
      'page' => $page,
      'slots' => $slots,
      'headPageAssets' => $this->pageAssetRenderer->headAssetsFor($page),
      'bodyEndPageAssets' => $this->pageAssetRenderer->bodyEndAssetsFor($page),
      'applicationAssets' => $applicationAssets,
      'publicMeta' => $meta,
      'publicLocaleCode' => $page->currentTranslation?->locale?->code,
      'publicBodyClass' => collect([
        'wb-public-body',
        $this->pageBodyClass($page),
        $this->stagedSourcePageBodyClass($page),
        app(PageLayoutManager::class)->bodyClassForHandle($page->publicShellPreset()),
      ])
        ->filter()
        ->flatMap(fn (string $classes) => preg_split('/\s+/', $classes, -1, PREG_SPLIT_NO_EMPTY) ?: [])
        ->unique()
        ->implode(' '),
    ];
  }

  private function prioritySlider(Collection $slots): ?Block
  {
    // Only the leading content branch is a plausible above-the-fold carousel.
    // A later slider, or one following another content block, gets no high hint.
    $slot = $slots->first(fn (array $slot) => ! in_array($slot['slug'], ['header', 'sidebar', 'sidebar-left', 'sidebar-right', 'footer'], true)
      && $slot['blocks']->isNotEmpty());
    $block = $slot === null ? null : $slot['blocks']->first();
    while ($block instanceof Block) {
      if ($block->typeSlug() === 'slider') {
        return $block;
      }
      if (! in_array($block->typeSlug(), ['section', 'container', 'stack'], true)
        || $block->setting('content_collection') !== null || ! $block->relationLoaded('children')) {
        break;
      }
      $block = $block->children->first();
    }

    return null;
  }

  private function pageBodyClass(Page $page): string
  {
    $slug = (string) ($page->currentTranslation?->slug ?? '');
    $slug = Str::slug($slug);
    $slug = preg_replace('/[^a-z0-9-]+/', '-', strtolower($slug)) ?? '';
    $slug = preg_replace('/-+/', '-', $slug) ?? '';
    $slug = trim($slug, '-');

    return 'wb-page-'.($slug !== '' ? $slug : 'home');
  }

  private function collectEditorialUrls(Collection $blocks, array &$urls): void
  {
    foreach ($blocks as $block) {
      // These are prefetch hints only. Dynamic bindings still resolve at render time.
      $url = match ($block->typeSlug()) {
        'button_link' => $block->buttonLinkUrl(),
        'contact_form' => ContactPrivacyNotice::normalizeUrl($block->setting('privacy_notice_url')),
        'card' => $block->cardUrl(),
        'button', 'column_item', 'link-list-item', 'stat-card' => Block::safePublicUrl($block->url),
        'navbar-brand' => $block->navbarBrandUrl(),
        'sidebar-brand', 'sidebar-nav-item', 'sidebar-nav-group' => $block->sidebarLinkUrl(),
        default => null,
      };
      if ($url !== null) {
        $urls[] = $url;
      }
      if ($block->relationLoaded('children')) {
        $this->collectEditorialUrls($block->children, $urls);
      }
    }
  }

  private function stagedSourcePageBodyClass(Page $page): ?string
  {
    $settings = is_array($page->settings ?? null) ? $page->settings : [];
    $metadata = $settings['staged_update'] ?? $settings['revision_restore_candidate'] ?? null;

    if (! is_array($metadata)) {
      return null;
    }

    $isPublishedPageUpdate = ($metadata['type'] ?? null) === 'published_page_update';
    $isRevisionCandidate = isset($settings['revision_restore_candidate']);

    if (! $isPublishedPageUpdate && ! $isRevisionCandidate) {
      return null;
    }

    $sourcePageId = $metadata['source_page_id'] ?? null;

    if (! is_numeric($sourcePageId) || (int) $sourcePageId === (int) $page->id) {
      return null;
    }

    $sourcePage = Page::query()
      ->whereKey((int) $sourcePageId)
      ->where('site_id', $page->site_id)
      ->with(['translations.locale'])
      ->first();

    if (! $sourcePage) {
      return null;
    }

    $localeId = $page->currentTranslation?->locale_id ?? Page::defaultLocaleId();
    $sourceTranslation = $sourcePage->translationForLocale($localeId) ?? $sourcePage->defaultTranslation();

    if ($sourceTranslation) {
      $sourcePage->setRelation('currentTranslation', $sourceTranslation);
    }

    return $this->pageBodyClass($sourcePage);
  }

  public function publicMeta(?Page $page = null): array
  {
    $site = $page?->site;
    $translation = $page?->currentTranslation;
    $siteName = $site?->publicDisplayName() ?? $site?->name ?? config('app.name');
    $siteLabel = $this->siteLabel($site);
    $siteSeoDescription = trim((string) ($site?->seo_description ?? ''));
    $siteSeoKeywords = trim((string) ($site?->seo_keywords ?? ''));
    $pageTitle = $this->trimmed($translation?->name);
    // Blank detection must not rewrite an authored SEO title.
    $seoTitle = $this->trimmed($translation?->seo_title) !== null ? $translation->seo_title : null;
    $seoDescription = $this->trimmed($translation?->seo_description);
    $seoKeywords = $this->trimmed($translation?->seo_keywords);
    $ogTitle = $this->trimmed($translation?->og_title);
    $ogDescription = $this->trimmed($translation?->og_description);
    $ogImageMedia = $translation?->ogImage ?? $site?->socialImageAsset;
    $ogImage = $this->trimmed($ogImageMedia?->transformUrl('social'));
    $title = $seoTitle ?? $this->composePageTitle($pageTitle, $siteLabel) ?? config('app.name');
    $resolvedOgTitle = $ogTitle ?? $title;

    return [
      'site_name' => $siteName,
      'site_tagline' => trim((string) ($site?->tagline ?? config('app.slogan'))),
      'site_label' => $siteLabel,
      'title' => $title,
      'canonical_url' => $page ? $this->pageRouteResolver->canonicalUrlFor($page, $translation?->locale?->code, $site) : null,
      'meta_description' => $seoDescription ?? $siteSeoDescription,
      'meta_keywords' => $seoKeywords ?? $siteSeoKeywords,
      'favicon_url' => $this->trimmed($site?->faviconAsset?->url()),
      'og_title' => $resolvedOgTitle,
      'og_description' => $ogDescription
        ?? $seoDescription
        ?? $siteSeoDescription,
      'og_image' => $ogImage,
      'og_url' => $page ? $this->pageRouteResolver->canonicalUrlFor($page, $translation?->locale?->code, $site) : null,
      'og_site_name' => $siteName,
    ];
  }

  public function publicSiteLabel(?Page $page = null): ?string
  {
    return $this->siteLabel($page?->site);
  }

  private function presentSlot(PageSlot $slot, Collection $topLevelBlocks, bool $preview, Locale|string|null $locale = null, ?Closure $blockTransform = null): array
  {
    $page = $slot->page ?? $slot->page()->firstOrFail();
    $slug = $slot->slotType?->slug ?? 'main';
    $blocks = $this->resolveSlotBlocks($slot, $topLevelBlocks, $locale);
    if ($blockTransform) {
      $blocks = $blocks->map($blockTransform);
    }
    $blocks = $this->applyRenderContext($blocks, $page, $slug, $preview);
    $wrapper = $this->slotWrapperResolver->resolve($page, $slot);

    if ($promotedNavbar = $this->promotedHeaderNavbar($slug, $blocks, $wrapper)) {
      $blocks = $promotedNavbar->children;
      $wrapper = $this->promoteWrapperToNavbar($wrapper, $promotedNavbar);
    }

    return [
      'slug' => $slug,
      'name' => $slot->slotType?->name ?? str($slug)->headline()->toString(),
      'wrapper' => [
        'preset' => $wrapper['preset'],
        'element' => $wrapper['element'],
        'attributes' => $wrapper['attributes'],
        'before_html' => $wrapper['before_html'] ?? null,
        'start_html' => $wrapper['start_html'] ?? null,
        'end_html' => $wrapper['end_html'] ?? null,
        'after_html' => $wrapper['after_html'] ?? null,
      ],
      'blocks' => $blocks,
    ];
  }

  private function promotedHeaderNavbar(string $slug, Collection $blocks, array $wrapper): ?Block
  {
    if ($slug !== 'header' || ($wrapper['preset'] ?? null) !== 'default' || $blocks->count() !== 1) {
      return null;
    }

    $block = $blocks->first();

    return $block instanceof Block && $block->typeSlug() === 'sticky-navbar' ? $block : null;
  }

  private function promoteWrapperToNavbar(array $wrapper, Block $navbar): array
  {
    $attributes = $wrapper['attributes'] ?? [];
    $existingClasses = trim((string) ($attributes['class'] ?? ''));
    $navbarClasses = collect(['wb-navbar', $navbar->navbarPositionClass()])->filter()->implode(' ');
    $classes = collect(explode(' ', $existingClasses.' '.$navbarClasses))
      ->map(fn (string $class) => trim($class))
      ->filter()
      ->unique()
      ->implode(' ');

    $attributes['class'] = $classes;
    $attributes['data-wb-public-block-type'] = $navbar->publicBlockTypeAttribute();
    $attributes = array_merge($attributes, $navbar->publicStyleAttributeMap());

    return array_merge($wrapper, [
      'preset' => 'navbar',
      'element' => 'nav',
      'attributes' => $attributes,
    ]);
  }

  /**
   * A sticky element is bounded by its nearest containing block. When a public
   * header contains an announcement (or any other root block) beside a navbar,
   * keeping both inside the short header slot wrapper prevents the navbar from
   * remaining sticky for the page. Split the header into ordered render units
   * so each navbar can use the existing promoted-wrapper contract while the
   * other blocks remain in normal flow.
   */
  private function separateHeaderNavbarsFromSiblingBlocks(Collection $slots): Collection
  {
    return $slots->flatMap(function (array $slot): Collection {
      $blocks = collect($slot['blocks'] ?? []);
      $wrapper = $slot['wrapper'] ?? [];

      if (($slot['slug'] ?? null) !== 'header'
        || ($wrapper['preset'] ?? null) !== 'default'
        || $blocks->count() < 2
        || ! $blocks->contains(fn ($block) => $block instanceof Block && $block->typeSlug() === 'sticky-navbar')) {
        return collect([$slot]);
      }

      $groups = $blocks
        ->chunkWhile(fn ($block, $key, Collection $chunk) => ($block->typeSlug() === 'sticky-navbar') === ($chunk->last()->typeSlug() === 'sticky-navbar'))
        ->values();

      return $groups->flatMap(function (Collection $group) use ($slot, $wrapper): Collection {
        if ($group->count() === 1 && $group->first()->typeSlug() === 'sticky-navbar') {
          $navbar = $group->first();

          return collect([array_replace($slot, [
            'wrapper' => $this->presentedWrapper($this->promoteWrapperToNavbar($wrapper, $navbar)),
            'blocks' => $navbar->children,
          ])]);
        }

        return collect([array_replace($slot, ['blocks' => $group->values()])]);
      });
    })->values();
  }

  private function presentedWrapper(array $wrapper): array
  {
    return [
      'preset' => $wrapper['preset'],
      'element' => $wrapper['element'],
      'attributes' => $wrapper['attributes'],
      'before_html' => $wrapper['before_html'] ?? null,
      'start_html' => $wrapper['start_html'] ?? null,
      'end_html' => $wrapper['end_html'] ?? null,
      'after_html' => $wrapper['after_html'] ?? null,
    ];
  }

  private function orderSlotsForLayout(Page $page, Collection $slots): Collection
  {
    return app(PageLayoutManager::class)->slotsInPublicOrder($page, $slots, fn (array $slot) => $slot['slug'] ?? '');
  }

  private function resolveSlotBlocks(PageSlot $slot, Collection $topLevelBlocks, Locale|string|null $locale = null): Collection
  {
    if ($slot->usesPageOwnedBlocks()) {
      return $topLevelBlocks->where('slot_type_id', $slot->slot_type_id)->values();
    }

    if (PageSlot::normalizeRuntimeSourceType($slot->source_type) === PageSlot::SOURCE_TYPE_SHARED_SLOT) {
      return $this->publicSharedSlotResolver->resolve($slot, $locale);
    }

    return collect();
  }

  private function applyRenderContext(Collection $blocks, Page $page, string $slotSlug, bool $preview = false): Collection
  {
    return $blocks
      ->map(function (Block $block) use ($page, $slotSlug, $preview) {
        $block->setRelation('renderPage', $page);
        $block->setAttribute('render_locale_code', $page->currentTranslation?->locale?->code);
        $block->setAttribute('render_slot_slug', $slotSlug);
        $block->setAttribute('render_preview', $preview);
        $block->setAttribute('render_slider_priority', false);

        if ($block->relationLoaded('children')) {
          $children = $block->getRelation('children');

          if ($children instanceof Collection) {
            $block->setRelation('children', $this->applyRenderContext($children, $page, $slotSlug, $preview));
          }
        }

        return $block;
      })
      ->values();
  }

  private function trimmed(?string $value): ?string
  {
    $value = trim((string) $value);

    return $value !== '' ? $value : null;
  }

  private function siteLabel(mixed $site): ?string
  {
    return $this->trimmed($site?->display_name)
      ?? $this->trimmed($site?->seo_title)
      ?? $this->trimmed($site?->name);
  }

  private function composePageTitle(?string $pageLabel, ?string $siteLabel): ?string
  {
    if ($siteLabel !== null && $pageLabel !== null) {
      // Match a brand phrase, not a fragment of another word (Art / Articles).
      $brand = preg_quote(Str::squish($siteLabel), '/');
      if (preg_match('/(?<![\pL\pN])'.$brand.'(?![\pL\pN])/iu', Str::squish($pageLabel)) === 1) {
        return $pageLabel;
      }

      return $pageLabel.' | '.$siteLabel;
    }

    return $siteLabel ?? $pageLabel;
  }
}
