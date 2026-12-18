@php
    $title = trim((string) ($block->title ?? ''));
    $content = trim((string) ($block->content ?? ''));
    $variantClass = $block->alertVariantClass();
    $icon = $block->alertIcon();
    $structured = $block->alertUsesSoftAppearance() || $icon !== null;
@endphp

<div class="wb-alert {{ $variantClass }}{{ $block->alertUsesSoftAppearance() ? ' wb-alert--soft' : '' }}{{ $structured ? ' wb-alert--structured' : '' }}" {{ $block->publicStyleAttributes() }} >
    @if ($icon)
        <i class="wb-icon wb-icon-{{ $icon }} wb-alert-icon" aria-hidden="true"></i>
    @endif
    @if ($structured)
        <div class="wb-alert-content">
    @endif
    @if ($title !== '')
        <h3 {{ $block->publicStyleAttributes('title') }} class="wb-alert-title">{{ $title }}</h3>
    @endif

    @if ($content !== '')
        <p {{ $block->publicStyleAttributes('body') }}>{{ $content }}</p>
    @endif
    @if ($structured)
        </div>
    @endif
</div>
