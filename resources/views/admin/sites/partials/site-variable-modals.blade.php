@php
    $requestedModal = $siteVariablesUi['requestedModal'] ?? '';
    $selectedVariable = $siteVariablesUi['selectedVariable'] ?? null;
    $closeUrl = $siteVariablesUi['closeUrl'] ?? route('admin.sites.edit', ['site' => $site, 'tab' => 'variables']);
    $showCreateModal = $canManageSiteSettings && $requestedModal === 'create-variable';
    $showEditModal = $canManageSiteSettings && $requestedModal === 'edit-variable' && $selectedVariable;
    $showDeleteModal = $canManageSiteSettings && $requestedModal === 'delete-variable' && $selectedVariable;
    $createDraft = (object) [
        'id' => null,
        'key' => old('key', ''),
        'label' => old('label', ''),
        'value' => old('value', ''),
        'sort_order' => old('sort_order', 0),
        'is_enabled' => old('is_enabled', '1') === '1',
    ];
    $editDraft = $showEditModal
        ? (object) [
            'id' => $selectedVariable->id,
            'key' => old('key', $selectedVariable->key),
            'label' => old('label', $selectedVariable->label),
            'value' => old('value', $selectedVariable->value),
            'sort_order' => old('sort_order', $selectedVariable->sort_order),
            'is_enabled' => old('is_enabled', $selectedVariable->is_enabled ? '1' : '0') === '1',
        ]
        : null;
@endphp

@if ($showCreateModal)
    @include('webblocks-cms::admin.sites.partials.site-variable-modal-form', [
        'modalId' => 'site-variable-create-modal',
        'modalTitle' => $adminText('add_site_variable'),
        'modalDescription' => $adminText('add_site_variable_help'),
        'formAction' => route('admin.sites.variables.store', $site),
        'formMethod' => 'POST',
        'siteVariable' => $createDraft,
        'closeUrl' => $closeUrl,
        'modalKey' => 'create-variable',
        'submitLabel' => $adminText('save_variable'),
    ])
@endif

@if ($showEditModal && $editDraft)
    @include('webblocks-cms::admin.sites.partials.site-variable-modal-form', [
        'modalId' => 'site-variable-edit-modal-'.$editDraft->id,
        'modalTitle' => $adminText('edit_site_variable'),
        'modalDescription' => $adminText('edit_site_variable_help'),
        'formAction' => route('admin.sites.variables.update', ['site' => $site, 'site_variable' => $selectedVariable]),
        'formMethod' => 'PUT',
        'siteVariable' => $editDraft,
        'closeUrl' => $closeUrl,
        'modalKey' => 'edit-variable',
        'submitLabel' => $adminText('save_variable'),
    ])
@endif

@if ($showDeleteModal && $selectedVariable)
    @php
        $deleteModalId = 'site-variable-delete-modal-'.$selectedVariable->id;
        $deleteModalTitleId = $deleteModalId.'Title';
        $deleteModalDescriptionId = $deleteModalId.'Description';
        $deleteToken = '{{ site.'.$selectedVariable->key.' }}';
    @endphp
    <div class="wb-overlay-layer wb-overlay-layer--dialog">
        <div class="wb-overlay-backdrop"></div>

        <div class="wb-modal wb-modal-lg is-open" id="{{ $deleteModalId }}" role="dialog" aria-modal="true" aria-labelledby="{{ $deleteModalTitleId }}" aria-describedby="{{ $deleteModalDescriptionId }}">
            <div class="wb-modal-dialog">
                <div class="wb-modal-header">
                    <div class="wb-stack wb-gap-1">
                        <h2 class="wb-modal-title" id="{{ $deleteModalTitleId }}">{{ $adminText('delete_site_variable') }}</h2>
                        <span class="wb-text-sm wb-text-muted" id="{{ $deleteModalDescriptionId }}">{{ $adminText('delete_site_variable_help') }}</span>
                    </div>

                    <a href="{{ $closeUrl }}" class="wb-modal-close" aria-label="{{ $adminText('close_delete_site_variable_modal') }}">
                        <i class="wb-icon wb-icon-x" aria-hidden="true"></i>
                    </a>
                </div>

                <form method="POST" action="{{ route('admin.sites.variables.destroy', ['site' => $site, 'site_variable' => $selectedVariable]) }}">
                    @csrf
                    @method('DELETE')

                    <div class="wb-modal-body wb-stack wb-gap-4">
                        <div class="wb-card wb-card-muted">
                            <div class="wb-card-body wb-stack wb-gap-2">
                                <strong>{{ $selectedVariable->displayLabel() }}</strong>
                                <div><code dir="ltr">{{ $deleteToken }}</code></div>
                                <div class="wb-text-sm wb-text-muted">{{ str($selectedVariable->value ?? '')->limit(160) }}</div>
                            </div>
                        </div>
                    </div>

                    <x-webblocks-cms::admin.form-actions
                        :cancel-url="$closeUrl"
                        :show-submit="false"
                        :delete-submit="true"
                        :delete-label="$adminText('delete_variable')"
                        container-class="wb-modal-footer wb-flex wb-items-center wb-justify-between wb-gap-3 wb-flex-wrap"
                    />
                </form>
            </div>
        </div>
    </div>
@endif
