@php
    $items = app(\WebBlocks\Cms\Support\ContentSources\ContentCollectionRenderer::class)->children($block)
        ->where('status', 'published')->filter(fn ($child) => $child->isLinkListItem())->sortBy('sort_order')->values();
    $introMeta = $block->stringValueOrNull($block->subtitle) ?? $block->translatedTextFieldValue('subtitle');
    $introTitle = $block->stringValueOrNull($block->title) ?? $block->translatedTextFieldValue('title');
    $introDescription = $block->stringValueOrNull($block->content) ?? $block->translatedTextFieldValue('content');
    $isStacked = trim((string) $block->setting('row_layout', '')) === 'stacked';
    $isCards = trim((string) $block->setting('list_frame', '')) === 'cards';
    $isWideThumb = trim((string) $block->setting('thumb_size', '')) === 'wide';
@endphp

@if ($items->isNotEmpty())
    <div class="wb-stack wb-gap-3" {{ $block->publicStyleAttributes() }} >
        @if ($introMeta !== null || $introTitle !== null || $introDescription !== null)
            <div class="wb-stack wb-gap-1">
                @if ($introMeta !== null)
                    <div class="wb-link-list-meta">{{ $introMeta }}</div>
                @endif

                @if ($introTitle !== null)
                    <h2>{{ $introTitle }}</h2>
                @endif

                @if ($introDescription !== null)
                    <p>{{ $introDescription }}</p>
                @endif
            </div>
        @endif

        <div @class([
            'wb-link-list',
            'wb-link-list--stacked' => $isStacked,
            'wb-link-list--cards' => $isCards,
            'wb-link-list--thumb-wide' => $isWideThumb,
        ])>
        @foreach ($items as $item)
            @include('webblocks-cms::pages.partials.blocks.link-list-item', ['block' => $item])
        @endforeach
        </div>
    </div>
@endif
@include('webblocks-cms::pages.partials.blocks.content-collection-pagination', ['block' => $block])
