@php
    use WebBlocks\Cms\Support\Translations\AdminLocaleResolver;
    use WebBlocks\Cms\Support\Translations\CmsTranslator;

    $adminLocale = app(AdminLocaleResolver::class)->locale();
    $adminTranslator = app(CmsTranslator::class);
    $adminText = static fn (string $key, array $replace = []) => $adminTranslator->admin('icons.'.$key, $adminLocale, $replace);
    $hasActiveFilters = $filters['search'] !== '' || $filters['source'] !== '' || $filters['tag'] !== '' || $filters['status'] !== '';
    $requestedModal = $requestedModal ?? null;
@endphp

@extends('webblocks-cms::layouts.admin', ['title' => $adminText('title'), 'heading' => $adminText('title')])

@section('content')
@php
    $tableSort = \WebBlocks\Cms\Queries\AdminTableSort::for('icons');
@endphp
    @include('webblocks-cms::admin.partials.page-header', [
        'title' => $adminText('title'),
        'description' => null,
        'actions' => '<form method="POST" action="'.e(route('admin.system.icons.sync-webblocks-ui')).'">'.csrf_field().'<button type="submit" class="wb-btn wb-btn--solid wb-btn--primary" data-wb-action-label="'.e(__('webblocks-cms::modal-submit.synchronizing')).'">'.e($adminText('sync_manifest')).'</button></form><a href="'.e($defaultManifest).'" class="wb-btn wb-btn--outline wb-btn--neutral" target="_blank" rel="noopener noreferrer">'.e($adminText('open_manifest')).'</a>',
    ])

    @include('webblocks-cms::admin.partials.flash')

    <div class="wb-card wb-card-muted">
        <div class="wb-card-body">
            @include('webblocks-cms::admin.partials.listing-filters', [
                'action' => route('admin.system.icons.index'),
                'search' => [
                    'id' => 'icons_search',
                    'name' => 'search',
                    'label' => $adminText('search'),
                    'value' => $filters['search'],
                    'placeholder' => $adminText('search_placeholder'),
                ],
                'selects' => [
                    [
                        'id' => 'icons_source',
                        'name' => 'source',
                        'label' => $adminText('source'),
                        'value' => $filters['source'],
                        'placeholder' => $adminText('all_sources'),
                        'options' => collect($sources)->mapWithKeys(fn (string $source) => [$source => $source])->all(),
                    ],
                    [
                        'id' => 'icons_tag',
                        'name' => 'tag',
                        'label' => $adminText('context'),
                        'value' => $filters['tag'],
                        'placeholder' => $adminText('all_contexts'),
                        'options' => $tags,
                    ],
                    [
                        'id' => 'icons_status',
                        'name' => 'status',
                        'label' => $adminText('status'),
                        'value' => $filters['status'],
                        'placeholder' => $adminText('all_statuses'),
                        'options' => ['active' => $adminText('active'), 'inactive' => $adminText('inactive')],
                    ],
                ],
                'showReset' => $hasActiveFilters,
                'resetUrl' => route('admin.system.icons.index'),
            ])
        </div>
    </div>

    <div class="wb-card">
        <div class="wb-card-header wb-cluster wb-cluster-between wb-cluster-2 wb-flex-wrap">
            <div>
                <div class="wb-cluster wb-cluster-2 wb-flex-wrap">
                    <strong>{{ $adminText('title') }}</strong>
                    <span class="wb-status-pill wb-status-info" data-admin-list-count>{{ $filteredCount }}</span>
                </div>
                <p class="wb-card-description">{{ $adminText('description') }}</p>
                @include('webblocks-cms::admin.partials.listing-count-scope', ['totalRecords' => $totalCount, 'matchingRecords' => $filteredCount])
            </div>
        </div>
        @if ($icons->isEmpty())
            <div class="wb-card-body">
                <div class="wb-empty">
                    <div class="wb-empty-title">{{ $adminText('empty_title') }}</div>
                    <div class="wb-empty-text">
                        {{ $hasActiveFilters ? $adminText('empty_filtered_text') : $adminText('empty_text') }}
                    </div>
                    @if ($hasActiveFilters)
                        <div class="wb-empty-action">
                            <a href="{{ route('admin.system.icons.index') }}" class="wb-btn wb-btn--outline wb-btn--neutral">{{ __('webblocks-cms::admin.common.reset') }}</a>
                        </div>
                    @endif
                </div>
            </div>
        @else
            <div class="wb-card-body">
                <div class="wb-table-wrap">
                    <table class="wb-table wb-table-striped wb-table-hover" @include('webblocks-cms::admin.partials.table-sort-attributes')>
                        <thead>
                            <tr>
                                @include('webblocks-cms::admin.partials.table-sort-heading', ['key' => 'label', 'label' => $adminText('label')])
                                @include('webblocks-cms::admin.partials.table-sort-heading', ['key' => 'is_active', 'label' => $adminText('status')])
                                <th>{{ $adminText('icon') }}</th>
                                @include('webblocks-cms::admin.partials.table-sort-heading', ['key' => 'source', 'label' => $adminText('source')])
                                <th>{{ $adminText('contexts') }}</th>
                                @include('webblocks-cms::admin.partials.table-sort-heading', ['key' => 'sort_order', 'label' => $adminText('sort')])
                                <th>{{ $adminText('actions') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($icons as $icon)
                                @php($editUrl = route('admin.system.icons.index', array_filter(array_merge(request()->query(), ['modal' => 'edit-icon', 'icon' => $icon->id]))))
                                <tr>
                                    <td>
                                        <div class="wb-stack wb-gap-1">
                                            <strong><a href="{{ $editUrl }}" class="wb-link" aria-haspopup="dialog" aria-controls="iconEditModal-{{ $icon->id }}">{{ $icon->label }}</a></strong>
                                            <span class="wb-text-sm wb-text-muted"><code dir="ltr">{{ $icon->slug }}</code></span>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="wb-status-pill {{ $icon->is_active ? 'wb-status-active' : 'wb-status-danger' }}">{{ $icon->is_active ? $adminText('active') : $adminText('inactive') }}</span>
                                    </td>
                                    <td class="wb-nowrap">
                                        <span class="wb-cluster wb-cluster-2">
                                            <i class="wb-icon {{ $icon->css_class }}" aria-hidden="true"></i>
                                            <code dir="ltr">{{ $icon->css_class }}</code>
                                        </span>
                                    </td>
                                    <td>{{ $icon->source }}</td>
                                    <td>
                                        <div class="wb-cluster wb-cluster-2 wb-text-sm">
                                            @foreach (array_values(array_unique(array_merge($icon->contexts ?? [], $icon->categories ?? []))) as $tag)
                                                <span class="wb-status-pill wb-status-pending">{{ $tag }}</span>
                                            @endforeach
                                        </div>
                                    </td>
                                    <td>{{ $icon->sort_order }}</td>
                                    <td>
                                        <div class="wb-action-group">
                                            <a href="{{ $editUrl }}" class="wb-action-btn wb-action-btn-edit" data-wb-tooltip="{{ $adminText('edit_icon') }}" aria-label="{{ $adminText('edit_icon') }}" aria-haspopup="dialog" aria-controls="iconEditModal-{{ $icon->id }}">
                                                <i class="wb-icon wb-icon-pencil" aria-hidden="true"></i>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        @include('webblocks-cms::admin.partials.pagination', ['paginator' => $icons, 'ariaLabel' => $adminText('pagination'), 'compact' => true])
    </div>
@endsection

@push('overlays')
    @if ($requestedModal === 'edit-icon' && $editIcon)
        @include('webblocks-cms::admin.system.icons.partials.edit-modal', [
            'icon' => $editIcon,
            'closeUrl' => $closeUrl,
        ])
    @endif
@endpush
