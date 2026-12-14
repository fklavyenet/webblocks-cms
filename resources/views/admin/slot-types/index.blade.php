@php
  use WebBlocks\Cms\Support\Translations\AdminLocaleResolver;
  use WebBlocks\Cms\Support\Translations\CmsTranslator;

  $adminLocale = app(AdminLocaleResolver::class)->locale();
  $adminTranslator = app(CmsTranslator::class);
  $adminText = static fn (string $key, array $replace = []) => $adminTranslator->admin('slot_types.'.$key, $adminLocale, $replace);
  $localizedPageTitle = $adminText('title');
@endphp

@extends('webblocks-cms::layouts.admin', ['title' => $localizedPageTitle, 'heading' => $localizedPageTitle])

@section('content')
@php
    $tableSort = \WebBlocks\Cms\Queries\AdminTableSort::for('slot-types');
@endphp
    @include('webblocks-cms::admin.partials.page-header', [
        'title' => $localizedPageTitle,
        'description' => null,
    ])

    @include('webblocks-cms::admin.partials.flash')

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
        <div class="wb-card-body">
            <div class="wb-table-wrap">
                <table class="wb-table wb-table-striped wb-table-hover" @include('webblocks-cms::admin.partials.table-sort-attributes')>
                    <thead>
                        <tr>
                            @include('webblocks-cms::admin.partials.table-sort-heading', ['key' => 'name', 'label' => $adminText('name')])
                            @include('webblocks-cms::admin.partials.table-sort-heading', ['key' => 'status', 'label' => $adminText('status')])
                            @include('webblocks-cms::admin.partials.table-sort-heading', ['key' => 'slug', 'label' => $adminText('slug')])
                            @include('webblocks-cms::admin.partials.table-sort-heading', ['key' => 'axis', 'label' => $adminText('axis')])
                            <th>{{ $adminText('description_column') }}</th>
                            <th>{{ $adminText('system') }}</th>
                            <th>{{ $adminText('blocks') }}</th>
                            @include('webblocks-cms::admin.partials.table-sort-heading', ['key' => 'sort_order', 'label' => $adminText('sort_order')])
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($slotTypes as $slotType)
                            <tr>
                                <td class="wb-nowrap"><strong>{{ $slotType->name }}</strong></td>
                                <td><span class="wb-status-pill {{ $slotType->status === 'published' ? 'wb-status-active' : 'wb-status-pending' }}">{{ $adminText('status_'.$slotType->status) }}</span></td>
                                <td class="wb-nowrap"><code dir="ltr">{{ $slotType->slug }}</code></td>
                                <td class="wb-nowrap">{{ $slotType->axis ?: '-' }}</td>
                                <td class="wb-text-muted">{{ $slotType->description ?: '-' }}</td>
                                <td><span class="wb-status-pill {{ $slotType->is_system ? 'wb-status-info' : 'wb-status-pending' }}">{{ $slotType->is_system ? $adminText('system_status') : $adminText('user_status') }}</span></td>
                                <td class="wb-nowrap">{{ $slotType->blocks_count }}</td>
                                <td class="wb-nowrap">{{ $slotType->sort_order }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="wb-card-footer wb-text-sm wb-text-muted">
            {{ $adminText('fixed_slots_help') }}
        </div>

        @include('webblocks-cms::admin.partials.pagination', ['paginator' => $slotTypes])
    </div>
@endsection
