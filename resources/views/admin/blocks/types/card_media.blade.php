@php
    $mediaText = fn ($key) => __('webblocks-cms::card-media.'.$key);
    $sharedMediaDisabled = isset($isDefaultLocale) && ! $isDefaultLocale;
    $mediaLayout = old('card_media_layout', $block->setting('card_media_layout', 'top'));
@endphp
<div class="wb-stack wb-gap-3" data-cms-card-media>
    <div class="wb-stack wb-gap-2">
        <strong id="card-media-layout-label">{{ $mediaText('layout') }}</strong>
        <div class="wb-radio-group wb-radio-group--grid wb-page-layout-choices" role="radiogroup" aria-labelledby="card-media-layout-label">
            @foreach (\WebBlocks\Cms\Support\Blocks\CardMedia::LAYOUTS as $option)
                <label class="wb-radio-card wb-radio-card--outline">
                    <input type="radio" name="card_media_layout" value="{{ $option }}" @checked($mediaLayout === $option) @disabled($sharedMediaDisabled)>
                    <span class="wb-radio-card-body">
                        <span class="wb-radio-card-title"><strong>{{ $mediaText('layout_'.$option) }}</strong><i class="wb-icon wb-icon-check wb-radio-card-indicator" aria-hidden="true"></i></span>
                        <span class="wb-cms-card-media-diagram" data-layout="{{ $option }}" aria-hidden="true"><span data-part="header"></span><span data-part="media"></span><span data-part="body"></span><span data-part="footer"></span></span>
                    </span>
                </label>
            @endforeach
        </div>
        @if(isset($errors))
            @error('card_media_layout')
                <div class="wb-alert wb-alert-danger" role="alert">{{ $message }}</div>
            @enderror
        @endif
        <p class="wb-text-sm wb-text-muted">{{ $mediaText('layout_help') }}</p>
    </div>
    @foreach (['card_media_fit' => ['contain', 'cover'], 'card_media_aspect' => ['natural', 'wide', '16-10', 'square', 'portrait'], 'card_media_surface' => ['default', 'muted', 'dark'], 'card_media_size' => ['sm', 'md', 'lg']] as $field => $options)
        <div class="wb-stack wb-gap-2" @if($field === 'card_media_size') data-card-media-thumbnail @endif>
            <strong id="{{ $field }}-label">{{ $mediaText($field) }}</strong>
            <div class="wb-radio-group" role="radiogroup" aria-labelledby="{{ $field }}-label">
                @foreach($options as $option)
                    @php($default = ['card_media_fit' => 'contain', 'card_media_aspect' => 'wide', 'card_media_surface' => 'default', 'card_media_size' => 'md'][$field])
                    <label class="wb-radio-card wb-radio-card--outline">
                        <input type="radio" name="{{ $field }}" value="{{ $option }}" @checked(old($field, $block->setting($field, $default)) === $option) @disabled($sharedMediaDisabled)>
                        <span class="wb-radio-card-body"><span class="wb-radio-card-title">{{ $mediaText($field.'_'.$option) }}</span><i class="wb-icon wb-icon-check wb-radio-card-indicator" aria-hidden="true"></i><span class="wb-cms-card-media-option" data-option="{{ $field }}-{{ $option }}" aria-hidden="true"><span></span></span></span>
                    </label>
                @endforeach
            </div>
        </div>
    @endforeach
    <div class="wb-grid wb-grid-2" data-card-media-focus>
        @foreach(['x', 'y'] as $axis)
            <div class="wb-field"><label for="card_media_focus_{{ $axis }}">{{ $mediaText('focus_'.$axis) }}</label><input class="wb-range" id="card_media_focus_{{ $axis }}" name="card_media_focus_{{ $axis }}" type="range" @disabled($sharedMediaDisabled) min="0" max="100" value="{{ old('card_media_focus_'.$axis, $block->setting('card_media_focus_'.$axis, 50)) }}"><output data-card-media-focus-value="{{ $axis }}"></output></div>
        @endforeach
    </div>
    <div class="wb-field" data-card-media-width><label for="card_media_width">{{ $mediaText('width') }}</label><input class="wb-range" id="card_media_width" name="card_media_width" type="range" @disabled($sharedMediaDisabled) min="15" max="85" value="{{ old('card_media_width', $block->setting('card_media_width', 38)) }}"><output data-card-media-width-value></output></div>
    @include('webblocks-cms::admin.blocks.types.image')
    <div class="wb-stack wb-gap-2"><strong>{{ $mediaText('preview') }}</strong><div data-card-media-preview><article class="wb-card"><figure class="wb-card-media wb-card-media--frame"><div class="wb-card-media-viewport"><img data-card-media-preview-image alt=""></div><figcaption data-card-media-preview-caption hidden></figcaption></figure><div class="wb-card-content"><div class="wb-card-header">{{ $mediaText('preview_header') }}</div><div class="wb-card-body">{{ $mediaText('preview_body') }}</div><div class="wb-card-footer">{{ $mediaText('preview_footer') }}</div></div></article></div></div>
</div>
@once('cms-card-media-script')
    @push('admin-scripts')
        @include('webblocks-cms::admin.partials.admin-script', ['path' => 'cms/js/admin/card-media.js'])
    @endpush
@endonce
