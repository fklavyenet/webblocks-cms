@php
    use WebBlocks\Cms\Support\Translations\AdminLocaleResolver;
    use WebBlocks\Cms\Support\Translations\CmsTranslator;

    $adminLocaleCode = app(AdminLocaleResolver::class)->locale();
    $adminTranslator = app(CmsTranslator::class);
    $adminText = static fn (string $key, array $replace = []) => $adminTranslator->admin($key, $adminLocaleCode, $replace);
    $canManageSites = $canManageSites ?? true;
    $siteExportUi = $siteExportUi ?? ['requestedModal' => '', 'selectedSite' => null, 'closeUrl' => route('admin.sites.index')];
    $showExportModal = $canExportSites && $siteExportUi['requestedModal'] === 'export-site' && $siteExportUi['selectedSite'];
    $siteDetailsUi = $siteDetailsUi ?? ['requestedModal' => '', 'selectedSite' => null, 'closeUrl' => route('admin.sites.index')];
    $showDetailsModal = $siteDetailsUi['requestedModal'] === 'site-details' && $siteDetailsUi['selectedSite'];
@endphp

@extends('webblocks-cms::layouts.admin', ['title' => $adminText('sites.title'), 'heading' => $adminText('sites.title')])

@section('content')
@php
    $tableSort = \WebBlocks\Cms\Queries\AdminTableSort::for('sites');
