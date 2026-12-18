@php
    $catalogRoute = 'admin.system.panel-languages';
    $searchQuery = $search === '' ? [] : ['search' => $search];
    $text = static fn (string $key) => __('webblocks-cms::panel-languages.'.$key);
    $uploadError = $errors->has('package');
@endphp

@extends('webblocks-cms::layouts.admin', ['title' => $text('language_packs'), 'heading' => $text('language_packs')])

@section('content')
    @component('webblocks-cms::admin.partials.page-header', ['title' => $text('language_packs')])
        @slot('actions')
            @if ($extensionsAvailable)
                <a class="wb-btn wb-btn--outline wb-btn--neutral" href="{{ route('admin.system.panel-languages.extensions.index') }}">
                    <i class="wb-icon wb-icon-search" aria-hidden="true"></i> {{ $text('extensions_browse') }}
                </a>
            @endif
        @endslot
    @endcomponent
    @include('webblocks-cms::admin.system.panel-languages.feedback', ['inlineErrors' => $uploadError && $manualInstallAvailable ? ['package'] : []])

    @unless ($manualInstallAvailable)
        <p class="wb-alert wb-alert--soft wb-alert-warning" role="status">{{ $text('storage_unavailable') }}</p>
    @endunless
    @include('webblocks-cms::admin.partials.extension-list-filter', [
        'id' => 'panel-language-search',
        'indexUrl' => route('admin.system.panel-languages.index'),
        'term' => $search,
    ])

    <section class="wb-card" aria-labelledby="installed-language-packs-title">
        <div class="wb-card-header wb-cluster wb-cluster-between wb-cluster-2 wb-flex-wrap">
            <div>
                <h2 id="installed-language-packs-title" class="wb-card-title">{{ $text('installed_packs') }}</h2>
                <p class="wb-card-description">{{ __('webblocks-cms::admin_lists.languages') }}</p>
            </div>
            @include('webblocks-cms::admin.partials.extension-catalog-check', ['uploadAvailable' => $manualInstallAvailable, 'uploadTarget' => 'panel-language-install'])
        </div>
        <div class="wb-card-body">
            @include('webblocks-cms::admin.partials.extension-catalog-feedback')
            @if ($packages->isEmpty())
                <div class="wb-empty">
                    <p class="wb-empty-title">{{ $search === '' ? $text('empty') : __('webblocks-cms::admin.extensions_ui.no_matches') }}</p>
                </div>
            @else
                @include('webblocks-cms::admin.partials.date-timezone')
                <div class="wb-table-wrap">
                    <table class="wb-table">
                        <thead>
                            <tr>
                                <th scope="col">{{ __('webblocks-cms::admin.extensions_ui.name') }}</th>
                                <th scope="col">{{ $text('status') }}</th>
                                <th scope="col">{{ __('webblocks-cms::admin.system_plugins_index.version') }}</th>
                                <th scope="col">{{ $text('source_version') }}</th>
                                <th scope="col" class="wb-table-nowrap">{{ __('webblocks-cms::admin.extensions_ui.installed_at') }}</th>
                                <th scope="col" class="wb-table-actions">{{ __('webblocks-cms::admin.system_plugins_index.actions') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($packages as $pack)
                                @php
                                    $update = $catalogUpdateStatus['updates'][$pack['code']] ?? null;
                                    $current = $pack['source_compatible'];
                                    $status = $text($current ? 'extensions_installed' : 'state_translation_update_required');
                                    $detailsId = 'language-pack-details-'.$pack['code'];
                                @endphp
                                <tr>
                                    <td class="wb-table-break">
                                        @include('webblocks-cms::admin.partials.extension-row-name', [
                                            'name' => $pack['name'],
                                            'identifier' => $pack['code'],
                                            'target' => $detailsId,
                                            'language' => $pack['code'],
                                        ])
                                    </td>
                                    <td><span class="wb-status-pill {{ $current ? 'wb-status-active' : 'wb-status-pending' }}">{{ $status }}</span></td>
                                    <td>
                                        {{ $pack['release_version'] ?? '—' }}
                                        @if ($update)
                                            <div class="wb-text-sm wb-text-muted">{{ __('webblocks-cms::admin.system_plugins_index.update_available', ['version' => $update['version']]) }}</div>
                                        @endif
                                    </td>
                                    <td>{{ $pack['source_version'] }}</td>
                                    <td class="wb-table-nowrap">@include('webblocks-cms::admin.partials.extension-installed-at', ['installedAt' => $pack['installed_at']])</td>
                                    <td class="wb-table-actions">
                                        <div class="wb-action-group">
                                            @include('webblocks-cms::admin.partials.package-update-action', ['packageType' => 'language_pack', 'identifier' => $pack['code'], 'packageName' => $pack['name'], 'currentVersion' => $pack['release_version']])
                                            @php($removeLabel = __('webblocks-cms::admin.system_plugins_index.uninstall_title', ['label' => $pack['name']]))
                                            @if ($pack['removal_blocked'])
                                                <span class="wb-action-icon wb-opacity-50 wb-cursor-not-allowed wb-text-muted" role="button" tabindex="0" aria-disabled="true" aria-label="{{ $removeLabel }} · {{ __('webblocks-cms::admin.extensions_ui.language_pack_remove_blocked') }}" data-wb-tooltip="{{ $removeLabel }} · {{ __('webblocks-cms::admin.extensions_ui.language_pack_remove_blocked') }}" data-wb-tooltip-wrap>
                                                    <i class="wb-icon wb-icon-trash" aria-hidden="true"></i>
                                                </span>
                                            @else
                                                <button type="button" class="wb-action-icon wb-action-btn-delete wb-cursor-pointer" data-wb-tooltip="{{ $removeLabel }}" aria-label="{{ $removeLabel }}" aria-haspopup="dialog" data-wb-toggle="modal" data-wb-target="#remove-language-{{ $pack['code'] }}">
                                                    <i class="wb-icon wb-icon-trash" aria-hidden="true"></i>
                                                </button>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                                @push('overlays')
                                    @unless ($pack['removal_blocked'])
                                        @component('webblocks-cms::admin.partials.destructive-confirmation-modal', [
                                            'id' => 'remove-language-'.$pack['code'],
                                            'title' => $removeLabel,
                                            'description' => __('webblocks-cms::admin.extensions_ui.language_pack_remove_description'),
                                            'action' => route('admin.system.panel-languages.destroy', ['code' => $pack['code']]),
                                            'method' => 'DELETE',
                                            'submitLabel' => __('webblocks-cms::admin.common.delete'),
                                            'pendingOperation' => 'uninstalling',
                                            'nativeDialog' => true,
                                        ])
                                            <p>{{ $pack['name'] }} · {{ $pack['release_version'] ?? '—' }}</p>
                                            <input type="hidden" name="release_version" value="{{ $pack['release_version'] ?? '' }}">
                                            <input type="hidden" name="checksum" value="{{ $pack['checksum'] }}">
                                            @if ($search !== '')
                                                <input type="hidden" name="search" value="{{ $search }}">
                                            @endif
                                        @endcomponent
                                    @endunless
                                    @include('webblocks-cms::admin.partials.extension-details-modal', [
                                        'id' => $detailsId,
                                        'name' => $pack['name'],
                                        'language' => $pack['code'],
                                        'details' => [
                                            __('webblocks-cms::admin.extensions_ui.identifier') => $pack['code'],
                                            __('webblocks-cms::admin.system_plugins_index.version') => $pack['release_version'] ?? '—',
                                            $text('source_version') => $pack['source_version'],
                                            $text('status') => $status,
                                        ],
                                    ])
                                @endpush
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </section>
@endsection

@if ($manualInstallAvailable)
    @push('overlays')
        @include('webblocks-cms::admin.partials.extension-upload-modal', [
            'id' => 'panel-language-install',
            'title' => $text('manual_install'),
            'action' => route('admin.system.panel-languages.store'),
            'fieldId' => 'panel-language-package',
            'field' => 'package',
            'fileLabel' => $text('package').' (.zip)',
            'help' => $text('package_help'),
            'error' => $errors->first('package'),
        ])
    @endpush
@endif
