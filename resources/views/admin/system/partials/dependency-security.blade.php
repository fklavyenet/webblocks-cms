@php
  $depText = fn ($key, $replace = []) => __('webblocks-cms::dependency_security.'.$key, $replace, $adminLocale);
  $security = $dependencySecurity ?? ['available' => false, 'checks' => collect(), 'recoveries' => collect(), 'state' => 'unverified', 'can_start' => false];
@endphp
<div class="wb-stack wb-stack-3" data-wb-dependency-security>
  <div class="wb-cluster wb-cluster-between">
    <h3>{{ $depText('title') }}</h3>
    @if ($security['can_start'])
      @if (! ($canUpdate && ! $trackedOperation))
      <form id="wb-system-update" method="POST" action="{{ route('admin.system.updates.dependencies') }}" data-pc-update-form data-wb-action-feedback="off" hidden>
        @csrf
      </form>
      @endif
      <button type="submit" form="wb-system-update" formaction="{{ route('admin.system.updates.dependencies') }}" data-update-title="{{ $depText('title') }}" class="wb-btn wb-btn--outline wb-btn--neutral">{{ $depText('action') }}</button>
    @endif
  </div>
  <p class="wb-text-sm wb-text-muted">{{ $depText('help') }}</p>
  <p role="status">{{ $depText('status.'.$security['state']) }}</p>
  @if (! $security['available'])
    <p class="wb-text-sm">{{ $depText('schema_required') }}</p>
  @elseif ($security['checks']->isNotEmpty())
    @include('webblocks-cms::admin.partials.date-timezone')
    <div class="wb-table-wrap">
      <table class="wb-table wb-table-sm">
        <thead><tr>
          <th scope="col">{{ $depText('stage_label') }}</th>
          <th scope="col">{{ $depText('scope_label') }}</th>
          <th scope="col">{{ $depText('status_label') }}</th>
          <th scope="col">{{ $depText('security_advisories') }}</th>
          <th scope="col">{{ $depText('abandoned') }}</th>
          <th scope="col">{{ $depText('checked_at') }}</th>
          <th scope="col">{{ $adminText('updates.history.actions') }}</th>
        </tr></thead>
        <tbody>
          @foreach ($security['checks'] as $dependencyCheck)
            <tr>
              <th scope="row">{{ $depText('stage.'.$dependencyCheck->stage) }}</th>
              <td>{{ $depText('scope.'.$dependencyCheck->scope) }}</td>
              <td>{{ $depText('status.'.$dependencyCheck->status) }}</td>
              <td>{{ $dependencyCheck->finding_count }}</td>
              <td>{{ $dependencyCheck->abandoned_count }}</td>
              <td>@include('webblocks-cms::admin.partials.date-time', ['dateValue' => $dependencyCheck->checked_at, 'dateSeconds' => true])</td>
              <td class="wb-table-actions"><a class="wb-btn wb-btn--outline wb-btn--neutral wb-btn-sm" href="{{ route('admin.system.updates.dependency-check', $dependencyCheck->id) }}">{{ $depText('details') }}</a></td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
    @include('webblocks-cms::admin.partials.pagination', ['paginator' => $security['checks'], 'compact' => true])
  @endif
  @foreach ($security['recoveries'] as $dependencyOperation)
    <form method="POST" action="{{ route('admin.system.updates.dependency-recover', $dependencyOperation) }}" class="wb-stack wb-stack-2">
      @csrf
      <p class="wb-text-sm">{{ $depText('recovery_help') }}</p>
      <div class="wb-field">
        <label class="wb-label" for="dependency-reason-{{ $dependencyOperation->id }}">{{ $depText('recovery_reason') }}</label>
        <input id="dependency-reason-{{ $dependencyOperation->id }}" class="wb-input" name="reason" required minlength="3" maxlength="1000">
      </div>
      <div><button type="submit" class="wb-btn wb-btn--outline wb-btn--neutral">{{ $depText('recover') }}</button></div>
    </form>
  @endforeach
</div>