@endphp
    @include('webblocks-cms::admin.partials.page-header', [
        'title' => $adminText('sites.title'),
        'description' => null,
    ])

    @include('webblocks-cms::admin.partials.flash')

    <div class="wb-card">
        <div class="wb-card-header wb-cluster wb-cluster-between wb-flex-wrap">
            <div>
                <div class="wb-cluster wb-cluster-2 wb-flex-wrap">
                    <strong>{{ $adminText('sites.title') }}</strong>
                    <span class="wb-status-pill wb-status-info" data-admin-list-count>{{ $sites->total() }}</span>
                </div>
                <p class="wb-card-description">{{ $adminText('sites.description') }}</p>
                @include('webblocks-cms::admin.partials.listing-count-scope', ['totalRecords' => $totalCount, 'matchingRecords' => $sites->total()])
            </div>

            @if ($canManageSites)
            <div class="wb-cluster">
                <a href="{{ route('admin.sites.create') }}" class="wb-btn wb-btn--solid wb-btn--primary">{{ $adminText('sites.add_site') }}</a>
            </div>
            @endif
        </div>

        <div class="wb-card-body">
            @include('webblocks-cms::admin.partials.date-timezone')
            <div class="wb-table-wrap">
                <table class="wb-table wb-table-striped wb-table-hover" @include('webblocks-cms::admin.partials.table-sort-attributes')>
                    <thead>
                        <tr>
                            <th scope="col" class="wb-table-fit">
                                <i class="wb-icon wb-icon-globe" aria-hidden="true"></i>
                                <span class="wb-sr-only">{{ $adminText('sites.columns.view') }}</span>
                            </th>
                            @include('webblocks-cms::admin.partials.table-sort-heading', ['key' => 'name', 'label' => $adminText('sites.columns.name')])
                            @include('webblocks-cms::admin.partials.table-sort-heading', ['key' => 'is_primary', 'label' => $adminText('sites.columns.status')])
                            <th>{{ $adminText('sites.columns.domains') }}</th>
                            <th>{{ $adminText('sites.columns.locales') }}</th>
                            @include('webblocks-cms::admin.partials.table-sort-heading', ['key' => 'pages_count', 'label' => $adminText('sites.columns.pages')])
                            @include('webblocks-cms::admin.partials.table-sort-heading', ['key' => 'created_at', 'label' => $adminText('sites.columns.created_at'), 'headerClass' => 'wb-table-nowrap'])
                            <th class="wb-table-actions">{{ $adminText('sites.columns.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($sites as $site)
                            @php($editUrl = route('admin.sites.edit', $site))
                            <tr data-site-id="{{ $site->id }}">
                                <td class="wb-table-fit" data-column="view">
                                    <a
                                        href="{{ $site->publicHomeUrl() }}"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="wb-action-btn wb-action-btn-view"
                                        data-wb-tooltip="{{ $adminText('sites.open_home_new_tab', ['name' => $site->name]) }}"
                                        aria-label="{{ $adminText('sites.open_home_new_tab', ['name' => $site->name]) }}"
                                    >
                                        <i class="wb-icon wb-icon-globe" aria-hidden="true"></i>
                                    </a>
                                </td>
                                <td><strong>
                                    <a href="{{ $editUrl }}" class="wb-link">{{ $site->name }}</a>
                                </strong></td>
                                <td>
                                    <span class="wb-status-pill {{ $site->is_primary ? 'wb-status-info' : 'wb-status-pending' }}">{{ $site->is_primary ? $adminText('sites.primary') : $adminText('sites.standard') }}</span>
                                    @if ($site->maintenance_mode)
                                        <span class="wb-status-pill wb-status-pending">{{ $adminText('site_form.maintenance_mode') }}</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="wb-stack wb-gap-1">
                                        <span>{{ $site->canonicalDomain() ?: $adminText('common.not_set') }}</span>
                                        @if ($site->canonicalDomain())
                                            <span class="wb-text-sm wb-text-muted">https://{{ $site->canonicalDomain() }}</span>
                                        @endif
                                        @php($aliasCount = $site->alias_domains_count ?? $site->siteDomains()->where('is_primary', false)->count())
                                        @if ($aliasCount > 0)
                                            <span class="wb-text-sm wb-text-muted">{{ $adminText('sites.alias_count', ['count' => $aliasCount]) }}</span>
                                        @endif
                                        <span class="wb-text-sm wb-text-muted">{{ $adminText('sites.columns.handle') }}: <span class="wb-mono" dir="ltr">{{ $site->handle }}</span></span>
                                    </div>
                                </td>
                                <td class="wb-table-nowrap">
                                    {{ $site->locales->pluck('code')->implode(', ') }}
                                </td>
                                <td data-column="pages">{{ $site->pages_count }}</td>
                                <td class="wb-table-nowrap">
                                    @include('webblocks-cms::admin.partials.date-time', ['dateValue' => $site->created_at])
                                </td>
                                <td class="wb-table-actions">
                                    <div class="wb-action-group">
                                        <a
                                            href="{{ route('admin.sites.index', ['modal' => 'site-details', 'details_site' => $site->id]) }}"
                                            class="wb-action-btn"
                                            aria-haspopup="dialog"
                                            aria-controls="siteDetailsModal"
                                            data-wb-tooltip="{{ $adminText('sites.view_details') }}"
                                            aria-label="{{ $adminText('sites.view_details') }}"
                                        >
                                            <i class="wb-icon wb-icon-panel-right" aria-hidden="true"></i>
                                        </a>

                                        <a
                                            href="{{ $editUrl }}"
                                            class="wb-action-btn wb-action-btn-edit"
                                            data-wb-tooltip="{{ $adminText('sites.edit_site') }}"
                                            aria-label="{{ $adminText('sites.edit_site') }}"
                                        >
                                            <i class="wb-icon wb-icon-pencil" aria-hidden="true"></i>
                                        </a>

                                        @if ($canManageSites || in_array($site->id, $backupSiteIds ?? [], true))
                                        <div class="wb-dropdown wb-dropdown-end">
                                            <x-webblocks-cms::admin.more-actions-trigger
                                                :menu-id="'site-actions-'.$site->id"
                                                :label="$adminText('sites.manage_named', ['name' => $site->name])"
                                            />

                                            <div class="wb-dropdown-menu" id="site-actions-{{ $site->id }}">
                                                @if (in_array($site->id, $backupSiteIds ?? [], true))
                                                    <a href="{{ route('admin.sites.backups.index', $site) }}" class="wb-dropdown-item">{{ __('webblocks-cms::site-backups.title') }}</a>
                                                @endif
                                                @if ($canManageSites)
                                                <a href="{{ route('admin.sites.domains.index', $site) }}" class="wb-dropdown-item">{{ $adminText('sites.manage_domains') }}</a>
                                                <a href="{{ route('admin.sites.clone.prefill', $site) }}" class="wb-dropdown-item">{{ $adminText('sites.clone_site') }}</a>
                                                @if ($canExportSites)
                                                    <a href="{{ route('admin.sites.index', ['modal' => 'export-site', 'export_site' => $site->id]) }}" class="wb-dropdown-item" aria-haspopup="dialog" aria-controls="siteIndexExportModal">{{ $adminText('sites.export_site') }}</a>
                                                    <a href="{{ route('admin.sites.promote', ['target_site_id' => $site->id]) }}" class="wb-dropdown-item">{{ $adminText('sites.promote_to_site') }}</a>
                                                @endif
                                                <hr class="wb-dropdown-divider">
                                                <a href="{{ route('admin.sites.delete', $site) }}" class="wb-dropdown-item wb-text-danger" @if (! in_array($site->id, $deletableSiteIds ?? [], true)) aria-disabled="true" @endif>{{ $adminText('sites.delete_site') }}</a>
                                                @endif
                                            </div>
                                        </div>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        @include('webblocks-cms::admin.partials.pagination', ['paginator' => $sites])
    </div>

    @if ($showDetailsModal)
        @include('webblocks-cms::admin.sites.partials.details-modal', [
            'site' => $siteDetailsUi['selectedSite'],
            'closeUrl' => $siteDetailsUi['closeUrl'],
        ])
    @endif

    @if ($showExportModal)
        @include('webblocks-cms::admin.site-transfers.partials.export-modal', [
            'modalId' => 'siteIndexExportModal',
            'modalTitle' => $adminText('sites.export_modal_title'),
            'modalDescription' => $adminText('sites.export_modal_description'),
            'selectedSite' => $siteExportUi['selectedSite'],
            'exportablePages' => $exportablePages ?? [],
            'show' => $showExportModal,
            'closeUrl' => $siteExportUi['closeUrl'],
            'formAction' => $siteExportUi['selectedSite'] ? route('admin.sites.export', $siteExportUi['selectedSite']) : route('admin.sites.index'),
            'modalKey' => 'export-site',
        ])
    @endif
@endsection
