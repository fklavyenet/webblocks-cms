@php
    $title = $block->stringValueOrNull($block->title) ?? $block->translatedTextFieldValue('title');
    $content = $block->stringValueOrNull($block->content) ?? $block->translatedTextFieldValue('content');
    $subtitle = $block->stringValueOrNull($block->subtitle) ?? $block->translatedTextFieldValue('subtitle');
@endphp

@if ($title !== null || $content !== null || $subtitle !== null)
    <div class="wb-sidebar-footer" {{ $block->publicStyleAttributes() }} >
        @if ($title !== null || $content !== null)
            <div class="wb-callout {{ $block->sidebarFooterVariantClass() }}">
                @if ($title !== null)
                    <div class="wb-callout-title">{{ $title }}</div>
                @endif
                @if ($content !== null)
                    <p>{{ $content }}</p>
                @endif
            </div>
        @endif

        @if ($subtitle === \WebBlocks\Cms\Support\WebBlocks::UI_CREDIT_TOKEN)
            @php
                $credit = app(\WebBlocks\Cms\Support\Translations\CmsTranslator::class)
                    ->admin('navigation.developed_by', $block->renderLocaleCode());
                $parts = explode(':company', $credit, 2);
            @endphp
            <p class="wb-text-sm wb-text-muted wb-mb-0">WebBlocks UI {{ \WebBlocks\Cms\Support\WebBlocks::uiVersion() }}</p>
            <p class="wb-text-sm wb-text-muted wb-mb-0">{{ $parts[0] }}<a href="https://fklavye.net" target="_blank" rel="noopener noreferrer">fklavye.net</a>{{ $parts[1] ?? '' }}</p>
        @elseif ($subtitle !== null)
            <p class="wb-text-xs wb-text-muted wb-mt-3 wb-mb-0">{{ $subtitle }}</p>
        @endif
    </div>
@endif
