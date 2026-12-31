@php
    use WebBlocks\Cms\Support\Media\MediaUploadLimits;
    $mediaRange = ['min' => MediaUploadLimits::MIN_MIB, 'max' => MediaUploadLimits::MAX_MIB];
@endphp
<form method="POST" action="{{ route('admin.system.settings.update') }}" class="wb-card wb-card-muted">
    @csrf
    @method('PUT')
    <input type="hidden" name="section" value="media">
    <div class="wb-card-header"><h2 class="wb-card-title">{{ $adminText('media_index.limits_title') }}</h2></div>
    <div class="wb-card-body wb-stack-4">
        <p id="media-limits-help" class="wb-field-hint">{{ $adminText('media_index.limits_help', $mediaRange) }}</p>
        <div class="wb-grid wb-grid-2">
            @foreach ($mediaLimits as $type => $limit)
                @php($fieldValue = old('section') === 'media' ? old($type, $limit) : $limit)
                <div class="wb-field">
                    <label class="wb-label" for="media-limit-{{ $type }}">{{ $adminText('media_asset_picker.'.$type) }} (MiB)</label>
                    <input class="wb-input" type="number" id="media-limit-{{ $type }}" name="{{ $type }}"
                           min="{{ $mediaRange['min'] }}" max="{{ $mediaRange['max'] }}" step="1" required
                           value="{{ is_scalar($fieldValue) ? $fieldValue : '' }}"
                           aria-describedby="media-limits-help media-limit-{{ $type }}-hint" @error($type) aria-invalid="true" @enderror>
                    <div class="wb-field-hint" id="media-limit-{{ $type }}-hint">
                        {{ $adminText('media_index.default_limit', ['limit' => MediaUploadLimits::DEFAULTS[$type]]) }}
                        @error($type)<span class="wb-text-danger">{{ $message }}</span>@enderror
                    </div>
                </div>
            @endforeach
        </div>
    </div>
    <div class="wb-card-footer">
        <button class="wb-btn wb-btn--solid wb-btn--primary" type="submit" data-wb-action-label="{{ __('webblocks-cms::modal-submit.saving') }}">{{ $adminText('media_index.save') }}</button>
    </div>
</form>
