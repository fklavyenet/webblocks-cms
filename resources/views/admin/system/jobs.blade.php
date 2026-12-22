@php
    $locale = app(\WebBlocks\Cms\Support\Translations\AdminLocaleResolver::class)->locale();
    $translator = app(\WebBlocks\Cms\Support\Translations\CmsTranslator::class);
    $j = fn ($key, $replace = []) => $translator->get('jobs.'.$key, $locale, $replace);
    $tab = request('tab', 'jobs');
    $m = fn ($key) => $translator->get('maintenance_workspace.'.$key, $locale);
    $label = fn ($definition) => trans($definition->label, [], $locale);
    $latestRuns = $latestRuns ?? collect();
    $historyFilters = $historyFilters ?? [];
    $historyJobs = $historyJobs ?? array_keys($definitions);
@endphp
@extends('webblocks-cms::layouts.admin', ['title' => $j('title')])
@section('content')
    @include('webblocks-cms::admin.partials.page-header', ['title' => $j('title'), 'description' => null])
    @include('webblocks-cms::admin.partials.flash')
    @if (! $ready)<p class="wb-alert wb-alert--soft wb-alert-warning">{{ $j('schema') }}</p>@else
    @if ($system && $automation['server_required'] && ! $automation['sources']['cli']['verified'])<p class="wb-alert wb-alert--soft wb-alert-warning">{{ $j('server_missing') }}</p>@endif
    <div class="wb-tabs" data-wb-tabs>
        <div class="wb-tabs-nav" role="tablist" aria-label="{{ $j('title') }}">
            @foreach ($system ? ['jobs', 'history', 'automation'] : ['jobs', 'history'] as $panel)
                <button class="wb-tabs-btn {{ $tab === $panel ? 'is-active' : '' }}" type="button" data-wb-tab="jobs-{{ $panel }}" role="tab" aria-selected="{{ $tab === $panel ? 'true' : 'false' }}">{{ $j($panel) }}</button>
            @endforeach
        </div>
        <div class="wb-tabs-panels">
            <section class="wb-tabs-panel {{ $tab === 'jobs' ? 'is-active' : '' }}" id="jobs-jobs" role="tabpanel" @if ($tab !== 'jobs') hidden @endif>
                <div class="wb-stack wb-stack-4">
                    @if ($activeRuns->isNotEmpty())
                        @include('webblocks-cms::admin.system.job-runs', ['jobRuns' => $activeRuns, 'runsTitle' => $j('active_runs'), 'runsDescription' => $j('active_description'), 'runContext' => 'active'])
                    @endif
                    @include('webblocks-cms::admin.system.job-catalog')
                    <details class="wb-collapse-panel">
                        <summary class="wb-collapse-trigger">{{ $j('manual_heading') }}</summary>
                        <div class="wb-collapse-body"><p>{{ $j('manual_profile') }} {{ $j('manual_help') }}</p>@if ($system)<p>{{ $j('automatic_optional') }}</p>@endif</div>
                    </details>
                </div>
            </section>
            <section class="wb-tabs-panel {{ $tab === 'history' ? 'is-active' : '' }}" id="jobs-history" role="tabpanel" @if ($tab !== 'history') hidden @endif>
                @include('webblocks-cms::admin.system.job-runs', ['jobRuns' => $runs, 'runContext' => 'history'])
            </section>
            @if ($system)
            <section class="wb-tabs-panel {{ $tab === 'automation' ? 'is-active' : '' }}" id="jobs-automation" role="tabpanel" @if ($tab !== 'automation') hidden @endif>
                <div class="wb-stack wb-stack-4">
                    @include('webblocks-cms::admin.partials.automation-status', ['automationStatus' => $automation])
                    @if (isset($definitions['probe']))
                        <section class="wb-card">
                            <div class="wb-card-header"><div><h2 class="wb-card-title">{{ $j('probe') }}</h2><p class="wb-card-description">{{ $j('probe_help') }}</p></div></div>
                            <div class="wb-card-body"><form method="POST" action="{{ route('admin.jobs.store') }}">@csrf<input type="hidden" name="job_key" value="probe"><button type="submit" class="wb-btn wb-btn--outline wb-btn--neutral" data-wb-action-label="{{ __('webblocks-cms::modal-submit.preparing') }}">{{ $j('run') }}</button></form></div>
                        </section>
                    @endif
                    <section class="wb-card">
                        <div class="wb-card-header"><div><h2 class="wb-card-title">{{ $m('connection') }}</h2><p class="wb-card-description">{{ $m('verify_help') }}</p></div></div>
                        <div class="wb-card-body">
                            <div class="wb-accordion">
                                <details class="wb-accordion-item" name="automation-method" open>
                                    <summary class="wb-accordion-trigger">{{ $m('hosting') }}</summary>
                                    <div class="wb-accordion-body wb-stack wb-stack-4">
                                        <p>{{ $m('hosting_help') }}</p>
                                        @if ($automation['instructions']['command'])
                                            <div class="wb-table-wrap"><table class="wb-table wb-table-sm" aria-label="{{ $m('hosting') }}"><tbody><tr><th scope="row" class="wb-table-key">{{ $translator->get('scheduler.schedule', $locale) }}</th><td><code class="wb-cms-scheduler-command" dir="ltr">{{ $automation['instructions']['schedule'] }}</code></td></tr></tbody></table></div>
                                            @include('webblocks-cms::admin.partials.scheduler-command', ['commandKey' => 'command', 'commandId' => 'automation-cron-command', 'commandValue' => $automation['instructions']['command']])
                                            <details class="wb-collapse-panel"><summary class="wb-collapse-trigger">{{ $m('cli') }}</summary><div class="wb-collapse-body wb-stack wb-stack-3">
                                                <p>{{ $translator->get('scheduler.account_help', $locale) }}</p>
                                                @foreach (['setup_command', 'install_command'] as $commandKey)
                                                    @include('webblocks-cms::admin.partials.scheduler-command', ['commandKey' => $commandKey, 'commandId' => 'automation-'.$commandKey, 'commandValue' => $automation['instructions'][$commandKey]])
                                                @endforeach
                                            </div></details>
                                        @else
                                            <div class="wb-alert wb-alert--soft wb-alert-warning"><div>{{ $translator->get('scheduler.php_missing', $locale) }}</div></div>
                                        @endif
                                        <p class="wb-text-sm wb-text-muted">{{ $m('schedule_help') }}</p>
                                    </div>
                                </details>
                                <details class="wb-accordion-item" name="automation-method">
                                    <summary class="wb-accordion-trigger">{{ $m('http') }}</summary>
                                    <div class="wb-accordion-body wb-stack wb-stack-4">
                                        <p>{{ $j('http_help') }}</p>
                                        <pre class="wb-cms-scheduler-command" dir="ltr"><code>POST {{ route('webblocks.jobs.tick', [], true) }}</code></pre>
                                        <div class="wb-cluster">
                                            <button type="button" class="wb-btn wb-btn--outline wb-btn--neutral" data-wb-toggle="modal" data-wb-target="#job-automation-rotate"><i class="wb-icon wb-icon-key-round" aria-hidden="true"></i><span>{{ $j('rotate') }}</span></button>
                                            @if ($automation['http_enabled'])<button type="button" class="wb-btn wb-btn--solid wb-btn--danger" data-wb-toggle="modal" data-wb-target="#job-automation-disable"><i class="wb-icon wb-icon-x" aria-hidden="true"></i><span>{{ $j('disable') }}</span></button>@endif
                                        </div>
                                    </div>
                                </details>
                            </div>
                        </div>
                        <div class="wb-card-footer"><a class="wb-link" href="{{ route('admin.system.cleanup.index', ['tab' => 'settings']) }}">{{ $translator->get('scheduler.cleanup', $locale) }}</a><p class="wb-text-sm wb-text-muted">{{ $m('policy_help') }}</p></div>
                    </section>
                </div>
            </section>
            @endif
        </div>
    </div>
    @endif
