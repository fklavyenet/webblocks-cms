@php
    $items = $block->children->filter(fn ($child) => $child->typeSlug() === 'accordion-item'
        || (trim((string) $child->title) !== '' && trim((string) $child->content) !== ''));
    $accordionGroup = \WebBlocks\Cms\Support\Blocks\Accordion::group($block);
@endphp
@if ($items->isNotEmpty())
    <section class="wb-stack wb-stack-3" data-wb-public-block-type="{{ $block->publicBlockTypeAttribute() }}" {{ $block->publicStyleAttributes() }}>
        @if ($block->title || $block->content)
            <div class="wb-stack wb-stack-1">
                @if ($block->title)<h3>{{ $block->title }}</h3>@endif
                @if ($block->content)<p>{{ $block->content }}</p>@endif
            </div>
        @endif
        <div class="wb-accordion">
            @foreach ($items as $item)
                @if ($item->typeSlug() === 'accordion-item')
                    @include('webblocks-cms::pages.partials.block', ['block' => $item, 'accordionGroup' => $accordionGroup])
                @else
                    {{-- Preserve historical title/content items without rewriting their data. --}}
                    <details class="wb-accordion-item">
                        <summary class="wb-accordion-trigger">{{ $item->title }}</summary>
                        <div class="wb-accordion-body">
                            @if ($item->typeSlug() === 'rich-text')
                                {!! nl2br(e($item->content)) !!}
                            @else
                                {{ $item->content }}
                            @endif
                        </div>
                    </details>
                @endif
            @endforeach
        </div>
    </section>
@endif
