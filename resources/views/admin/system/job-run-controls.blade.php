    @if ($definition?->web && in_array($run->state, ['queued', 'running'], true))
        <div data-wb-job-runner data-run-id="{{ $run->id }}" data-label="{{ $definition ? $label($definition) : $run->job_key }} #{{ $run->id }}" data-pause-url="{{ route('admin.jobs.transition', $run) }}" data-progress-url="{{ route('admin.jobs.progress', $run) }}" data-autostart="{{ $runContext === 'active' && (int) session('job_manual_run') === $run->id ? 'true' : 'false' }}" data-error="{{ $j('error') }}"><button type="button" class="wb-btn wb-btn--solid wb-btn--primary wb-btn-sm" data-wb-job-start data-url="{{ route('admin.jobs.step', $run) }}">{{ $j('run') }}</button><p role="status" aria-live="polite" data-wb-job-status></p></div>
    @endif
    @if (in_array($run->state, ['queued', 'running', 'paused'], true))
        @foreach ($run->state === 'paused' ? (($run->job_key === 'revision-maintenance' || $run->reason === 'plugin_disabled') ? ['cancel'] : ['resume', 'cancel']) : ['pause', 'cancel'] as $action)
            <form data-wb-job-transition method="POST" action="{{ route('admin.jobs.transition', $run) }}">@csrf<input type="hidden" name="action" value="{{ $action }}"><button type="submit" class="wb-btn wb-btn--outline wb-btn--neutral wb-btn-sm" data-wb-action-label="{{ __('webblocks-cms::modal-submit.' . ['pause' => 'pausing', 'resume' => 'resuming', 'cancel' => 'cancelling'][$action]) }}">{{ $action === 'cancel' ? $j('cancel') : trans('webblocks-cms::seo_workspace.'.$action, [], $locale) }}</button></form>
        @endforeach
    @endif
