@push('overlays')
    @include('webblocks-cms::admin.partials.extension-update-confirmation', [
        'updateAction' => route('admin.system.plugins.update-from-catalog', $plugin['handle']),
        'updateText' => $systemPluginsIndexText,
        'updateName' => $plugin['label'],
        'updateBody' => $systemPluginsIndexText('update_confirm_body', ['label' => $plugin['label'], 'current' => $plugin['version'] ?? $systemPluginsIndexText('unknown'), 'version' => $plugin['catalog_update']['version']]),
        'updateRelease' => $plugin['catalog_update'],
        'updateFields' => [],
        'updateHelp' => $plugin['can_setup'] ? $systemPluginsIndexText('database_update_help') : null,
    ])
@endpush
