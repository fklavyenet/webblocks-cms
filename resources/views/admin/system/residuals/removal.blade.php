@extends('webblocks-cms::layouts.admin', ['title' => __('webblocks-cms::residuals.pilot_title'), 'heading' => __('webblocks-cms::residuals.pilot_title')])

@section('content')
    @php($text = static fn ($key, $args = []) => __('webblocks-cms::residuals.'.$key, $args))
    @include('webblocks-cms::admin.partials.page-header', ['title' => $text('pilot_title'), 'description' => $text('pilot_intro')])
    <div class="wb-stack wb-stack-4">
        <a href="{{ route('admin.system.residuals.index') }}">{{ $text('title') }}</a>
        @isset($result['operation'])
            <section class="wb-card" aria-live="polite">
                <div class="wb-card-header"><h2 class="wb-card-title">{{ $result['package'] }} · {{ $text('pilot_'.$result['status']) }}</h2></div>
                <div class="wb-card-body wb-stack wb-stack-3">
                    <a href="{{ route('admin.system.residuals.result', $result['operation']) }}">{{ $result['operation'] }}</a>
                    <p>{{ $text('pilot_stage') }} <code>{{ $result['last_stage'] }}</code></p>
                    @foreach (['removed' => 'pilot_deleted', 'remaining' => 'group_keep', 'unverified' => 'unverified'] as $key => $label)
                        <p class="wb-table-wrap-text"><strong>{{ $text($label) }}</strong> {{ implode(', ', $result[$key]) ?: $text('none') }}</p>
                    @endforeach
                    @isset($result['quarantined'])
                        <p>{{ $text('pilot_quarantine') }} · {{ $result['quarantined'] }}</p>
                    @endisset
                    @isset($result['files_removed'])
                        <p>{{ $text('file') }} · {{ $result['files_removed'] }}</p>
                    @endisset
                </div>
            </section>
        @endisset
        @if (!empty($result['blocked']))
            <div class="wb-alert wb-alert--soft wb-alert-danger" role="alert">
                {{ $text(in_array('maintenance', $result['blocked'], true) ? 'pilot_maintenance' : 'pilot_review') }} <code>{{ implode(', ', $result['blocked']) }}</code>
            </div>
        @endif
        @if ($result['executable'])
            <section class="wb-card">
                <div class="wb-card-header"><h2 class="wb-card-title">{{ $result['package'] }} #{{ $result['id'] }}</h2></div>
                <div class="wb-card-body wb-stack wb-stack-3">
                    <div class="wb-alert wb-alert--soft wb-alert-danger" role="alert">{{ $text('pilot_warning') }}</div>
                    <p><strong>{{ $text('sites') }}</strong> {{ implode(', ', $result['site_ids']) ?: $text('none') }}</p>
                    <div class="wb-table-wrap">
                        <table class="wb-table">
                            <thead><tr><th scope="col">{{ $text('table') }}</th><th scope="col">{{ $text('pilot_rows') }}</th></tr></thead>
                            <tbody>
                                @foreach ($result['tables'] as $name => $count)
                                    <tr><th scope="row">{{ $name }}</th><td>{{ $count }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <p class="wb-table-wrap-text">{{ $text('migration') }} · {{ implode(', ', $result['migrations']) }}</p>
                    <p>{{ $text('file') }} · {{ $result['files'] }}</p>
                    <p>{{ $text('pilot_operation') }} · <code>{{ $result['idempotency_key'] }}</code></p>
                    <p>{{ $text('expires') }} @include('webblocks-cms::admin.partials.date-time', ['dateValue' => $result['expires_at'], 'dateSeconds' => true])</p>
                    <form class="wb-stack wb-stack-3" method="POST" data-wb-action-progress="true" action="{{ route('admin.system.residuals.execute', $result['id']) }}">
                        @csrf
                        <input type="hidden" name="plan" value="{{ $result['plan'] }}">
                        <input type="hidden" name="idempotency_key" value="{{ $result['idempotency_key'] }}">
                        <div class="wb-field">
                            <label class="wb-label" for="pilot-package">{{ $text('pilot_type', ['package' => $result['package']]) }}</label>
                            <input class="wb-input" id="pilot-package" name="package" autocomplete="off" required>
                        </div>
                        <label class="wb-check"><input type="checkbox" name="confirm" value="1" required> {{ $text('pilot_confirm') }}</label>
                        <div class="wb-cluster wb-flex-wrap">
                            @foreach ($result['actions'] as $action)
                                <button class="wb-btn wb-btn--solid {{ $action === 'restore' ? 'wb-btn--primary' : 'wb-btn--danger' }}" type="submit" name="action" value="{{ $action }}" data-wb-action-label="{{ $text('working') }}">{{ $text('pilot_'.$action) }}</button>
                            @endforeach
                        </div>
                    </form>
                </div>
            </section>
        @endif
    </div>
@endsection
