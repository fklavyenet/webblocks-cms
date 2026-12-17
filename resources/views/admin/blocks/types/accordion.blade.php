@php
    $locale = app(\WebBlocks\Cms\Support\Translations\AdminLocaleResolver::class)->locale(request()->user());
    $text = fn (string $key) => app(\WebBlocks\Cms\Support\Translations\CmsTranslator::class)->get('accordion.'.$key, $locale);
@endphp
<div class="wb-stack wb-stack-3">
    <div class="wb-field">
        <label for="title">{{ $text('title') }}</label>
        <input id="title" name="title" class="wb-input" type="text" maxlength="255" value="{{ old('title', $block->title) }}" dir="{{ isset($activeLocale) ? \WebBlocks\Cms\Support\Translations\LocaleDirection::for($activeLocale->code) : 'auto' }}">
    </div>
    <div class="wb-field">
        <label for="content">{{ $text('intro') }}</label>
        <textarea id="content" name="content" class="wb-textarea" rows="3" dir="{{ isset($activeLocale) ? \WebBlocks\Cms\Support\Translations\LocaleDirection::for($activeLocale->code) : 'auto' }}">{{ old('content', $block->content) }}</textarea>
    </div>
    <p class="wb-text-sm wb-text-muted">{{ $text('items_help') }}</p>
</div>
