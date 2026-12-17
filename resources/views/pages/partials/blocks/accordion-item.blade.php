@if (trim((string) $block->title) !== '')
    <details class="wb-accordion-item" @if ($accordionGroup ?? null) name="{{ $accordionGroup }}" @endif data-wb-public-block-type="{{ $block->publicBlockTypeAttribute() }}" {{ $block->publicStyleAttributes() }}>
        <summary class="wb-accordion-trigger">{{ $block->title }}</summary>
        <div class="wb-accordion-body">
            <div class="wb-stack wb-stack-4">
                @foreach ($block->children as $child)
                    @include('webblocks-cms::pages.partials.block', ['block' => $child, 'accordionGroup' => null])
                @endforeach
            </div>
        </div>
    </details>
@endif
