@php
    $hasLegacyCopy = (bool) $cardMedia->setting('card_media_legacy_copy', false);
    $mediaLayout = \WebBlocks\Cms\Support\Blocks\CardMedia::hasImage($cardMedia) ? \WebBlocks\Cms\Support\Blocks\CardMedia::layout($cardMedia) : 'none';
    $rootModifier = in_array($mediaLayout, ['start', 'end', 'overlay'], true) ? ' wb-card--media-'.$mediaLayout : '';
    $cardClass = trim('wb-card'.$rootModifier.' '.match (trim((string) $block->variant)) { 'flat' => 'wb-card-flat', 'muted' => 'wb-card-muted', 'highlight' => 'wb-card-highlight', 'accent' => 'wb-card-accent', default => '' }.' '.($block->publicBackgroundMediaClass() ?? ''));
    $cardUrl = $hasLegacyCopy ? null : $block->localizedPublicUrl($block->cardUrl());
    $cardMediaLinkedCard = $cardUrl !== null;
    $cardStyle = $block->publicBackgroundMediaStyle();
    $mediaWidth = max(15, min(85, (int) $cardMedia->setting('card_media_width', 38)));
    $cardStyle = trim(($cardStyle ?? '')." --wb-card-media-width: {$mediaWidth}%;");
@endphp
@if ($cardUrl)
<a href="{{ $cardUrl }}" class="{{ $cardClass }} wb-no-decoration" style="{{ $cardStyle }}" @if($block->cardTarget() === '_blank') target="_blank" rel="noopener noreferrer" @endif data-wb-public-block-type="{{ $block->publicBlockTypeAttribute() }}" {{ $block->publicStyleAttributes() }}>
@else
<article class="{{ $cardClass }}" style="{{ $cardStyle }}" data-wb-public-block-type="{{ $block->publicBlockTypeAttribute() }}" {{ $block->publicStyleAttributes() }}>
@endif
    @if ($mediaLayout === 'overlay')
        @php
            $cardMediaOverlayContent = view('webblocks-cms::pages.partials.blocks.card-media-content', compact('block', 'cardMedia', 'hasLegacyCopy', 'mediaLayout', 'rootModifier', 'cardMediaLinkedCard'))->render();
        @endphp
        @include('webblocks-cms::pages.partials.block', ['block' => $cardMedia])
    @elseif ($hasLegacyCopy)
        @include('webblocks-cms::pages.partials.blocks.card-media-legacy-layout')
    @else
        @if ($rootModifier !== '')
            @include('webblocks-cms::pages.partials.block', ['block' => $cardMedia])
            <div class="wb-card-content">
        @endif
        @foreach ($block->children as $child)
            @if ($rootModifier === '' || $child->id !== $cardMedia->id)
                @include('webblocks-cms::pages.partials.block', ['block' => $child])
            @endif
        @endforeach
        @if ($rootModifier !== '')</div>@endif
    @endif
@if ($cardUrl)
</a>
@else
</article>
@endif
