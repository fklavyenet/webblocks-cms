@php
    $adminLocale = app(\WebBlocks\Cms\Support\Translations\AdminLocaleResolver::class)->locale(request()->user());
    $adminTranslator = app(\WebBlocks\Cms\Support\Translations\CmsTranslator::class);
    $adminText = fn (string $key) => $adminTranslator->get('admin.blocks.tabs.'.$key, $adminLocale);
@endphp

<div class="wb-stack wb-gap-4">
    <div class="wb-grid wb-grid-2">
        <div class="wb-stack wb-gap-1">
            <label for="title">{{ $adminText('label') }}</label>
            <input dir="{{ isset($activeLocale) ? \WebBlocks\Cms\Support\Translations\LocaleDirection::for($activeLocale->code) : 'auto' }}" id="title" name="title" class="wb-input" type="text" value="{{ old('title', $block->title) }}" required>
        </div>

        <div class="wb-stack wb-gap-1">
            <label for="subtitle">{{ $adminText('group') }}</label>
            <input dir="{{ isset($activeLocale) ? \WebBlocks\Cms\Support\Translations\LocaleDirection::for($activeLocale->code) : 'auto' }}" id="subtitle" name="subtitle" class="wb-input" type="text" value="{{ old('subtitle', $block->subtitle) }}">
        </div>
    </div>

    <div class="wb-stack wb-gap-1">
        <label for="content">{{ $adminText('content') }}</label>
        <textarea dir="{{ isset($activeLocale) ? \WebBlocks\Cms\Support\Translations\LocaleDirection::for($activeLocale->code) : 'auto' }}" id="content" name="content" class="wb-textarea" rows="8">{{ old('content', $block->content) }}</textarea>
    </div>
</div>
