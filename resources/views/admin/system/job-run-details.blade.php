<dialog class="wb-modal wb-modal-lg" id="{{ $detailId }}" aria-labelledby="{{ $detailId }}-title" data-wb-job-record="{{ $run->id }}">
    <div class="wb-modal-dialog">
        <div class="wb-modal-header">
            <h2 class="wb-modal-title" id="{{ $detailId }}-title">{{ $runLabel }} #{{ $run->id }}</h2>
            <button type="button" class="wb-modal-close" data-wb-dismiss="modal" aria-label="{{ $j('close') }}"><i class="wb-icon wb-icon-x" aria-hidden="true"></i></button>
        </div>
        <div class="wb-modal-body wb-stack wb-stack-3">
            <div class="wb-table-wrap"><table class="wb-table wb-table-sm" aria-label="{{ $j('view_details') }}"><tbody>
                <tr><th scope="row" class="wb-table-key">{{ $j('state') }}</th><td>@include('webblocks-cms::admin.system.job-state', ['jobStateRun' => $run])</td></tr>
                <tr><th scope="row" class="wb-table-key">{{ $j('source') }}</th><td>{{ $j($run->source) }}</td></tr>
                <tr><th scope="row" class="wb-table-key">{{ $j('progress') }}</th><td data-wb-job-progress>{{ \WebBlocks\Cms\Support\Jobs\JobProgress::progressLabel($run, $locale) }}</td></tr>
                <tr><th scope="row" class="wb-table-key">{{ $j('scope') }}</th><td>{{ $run->site_id ? ($runSite?->name ?? '#'.$run->site_id) : $j('installation_scope_value') }}</td></tr>
                <tr><th scope="row" class="wb-table-key">{{ __('webblocks-cms::dates.requested') }}</th><td>@include('webblocks-cms::admin.partials.date-time', ['dateValue' => $run->created_at, 'dateSeconds' => true])</td></tr>
                <tr><th scope="row" class="wb-table-key">{{ $j('last_progress') }}</th><td>@include('webblocks-cms::admin.partials.date-time', ['dateValue' => $run->progress_at, 'dateSeconds' => true])</td></tr>
                <tr><th scope="row" class="wb-table-key">{{ __('webblocks-cms::dates.finished') }}</th><td>@include('webblocks-cms::admin.partials.date-time', ['dateValue' => $run->completed_at, 'dateSeconds' => true, 'dateMissing' => in_array($run->state, ['queued', 'running', 'paused'], true) ? 'not_finished' : 'not_recorded'])</td></tr>
            </tbody></table></div>
            @if ($run->reason && $run->reason !== 'execution_failed')<p>{{ \WebBlocks\Cms\Support\Jobs\JobProgress::notice($run, $locale) }}</p>@endif
            @if ($run->state === 'failed')<p>{{ $j('failure_help') }}</p>@endif
            @if (! $definition?->web && in_array($run->state, ['queued', 'running', 'paused'], true))<p>{{ $j('cli_only') }}</p>@endif
        </div>
        <div class="wb-modal-footer wb-action-group">
            <a class="wb-btn wb-btn--outline wb-btn--neutral" href="{{ route('admin.jobs.index', ['tab' => 'history', ...$historyFilters]) }}">{{ trans('webblocks-cms::seo_workspace.refresh', [], $locale) }}</a>
            @if ($run->job_key === 'seo' && $runSite)<a class="wb-btn wb-btn--outline wb-btn--neutral" href="{{ route('admin.sites.seo-audits.index', $runSite) }}">{{ $j('open_feature') }}</a>
            @elseif ($definition?->destination)<a class="wb-btn wb-btn--outline wb-btn--neutral" href="{{ route($definition->destination) }}">{{ $j('open_feature') }}</a>@endif
            <button type="button" class="wb-btn wb-btn--outline wb-btn--neutral" data-wb-dismiss="modal">{{ $j('close') }}</button>
        </div>
    </div>
</dialog>
