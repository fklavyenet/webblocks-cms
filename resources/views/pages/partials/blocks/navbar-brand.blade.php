@php
    $site = $block->renderSite();
    $routeResolver = app(\WebBlocks\Cms\Support\Pages\PageRouteResolver::class);
    $href = $block->localizedPublicUrl($block->navbarBrandUrl())
        ?? $routeResolver->homePath($block->renderLocaleCode(), $site)
        ?? '/';
    $target = $block->navbarBrandTarget() === '_blank';
    $title = $block->stringValueOrNull($block->title) ?? $block->translatedTextFieldValue('title');
    $subtitle = $block->stringValueOrNull($block->subtitle) ?? $block->translatedTextFieldValue('subtitle');
    $logoSized = app(\WebBlocks\Cms\Support\Blocks\NavbarLogo::class)->hasSizing($block, $blockStyleCandidate ?? []);
    $logos = app(\WebBlocks\Cms\Support\Media\PublicMediaSources::class)->brandLogos($block, $logoSized);
    $hasCopy = $title !== null || $subtitle !== null;
    $accessibleLabel = $block->navbarBrandAccessibleLabel();
    $logoAlt = $title ?? $accessibleLabel ?? '';
    $linkLabel = ! $hasCopy && $accessibleLabel ? $accessibleLabel : null;
@endphp

@if ($logos !== [] || $hasCopy)
    <a href="{{ $href }}" class="wb-navbar-brand" data-wb-cms-logo="{{ $block->id }}" @if ($logoSized) data-wb-cms-logo-sized @endif data-wb-public-block-type="{{ $block->publicBlockTypeAttribute() }}" {{ $block->publicStyleAttributes() }}@if ($linkLabel) aria-label="{{ $linkLabel }}"@endif @if ($target) target="_blank" rel="noopener noreferrer"@endif>
        @foreach ($logos as $mode => $logo)
            @if (count($logos) > 1 || $logo['webp'])
                <picture class="wb-flex" @if (count($logos) > 1) data-wb-brand-mode="{{ $mode }}" @endif>
            @endif
                @if ($logo['webp'])
                    <source type="image/webp" srcset="{{ $logo['webp'] }}">
                @endif
                <img {{ $block->publicStyleAttributes('logo') }} src="{{ $logo['url'] }}" @if ($logo['media']?->width) width="{{ $logo['media']->width }}" @endif @if ($logo['media']?->height) height="{{ $logo['media']->height }}" @endif decoding="async" alt="{{ $logoAlt }}">
            @if (count($logos) > 1 || $logo['webp'])
                </picture>
            @endif
        @endforeach

        @if ($hasCopy)
            <span class="wb-navbar-identity">
                @if ($title !== null)
                    <span>{{ $title }}</span>
                @endif
                @if ($subtitle !== null)
                    <span class="wb-navbar-brand-note">{{ $subtitle }}</span>
                @endif
            </span>
        @endif
    </a>
@endif
