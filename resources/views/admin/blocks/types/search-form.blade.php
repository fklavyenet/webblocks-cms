@php
    $adminLocale = app(\WebBlocks\Cms\Support\Translations\AdminLocaleResolver::class)->locale(request()->user());
    $adminTranslator = app(\WebBlocks\Cms\Support\Translations\CmsTranslator::class);
    $adminText = fn (string $key) => $adminTranslator->get('admin.blocks.search_form.'.$key, $adminLocale);
@endphp

<div class="wb-stack wb-gap-4">
    @if (isset($activeLocale) && $block->supportsTranslations())
        <div class="wb-alert wb-alert--soft wb-alert-info">
            <div>{{ $adminText('locale_help') }}</div>
        </div>
    @endif

    <div class="wb-grid wb-grid-2">
        <div class="wb-stack wb-gap-1">
            <label for="title">{{ $adminText('label') }}</label>
            <input dir="{{ isset($activeLocale) ? \WebBlocks\Cms\Support\Translations\LocaleDirection::for($activeLocale->code) : 'auto' }}" id="title" name="title" class="wb-input" type="text" value="{{ old('title', $block->title ?: 'Search') }}" required>
        </div>

        <div class="wb-stack wb-gap-1">
            <label for="content">{{ $adminText('placeholder_label') }}</label>
            <input dir="{{ isset($activeLocale) ? \WebBlocks\Cms\Support\Translations\LocaleDirection::for($activeLocale->code) : 'auto' }}" id="content" name="content" class="wb-input" type="text" value="{{ old('content', $block->content ?: 'Search this site') }}" required>
        </div>
    </div>

    <div class="wb-grid wb-grid-2">
        <div class="wb-stack wb-gap-1">
            <label for="subtitle">{{ $adminText('button_label') }}</label>
            <input dir="{{ isset($activeLocale) ? \WebBlocks\Cms\Support\Translations\LocaleDirection::for($activeLocale->code) : 'auto' }}" id="subtitle" name="subtitle" class="wb-input" type="text" value="{{ old('subtitle', $block->subtitle ?: 'Search') }}">
        </div>

        <div class="wb-stack wb-gap-1">
            <label for="variant">{{ $adminText('variant_label') }}</label>
            <select id="variant" name="variant" class="wb-select">
                @foreach ([
                    'primary' => $adminText('primary'),
                    'secondary' => $adminText('secondary'),
                ] as $variant => $label)
                    <option value="{{ $variant }}" @selected(old('variant', $block->variant ?: 'primary') === $variant)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
    </div>

    <div class="wb-stack wb-gap-1">
        <label for="search_form_path_prefix">{{ $adminText('path_prefix') }}</label>
        <input id="search_form_path_prefix" name="search_form_path_prefix" class="wb-input" type="text"
            value="{{ old('search_form_path_prefix', $block->setting('path_prefix')) }}" maxlength="2048"
            aria-describedby="search_form_path_prefix_help" @if (! ($isDefaultLocale ?? true)) readonly @endif>
        <p id="search_form_path_prefix_help" class="wb-text-sm wb-text-muted">{{ $adminText('path_prefix_help') }}</p>
    </div>

    <div class="wb-stack wb-gap-1">
        <input type="hidden" name="show_button" value="0">
        <label class="wb-cluster wb-cluster-2" for="search_form_show_button">
            <input id="search_form_show_button" name="show_button" type="checkbox" value="1" @checked(old('show_button', $block->setting('show_button', true)))>
            <span>{{ $adminText('show_button') }}</span>
        </label>
    </div>
</div>
