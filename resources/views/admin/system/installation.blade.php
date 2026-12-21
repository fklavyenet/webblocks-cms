@php
    $locale = app(\WebBlocks\Cms\Support\Translations\AdminLocaleResolver::class)->locale();
    $translator = app(\WebBlocks\Cms\Support\Translations\CmsTranslator::class);
    $text = static fn ($key) => $translator->get('installation.'.$key, $locale);
@endphp
@extends('webblocks-cms::layouts.admin', ['title' => $text('title'), 'heading' => $text('title')])
@section('content')
    <section class="wb-card">
        <div class="wb-card-header"><h2 class="wb-card-title">{{ $text('details') }}</h2></div>
        <div class="wb-card-body wb-stack wb-stack-4">
            @if ($installation['state'] !== 'bound')
                <div class="wb-alert wb-alert--soft wb-alert-warning" role="status">{{ $text('review_help') }}</div>
            @endif
            <div class="wb-table-wrap">
                <table class="wb-table" aria-label="{{ $text('details') }}"><tbody>
                    <tr><th scope="row" class="wb-table-key">{{ $text('installation_id') }}</th><td class="wb-table-wrap-text"><bdi dir="ltr" id="installation-uuid">{{ $installation['installation_id'] ?? $text('not_recorded') }}</bdi></td></tr>
                    <tr><th scope="row" class="wb-table-key">{{ $text('state') }}</th><td>{{ $text('states.'.$installation['state']) }}</td></tr>
                    <tr><th scope="row" class="wb-table-key">{{ $text('environment') }}</th><td>{{ $text('roles.'.$installation['environment']) }}</td></tr>
                    <tr><th scope="row" class="wb-table-key">{{ $text('installed_on') }}</th><td><bdi dir="ltr">{{ $installation['installed_on'] ?? $text('not_recorded') }}</bdi></td></tr>
                    <tr><th scope="row" class="wb-table-key">{{ $text('adopted_on') }}</th><td>@if ($installation['adopted_at']) @include('webblocks-cms::admin.partials.date-time', ['dateValue' => $installation['adopted_at']]) @else {{ $text('not_recorded') }} @endif</td></tr>
                </tbody></table>
            </div>
            @if ($installation['installation_id'])
                <div class="wb-cluster">
                    <button class="wb-btn wb-btn--outline wb-btn--neutral" type="button" data-wb-copy data-wb-target="#installation-uuid" data-wb-action-feedback="adjacent" data-wb-copy-status="#installation-copy-status" data-wb-copy-success="{{ $text('copied') }}" data-wb-copy-error="{{ $text('copy_failed') }}">{{ $text('copy') }}</button>
                    <span id="installation-copy-status" role="status" aria-live="polite"></span>
                </div>
            @endif
            <p>{{ $text('identity_help') }}</p>
            @include('webblocks-cms::admin.partials.date-timezone')
            @if ($installation['connections'])
                <div class="wb-table-wrap"><table class="wb-table" aria-label="{{ $text('services') }}">
                    <thead><tr><th scope="col">{{ $text('service') }}</th><th scope="col">{{ $text('service_id') }}</th><th scope="col">{{ $text('state') }}</th></tr></thead>
                    <tbody>@foreach ($installation['connections'] as $connection)
                        <tr><th scope="row">{{ $connection->service }}</th><td class="wb-table-wrap-text"><bdi dir="ltr">{{ $connection->remote_id ?? $text('not_recorded') }}</bdi></td><td>{{ $text($connection->state) }}</td></tr>
                    @endforeach</tbody>
                </table></div>
            @endif
            @if ($installation['deliveries'])
                <div class="wb-table-wrap"><table class="wb-table" aria-label="{{ $text('report_state') }}"><tbody>
                @foreach ($installation['deliveries'] as $delivery)
                    <tr><th scope="row" class="wb-table-key">{{ $delivery->stream === 'history-migration' ? $text('history') : $text('report_state') }}</th><td>{{ $text('delivery_states.'.$delivery->state) }}</td><td>@include('webblocks-cms::admin.partials.date-time', ['dateValue' => $delivery->accepted_at, 'dateMissing' => 'never'])</td></tr>
                @endforeach
                </tbody></table></div>
            @endif
        </div>
    </section>
    @if (!$installation['installation_id'] && $installation['state'] !== 'restore_pending')
        <section class="wb-card"><div class="wb-card-body"><form method="POST" action="{{ route('admin.system.installation.adopt') }}">@csrf<button class="wb-btn wb-btn--solid wb-btn--primary" type="submit">{{ $text('adopt') }}</button></form></div></section>
    @elseif (in_array($installation['state'], ['environment_changed', 'insufficient_evidence'], true))
        <section class="wb-card"><div class="wb-card-header"><h2 class="wb-card-title">{{ $text('resolve') }}</h2></div><div class="wb-card-body">
            <form method="POST" action="{{ route('admin.system.installation.resolve') }}" class="wb-stack wb-stack-4">
                @csrf
                <input type="hidden" name="expected_uuid" value="{{ $installation['installation_id'] }}">
                <input type="hidden" name="operation_id" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                <label class="wb-label" for="installation-mode">{{ $text('resolve') }}</label>
                <select class="wb-select" id="installation-mode" name="mode"><option value="relocate">{{ $text('relocate') }}</option><option value="fork">{{ $text('fork') }}</option></select>
                <p>{{ $text('fork_help') }}</p>
                <button class="wb-btn wb-btn--solid wb-btn--primary" type="submit">{{ $text('apply') }}</button>
            </form>
        </div></section>
    @endif
    @if ($installation['state'] === 'bound')
        <section class="wb-card"><div class="wb-card-header"><h2 class="wb-card-title">{{ $text('history') }}</h2></div><div class="wb-card-body">
            <p>{{ $text('history_help') }}</p>
            <form method="POST" action="{{ route('admin.system.installation.complete') }}" class="wb-stack wb-stack-4">
                @csrf
                <div><label class="wb-label" for="migration-request">{{ $text('request_id') }}</label><input class="wb-input" name="request_id" id="migration-request" required autocomplete="off"></div>
                <div><label class="wb-label" for="migration-authorization">{{ $text('authorization') }}</label><input class="wb-input" name="authorization" id="migration-authorization" type="password" required autocomplete="off"></div>
                <button class="wb-btn wb-btn--solid wb-btn--primary" type="submit">{{ $text('complete') }}</button>
            </form>
        </div></section>
    @endif
@endsection
