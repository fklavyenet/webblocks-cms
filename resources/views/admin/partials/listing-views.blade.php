@php
    $viewText = static fn (string $key) => __('webblocks-cms::listing_views.'.$key);
    $listing = $listingView['listing'];
    $selectedView = $listingView['selected'];
    $viewRoute = ['listing' => $listing];
    $standardUrl = route('admin.'.$listing.'.index', $listing === 'pages' ? ['reset' => 1] : []);
    $viewModalId = 'personal-views-modal';
    $viewModalOpen = old('_listing_view_modal') === $listing || session('listing_view_modal') === $listing || $listingView['blocked'];
    $viewCloseLabel = __('webblocks-cms::admin.common.close_named', ['name' => $viewText('title')]);
@endphp
<button type="button" class="wb-btn wb-btn--outline wb-btn--neutral" data-wb-toggle="modal" data-wb-target="#{{ $viewModalId }}" aria-controls="{{ $viewModalId }}" aria-haspopup="dialog">
    {{ $viewText('title') }}
</button>
@push('overlays')
<dialog class="wb-modal wb-modal-xl" id="{{ $viewModalId }}" aria-labelledby="{{ $viewModalId }}-title" data-wb-listing-views @if ($viewModalOpen) data-wb-admin-autoload-overlay @endif>
    <div class="wb-modal-dialog">
        <div class="wb-modal-header">
            <h2 class="wb-modal-title" id="{{ $viewModalId }}-title">{{ $viewText('title') }}</h2>
            <button type="button" class="wb-modal-close" data-wb-dismiss="modal" aria-label="{{ $viewCloseLabel }}"><i class="wb-icon wb-icon-x" aria-hidden="true"></i></button>
        </div>
        <div class="wb-modal-body wb-stack wb-stack-3">
            @if ($errors->any() && old('_listing_view_modal') === $listing)
                <div class="wb-alert wb-alert--soft wb-alert-danger" role="alert">{{ $errors->first() }}</div>
            @endif
            @if (session('listing_view_modal') === $listing && session('status'))
                <div class="wb-alert wb-alert--soft wb-alert-success" role="status">{{ session('status') }}</div>
            @endif
            <div class="wb-cluster wb-cluster-between wb-flex-wrap wb-gap-2">
                <a href="{{ $standardUrl }}" class="wb-btn wb-btn--outline wb-btn--neutral">{{ $viewText('standard') }}</a>
            </div>
            <div class="wb-cluster wb-flex-wrap wb-gap-2">
                @forelse ($listingView['views'] as $personalView)
                    <a href="{{ route('admin.listing-views.apply', [...$viewRoute, 'listingView' => $personalView->id]) }}" class="wb-btn {{ $selectedView?->id === $personalView->id ? 'wb-btn--solid wb-btn--primary' : 'wb-btn--outline wb-btn--neutral' }}" @if ($selectedView?->id === $personalView->id) aria-current="page" @endif>{{ $personalView->name }}</a>
                @empty
                    <span class="wb-text-sm wb-text-muted">{{ $viewText('empty') }}</span>
                @endforelse
            </div>
            @if ($selectedView)
                <p class="{{ $listingView['blocked'] ? 'wb-alert wb-alert--soft wb-alert-warning' : 'wb-text-sm' }}" role="status" data-wb-listing-view-status>{{ $viewText($listingView['blocked'] ? 'stale' : ($listingView['changed'] ? 'changed' : 'matching')) }}</p>
            @endif
            <p class="wb-alert wb-alert--soft wb-alert-warning wb-text-sm" role="status" data-wb-listing-view-pending hidden>{{ $viewText('pending') }}</p>
            <div class="wb-form-grid">
                <p class="wb-text-sm wb-text-muted">{{ $viewText('help') }}</p>
                <form method="POST" action="{{ route('admin.listing-views.store', $viewRoute) }}" class="wb-admin-listing-view-form">
                    @csrf
                    <input type="hidden" name="operation" value="save">
                    <input type="hidden" name="_listing_view_modal" value="{{ $listing }}">
                    <input type="hidden" name="_listing_view_form" value="create">
                    @foreach ($listingView['filters'] as $filterName => $filterValue)
                        <input type="hidden" name="filters[{{ $filterName }}]" value="{{ $filterValue }}">
                    @endforeach
                    <input type="hidden" name="columns" value="{{ implode(',', $listingColumns) }}">
                    <div class="wb-field">
                        <label class="wb-label" for="listing_view_new_name">{{ $viewText('name') }}</label>
                        <input id="listing_view_new_name" class="wb-input" name="name" value="{{ old('_listing_view_modal') === $listing && old('_listing_view_form') === 'create' ? old('name') : '' }}" maxlength="80" required>
                    </div>
                    <div class="wb-cluster wb-cluster-2">
                        <button class="wb-btn wb-btn--solid wb-btn--primary" type="submit" data-wb-action-label="{{ __('webblocks-cms::modal-submit.creating') }}" data-wb-listing-view-save>{{ $viewText('create') }}</button>
                    </div>
                </form>
                @if ($selectedView)
                    <form method="POST" action="{{ route('admin.listing-views.update', [...$viewRoute, 'listingView' => $selectedView->id]) }}" class="wb-admin-listing-view-form">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="_listing_view_modal" value="{{ $listing }}">
                        <input type="hidden" name="_listing_view_form" value="update">
                        @foreach ($listingView['filters'] as $filterName => $filterValue)
                            <input type="hidden" name="filters[{{ $filterName }}]" value="{{ $filterValue }}">
                        @endforeach
                        <input type="hidden" name="columns" value="{{ implode(',', $listingColumns) }}">
                        <div class="wb-field">
                            <label class="wb-label" for="listing_view_name">{{ $viewText('name') }}</label>
                            <input id="listing_view_name" class="wb-input" name="name" value="{{ old('_listing_view_modal') === $listing && old('_listing_view_form') === 'update' ? old('name') : $selectedView->name }}" maxlength="80" required>
                        </div>
                        <div class="wb-cluster wb-flex-wrap wb-gap-2">
                            <button class="wb-btn wb-btn--outline wb-btn--neutral" type="submit" data-wb-action-label="{{ __('webblocks-cms::modal-submit.renaming') }}" name="operation" value="rename">{{ $viewText('rename') }}</button>
                            <button class="wb-btn wb-btn--solid wb-btn--primary" type="submit" data-wb-action-label="{{ __('webblocks-cms::modal-submit.saving') }}" name="operation" value="save" data-wb-listing-view-save @disabled($listingView['blocked'] && ! request()->boolean('correct_view'))>{{ $viewText('update') }}</button>
                            <button class="wb-btn wb-btn--solid wb-btn--danger" type="button" data-wb-toggle="modal" data-wb-target="#delete-listing-view-modal" aria-haspopup="dialog">{{ $viewText('delete') }}</button>
                        </div>
                    </form>
                @endif
                <form method="GET" action="{{ route('admin.'.$listing.'.index') }}" class="wb-form-section" data-wb-listing-view-columns>
                    @foreach ($listingView['filters'] as $filterName => $filterValue)
                        <input type="hidden" name="{{ $filterName }}" value="{{ $filterValue }}">
                    @endforeach
                    @if ($selectedView)
                        <input type="hidden" name="saved_view" value="{{ $selectedView->id }}">
                        @if ($listingView['blocked'])
                            <input type="hidden" name="correct_view" value="1">
                        @endif
                    @endif
                    <section class="wb-form-grid" role="group" aria-labelledby="listing-columns-title">
                        <h3 class="wb-m-0 wb-text-base wb-font-semibold" id="listing-columns-title">{{ $viewText('columns') }}</h3>
                        <p class="wb-text-sm wb-text-muted">{{ $viewText('columns_help') }}</p>
                        <div class="wb-admin-listing-view-columns">
                            @foreach ($listingView['columnOptions'] as $columnIndex => $columnOption)
                                <div class="wb-field">
                                    <label for="listing_column_{{ $columnIndex }}" class="wb-label">{{ $viewText('position') }} {{ $columnIndex + 1 }}</label>
                                    <select id="listing_column_{{ $columnIndex }}" name="columns[]" class="wb-select">
                                        <option value="">{{ $viewText('hidden') }}</option>
                                        @foreach ($listingView['columnOptions'] as $option)
                                            <option value="{{ $option }}" @selected(($listingColumns[$columnIndex] ?? '') === $option)>{{ $listingColumnLabels[$option] ?? $viewText($listing.'.'.$option) }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            @endforeach
                        </div>
                    </section>
                    <div class="wb-cluster wb-cluster-2">
                        <button class="wb-btn wb-btn--outline wb-btn--neutral" type="submit" data-wb-action-label="{{ __('webblocks-cms::modal-submit.applying') }}">{{ $viewText('apply_columns') }}</button>
                    </div>
                </form>
            </div>
        </div>
        <div class="wb-modal-footer">
            <button type="button" class="wb-btn wb-btn--outline wb-btn--neutral" data-wb-dismiss="modal">{{ __('webblocks-cms::admin.common.close') }}</button>
        </div>
    </div>
</dialog>
@endpush
@if ($selectedView)
    @push('overlays')
        @component('webblocks-cms::admin.partials.destructive-confirmation-modal', [
            'id' => 'delete-listing-view-modal',
            'nativeDialog' => true,
            'title' => $viewText('delete'),
            'description' => $viewText('delete_help'),
            'action' => route('admin.listing-views.destroy', [...$viewRoute, 'listingView' => $selectedView->id]),
            'method' => 'DELETE',
            'submitLabel' => $viewText('delete'),
        ])
            <p>{{ $selectedView->name }}</p>
        @endcomponent
    @endpush
@endif
@push('scripts')
    @php($listingViewsJsPath = public_path('cms/js/admin/listing-views.js'))
    @if (is_file($listingViewsJsPath))
        <script src="{{ asset('cms/js/admin/listing-views.js') }}?v={{ filemtime($listingViewsJsPath) }}" defer></script>
    @endif
@endpush
