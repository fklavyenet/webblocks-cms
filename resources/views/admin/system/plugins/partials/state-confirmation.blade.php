@php
    $retrySetup = $stateOperation === 'enable' && $plugin['database_setup_failed'];
    $stateLabel = __('webblocks-cms::admin.system_plugins_show.'.($retrySetup ? 'retry_database_update' : $stateOperation.'_plugin'));
@endphp
@component('webblocks-cms::admin.partials.destructive-confirmation-modal', [
    'id' => 'plugin-'.$stateOperation.'-'.$plugin['handle'],
    'nativeDialog' => true,
    'title' => $stateLabel.' — '.$plugin['label'],
    'description' => __('webblocks-cms::admin.system_plugins_show.'.($stateOperation === 'disable' ? 'disable_help' : 'disabled_help')),
    'action' => route('admin.system.plugins.'.$stateOperation, $plugin['handle']),
    'method' => 'POST',
    'pendingOperation' => $stateOperation === 'disable' ? 'disabling' : ($retrySetup ? 'updating' : 'enabling'),
    'submitTone' => $stateOperation === 'disable' ? 'warning' : 'primary',
    'submitLabel' => $stateLabel,
])
    <p>{{ $plugin['label'] }}</p>
    @if ($stateOperation === 'disable')
        <p>{{ __('webblocks-cms::plugin-removal.pause') }}</p>
    @endif
@endcomponent
