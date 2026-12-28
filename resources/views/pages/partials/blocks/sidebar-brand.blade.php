@php
    $site = $block->renderSite();
    $routeResolver = app(\WebBlocks\Cms\Support\Pages\PageRouteResolver::class);
    $href = $block->localizedPublicUrl($block->sidebarLinkUrl())
        ?? $routeResolver->homePath($block->renderLocaleCode(), $site)
        ?? '/';
    $target = $block->sidebarLinkTarget() === '_blank';
    $title = $block->sidebarNavResolvedLabel();
    $subtitle = $block->stringValueOrNull($block->subtitle) ?? $block->translatedTextFieldValue('subtitle');
    $logos = app(\WebBlocks\Cms\Support\Media\PublicMediaSources::class)->brandLogos($block);
    $hasCopy = $title !== null || $subtitle !== null;
    $accessibleLabel = $block->sidebarBrandAccessibleLabel();
    $logoAlt = $title ?? $accessibleLabel ?? '';
    $linkLabel = ! $hasCopy && $accessibleLabel ? $accessibleLabel : null;
@endphp

@if ($logos !== [] || $hasCopy)
    <a href="{{ $href }}" {{ $block->publicStyleAttributes() }}  class="wb-sidebar-brand"@if ($linkLabel) aria-label="{{ $linkLabel }}"@endif @if ($target) target="_blank" rel="noopener noreferrer"@endif>
        @foreach ($logos as $mode => $logo)
            @if (count($logos) > 1 || $logo['webp'])
                <picture class="wb-flex" @if (count($logos) > 1) data-wb-brand-mode="{{ $mode }}" @endif>
            @endif
                @if ($logo['webp'])
                    <source type="image/webp" srcset="{{ $logo['webp'] }}">
                @endif
                <img src="{{ $logo['url'] }}" @if ($logo['media']?->width) width="{{ $logo['media']->width }}" @endif @if ($logo['media']?->height) height="{{ $logo['media']->height }}" @endif decoding="async" alt="{{ $logoAlt }}" class="wb-sidebar-brand-logo">
            @if (count($logos) > 1 || $logo['webp'])
                </picture>
            @endif
        @endforeach

        @if ($hasCopy)
            <span class="wb-sidebar-brand-copy">
                @if ($title !== null)
                    <span>{{ $title }}</span>
                @endif
                @if ($subtitle !== null)
                    <span class="wb-sidebar-brand-note">{{ $subtitle }}</span>
                @endif
            </span>
        @endif
    </a>
@endif
