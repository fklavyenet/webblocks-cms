@if (session('package_catalog_removed'))
    <div class="wb-alert wb-alert--soft wb-alert-success wb-mb-4" role="status">{{ __('webblocks-cms::admin.extensions_ui.language_pack_removed') }}</div>
@endif
@php($checkResult = session('package_catalog_check_result'))
@if (session('package_catalog_updated'))
    <div class="wb-alert wb-alert--soft wb-alert-success wb-mb-4" role="status">{{ __('webblocks-cms::admin.extensions_ui.catalog_updated') }}</div>
@endif
@if ($checkResult === 'unavailable' || $catalogUpdateStatus['retry_pending'])
    <div class="wb-alert wb-alert--soft wb-alert-warning wb-mb-4" role="status">{{ __('webblocks-cms::admin.extensions_ui.catalog_check_unavailable') }}</div>
@elseif (in_array($checkResult, ['checked', 'in_progress', 'no_packages'], true))
    <div class="wb-alert wb-alert--soft {{ $checkResult === 'checked' ? 'wb-alert-success' : 'wb-alert-info' }} wb-mb-4" role="status">{{ __('webblocks-cms::admin.extensions_ui.catalog_check_'.$checkResult) }}</div>
@endif
