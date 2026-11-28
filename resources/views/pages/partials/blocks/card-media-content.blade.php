@if ($hasLegacyCopy)
    @include('webblocks-cms::pages.partials.blocks.card-media-legacy-layout', ['cardMediaContentOnly' => true])
@else
    @foreach ($block->children as $child)
        @if ($child->id !== $cardMedia->id)
            @include('webblocks-cms::pages.partials.block', ['block' => $child])
        @endif
    @endforeach
@endif