@endsection
@push('overlays')
    @include('webblocks-cms::admin.partials.job-progress')
    @if ($ready)
        @foreach ($definitions as $definition)
            @if ($definition->key !== 'probe')@include('webblocks-cms::admin.system.job-definition-details', ['definitionIndex' => $loop->index])@endif
        @endforeach
    @endif
    @if ($system && $ready)
        @foreach ($definitions as $definition)
            @continue($definition->key === 'probe')
            @if ($definition->cron)
            @component('webblocks-cms::admin.partials.destructive-confirmation-modal', ['id' => 'job-schedule-'.$loop->index, 'title' => $label($definition), 'description' => $j('toggle'), 'action' => route('admin.jobs.automation', 'schedule'), 'method' => 'POST', 'submitLabel' => $j('confirm')])
                <input type="hidden" name="confirmed" value="1"><input type="hidden" name="job_key" value="{{ $definition->key }}"><input type="hidden" name="automatic" value="{{ app(\WebBlocks\Cms\Support\Jobs\JobRegistry::class)->automatic($definition) ? '0' : '1' }}">
                <p>{{ $j(app(\WebBlocks\Cms\Support\Jobs\JobRegistry::class)->automatic($definition) ? 'not_enabled' : 'enabled') }}</p>
                @if ($definition->effects)<p>{{ $j('effects') }}</p>@endif
            @endcomponent
            @endif
            @if ($definition->effects && $definition->web && $definition->key !== 'revision-maintenance')
                @component('webblocks-cms::admin.partials.destructive-confirmation-modal', ['id' => 'job-request-'.$loop->index, 'title' => $label($definition), 'description' => $j('effects'), 'action' => route('admin.jobs.store'), 'method' => 'POST', 'formAttributes' => ['data-wb-action-label' => __('webblocks-cms::modal-submit.starting')], 'submitLabel' => $j('confirm')])
                    <input type="hidden" name="job_key" value="{{ $definition->key }}"><input type="hidden" name="confirmed" value="1">
                    <p>{{ $label($definition) }}</p><p>{{ $j('installation_scope') }}</p>
                    @if (! $definition->web)<p>{{ $j('cli_only') }}</p>@endif
                @endcomponent
            @endif
        @endforeach
        @foreach (['rotate', 'disable'] as $operation)
            @component('webblocks-cms::admin.partials.destructive-confirmation-modal', ['id' => 'job-automation-'.$operation, 'title' => $j($operation), 'description' => $j('http_help'), 'action' => route('admin.jobs.automation', $operation), 'method' => 'POST', 'submitLabel' => $j('confirm')])
                <input type="hidden" name="confirmed" value="1">
            @endcomponent
        @endforeach
    @endif
@endpush
@push('scripts')<script src="{{ asset('cms/js/admin/jobs.js') }}?v={{ \WebBlocks\Cms\Support\WebBlocks::VERSION }}" defer></script>@endpush
