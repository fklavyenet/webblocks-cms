@php
    $adminLocale = app(\WebBlocks\Cms\Support\Translations\AdminLocaleResolver::class)->locale(request()->user());
    $adminTranslator = app(\WebBlocks\Cms\Support\Translations\CmsTranslator::class);
    $adminText = fn (string $key) => $adminTranslator->get('admin.blocks.button_link_settings.'.$key, $adminLocale);
@endphp

<div class="wb-stack wb-gap-3">
    <div class="wb-stack wb-gap-1">
        <label for="variant">{{ __('webblocks-cms::feedback-controls.tone') }}</label>
        <select id="variant" name="variant" class="wb-select">
            @foreach (\WebBlocks\Cms\Support\Blocks\FeedbackControls::BUTTON_VARIANTS as $tone)
                <option value="{{ $tone }}" @selected(old('variant', $block->variant ?: 'primary') === $tone)>{{ __('webblocks-cms::feedback-controls.'.$tone) }}</option>
            @endforeach
        </select>
        <div class="wb-text-sm wb-text-muted">{{ $adminText('variant_help') }}</div>
    </div>
    <div class="wb-stack wb-gap-1">
        <label for="feedback_appearance">{{ __('webblocks-cms::feedback-controls.appearance') }}</label>
        <select id="feedback_appearance" name="feedback_appearance" class="wb-select" aria-describedby="feedback-appearance-help">
            <option value="" @selected(old('feedback_appearance', $block->setting('visual_variant', '')) === '')>{{ __('webblocks-cms::feedback-controls.existing') }}</option>
            @foreach (\WebBlocks\Cms\Support\Blocks\FeedbackControls::APPEARANCES as $appearance)
                <option value="{{ $appearance }}" @selected(old('feedback_appearance', $block->setting('visual_variant')) === $appearance)>{{ __('webblocks-cms::feedback-controls.'.$appearance) }}</option>
            @endforeach
        </select>
        <div id="feedback-appearance-help" class="wb-text-sm wb-text-muted">{{ __('webblocks-cms::feedback-controls.help') }}</div>
    </div>
</div>
