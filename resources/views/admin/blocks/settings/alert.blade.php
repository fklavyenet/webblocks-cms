@php
    $adminLocale = app(\WebBlocks\Cms\Support\Translations\AdminLocaleResolver::class)->locale(request()->user());
    $adminTranslator = app(\WebBlocks\Cms\Support\Translations\CmsTranslator::class);
    $adminText = fn (string $key) => $adminTranslator->get('admin.blocks.presentation_settings.'.$key, $adminLocale);
@endphp

<div class="wb-stack wb-gap-3">
    <div class="wb-stack wb-gap-1">
        <label for="alert_variant">{{ $adminText('variant_label') }}</label>
        <select id="alert_variant" name="alert_variant" class="wb-select">
            <option value="info" @selected(old('alert_variant', $block->alertVariant()) === 'info')>{{ $adminText('info') }}</option>
            <option value="success" @selected(old('alert_variant', $block->alertVariant()) === 'success')>{{ $adminText('success') }}</option>
            <option value="warning" @selected(old('alert_variant', $block->alertVariant()) === 'warning')>{{ $adminText('warning') }}</option>
            <option value="danger" @selected(old('alert_variant', $block->alertVariant()) === 'danger')>{{ $adminText('danger') }}</option>
        </select>
        <div class="wb-text-sm wb-text-muted">{{ $adminText('alert_variant_help') }}</div>
    </div>
    <div class="wb-stack wb-gap-1">
        <label for="feedback_appearance">{{ __('webblocks-cms::feedback-controls.appearance') }}</label>
        <select id="feedback_appearance" name="feedback_appearance" class="wb-select">
            <option value="" @selected(old('feedback_appearance', $block->setting('visual_variant', '')) === '')>{{ __('webblocks-cms::feedback-controls.existing') }}</option>
            @foreach (['soft'] as $appearance)
                <option value="{{ $appearance }}" @selected(old('feedback_appearance', $block->setting('visual_variant')) === $appearance)>{{ __('webblocks-cms::feedback-controls.'.$appearance) }}</option>
            @endforeach
        </select>
    </div>
    <div class="wb-stack wb-gap-1">
        <label for="alert_icon">{{ __('webblocks-cms::feedback-controls.icon') }}</label>
        <select id="alert_icon" name="alert_icon" class="wb-select">
            <option value="" @selected(old('alert_icon', $block->alertIcon() ?? '') === '')>{{ __('webblocks-cms::feedback-controls.none') }}</option>
            @foreach (\WebBlocks\Cms\Support\Blocks\FeedbackControls::ALERT_ICONS as $icon)
                <option value="{{ $icon }}" @selected(old('alert_icon', $block->alertIcon()) === $icon)>{{ __('webblocks-cms::feedback-controls.'.$icon) }}</option>
            @endforeach
        </select>
    </div>
</div>
