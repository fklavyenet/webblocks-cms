@php
    $automationLocale = app(\WebBlocks\Cms\Support\Translations\AdminLocaleResolver::class)->locale();
    $automationText = fn ($key) => trans('webblocks-cms::maintenance_workspace.'.$key, [], $automationLocale);
    $jobText = fn ($key) => trans('webblocks-cms::jobs.'.$key, [], $automationLocale);
    $automationBadge = fn ($state) => match ($state) { 'verified' => 'wb-status-active', 'failed' => 'wb-status-error', 'policy_disabled', 'delayed' => 'wb-status-pending', default => 'wb-status-inactive' };
    $affectedJobs = array_filter($automationStatus['jobs'], fn ($job) => $job['automatic'] || $job['requested'] || $job['required']);
@endphp
<section class="wb-card" aria-label="{{ $automationText('activity') }}">
    <div class="wb-card-header wb-flex-wrap">
        <div><h2 class="wb-card-title">{{ $automationText('activity') }}</h2><p class="wb-card-description">{{ $automationText('description') }}</p></div>
        <div class="wb-cluster wb-cluster-end">
            <a class="wb-btn wb-btn--outline wb-btn--neutral" href="{{ ($compact ?? false) ? url()->full() : route('admin.jobs.index', ['tab' => 'automation']) }}" data-wb-action-link data-wb-action-label="{{ $automationText('refreshing') }}"><i class="wb-icon wb-icon-refresh-cw" aria-hidden="true"></i><span>{{ $automationText('refresh') }}</span></a>
        </div>
    </div>
    <div class="wb-card-body wb-stack wb-stack-3">
        <div><span class="wb-status-pill {{ $automationBadge($automationStatus['status']) }}">{{ $automationText('states.'.$automationStatus['status']) }}</span></div>
        <p>{{ $automationText('messages.'.$automationStatus['status']) }}</p>
        @unless ($compact ?? false)
        <div class="wb-table-wrap"><table class="wb-table wb-table-sm" aria-label="{{ $automationText('activity') }}">
            <thead><tr><th scope="col">{{ $jobText('source') }}</th><th scope="col">{{ $jobText('state') }}</th><th scope="col">{{ $automationText('last') }}</th></tr></thead>
            <tbody>@foreach ($automationStatus['sources'] as $source => $evidence)
                <tr><th scope="row">{{ $jobText($source) }}</th><td>{{ $jobText($source === 'http' && ! $automationStatus['http_enabled'] ? 'not_enabled' : ($evidence['verified'] ? 'verified' : 'unverified')) }}</td><td>{{ $evidence['last'] ?? '—' }}</td></tr>
            @endforeach</tbody>
        </table></div>
        @if ($affectedJobs !== [])
            <div class="wb-table-wrap"><table class="wb-table wb-table-sm" aria-label="{{ $automationText('jobs') }}">
                <thead><tr><th scope="col">{{ $jobText('jobs') }}</th><th scope="col">{{ $jobText('state') }}</th><th scope="col">{{ $jobText('source') }}</th></tr></thead>
                <tbody>@foreach ($affectedJobs as $job)
                    <tr><th scope="row">{{ trans($job['label'], [], $automationLocale) }}</th><td>{{ $automationText('states.'.$job['status']) }}</td><td>{{ $jobText($job['web'] ? 'web' : 'server') }}</td></tr>
                @endforeach</tbody>
            </table></div>
        @endif
        <p class="wb-text-sm wb-text-muted">{{ $jobText('verification_help') }}</p>
        @else
            <p><a class="wb-link" href="{{ route('admin.jobs.index', ['tab' => 'automation']) }}">{{ $jobText('title') }}</a></p>
        @endunless
    </div>
</section>
