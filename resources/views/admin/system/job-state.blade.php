@php
    $jobTone = match (true) {
        $jobStateRun->reason === 'busy' => 'wb-status-inactive',
        $jobStateRun->state === 'failed' => 'wb-status-error',
        in_array($jobStateRun->reason, ['partial', 'stale', 'policy_changed', 'manual_limit'], true) => 'wb-status-pending',
        in_array($jobStateRun->state, ['queued', 'running', 'paused'], true) => 'wb-status-pending',
        $jobStateRun->state === 'complete' => 'wb-status-active',
        default => 'wb-status-inactive',
    };
@endphp
<span class="wb-status-pill {{ $jobTone }}" data-wb-job-state>{{ \WebBlocks\Cms\Support\Jobs\JobProgress::stateLabel($jobStateRun, $locale) }}</span>
