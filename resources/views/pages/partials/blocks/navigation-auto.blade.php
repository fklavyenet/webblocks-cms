@php
  $menuKey = $block->navigationMenuKey();
  // The label used to be the raw menu key glued to the English word
  // "navigation", so a screen reader announced "footer navigation" on every
  // translated page.
  $menuLabelKey = in_array($menuKey, \WebBlocks\Cms\Models\NavigationItem::menuKeys(), true) ? $menuKey : 'other';
  $menuLabel = app(\WebBlocks\Cms\Support\Translations\CmsTranslator::class)
    ->get('blocks.a11y.menu.'.$menuLabelKey, strtolower((string) ($block->renderLocaleCode() ?? app()->getLocale())));
  $siteScope = $block->renderSite()?->id;
  // Same rule as navbar-navigation: a page-linked item only renders while its
  // page is published, so archiving a page drops its link from every menu.
  $linksToUnpublishedPage = fn ($item) => $item->link_type === \WebBlocks\Cms\Models\NavigationItem::LINK_PAGE
    && ($item->page?->status !== \WebBlocks\Cms\Models\Page::STATUS_PUBLISHED || $item->resolvedUrlForBlock($block) === null);
  $items = ($appearanceNavigationItems ?? app(\WebBlocks\Cms\Support\Navigation\NavigationTree::class)
    ->buildPublicMenuTree($menuKey, $siteScope))
    ->filter(fn ($item) => $item->isVisible() && (! $item->page || ! app(\WebBlocks\Cms\Support\Pages\PublicPageAccess::class)->protected($item->page)) && ! $linksToUnpublishedPage($item));

  $renderNavigationBranch = function ($branch, bool $buttonRoot = false) use (&$renderNavigationBranch, $linksToUnpublishedPage, $block) {
    $html = '';

    foreach ($branch as $item) {
      if (! $item->isVisible() && (! $item->page || ! app(\WebBlocks\Cms\Support\Pages\PublicPageAccess::class)->protected($item->page)) || $linksToUnpublishedPage($item)) {
        continue;
      }

      $children = $item->children->filter(fn ($child) => $child->isVisible() && (! $child->page || ! app(\WebBlocks\Cms\Support\Pages\PublicPageAccess::class)->protected($child->page)) && ! $linksToUnpublishedPage($child));
      $url = $item->resolvedUrlForBlock($block);
      $label = e($item->resolvedTitleForBlock($block));
      $target = $item->target ? ' target="'.e($item->target).'" rel="noopener noreferrer"' : '';

      $html .= '<li class="wb-stack wb-gap-1">';

      if ($url) {
        $class = $buttonRoot ? 'wb-btn wb-btn-secondary' : 'wb-link';
        $html .= '<a href="'.e($url).'" class="'.$class.'"'.$target.\WebBlocks\Cms\Support\Seo\SeoHtmlEvidence::navigationAttribute((int) $item->id, $block).'>'.$label.'</a>';
      } else {
        $html .= '<span>'.$label.'</span>';
      }

      if ($children->isNotEmpty()) {
        $html .= '<ul class="wb-stack wb-gap-1 wb-text-sm">'.$renderNavigationBranch($children).'</ul>';
      }

      $html .= '</li>';
    }

    return $html;
  };
@endphp

@if ($items->isNotEmpty())
  <nav class="wb-stack wb-gap-2" {{ $block->publicStyleAttributes() }}  aria-label="{{ $menuLabel }}" data-wb-menu-key="{{ $menuKey }}">
    @if (in_array($menuKey, [\WebBlocks\Cms\Models\NavigationItem::MENU_FOOTER, \WebBlocks\Cms\Models\NavigationItem::MENU_LEGAL], true))
      <ul class="wb-stack wb-gap-1">{!! $renderNavigationBranch($items) !!}</ul>
    @else
      <ul class="wb-cluster wb-cluster-2 wb-cluster-between">{!! $renderNavigationBranch($items, true) !!}</ul>
    @endif
  </nav>
@endif
