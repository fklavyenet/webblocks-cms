@php
        $updateModalId = 'catalog-update-'.$packageType.'-'.$identifier;
        $updateText = static fn (string $key, array $replace = []) => __('webblocks-cms::admin.system_plugins_index.'.$key, $replace);
        $updateLabel = $updateText('update_from_catalog').' · '.$packageName;
@endphp
@if ($update !== null)
    <button type="button" class="wb-action-icon wb-cursor-pointer" data-wb-tooltip="{{ $updateLabel }}" aria-label="{{ $updateLabel }}" aria-haspopup="dialog" data-wb-toggle="modal" data-wb-target="#{{ $updateModalId }}">
        <i class="wb-icon wb-icon-download" aria-hidden="true"></i>
    </button>
    @push('overlays')
        @include('webblocks-cms::admin.partials.extension-update-confirmation', [
            'updateAction' => route($catalogRoute.'.update-from-catalog'),
            'updateName' => $packageName,
            'updateText' => $updateText,
            'updateBody' => __('webblocks-cms::admin.extensions_ui.catalog_'.$packageType.'_update_body', ['label' => $packageName, 'current' => $currentVersion ?: $updateText('unknown'), 'version' => $update['version']]),
            'updateRelease' => $update,
            'updateHelp' => __('webblocks-cms::admin.extensions_ui.catalog_'.$packageType.'_update_help'),
            'updateFields' => ['identifier' => $identifier, 'version' => $update['version'], 'checksum' => $update['sha256']] + $searchQuery,
        ])
    @endpush
@endif
@if ($update === null)
    @php
        $updateReason = $packageType === 'theme' && ($catalogUpdateStatus['current'][$identifier] ?? null) !== $currentVersion
            ? __('webblocks-cms::admin.extensions_ui.catalog_update_latest')
            : (! $catalogUpdateStatus['available'] || $catalogUpdateStatus['retry_pending'] || $catalogUpdateStatus['checked_at'] === null
            ? __('webblocks-cms::admin.extensions_ui.catalog_check_unavailable')
            : __('webblocks-cms::admin.extensions_ui.catalog_no_update'));
        $disabledLabel = $updateLabel.' · '.$updateReason;
    @endphp
    <span class="wb-action-icon wb-opacity-50 wb-cursor-not-allowed wb-text-muted" role="button" tabindex="0" aria-disabled="true" aria-label="{{ $disabledLabel }}" data-wb-tooltip="{{ $disabledLabel }}" data-wb-tooltip-wrap>
        <i class="wb-icon wb-icon-download" aria-hidden="true"></i>
    </span>
@endif
