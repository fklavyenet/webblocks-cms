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
        'actions' => '<a href="'.e(route('admin.system.plugins.index')).'" class="wb-btn wb-btn-secondary">'.e($connectionText('back')).'</a>',
    ])

    @include('webblocks-cms::admin.partials.flash')
    @if ($connectionResult)
        <div class="wb-alert {{ $connectionResult === 'disconnect_unconfirmed' ? 'wb-alert-warning' : 'wb-alert-success' }} wb-mb-4" role="status">{{ $connectionText($connectionResult) }}</div>
    @endif
    @if ($connection['remote_disconnect_pending'] && ! $connectionResult)
        <div class="wb-alert wb-alert-warning wb-mb-4" role="status">{{ $connectionText('disconnect_unconfirmed') }}</div>
    @endif
    @if (($connection['configured'] && $connection['status'] !== 'connected') || $connection['status'] === 'installation_url_invalid')
        <div class="wb-alert wb-alert-warning wb-mb-4" role="status">{{ $connectionText($connection['status']) }}</div>
    @endif

    <div class="wb-settings-shell wb-cms-catalog-connection">
        <div class="wb-settings-body wb-stack wb-stack-4">
            <section class="wb-card" aria-labelledby="catalog-installation-title">
                <div class="wb-card-header"><h2 class="wb-card-title" id="catalog-installation-title">{{ $connectionText('identity') }}</h2></div>
                <div class="wb-card-body wb-stack wb-stack-4">
                    <p class="wb-m-0">{{ $connectionText('instructions') }}</p>
                    <div class="wb-table-wrap">
                        <table class="wb-table" aria-label="{{ $connectionText('identity') }}">
                            <tbody>
                                @foreach (['installation_id', 'installation_url', 'status', 'name', 'expires_at', 'checked_at'] as $field)
                                    <tr>
                                        <th scope="row" class="wb-table-key">{{ $connectionText($field) }}</th>
                                        <td class="wb-table-wrap-text">{{ $field === 'status' ? $connectionText($connection[$field]) : ($connection[$field] ?? $connectionText('never')) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
                @if ($connection['configured'])
                    <div class="wb-card-footer">
                        <form method="POST" action="{{ route('admin.plugins.connection.check') }}" data-wb-action-label="{{ __('webblocks-cms::modal-submit.checking') }}">
                            @csrf
                            <button type="submit" class="wb-btn wb-btn-secondary" data-wb-action-label="{{ __('webblocks-cms::modal-submit.checking') }}">{{ $connectionText('check') }}</button>
                        </form>
                    </div>
                @endif
            </section>

            <section class="wb-card" aria-labelledby="catalog-pairing-title">
                <div class="wb-card-header"><h2 class="wb-card-title" id="catalog-pairing-title">{{ $connectionText('pairing') }}</h2></div>
                <form method="POST" action="{{ route('admin.plugins.connection.pair') }}" autocomplete="off" data-wb-action-label="{{ __('webblocks-cms::modal-submit.processing') }}">
                    @csrf
                    <div class="wb-card-body">
                        <div class="wb-field">
                            <label class="wb-label" for="catalog-pairing-code">{{ $connectionText('code') }}</label>
                            <input class="wb-input" id="catalog-pairing-code" name="code" type="password" required maxlength="71" autocomplete="off" spellcheck="false" aria-describedby="catalog-pairing-help">
                            <p class="wb-field-hint" id="catalog-pairing-help">{{ $connectionText('code_help') }}</p>
                        </div>
                    </div>
                    <div class="wb-card-footer"><button type="submit" class="wb-btn wb-btn-primary" data-wb-action-label="{{ __('webblocks-cms::modal-submit.connecting') }}">{{ $connectionText('pair') }}</button></div>
                </form>
            </section>

            @if ($connection['configured'])
                <section class="wb-card" aria-labelledby="catalog-disconnect-section-title">
                    <div class="wb-card-header"><h2 class="wb-card-title" id="catalog-disconnect-section-title">{{ $connectionText('disconnect') }}</h2></div>
                    <div class="wb-card-body"><p class="wb-m-0">{{ $connectionText('disconnect_help') }}</p></div>
                    <div class="wb-card-footer"><button type="button" class="wb-btn wb-btn-danger" data-wb-toggle="modal" data-wb-target="#catalog-disconnect">{{ $connectionText('disconnect') }}</button></div>
                </section>
            @endif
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
