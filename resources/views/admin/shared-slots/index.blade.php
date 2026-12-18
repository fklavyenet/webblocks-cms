@php
  use WebBlocks\Cms\Support\Translations\AdminLocaleResolver;
  use WebBlocks\Cms\Support\Translations\CmsTranslator;

  $adminLocale = app(AdminLocaleResolver::class)->locale();
  $adminTranslator = app(CmsTranslator::class);
  $adminText = static fn (string $key, array $replace = []) => $adminTranslator->admin('shared_slots.'.$key, $adminLocale, $replace);
  $localizedPageTitle = $adminText('title');
  $siteContext = $activeSite?->name ?? $adminText('all_sites');
  $siteDomain = $activeSite?->canonicalDomain();
    $siteContextDescription = $showAllSites
      ? $adminText('index_all_context')
      : $adminText('index_site_context', ['site' => $activeSite->name, 'domain' => $siteDomain ? ' ('.$siteDomain.')' : '']);
  $sharedSlotsReady = $sharedSlotsReady ?? true;
  $newSharedSlotUrl = $activeSite ? route('admin.shared-slots.create', ['site' => $activeSite->id]) : route('admin.shared-slots.create');
  $clearUrl = route('admin.shared-slots.index', $showAllSites ? ['site' => 'all'] : ['site' => $activeSite?->id]);
    // Sorting does not hide rows, so it is not what makes a result set empty.
    $hasActiveFilters = $filters['search'] !== '' || $filters['status'] !== '';
@endphp

@extends('webblocks-cms::layouts.admin', ['title' => $localizedPageTitle, 'heading' => $localizedPageTitle])

@section('content')
@php
    $tableSort = \WebBlocks\Cms\Queries\AdminTableSort::for('shared-slots');
