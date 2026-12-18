@php
    $adminLocale = app(\WebBlocks\Cms\Support\Translations\AdminLocaleResolver::class)->locale(request()->user());
    $adminTranslator = app(\WebBlocks\Cms\Support\Translations\CmsTranslator::class);
    $pageLayoutsText = fn (string $key, array $replace = []) => $adminTranslator->admin('page_layouts.'.$key, $adminLocale, $replace);
@endphp

@extends('webblocks-cms::layouts.admin', ['title' => $pageLayoutsText('title'), 'heading' => $pageLayoutsText('title')])

@section('content')
@php
    $tableSort = \WebBlocks\Cms\Queries\AdminTableSort::for('page-layouts');
@endphp
    @include('webblocks-cms::admin.partials.page-header', [
        'title' => $pageLayoutsText('title'),
        'description' => null,
    ])

    @include('webblocks-cms::admin.partials.flash')

    <div class="wb-card">
        <div class="wb-card-header wb-cluster wb-cluster-between wb-flex-wrap">
            <div>
                <div class="wb-cluster wb-cluster-2 wb-flex-wrap">
                    <strong>{{ $pageLayoutsText('title') }}</strong>
                    <span class="wb-status-pill wb-status-info" data-admin-list-count>{{ $filteredCount }}</span>
                </div>
                <p class="wb-card-description">{{ $pageLayoutsText('index_description') }}</p>
                @include('webblocks-cms::admin.partials.listing-count-scope', ['totalRecords' => $totalCount, 'matchingRecords' => $filteredCount])
            </div>

            <a href="{{ route('admin.page-layouts.create') }}" class="wb-btn wb-btn--solid wb-btn--primary">{{ $pageLayoutsText('new_page_layout') }}</a>
        </div>

        <div class="wb-card-body">
            <div class="wb-table-wrap">
                <table class="wb-table wb-table-striped wb-table-hover" @include('webblocks-cms::admin.partials.table-sort-attributes')>
                    <thead>
                        <tr>
                            @include('webblocks-cms::admin.partials.table-sort-heading', ['key' => 'name', 'label' => $pageLayoutsText('name')])
                            @include('webblocks-cms::admin.partials.table-sort-heading', ['key' => 'is_active', 'label' => $pageLayoutsText('status')])
                            @include('webblocks-cms::admin.partials.table-sort-heading', ['key' => 'handle', 'label' => $pageLayoutsText('handle')])
                            @include('webblocks-cms::admin.partials.table-sort-heading', ['key' => 'body_class', 'label' => $pageLayoutsText('body_class')])
                            <th>{{ $pageLayoutsText('ownership') }}</th>
                            @include('webblocks-cms::admin.partials.table-sort-heading', ['key' => 'sort_order', 'label' => $pageLayoutsText('sort_order')])
                            <th>{{ $pageLayoutsText('actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($pageLayouts as $pageLayout)
                            @php($editUrl = route('admin.page-layouts.edit', $pageLayout))
                            <tr>
                                <td>
                                    <div class="wb-stack wb-stack-1">
                                        <strong><a href="{{ $editUrl }}" class="wb-link">{{ $pageLayout->name }}</a></strong>
                                        <span class="wb-text-sm wb-text-muted">{{ $pageLayout->description ?: '-' }}</span>
                                    </div>
                                </td>
                                <td><span class="wb-status-pill {{ $pageLayout->statusBadgeClass() }}">{{ $pageLayout->is_active ? $pageLayoutsText('active') : $pageLayoutsText('inactive') }}</span></td>
                                <td class="wb-nowrap"><code dir="ltr">{{ $pageLayout->handle }}</code></td>
                                <td class="wb-nowrap"><code dir="ltr">{{ $pageLayout->body_class ?: '-' }}</code></td>
                                <td><span class="wb-status-pill {{ $pageLayout->is_system ? 'wb-status-info' : 'wb-status-pending' }}">{{ $pageLayout->is_system ? $pageLayoutsText('system') : $pageLayoutsText('custom') }}</span></td>
                                <td class="wb-nowrap">{{ $pageLayout->sort_order }}</td>
                                <td class="wb-nowrap">
                                    <div class="wb-action-group">
                                        <a href="{{ $editUrl }}" class="wb-action-btn wb-action-btn-edit" data-wb-tooltip="{{ $pageLayoutsText('edit_page_layout') }}" aria-label="{{ $pageLayoutsText('edit_page_layout') }}">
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

        <div class="wb-card-footer wb-text-sm wb-text-muted">
            {{ $pageLayoutsText('index_footer') }}
        </div>

        @include('webblocks-cms::admin.partials.pagination', ['paginator' => $pageLayouts])
    </div>
@endsection
