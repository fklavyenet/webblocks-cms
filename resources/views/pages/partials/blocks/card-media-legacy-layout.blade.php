@php
    $legacyTitle = trim((string) $block->title);
    $legacySubtitle = trim((string) $block->subtitle);
    $legacyDescription = trim((string) $block->content);
    $legacyAction = trim((string) $block->meta);
@endphp
@if (! ($cardMediaContentOnly ?? false) && in_array($mediaLayout, ['top', 'start', 'end', 'overlay'], true))
    @include('webblocks-cms::pages.partials.block', ['block' => $cardMedia])
@endif
@if (! ($cardMediaContentOnly ?? false) && $rootModifier !== '')<div class="wb-card-content">@endif
@foreach (['header', 'body', 'footer'] as $legacyRegion)
    @php
        $legacyChildren = $block->children->filter(fn ($child) => $child->typeSlug() === 'card_'.$legacyRegion)->flatMap(fn ($child) => $child->children);
        $hasCopy = match ($legacyRegion) { 'header' => $legacySubtitle !== '', 'body' => $legacyTitle !== '' || $legacyDescription !== '', 'footer' => $legacyAction !== '' && $block->cardUrl() !== null };
    @endphp
    @if ($hasCopy || $legacyChildren->isNotEmpty())
        <div class="wb-card-{{ $legacyRegion }}{{ $legacyRegion === 'body' ? ' wb-stack wb-gap-2' : '' }}">
            @if ($legacyRegion === 'header' && $legacySubtitle !== ''){{ $legacySubtitle }}@endif
            @if ($legacyRegion === 'body')
                @if ($legacyTitle !== '')<strong>{{ $legacyTitle }}</strong>@endif
                @if ($legacyDescription !== '')<p class="wb-m-0">{!! app(\WebBlocks\Cms\Support\Formatting\InlineRichTextRenderer::class)->render($legacyDescription) !!}</p>@endif
            @endif
            @if ($legacyRegion === 'footer' && $hasCopy)
                <a class="wb-btn wb-btn-secondary" href="{{ $block->localizedPublicUrl($block->cardUrl()) }}" @if($block->cardTarget() === '_blank') target="_blank" rel="noopener noreferrer" @endif>{{ $legacyAction }}</a>
            @endif
            @foreach ($legacyChildren as $child)
                @include('webblocks-cms::pages.partials.block', ['block' => $child])
            @endforeach
        </div>
    @endif
    @if ($legacyRegion === 'header' && $mediaLayout === 'header-first')
        @include('webblocks-cms::pages.partials.block', ['block' => $cardMedia])
    @endif
@endforeach
@if (! ($cardMediaContentOnly ?? false) && $rootModifier !== '')</div>@endif
@if ($mediaLayout === 'bottom')
    @include('webblocks-cms::pages.partials.block', ['block' => $cardMedia])
@endif
