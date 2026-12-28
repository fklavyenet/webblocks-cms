@php
    $adminLocale = app(\WebBlocks\Cms\Support\Translations\AdminLocaleResolver::class)->locale(request()->user());
    $adminTranslator = app(\WebBlocks\Cms\Support\Translations\CmsTranslator::class);
    $adminText = fn (string $key) => $adminTranslator->get('admin.blocks.navbar_brand.'.$key, $adminLocale);
@endphp

<div class="wb-stack wb-gap-4">
    @if (isset($activeLocale) && $block->supportsTranslations())
        <div class="wb-alert wb-alert--soft wb-alert-info">
            <div>{{ $adminText('locale_help') }}</div>
        </div>
    @endif

    <div class="wb-alert wb-alert--soft wb-alert-info">
        <div>{!! $adminText('system_help') !!}</div>
    </div>

    <div class="wb-stack wb-gap-1">
        <label for="asset_id_open">{{ $adminTranslator->get('brand-media.light_logo', $adminLocale) }}</label>
        @include('webblocks-cms::admin.media.asset-picker-panel', [
            'name' => 'navbar-brand-logo',
            'inputId' => 'asset_id',
            'fieldName' => 'asset_id',
            'selectedAsset' => session()->hasOldInput('asset_id') ? ($selectedAsset ?? null) : ($selectedAsset ?? $block->asset),
            'buttonLabel' => $adminText('choose_media'),
            'replaceLabel' => $adminText('replace_logo'),
            'clearLabel' => $adminText('remove'),
            'accept' => 'image',
            'purpose' => 'logo',
        ])
    </div>

    <div class="wb-stack wb-gap-1">
        <label for="dark_logo_media_id_open">{{ $adminTranslator->get('brand-media.dark_logo', $adminLocale) }}</label>
        @include('webblocks-cms::admin.media.asset-picker-panel', [
            'name' => 'navbar-brand-dark-logo',
            'inputId' => 'dark_logo_media_id',
            'fieldName' => 'dark_logo_media_id',
            'selectedAsset' => $selectedDarkLogo ?? null,
            'buttonLabel' => $adminText('choose_media'),
            'replaceLabel' => $adminText('replace_logo'),
            'clearLabel' => $adminText('remove'),
            'accept' => 'image',
            'purpose' => 'logo',
        ])
        <span class="wb-text-sm wb-text-muted">{{ $adminTranslator->get('brand-media.theme_fallback', $adminLocale) }}</span>
    </div>

    <div class="wb-stack wb-stack-3" role="group" aria-labelledby="navbar-logo-size-title">
        <h3 id="navbar-logo-size-title" class="wb-text-base">{{ $adminTranslator->get('navbar-logo.title', $adminLocale) }}</h3>
        <div class="wb-grid wb-grid-2">
            @foreach (['logo_width' => 'desktop_width', 'logo_mobile_width' => 'mobile_width'] as $key => $label)
                <div class="wb-stack wb-stack-1">
                    <label for="{{ $key }}">{{ $adminTranslator->get('navbar-logo.'.$label, $adminLocale) }} (px)</label>
                    <input id="{{ $key }}" class="wb-input" name="{{ $key }}" type="number" min="32" max="{{ $key === 'logo_width' ? 1600 : 600 }}" step="1" value="{{ old($key, \WebBlocks\Cms\Support\Blocks\NavbarLogo::width($block, $key)) }}" placeholder="{{ $adminTranslator->get('navbar-logo.inherit', $adminLocale) }}">
                    @error($key)<div class="wb-text-danger wb-text-sm">{{ $message }}</div>@enderror
                </div>
            @endforeach
        </div>
        <p class="wb-text-sm wb-text-muted">{{ $adminTranslator->get('navbar-logo.help', $adminLocale) }}</p>
        <p class="wb-text-sm wb-text-muted">{{ $adminTranslator->get('navbar-logo.quality_help', $adminLocale) }}</p>
        <div class="wb-stack wb-stack-1">
            <label for="logo_position">{{ $adminTranslator->get('navbar-logo.position', $adminLocale) }}</label>
            <select id="logo_position" name="logo_position" class="wb-select">
                <option value="">{{ $adminTranslator->get('navbar-logo.inherit', $adminLocale) }}</option>
                @foreach (\WebBlocks\Cms\Support\Blocks\NavbarLogo::POSITIONS as $position)
                    <option value="{{ $position }}" @selected(old('logo_position', $block->setting('logo_position')) === $position)>{{ $adminTranslator->get('navbar-logo.positions.'.$position, $adminLocale) }}</option>
                @endforeach
            </select>
            <p class="wb-text-sm wb-text-muted">{{ $adminTranslator->get('navbar-logo.position_help', $adminLocale) }}</p>
            @error('logo_position')<div class="wb-text-danger wb-text-sm">{{ $message }}</div>@enderror
        </div>
    </div>

    <div class="wb-grid wb-grid-2">
        <div class="wb-stack wb-gap-1">
            <label for="title">{{ $adminText('title_label') }}</label>
            <input dir="{{ isset($activeLocale) ? \WebBlocks\Cms\Support\Translations\LocaleDirection::for($activeLocale->code) : 'auto' }}" id="title" name="title" class="wb-input" type="text" value="{{ old('title', $block->title) }}">
            <div class="wb-text-sm wb-text-muted">{{ $adminText('title_help') }}</div>
        </div>

        <div class="wb-stack wb-gap-1">
            <label for="url">{{ $adminText('url_label') }}</label>
            <input id="url" name="url" class="wb-input" type="text" value="{{ old('url', $block->navbarBrandUrl()) }}" placeholder="{{ $adminText('url_placeholder') }}">
        </div>
    </div>

    <div class="wb-stack wb-gap-1">
        <label for="subtitle">{{ $adminText('subtitle_label') }}</label>
        <input dir="{{ isset($activeLocale) ? \WebBlocks\Cms\Support\Translations\LocaleDirection::for($activeLocale->code) : 'auto' }}" id="subtitle" name="subtitle" class="wb-input" type="text" value="{{ old('subtitle', $block->subtitle) }}">
    </div>

    <div class="wb-stack wb-gap-1">
        <label for="navbar_brand_aria_label">{{ $adminText('aria_label') }}</label>
        <input dir="{{ isset($activeLocale) ? \WebBlocks\Cms\Support\Translations\LocaleDirection::for($activeLocale->code) : 'auto' }}" id="navbar_brand_aria_label" name="navbar_brand_aria_label" class="wb-input" type="text" value="{{ old('navbar_brand_aria_label', $block->navbarBrandAriaLabel()) }}">
        <div class="wb-text-sm wb-text-muted">{{ $adminText('aria_help') }}</div>
    </div>

    <div class="wb-stack wb-gap-1">
        <label for="target">{{ $adminText('target_label') }}</label>
        <select id="target" name="target" class="wb-select">
            <option value="_self" @selected(old('target', $block->navbarBrandTarget()) === '_self')>{{ $adminText('same_tab') }}</option>
            <option value="_blank" @selected(old('target', $block->navbarBrandTarget()) === '_blank')>{{ $adminText('new_tab') }}</option>
        </select>
    </div>
</div>
