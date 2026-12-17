@php
    $locale = app(\WebBlocks\Cms\Support\Translations\AdminLocaleResolver::class)->locale(request()->user());
    $text = fn (string $key) => app(\WebBlocks\Cms\Support\Translations\CmsTranslator::class)->get('accordion.'.$key, $locale);
@endphp
<div class="wb-field">
    <label for="accordion_single_open">{{ $text('behavior') }}</label>
    <select id="accordion_single_open" name="accordion_single_open" class="wb-select">
        <option value="1" @selected((bool) old('accordion_single_open', $block->setting('single_open', true)))>{{ $text('single') }}</option>
        <option value="0" @selected(! (bool) old('accordion_single_open', $block->setting('single_open', true)))>{{ $text('multiple') }}</option>
    </select>
</div>
