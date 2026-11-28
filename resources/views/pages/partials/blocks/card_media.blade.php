@php
    $cardMediaLayout = \WebBlocks\Cms\Support\Blocks\CardMedia::layout($block);
    $cardMediaCard = \WebBlocks\Cms\Support\Blocks\CardMedia::card($block);
    $cardMediaInteractive = ! ($cardMediaLinkedCard ?? ($cardMediaCard?->cardUrl() !== null));
@endphp
@if ($cardMediaLayout !== 'none')
    @include('webblocks-cms::pages.partials.blocks.image', ['cardMediaFrame' => true, 'cardMediaInteractive' => $cardMediaInteractive])
@endif
