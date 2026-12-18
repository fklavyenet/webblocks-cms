@php
    $commandLocale = app(\WebBlocks\Cms\Support\Translations\AdminLocaleResolver::class)->locale();
    $commandText = fn ($key) => trans('webblocks-cms::maintenance_workspace.'.$key, [], $commandLocale);
@endphp
<div class="wb-stack wb-stack-2">
    <div class="wb-cluster wb-cluster-between">
        <strong>{{ trans('webblocks-cms::scheduler.'.$commandKey, [], $commandLocale) }}</strong>
        <div class="wb-action-feedback">
            <button type="button" class="wb-btn wb-btn--outline wb-btn--neutral wb-btn-icon" data-wb-copy data-wb-target="#{{ $commandId }}" data-wb-copy-success="{{ $commandText('copied') }}" data-wb-copy-error="{{ $commandText('copy_failed') }}" data-wb-action-feedback="adjacent" data-wb-tooltip="{{ $commandText('copy') }}" aria-label="{{ $commandText('copy') }}"><i class="wb-icon wb-icon-copy" aria-hidden="true"></i></button>
        </div>
    </div>
    <pre class="wb-cms-scheduler-command" dir="ltr"><code id="{{ $commandId }}">{{ $commandValue }}</code></pre>
</div>
