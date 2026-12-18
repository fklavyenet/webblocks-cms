@php
    $connectionLocale = app(\WebBlocks\Cms\Support\Translations\AdminLocaleResolver::class)->locale();
    $connectionText = fn (string $key) => app(\WebBlocks\Cms\Support\Translations\CmsTranslator::class)->get('catalog-connection.'.$key, $connectionLocale);
    $connectionResult = session('catalog_connection_result');
@endphp

@extends('webblocks-cms::layouts.admin', ['title' => $connectionText('title'), 'heading' => $connectionText('title')])

@section('content')
    @include('webblocks-cms::admin.partials.page-header', [
        'title' => $connectionText('title'),
        'description' => $connectionText('description'),
        'actions' => '<a href="'.e(route('admin.system.plugins.index')).'" class="wb-btn wb-btn--outline wb-btn--neutral">'.e($connectionText('back')).'</a>',
    ])

    @include('webblocks-cms::admin.partials.flash')
    @if ($connectionResult)
        <div class="wb-alert wb-alert--soft {{ $connectionResult === 'disconnect_unconfirmed' ? 'wb-alert-warning' : 'wb-alert-success' }} wb-mb-4" role="status">{{ $connectionText($connectionResult) }}</div>
    @endif
    @if ($connection['remote_disconnect_pending'] && ! $connectionResult)
        <div class="wb-alert wb-alert--soft wb-alert-warning wb-mb-4" role="status">{{ $connectionText('disconnect_unconfirmed') }}</div>
    @endif
    @if (($connection['configured'] && $connection['status'] !== 'connected') || $connection['status'] === 'installation_url_invalid')
        <div class="wb-alert wb-alert--soft wb-alert-warning wb-mb-4" role="status">{{ $connectionText($connection['status']) }}</div>
    @endif

    <div class="wb-settings-shell wb-cms-catalog-connection">
        <div class="wb-settings-body wb-stack wb-stack-4">
            <section class="wb-card" aria-labelledby="catalog-connection-title">
                <div class="wb-card-header wb-cluster wb-cluster-between wb-flex-wrap">
                    <h2 class="wb-card-title" id="catalog-connection-title">{{ $connectionText('connection') }}</h2>
                    <span class="wb-status-pill {{ $connection['status'] === 'connected' ? 'wb-status-active' : 'wb-status-pending' }}">{{ $connectionText($connection['configured'] ? ($connection['status'] === 'connected' ? 'connected' : 'attention_required') : 'not_connected') }}</span>
                </div>
                <div class="wb-card-body wb-stack wb-stack-4">
                    @if ($connection['configured'])
                        @include('webblocks-cms::admin.partials.date-timezone')
                        <div class="wb-table-wrap">
                            <table class="wb-table" aria-label="{{ $connectionText('connection') }}">
                                <tbody>
                                    @foreach (['name', 'expires_at', 'checked_at'] as $field)
                                        <tr>
                                            <th scope="row" class="wb-table-key">{{ $connectionText($field) }}</th>
                                            <td class="wb-table-wrap-text">
                                                @if (in_array($field, ['expires_at', 'checked_at'], true) && $connection[$field])
                                                    @include('webblocks-cms::admin.partials.date-time', ['dateValue' => $connection[$field]])
                                                @else
                                                    {{ $connection[$field] ?? $connectionText('never') }}
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                    @if ($showPairing)
                        <form id="catalog-pairing-form" method="POST" action="{{ route('admin.plugins.connection.pair') }}" autocomplete="off" data-wb-action-label="{{ __('webblocks-cms::modal-submit.connecting') }}">
                            @csrf
                            <div class="wb-field">
                                <label class="wb-label" for="catalog-pairing-code">{{ $connectionText('code') }}</label>
                                <input class="wb-input" id="catalog-pairing-code" name="code" type="password" required maxlength="71" autocomplete="off" spellcheck="false" aria-describedby="catalog-pairing-help" @error('code') aria-invalid="true" @enderror>
                                <p class="wb-field-hint" id="catalog-pairing-help">{{ $connectionText('code_help') }}</p>
                                @error('code')<p class="wb-field-error">{{ $message }}</p>@enderror
                            </div>
                        </form>
                    @endif
                    <div class="wb-accordion wb-accordion-flush">
                        @if ($showPairing)
                            <details class="wb-accordion-item" id="catalog-pairing-instructions">
                                <summary class="wb-accordion-trigger">{{ $connectionText('get_code') }}</summary>
                                <div class="wb-accordion-body">
                                    <ol class="wb-marker-list">
                                        <li>{{ $connectionText('register_installation') }}</li>
                                        <li>{{ $connectionText('assign_plugins') }}</li>
                                        <li>{{ $connectionText('generate_code') }}</li>
                                    </ol>
                                </div>
                            </details>
                        @endif
                        <details class="wb-accordion-item" id="catalog-installation-details">
                            <summary class="wb-accordion-trigger">{{ $connectionText('installation_details') }}</summary>
                            <div class="wb-accordion-body">
                                <div class="wb-table-wrap">
                                    <table class="wb-table" aria-label="{{ $connectionText('installation_details') }}">
                                        <tbody>
                                            @foreach (['installation_url', 'installation_id'] as $field)
                                                <tr><th scope="row" class="wb-table-key">{{ $connectionText($field) }}</th><td class="wb-table-wrap-text"><bdi dir="ltr">{{ $connection[$field] ?? $connectionText('never') }}</bdi></td></tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </details>
                    </div>
                </div>
                <div class="wb-card-footer wb-cluster wb-flex-wrap">
                    @if ($showPairing)
                        <button type="submit" form="catalog-pairing-form" class="wb-btn wb-btn--solid wb-btn--primary" data-wb-action-label="{{ __('webblocks-cms::modal-submit.connecting') }}">{{ $connectionText($connection['configured'] ? 'reconnect' : 'connect') }}</button>
                    @endif
                    @if ($connection['configured'])
                        <form method="POST" action="{{ route('admin.plugins.connection.check') }}" data-wb-action-label="{{ __('webblocks-cms::modal-submit.checking') }}">
                            @csrf
                            <button type="submit" class="wb-btn {{ $showPairing ? 'wb-btn--outline wb-btn--neutral' : 'wb-btn--solid wb-btn--primary' }}" data-wb-action-label="{{ __('webblocks-cms::modal-submit.checking') }}">{{ $connectionText('check') }}</button>
                        </form>
                        @unless ($showPairing)
                            <a class="wb-btn wb-btn--outline wb-btn--neutral" href="{{ route('admin.plugins.connection.show', ['reconnect' => 1]) }}">{{ $connectionText('reconnect') }}</a>
                        @endunless
                        <button type="button" class="wb-btn wb-btn--solid wb-btn--danger wb-ms-auto" data-wb-toggle="modal" data-wb-target="#catalog-disconnect">{{ $connectionText('disconnect') }}</button>
                    @endif
                </div>
            </section>
            <p class="wb-text-sm wb-text-muted wb-m-0">{{ $connectionText('public_catalog_help') }}</p>
        </div>
    </div>
@endsection

@push('overlays')
    @if ($connection['configured'])
        @component('webblocks-cms::admin.partials.destructive-confirmation-modal', [
            'nativeDialog' => true,
            'id' => 'catalog-disconnect',
            'title' => $connectionText('confirm_disconnect'),
            'description' => $connectionText('disconnect_help'),
            'action' => route('admin.plugins.connection.disconnect'),
            'method' => 'POST',
            'pendingOperation' => 'disconnecting', 'submitLabel' => $connectionText('disconnect'),
            'cancelLabel' => $connectionText('cancel'),
        ])
        @endcomponent
    @endif
@endpush
