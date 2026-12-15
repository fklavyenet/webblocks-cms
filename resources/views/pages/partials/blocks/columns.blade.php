@php
  $resolvedChildren = app(\WebBlocks\Cms\Support\ContentSources\ContentCollectionRenderer::class)->children($block);
  $children = (bool) $block->getAttribute('render_preview')
    ? $resolvedChildren->sortBy('sort_order')->values()
    : $resolvedChildren->where('status', 'published')->sortBy('sort_order')->values();
  $columnsVariant = $block->variant ?: 'cards';
  $preferredColumns = isset($preferredColumns) && in_array((string) $preferredColumns, ['2', '3', '4'], true)
    ? (string) $preferredColumns
    : null;
  $gridClass = $preferredColumns !== null && $children->count() > 1
    ? 'wb-grid wb-grid-'.$preferredColumns
    : match (true) {
      $children->count() <= 1 => 'wb-stack wb-gap-3',
      $children->count() === 2 => 'wb-grid wb-grid-2',
      $children->count() === 3 => 'wb-grid wb-grid-3',
      default => 'wb-grid wb-grid-4',
    };
  $layoutClass = $gridClass;
@endphp

<section class="wb-stack wb-gap-4" data-wb-public-block-type="{{ $block->publicBlockTypeAttribute() }}" {{ $block->publicStyleAttributes() }}>
    @if ($block->title || $block->subtitle)
      <div class="wb-stack wb-gap-1">
        @if ($block->title)
          <h2>{{ $block->title }}</h2>
        @endif

        @if ($block->subtitle)
          <p class="wb-text-muted">{{ $block->subtitle }}</p>
        @endif
      </div>
    @endif

    @if ($block->content)
      <div class="wb-stack wb-gap-2">
        <p class="wb-m-0">{!! nl2br(e($block->content)) !!}</p>
      </div>
    @endif

    @if ($children->isNotEmpty())
      <div class="{{ $layoutClass }}">
        @foreach ($children as $child)
          @if ($child->isColumnItem() || $child->isFeatureItem())
            @include($child->publicRenderView(), ['block' => $child, 'columnsVariant' => $columnsVariant])
          @else
            <div>
              @include('webblocks-cms::pages.partials.block', ['block' => $child])
            </div>
          @endif
        @endforeach
      </div>
    @endif
</section>
@include('webblocks-cms::pages.partials.blocks.content-collection-pagination', ['block' => $block])
