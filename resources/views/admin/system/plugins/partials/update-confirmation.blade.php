<div class="wb-modal wb-modal-lg" id="{{ $updateModalId }}" role="dialog" aria-modal="true" aria-labelledby="{{ $updateModalId }}-title" aria-describedby="{{ $updateModalId }}-body">
    <form class="wb-modal-dialog" method="POST" action="{{ route('admin.system.plugins.update-from-catalog', $plugin['handle']) }}" data-wb-action-progress="true" data-wb-action-label="{{ __('webblocks-cms::modal-submit.updating') }}">
        @csrf
        <div class="wb-modal-header">
            <h2 class="wb-modal-title" id="{{ $updateModalId }}-title">{{ $systemPluginsIndexText('update_confirm_title', ['label' => $plugin['label']]) }}</h2>
            <button type="button" class="wb-modal-close" data-wb-dismiss="modal" aria-label="{{ $systemPluginsIndexText('update_confirm_cancel') }}">
                <i class="wb-icon wb-icon-x" aria-hidden="true"></i>
            </button>
        </div>

        <div class="wb-modal-body wb-stack wb-stack-4">
            <p class="wb-m-0" id="{{ $updateModalId }}-body">{{ $systemPluginsIndexText('update_confirm_body', ['label' => $plugin['label'], 'current' => $plugin['version'] ?? $systemPluginsIndexText('unknown'), 'version' => $plugin['catalog_update']['version']]) }}</p>

            @include('webblocks-cms::admin.system.plugins.partials.update-release-notes')

            @if ($plugin['can_setup'])
                <p class="wb-text-sm wb-text-muted wb-mb-0">{{ $systemPluginsIndexText('database_update_help') }}</p>
            @endif
        </div>

        <div class="wb-modal-footer">
            <div class="wb-cluster wb-cluster-2">
                <button type="submit" class="wb-btn wb-btn-primary">
                    {{ $systemPluginsIndexText('update_confirm_submit') }}
                </button>
                <button type="button" class="wb-btn wb-btn-secondary" data-wb-dismiss="modal">{{ $systemPluginsIndexText('update_confirm_cancel') }}</button>
            </div>
        </div>
    </form>
</div>
