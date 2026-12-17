@php
    $locale = app(\WebBlocks\Cms\Support\Translations\AdminLocaleResolver::class)->locale(request()->user());
    $text = fn (string $key) => app(\WebBlocks\Cms\Support\Translations\CmsTranslator::class)->get('accordion.'.$key, $locale);
@endphp
<div class="wb-stack wb-stack-3">
    <div class="wb-field">
        <label for="title">{{ $text('item_title') }}</label>
        <input id="title" name="title" class="wb-input" type="text" maxlength="255" required value="{{ old('title', $block->title) }}" dir="{{ isset($activeLocale) ? \WebBlocks\Cms\Support\Translations\LocaleDirection::for($activeLocale->code) : 'auto' }}">
    </div>
    <p class="wb-text-sm wb-text-muted">{{ $text('body_help') }}</p>
</div>
