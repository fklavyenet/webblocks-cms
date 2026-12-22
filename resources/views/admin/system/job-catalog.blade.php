<section class="wb-card">
    <div class="wb-card-header">
        <div><h2 class="wb-card-title">{{ $j('jobs') }}</h2><p class="wb-card-description">{{ $j($system ? 'catalog_help' : 'site_description') }}</p></div>
    </div>
    <div class="wb-card-body">
        <div class="wb-table-wrap">
            <table class="wb-table wb-table-sm" aria-label="{{ $j('jobs') }}">
                <thead><tr>
                    <th scope="col">{{ $j('job') }}</th>
                    @if ($system)<th scope="col">{{ $j('automation') }}</th>@endif
                    <th scope="col">{{ $j('latest_result') }}</th>
                    @if ($system)<th scope="col">{{ $j('planned_check') }}</th>@endif
                    <th scope="col" class="wb-table-actions">{{ $j('actions') }}</th>
                </tr></thead>
                <tbody>
                @foreach ($definitions as $definition)
                    @continue($definition->key === 'probe')
                    @php
                        $scheduled = $system && app(\WebBlocks\Cms\Support\Jobs\JobRegistry::class)->automatic($definition);
                        $connected = $system && ($automation['sources']['cli']['verified'] || ($definition->web && $automation['sources']['http']['verified']));
                        $latest = $latestRuns->get($definition->key);
                        $summaryKey = 'summaries.'.$definition->key;
                        $summary = $translator->getOrDefault('jobs.'.$summaryKey, $definition->owner ? $j('plugin_task', ['plugin' => $definition->owner]) : '', $locale);
                    @endphp
                    <tr>
                        <th scope="row" class="wb-table-wrap-text">
                            {{ $label($definition) }}
                            @if ($summary)<p class="wb-text-sm wb-text-muted wb-font-normal">{{ $summary }}</p>@endif
                        </th>
                        @if ($system)
                            <td><span class="wb-status-pill {{ $scheduled ? ($connected ? 'wb-status-active' : 'wb-status-pending') : 'wb-status-inactive' }}">{{ $j($scheduled ? ($connected ? 'enabled' : 'connection_required') : 'not_enabled') }}</span></td>
                        @endif
                        <td>
                            @if ($latest)
                                @include('webblocks-cms::admin.system.job-state', ['jobStateRun' => $latest])
                                @if ($latest->reason === 'partial')<p class="wb-text-sm">{{ trans('webblocks-cms::seo_workspace.incomplete', [], $locale) }}</p>@endif
                            @else<span class="wb-text-sm wb-text-muted">{{ $j('never_run') }}</span>@endif
                        </td>
                        @if ($system)
                            <td>@if ($scheduled && $definition->cron)@include('webblocks-cms::admin.partials.date-time', ['dateValue' => (new \Cron\CronExpression($definition->cron))->getNextRunDate(now(), 0, false, config('app.timezone'))])@else<span class="wb-text-muted">—</span>@endif</td>
                        @endif
                        <td class="wb-table-actions">
                            <div class="wb-action-group">
                                @if ($definition->key === 'seo')
                                    <a class="wb-btn wb-btn--outline wb-btn--neutral wb-btn-sm" href="{{ route('admin.jobs.seo') }}">{{ $j('open_feature') }}</a>
                                @elseif ($definition->key === 'revision-maintenance')
                                    <a class="wb-btn wb-btn--outline wb-btn--neutral wb-btn-sm" href="{{ route('admin.revision-maintenance.index') }}">{{ $j('open_feature') }}</a>
                                @elseif ($definition->web)
                                    @if ($definition->effects)
                                        <button type="button" class="wb-btn wb-btn--outline wb-btn--neutral wb-btn-sm" data-wb-toggle="modal" data-wb-target="#job-request-{{ $loop->index }}">{{ $j('run') }}</button>
                                    @else
                                        <form method="POST" action="{{ route('admin.jobs.store') }}">@csrf<input type="hidden" name="job_key" value="{{ $definition->key }}"><button class="wb-btn wb-btn--outline wb-btn--neutral wb-btn-sm" type="submit" data-wb-action-label="{{ __('webblocks-cms::modal-submit.preparing') }}">{{ $j('run') }}</button></form>
                                    @endif
                                @elseif ($definition->destination)
                                    <a class="wb-btn wb-btn--outline wb-btn--neutral wb-btn-sm" href="{{ route($definition->destination) }}">{{ $j('open_feature') }}</a>
                                @endif
                                <button type="button" class="wb-btn wb-btn--ghost wb-btn--neutral wb-btn-sm" data-wb-toggle="modal" data-wb-target="#job-details-{{ $loop->index }}" aria-label="{{ $j('details_for', ['name' => $label($definition)]) }}">{{ $j('view_details') }}</button>
                            </div>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
</section>