@endphp
    @include('webblocks-cms::admin.partials.page-header', [
        'title' => $localizedPageTitle,
        'context' => '<span>'.e($siteContextDescription).'</span>',
    ])

    @include('webblocks-cms::admin.partials.flash')

    @if (! $sharedSlotsReady)
        <div class="wb-card">
            <div class="wb-card-body">
                <div class="wb-empty">
                    <div class="wb-empty-title">{{ $adminText('not_ready_title') }}</div>
                    <div class="wb-empty-text">{{ $adminText('not_ready_help') }}</div>
                </div>
            </div>
        </div>
    @else
        <div class="wb-card wb-card-muted">
            <div class="wb-card-body">
                @include('webblocks-cms::admin.partials.listing-filters', [
                    'action' => route('admin.shared-slots.index'),
                    'search' => [
                        'id' => 'shared_slots_search',
                        'name' => 'search',
                        'label' => $adminText('search'),
                        'value' => $filters['search'],
                        'placeholder' => $adminText('search_placeholder'),
                    ],
                    'selects' => [
                        [
                            'id' => 'shared_slots_site_context',
                            'name' => 'site',
                            'label' => $adminText('site'),
                            'selected' => $filters['site'],
                            'placeholder' => null,
                            'options' => collect($sites)->mapWithKeys(fn ($site) => [$site->id => $site->name])->all() + ['all' => $adminText('all_sites')],
                        ],
                        [
                            'id' => 'shared_slots_status',
                            'name' => 'status',
                            'label' => $adminText('status'),
                            'selected' => $filters['status'],
                            'placeholder' => $adminText('all_statuses'),
                            'options' => [
                                'active' => $adminText('active'),
                                'inactive' => $adminText('inactive'),
                            ],
                        ],
                        [
                            'id' => 'shared_slots_sort',
                            'name' => 'sort',
                        'default' => 'updated_at',
                            'label' => $adminText('sort_by'),
                            'selected' => $filters['sort'],
                            'options' => [
                                'updated_at' => $adminText('updated_at'),
                                'name' => $adminText('name'),
                                'handle' => $adminText('handle'),
                                'slot_name' => $adminText('slot'),
                                'public_shell' => $adminText('page_layout'),
                            ],
                        ],
                        [
                            'id' => 'shared_slots_direction',
                            'name' => 'direction',
                        'default' => 'desc',
                            'label' => $adminText('direction'),
                            'selected' => $filters['direction'],
                            'options' => [
                                'desc' => $adminText('descending'),
                                'asc' => $adminText('ascending'),
                            ],
                        ],
                    ],
                    'showReset' => $filters['search'] !== '' || $filters['status'] !== '' || $filters['sort'] !== 'updated_at' || $filters['direction'] !== 'desc',
                    'resetUrl' => $clearUrl,
                ])
            </div>
        </div>

    @if ($sharedSlots->isEmpty())
        <div class="wb-card">
            <div class="wb-card-header wb-cluster wb-cluster-between wb-flex-wrap">
                <div>
                    <div class="wb-cluster wb-cluster-2 wb-flex-wrap">
                        <strong>{{ $adminText('shared_slots_for', ['site' => $siteContext]) }}</strong>
                        <span class="wb-status-pill wb-status-info" data-admin-list-count>{{ $filteredCount }}</span>
                    </div>
                    <p class="wb-card-description">{{ $adminText('form_help') }}</p>
                @include('webblocks-cms::admin.partials.listing-count-scope', ['totalRecords' => $totalCount, 'matchingRecords' => $filteredCount])
                </div>

                @if ($canCreateSharedSlots)
                    <a href="{{ $newSharedSlotUrl }}" class="wb-btn wb-btn--solid wb-btn--primary">{{ $adminText('new_shared_slot') }}</a>
                @endif
            </div>

            <div class="wb-card-body">
                <div class="wb-empty">
                    <div class="wb-empty-title">{{ $adminText('no_shared_slots_found') }}</div>
                    <div class="wb-empty-text">
                        {{ $hasActiveFilters
                            ? $adminText('empty_filtered_help')
                            : $adminText('empty_help', ['site' => strtolower($siteContext)]) }}
                    </div>
                    @if ($hasActiveFilters)
                        <div class="wb-empty-action">
                            <a href="{{ $clearUrl }}" class="wb-btn wb-btn--outline wb-btn--neutral">{{ __('webblocks-cms::admin.common.reset') }}</a>
                        </div>
                    @endif
                    @if ($canCreateSharedSlots)
                        <div class="wb-empty-action">
                            <a href="{{ $newSharedSlotUrl }}" class="wb-btn wb-btn--solid wb-btn--primary">{{ $adminText('create_shared_slot') }}</a>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    @else
        <div class="wb-card">
            <div class="wb-card-header wb-cluster wb-cluster-between wb-flex-wrap">
                <div>
                    <div class="wb-cluster wb-cluster-2 wb-flex-wrap">
                        <strong>{{ $adminText('shared_slots_for', ['site' => $siteContext]) }}</strong>
                        <span class="wb-status-pill wb-status-info" data-admin-list-count>{{ $filteredCount }}</span>
                    </div>
                    <p class="wb-card-description">{{ $adminText('form_help') }}</p>
                @include('webblocks-cms::admin.partials.listing-count-scope', ['totalRecords' => $totalCount, 'matchingRecords' => $filteredCount])
                </div>

                @if ($canCreateSharedSlots)
                    <a href="{{ $newSharedSlotUrl }}" class="wb-btn wb-btn--solid wb-btn--primary">{{ $adminText('new_shared_slot') }}</a>
                @endif
            </div>

            <div class="wb-card-body">
                @include('webblocks-cms::admin.partials.date-timezone')
                <div class="wb-table-wrap">
                    <table class="wb-table wb-table-striped wb-table-hover" @include('webblocks-cms::admin.partials.table-sort-attributes')>
                        <thead>
                            <tr>
                                @include('webblocks-cms::admin.partials.table-sort-heading', ['key' => 'name', 'label' => $adminText('name')])
                                <th>{{ $adminText('status') }}</th>
                                @include('webblocks-cms::admin.partials.table-sort-heading', ['key' => 'handle', 'label' => $adminText('handle')])
                                <th>{{ $adminText('site') }}</th>
                                @include('webblocks-cms::admin.partials.table-sort-heading', ['key' => 'slot_name', 'label' => $adminText('slot')])
                                @include('webblocks-cms::admin.partials.table-sort-heading', ['key' => 'public_shell', 'label' => $adminText('page_layout')])
                                <th>{{ $adminText('usage') }}</th>
                                @include('webblocks-cms::admin.partials.table-sort-heading', ['key' => 'updated_at', 'label' => $adminText('updated')])
                                <th>{{ $adminText('actions') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($sharedSlots as $sharedSlot)
                                @php($editUrl = route('admin.shared-slots.edit', $sharedSlot))
                                <tr>
                                    <td><strong>
                                        @if (in_array($sharedSlot->id, $editableSharedSlotIds, true))
                                            <a href="{{ $editUrl }}" class="wb-link">{{ $sharedSlot->name }}</a>
                                        @else
                                            {{ $sharedSlot->name }}
                                        @endif
                                    </strong></td>
                                    <td><span class="wb-status-pill {{ $sharedSlot->statusBadgeClass() }}">{{ $sharedSlot->statusLabel() }}</span></td>
                                    <td><code dir="ltr">{{ $sharedSlot->handle }}</code></td>
                                    <td>{{ $sharedSlot->site?->name }}</td>
                                    <td>{{ $sharedSlot->slotLabel() }}</td>
                                    <td>{{ $sharedSlot->publicShellLabel() }}</td>
                                    @php($usageCount = (int) ($sharedSlot->page_slots_count ?? 0))
                                    <td>
                                        <span class="wb-status-pill {{ $usageCount > 0 ? 'wb-status-active' : 'wb-status-info' }}">{{ $adminText('usage_count', ['count' => $usageCount]) }}</span>
                                    </td>
                                    <td>@include('webblocks-cms::admin.partials.date-time', ['dateValue' => $sharedSlot->updated_at])</td>
                                    <td>
                                        <div class="wb-action-group">
                                            <a href="{{ $editUrl }}" class="wb-action-btn wb-action-btn-edit" data-wb-tooltip="{{ $adminText('edit_shared_slot') }}" aria-label="{{ $adminText('edit_shared_slot') }}"><i class="wb-icon wb-icon-pencil" aria-hidden="true"></i></a>
                                            <a href="{{ route('admin.shared-slots.blocks.edit', $sharedSlot) }}" class="wb-action-btn" data-wb-tooltip="{{ $adminText('edit_shared_slot_blocks') }}" aria-label="{{ $adminText('edit_shared_slot_blocks') }}"><i class="wb-icon wb-icon-layout" aria-hidden="true"></i></a>
                                            <button
                                                type="button"
                                                class="wb-action-btn"
                                                data-wb-toggle="modal"
                                                data-wb-target="#usage-shared-slot-{{ $sharedSlot->id }}"
                                                data-wb-tooltip="{{ $adminText('view_usage') }}"
                                                aria-label="{{ $adminText('view_usage') }}"
                                                aria-haspopup="dialog"
                                                @disabled($usageCount === 0)
                                            >
                                                <i class="wb-icon wb-icon-files" aria-hidden="true"></i>
                                            </button>
                                            <button
                                                type="button"
                                                class="wb-action-btn wb-action-btn-delete"
                                                data-wb-toggle="modal"
                                                data-wb-target="#delete-shared-slot-{{ $sharedSlot->id }}"
                                                data-wb-tooltip="{{ $adminText('delete_shared_slot') }}"
                                                aria-label="{{ $adminText('delete_shared_slot') }}"
                                                aria-haspopup="dialog"
                                            >
                                                <i class="wb-icon wb-icon-trash" aria-hidden="true"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            @include('webblocks-cms::admin.partials.pagination', ['paginator' => $sharedSlots, 'ariaLabel' => $adminText('pagination'), 'compact' => true])
        </div>
    @endif
    @endif
@endsection

@push('overlays')
    @if ($sharedSlotsReady && $sharedSlots)
        @foreach ($sharedSlots as $sharedSlot)
            @include('webblocks-cms::admin.shared-slots.partials.delete-modal', [
                'sharedSlot' => $sharedSlot,
                'referenceCount' => (int) ($sharedSlot->page_slots_count ?? 0),
            ])

            @include('webblocks-cms::admin.shared-slots.partials.usage-modal', ['sharedSlot' => $sharedSlot])
        @endforeach
    @endif
@endpush
