<dialog class="wb-modal wb-modal-lg" id="job-details-{{ $definitionIndex }}" aria-labelledby="job-details-{{ $definitionIndex }}-title">
    <div class="wb-modal-dialog">
        <div class="wb-modal-header">
            <h2 class="wb-modal-title" id="job-details-{{ $definitionIndex }}-title">{{ $label($definition) }}</h2>
            <button type="button" class="wb-modal-close" data-wb-dismiss="modal" aria-label="{{ $j('close') }}"><i class="wb-icon wb-icon-x" aria-hidden="true"></i></button>
        </div>
        <div class="wb-modal-body wb-stack wb-stack-3">
            @if ($definition->help)<p>{{ trans($definition->help, [], $locale) }}</p>@endif
            @if ($definition->key === 'seo')
                <div class="wb-action-group">@foreach ($jobSites as $jobSite)<a class="wb-btn wb-btn--outline wb-btn--neutral" href="{{ route('admin.sites.seo-audits.index', $jobSite) }}">{{ $jobSite->name }}</a>@endforeach</div>
            @endif
            @if ($system)
                <div class="wb-table-wrap"><table class="wb-table wb-table-sm" aria-label="{{ $j('view_details') }}"><tbody>
                    <tr><th scope="row" class="wb-table-key">{{ $j('source') }}</th><td>{{ $j($definition->web ? 'web' : 'server') }}</td></tr>
                    <tr><th scope="row" class="wb-table-key">{{ $j('scope') }}</th><td>{{ $j($definition->scopes ? 'site_scope' : 'installation_scope_value') }}</td></tr>
                </tbody></table></div>
                @unless ($definition->web)<p>{{ $j('cli_only') }}</p>@endunless
                @if ($definition->effects)<p>{{ $j('effects') }}</p>@endif
                @if ($definition->cron)<p class="wb-text-sm wb-text-muted">{{ $m('schedule_help') }}</p>@endif
            @endif
        </div>
        <div class="wb-modal-footer wb-action-group">
            @if ($system && $definition->cron)<button type="button" class="wb-btn wb-btn--outline wb-btn--neutral" data-wb-toggle="modal" data-wb-target="#job-schedule-{{ $definitionIndex }}">{{ $j('toggle') }}</button>@endif
            @if ($definition->destination)<a class="wb-btn wb-btn--outline wb-btn--neutral" href="{{ route($definition->destination) }}">{{ $j('open_feature') }}</a>@endif
            <a class="wb-btn wb-btn--outline wb-btn--neutral" href="{{ route('admin.jobs.index', ['tab' => 'history', 'job' => $definition->key]) }}">{{ $j('history') }}</a>
            <button type="button" class="wb-btn wb-btn--ghost wb-btn--neutral" data-wb-dismiss="modal">{{ $j('close') }}</button>
        </div>
    </div>
</dialog>
