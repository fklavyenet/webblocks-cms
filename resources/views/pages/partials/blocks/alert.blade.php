@php
    $title = trim((string) ($block->title ?? ''));
    $content = trim((string) ($block->content ?? ''));
    $variantClass = $block->alertVariantClass();
@endphp

<div class="wb-alert {{ $variantClass }}" {{ $block->publicStyleAttributes() }} >
    @if ($title !== '')
        <h3 {{ $block->publicStyleAttributes('title') }} class="wb-alert-title">{{ $title }}</h3>
    @endif

    @if ($content !== '')
        <p {{ $block->publicStyleAttributes('body') }}>{{ $content }}</p>
    @endif
</div>
