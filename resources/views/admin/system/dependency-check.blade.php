@php
  $adminLocale = app(\WebBlocks\Cms\Support\Translations\AdminLocaleResolver::class)->locale();
  $depText = fn ($key) => __('webblocks-cms::dependency_security.'.$key, [], $adminLocale);
@endphp
@extends('webblocks-cms::layouts.admin', ['title' => $depText('title'), 'heading' => $depText('title')])
@section('content')
  @include('webblocks-cms::admin.partials.page-header', ['title' => $depText('title'), 'description' => $depText('help')])
  <p><a class="wb-btn wb-btn--outline wb-btn--neutral" href="{{ route('admin.system.updates.index') }}">{{ $depText('back') }}</a></p>
  <div class="wb-stack wb-stack-4">
    <section class="wb-card">
      <div class="wb-card-body">
        @include('webblocks-cms::admin.partials.date-timezone')
        <div class="wb-table-wrap"><table class="wb-table" aria-label="{{ $depText('details') }}"><tbody>
          <tr><th scope="row" class="wb-table-key">{{ $depText('stage_label') }}</th><td>{{ $depText('stage.'.$check->stage) }}</td></tr>
          <tr><th scope="row" class="wb-table-key">{{ $depText('scope_label') }}</th><td>{{ $depText('scope.'.$check->scope) }}</td></tr>
          <tr><th scope="row" class="wb-table-key">{{ $depText('status_label') }}</th><td>{{ $depText('status.'.$check->status) }}</td></tr>
          <tr><th scope="row" class="wb-table-key">{{ $depText('checked_at') }}</th><td>@include('webblocks-cms::admin.partials.date-time', ['dateValue' => $check->checked_at, 'dateSeconds' => true])</td></tr>
          <tr><th scope="row" class="wb-table-key">Composer</th><td>{{ $check->composer_version ?: $depText('status.unverified') }}</td></tr>
          @if ($check->failure_code)
            <tr><th scope="row" class="wb-table-key">{{ $depText('reason') }}</th><td>{{ $depText(str_starts_with($check->failure_code, 'audit_') ? 'error_codes.'.$check->failure_code : $check->failure_code) }}</td></tr>
          @endif
          @if ($check->stage === 'recovery')
            <tr><th scope="row" class="wb-table-key">{{ $depText('recovery_reason') }}</th><td>{{ $check->reason }}</td></tr>
          @endif
        </tbody></table></div>
      </div>
    </section>
    <section class="wb-card">
      <div class="wb-card-header"><h2 class="wb-card-title">{{ $depText('findings') }} ({{ $findings->total() }})</h2></div>
      <div class="wb-card-body"><div class="wb-table-wrap"><table class="wb-table wb-table-sm">
        <thead><tr><th scope="col">{{ $depText('package') }}</th><th scope="col">{{ $depText('version') }}</th><th scope="col">{{ $depText('scope_label') }}</th><th scope="col">{{ $depText('advisory') }}</th><th scope="col">{{ $depText('severity') }}</th></tr></thead>
        <tbody>@forelse ($findings as $finding)
          <tr><th scope="row">{{ $finding->package_name }}</th><td>{{ $finding->package_version }}</td><td>{{ $depText('scope.'.$finding->scope) }}</td><td>{{ $finding->finding_kind === 'abandoned' ? $depText('abandoned') : $finding->advisory_id }}</td><td>{{ $depText('severity_values.'.$finding->severity) }}</td></tr>
        @empty
          <tr><td colspan="5">{{ $depText('no_findings') }}</td></tr>
        @endforelse</tbody>
      </table></div></div>
      @include('webblocks-cms::admin.partials.pagination', ['paginator' => $findings, 'compact' => true])
    </section>
    <section class="wb-card">
      <div class="wb-card-header"><h2 class="wb-card-title">{{ $depText('changes') }} ({{ $changes->total() }})</h2></div>
      <div class="wb-card-body"><div class="wb-table-wrap"><table class="wb-table wb-table-sm">
        <thead><tr><th scope="col">{{ $depText('package') }}</th><th scope="col">{{ $depText('from_version') }}</th><th scope="col">{{ $depText('to_version') }}</th><th scope="col">{{ $depText('scope_label') }}</th><th scope="col">{{ $depText('reason') }}</th></tr></thead>
        <tbody>@forelse ($changes as $change)
          <tr><th scope="row">{{ $change->package_name }}</th><td>{{ $change->from_version ?: '—' }}</td><td>{{ $change->to_version ?: '—' }}</td><td>{{ $depText('scope.'.$change->scope) }}</td><td>{{ $depText('reason_values.'.$change->reason) }}</td></tr>
        @empty
          <tr><td colspan="5">{{ $depText('no_changes') }}</td></tr>
        @endforelse</tbody>
      </table></div></div>
      @include('webblocks-cms::admin.partials.pagination', ['paginator' => $changes, 'compact' => true])
    </section>
  </div>
@endsection
