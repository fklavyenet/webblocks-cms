@php
    $submitTone = in_array($submitTone ?? 'danger', ['primary', 'warning', 'danger'], true) ? ($submitTone ?? 'danger') : 'danger';
    $description = $description ?? null;
    $modalTag = ($nativeDialog ?? false) ? 'dialog' : 'div';
    $method = $method ?? 'DELETE';
    $adminLocale = app(\WebBlocks\Cms\Support\Translations\AdminLocaleResolver::class)->locale();
    $adminTranslator = app(\WebBlocks\Cms\Support\Translations\CmsTranslator::class);
    $submitLabel = $submitLabel ?? $adminTranslator->admin('common.delete', $adminLocale);
    $cancelLabel = $cancelLabel ?? $adminTranslator->admin('common.cancel', $adminLocale);
    $formAttributes = $formAttributes ?? [];
    if (isset($pendingOperation)) {
        $formAttributes['data-wb-action-progress'] = 'false';
        $formAttributes['data-wb-action-label'] = $adminTranslator->get('modal-submit.'.$pendingOperation, $adminLocale);
    }
    $formAttributes['data-wb-action-label'] ??= $adminTranslator->get('modal-submit.'.(strtoupper($method) === 'DELETE' ? 'deleting' : 'applying'), $adminLocale);
    $submitAttributes = $submitAttributes ?? [];

    $formAttributeString = collect($formAttributes)
        ->map(function ($value, $attribute) {
            if (is_int($attribute)) {
                return e($value);
            }

            if (is_bool($value)) {
                return $value ? $attribute : null;
            }

            if ($value === null) {
                return null;
            }

            return sprintf('%s="%s"', $attribute, e($value));
        })
        ->filter()
        ->implode(' ');

    $submitAttributeString = collect($submitAttributes)
        ->map(function ($value, $attribute) {
            if (is_int($attribute)) {
                return e($value);
            }

            if (is_bool($value)) {
                return $value ? $attribute : null;
            }

            if ($value === null) {
                return null;
            }

            return sprintf('%s="%s"', $attribute, e($value));
        })
        ->filter()
        ->implode(' ');
@endphp

<{{ $modalTag }} class="wb-modal wb-modal-lg" id="{{ $id }}" @if ($modalTag === 'div') role="dialog" aria-modal="true" @endif aria-labelledby="{{ $id }}-title" @if ($description) aria-describedby="{{ $id }}-description" @endif>
    <div class="wb-modal-dialog">
        <div class="wb-modal-header">
            <div>
                <h2 class="wb-modal-title" id="{{ $id }}-title">{{ $title }}</h2>
                @if ($description)
                    <p class="wb-text-sm wb-text-muted" id="{{ $id }}-description">{{ $description }}</p>
                @endif
            </div>

            <button type="button" class="wb-modal-close" data-wb-dismiss="modal" aria-label="{{ app(\WebBlocks\Cms\Support\Translations\CmsTranslator::class)->admin('common.close_named', app(\WebBlocks\Cms\Support\Translations\AdminLocaleResolver::class)->locale(), ['name' => $title]) }}">
                <i class="wb-icon wb-icon-x" aria-hidden="true"></i>
            </button>
        </div>

        <form method="POST" action="{{ $action }}"{!! $formAttributeString ? ' '.$formAttributeString : '' !!}>
            @csrf
            @if (strtoupper($method) !== 'POST')
                @method($method)
            @endif

            <div class="wb-modal-body wb-stack wb-gap-4">
                {{ $slot }}
            </div>

            <div class="wb-modal-footer wb-flex wb-items-center wb-justify-between wb-gap-3 wb-flex-wrap">
                <div class="wb-flex wb-items-center wb-gap-3 wb-flex-wrap">
                    <button type="submit" class="wb-btn wb-btn--solid wb-btn--{{ $submitTone }}"{!! $submitAttributeString ? ' '.$submitAttributeString : '' !!}>{{ $submitLabel }}</button>
                    <button type="button" class="wb-btn wb-btn--outline wb-btn--neutral" data-wb-dismiss="modal">{{ $cancelLabel }}</button>
                </div>
            </div>
        </form>
    </div>
</{{ $modalTag }}>
