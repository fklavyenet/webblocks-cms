@php(
    $class = trim(implode(' ', array_filter([
        'wb-cluster',
        $block->clusterGapClass(),
        $block->clusterAlignmentClass(),
        $block->clusterAlignClass(),
        $block->clusterWrapClass(),
        $block->clusterWidthClass(),
    ])))
)
<div class="{{ $class }}" data-wb-public-block-type="{{ $block->publicBlockTypeAttribute() }}" {{ $block->publicStyleAttributes() }}>
    @include('webblocks-cms::pages.partials.navbar-children', ['navbarChildren' => app(\WebBlocks\Cms\Support\ContentSources\ContentCollectionRenderer::class)->children($block)])
</div>
@include('webblocks-cms::pages.partials.blocks.content-collection-pagination', ['block' => $block])
