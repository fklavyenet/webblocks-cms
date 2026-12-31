@php
    $uploadLimits = app(\WebBlocks\Cms\Support\Media\MediaUploadLimits::class)->values();
    $limitTranslator = app(\WebBlocks\Cms\Support\Translations\CmsTranslator::class);
    $limitLocale = app(\WebBlocks\Cms\Support\Translations\AdminLocaleResolver::class)->locale();
@endphp
<div class="wb-field-hint wb-cluster wb-gap-2" id="{{ $hintId }}">
    @foreach ($uploadLimits as $category => $maximum)
        @if (! isset($uploadLimits[$onlyType ?? '']) || $category === $onlyType)
            <span>{{ $limitTranslator->admin('media_asset_picker.'.$category, $limitLocale) }} ≤ {{ $maximum }} MiB</span>
        @endif
    @endforeach
</div>
