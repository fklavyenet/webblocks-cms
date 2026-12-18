@php
    $adminLocale = app(\WebBlocks\Cms\Support\Translations\AdminLocaleResolver::class)->locale(request()->user());
    $adminTranslator = app(\WebBlocks\Cms\Support\Translations\CmsTranslator::class);
    $adminText = fn (string $key) => $adminTranslator->get('admin.blocks.link_list_item.'.$key, $adminLocale);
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

    <div class="wb-grid wb-grid-2">
        <div class="wb-stack wb-gap-1">
            <label for="title">{{ $adminText('title_label') }}</label>
            <input dir="{{ isset($activeLocale) ? \WebBlocks\Cms\Support\Translations\LocaleDirection::for($activeLocale->code) : 'auto' }}" id="title" name="title" class="wb-input" type="text" value="{{ old('title', $block->title) }}" required>
        </div>

        <div class="wb-stack wb-gap-1">
            <label for="url">{{ $adminText('url_label') }}</label>
            <input id="url" name="url" class="wb-input" type="text" value="{{ old('url', $block->url) }}" placeholder="guide.html" required>
        </div>
    </div>

    <div class="wb-stack wb-gap-1">
        <label for="subtitle">{{ $adminText('meta_label') }}</label>
        <input dir="{{ isset($activeLocale) ? \WebBlocks\Cms\Support\Translations\LocaleDirection::for($activeLocale->code) : 'auto' }}" id="subtitle" name="subtitle" class="wb-input" type="text" value="{{ old('subtitle', $block->subtitle) }}">
    </div>

    @include('webblocks-cms::admin.media.asset-picker-panel', [
        'name' => 'link-list-item-thumbnail',
        'inputId' => 'asset_id',
        'fieldName' => 'asset_id',
        'selectedAsset' => session()->hasOldInput('asset_id') ? ($selectedAsset ?? null) : ($selectedAsset ?? $block->asset),
        'buttonLabel' => $adminText('choose_thumbnail'),
        'replaceLabel' => $adminText('replace_thumbnail'),
        'clearLabel' => $adminText('remove_thumbnail'),
        'accept' => 'image',
        'panelMode' => 'overlay',
        'panelTitle' => $adminText('choose_thumbnail'),
        'compactControls' => true,
        'resultsVariant' => 'compact-list',
        'showUpload' => false,
        'selectorCard' => true,
        'selectorCardTitle' => $adminText('thumbnail_title'),
        'selectorHelperText' => $adminText('thumbnail_help'),
    ])

    @include('webblocks-cms::admin.blocks.types.partials.icon-badge-fields')

    <div class="wb-stack wb-gap-1">
        <label for="content">{{ $adminText('description_label') }}</label>
        <textarea dir="{{ isset($activeLocale) ? \WebBlocks\Cms\Support\Translations\LocaleDirection::for($activeLocale->code) : 'auto' }}" id="content" name="content" class="wb-textarea" rows="6">{{ old('content', $block->content) }}</textarea>
    </div>
</div>

@include('webblocks-cms::admin.blocks.types.partials.mobile-media-fields')
