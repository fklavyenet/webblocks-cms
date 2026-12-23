@php
    $runContext = $runContext ?? 'history';
@endphp
@if ($runContext === 'history')
<div class="wb-stack wb-stack-4">
    @include('webblocks-cms::admin.partials.listing-filters', [
        'action' => route('admin.jobs.index'),
        'hidden' => ['tab' => 'history'],
        'showReset' => collect($historyFilters)->filter(fn ($value) => $value !== null && $value !== '')->isNotEmpty(),
        'resetUrl' => route('admin.jobs.index', ['tab' => 'history']),
        'selects' => [
            ['id' => 'job-history-job', 'name' => 'job', 'label' => $j('job'), 'selected' => $historyFilters['job'] ?? '', 'placeholder' => $j('all_jobs'), 'options' => collect($historyJobs)->mapWithKeys(fn ($key) => [$key => isset($definitions[$key]) ? $label($definitions[$key]) : $key])->all()],
            ['id' => 'job-history-state', 'name' => 'state', 'label' => $j('state'), 'selected' => $historyFilters['state'] ?? '', 'placeholder' => $j('all_states'), 'options' => collect(['queued', 'running', 'paused', 'complete', 'failed', 'cancelled'])->mapWithKeys(fn ($state) => [$state => $j('states.'.$state)])->all()],
        ],
        'dates' => [
            ['id' => 'job-history-from', 'name' => 'from', 'label' => $j('from'), 'value' => $historyFilters['from'] ?? ''],
            ['id' => 'job-history-to', 'name' => 'to', 'label' => $j('to'), 'value' => $historyFilters['to'] ?? ''],
        ],
    ])
@endif
<section class="wb-card">
    <div class="wb-card-header"><div><h2 class="wb-card-title">{{ $runsTitle ?? $j('history') }}</h2><p class="wb-card-description">{{ $runsDescription ?? __('webblocks-cms::admin_lists.job_history') }}</p></div></div>
    <div class="wb-card-body">
        <div class="wb-table-wrap">
            <table class="wb-table wb-table-sm" aria-label="{{ $runsTitle ?? $j('history') }}">
                <thead><tr>
                    <th scope="col">{{ $j('job') }}</th><th scope="col">{{ $j('result') }}</th><th scope="col">{{ $j('processed') }}</th><th scope="col">{{ __('webblocks-cms::dates.requested') }}</th><th scope="col" class="wb-table-actions">{{ $j('actions') }}</th>
                </tr></thead>
                <tbody>
                @forelse ($jobRuns as $run)
                    @php
                        $definition = $definitions[$run->job_key] ?? app(\WebBlocks\Cms\Support\Jobs\JobRegistry::class)->get($run->job_key);
                        $runLabel = $definition ? $label($definition) : $run->job_key;
                        $runSite = $jobSites->firstWhere('id', $run->site_id);
                        $detailId = 'job-run-'.$runContext.'-'.$run->id;
                    @endphp
                    <tr data-wb-job-record="{{ $run->id }}">
                        <th scope="row" class="wb-table-wrap-text">{{ $runLabel }}@if ($run->site_id)<p class="wb-text-sm wb-text-muted wb-font-normal">{{ $runSite?->name ?? '#'.$run->site_id }}</p>@endif</th>
                        <td>
                            @include('webblocks-cms::admin.system.job-state', ['jobStateRun' => $run])
                            @if ($run->requested_state)<p class="wb-text-sm">{{ $j('stop_pending') }}</p>@endif
                            @if ($run->reason === 'partial')<p class="wb-text-sm">{{ trans('webblocks-cms::seo_workspace.incomplete', [], $locale) }}</p>@endif
                        </td>
                        <td data-wb-job-progress>{{ \WebBlocks\Cms\Support\Jobs\JobProgress::progressLabel($run, $locale) }}</td>
                        <td>@include('webblocks-cms::admin.partials.date-time', ['dateValue' => $run->created_at])</td>
                        <td class="wb-table-actions" data-wb-job-controls><div class="wb-action-group">
                            @unless ($definition?->system)@include('webblocks-cms::admin.system.job-run-controls')@endunless
                            <button type="button" class="wb-btn wb-btn--ghost wb-btn--neutral wb-btn-sm" data-wb-toggle="modal" data-wb-target="#{{ $detailId }}" aria-label="{{ $j('details_for', ['name' => $runLabel.' #'.$run->id]) }}">{{ $j('view_details') }}</button>
                        </div></td>
                    </tr>
                    @push('overlays')
                        @include('webblocks-cms::admin.system.job-run-details')
                    @endpush
                @empty
                    <tr><td colspan="5">{{ $j($runContext === 'history' && collect($historyFilters)->filter()->isNotEmpty() ? 'no_matches' : 'empty') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
    @if ($runContext === 'history')@include('webblocks-cms::admin.partials.pagination', ['paginator' => $jobRuns])@endif
</section>

@if ($runContext === 'history')</div>@endif
