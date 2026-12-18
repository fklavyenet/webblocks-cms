<section class="wb-card"><div class="wb-card-header"><div><h2 class="wb-card-title">{{ $runsTitle ?? $j('history') }}</h2><p class="wb-card-description">{{ $runsDescription ?? __('webblocks-cms::admin_lists.job_history') }}</p></div></div><div class="wb-card-body">
@include('webblocks-cms::admin.partials.date-timezone')
<div class="wb-table-wrap"><table class="wb-table"><thead><tr><th scope="col">{{ $j('jobs') }}</th><th scope="col">{{ $j('state') }}</th><th scope="col">{{ $j('source') }}</th><th scope="col">{{ $j('progress') }}</th><th scope="col">{{ __('webblocks-cms::dates.requested') }}</th><th scope="col">{{ $j('last_progress') }}</th><th scope="col">{{ __('webblocks-cms::admin.common.actions') }}</th></tr></thead><tbody>
@forelse ($jobRuns as $run)
    @php($definition = $definitions[$run->job_key] ?? null)
    <tr><th scope="row">#{{ $run->id }} · {{ $definition ? $label($definition) : $run->job_key }} @if ($run->site_id) · #{{ $run->site_id }} @endif</th><td data-wb-job-state>{{ \WebBlocks\Cms\Support\Jobs\JobProgress::stateLabel($run, $locale) }}@if ($run->requested_state)<p>{{ $j('stop_pending') }}</p>@endif
    @if ($run->reason)<p>{{ match ($run->reason) { 'partial' => trans('webblocks-cms::seo_workspace.incomplete', [], $locale), 'stale' => trans('webblocks-cms::seo.stale_report', [], $locale), 'policy_changed' => $j('policy_changed'), 'manual_limit' => $j('manual_limit'), 'busy', 'policy_disabled', 'nothing_to_do' => trans('webblocks-cms::maintenance_workspace.outcomes.'.$run->reason, [], $locale), default => $j('error') } }}</p>@endif</td><td>{{ $j($run->source) }}</td><td data-wb-job-progress>{{ $run->total === null ? (in_array($run->state, ['queued', 'running'], true) ? $j('preparing') : '—') : $run->processed.' / '.$run->total }}</td><td>@include('webblocks-cms::admin.partials.date-time', ['dateValue' => $run->created_at, 'dateSeconds' => true])</td><td>@include('webblocks-cms::admin.partials.date-time', ['dateValue' => $run->progress_at, 'dateSeconds' => true])</td><td data-wb-job-controls>
    @if ($definition?->web && in_array($run->state, ['queued', 'running'], true))
        <div data-wb-job-runner data-run-id="{{ $run->id }}" data-label="{{ $definition ? $label($definition) : $run->job_key }} #{{ $run->id }}" data-pause-url="{{ route('admin.jobs.transition', $run) }}" data-progress-url="{{ route('admin.jobs.progress', $run) }}" data-autostart="{{ (int) session('job_manual_run') === $run->id ? 'true' : 'false' }}" data-error="{{ $j('error') }}"><button type="button" class="wb-btn wb-btn--solid wb-btn--primary" data-wb-job-start data-url="{{ route('admin.jobs.step', $run) }}">{{ $j('run') }}</button><p role="status" aria-live="polite" data-wb-job-status></p></div>
    @elseif (! $definition?->web && in_array($run->state, ['queued', 'running'], true)){{ $j('cli_only') }}@endif
    @if (in_array($run->state, ['queued', 'running', 'paused'], true))
        @foreach ($run->state === 'paused' ? ['resume', 'cancel'] : ['pause', 'cancel'] as $action)
            <form data-wb-job-transition method="POST" action="{{ route('admin.jobs.transition', $run) }}">@csrf<input type="hidden" name="action" value="{{ $action }}"><button type="submit" class="wb-btn wb-btn--outline wb-btn--neutral" data-wb-action-label="{{ __('webblocks-cms::modal-submit.' . ['pause' => 'pausing', 'resume' => 'resuming', 'cancel' => 'cancelling'][$action]) }}">{{ $action === 'cancel' ? $j('cancel') : trans('webblocks-cms::seo_workspace.'.$action, [], $locale) }}</button></form>
        @endforeach
    @endif
    </td></tr>
@empty<tr><td colspan="7">{{ $j('empty') }}</td></tr>@endforelse
</tbody></table></div>
</div></section>
