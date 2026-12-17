@php
    $previewText = fn (string $key) => app(\WebBlocks\Cms\Support\Translations\CmsTranslator::class)->get('accordion.'.$key, $slotBlockPickerAdminLocale);
@endphp
<div class="wb-accordion" aria-hidden="true">
    <div class="wb-accordion-item is-open">
        <div class="wb-accordion-trigger">{{ $previewText('preview_title') }}</div>
        <div class="wb-accordion-body">{{ $previewText('preview_body') }}</div>
    </div>
    @if ($blockType->slug === 'accordion')
        <div class="wb-accordion-item"><div class="wb-accordion-trigger">{{ $previewText('preview_second') }}</div></div>
    @endif
</div>
