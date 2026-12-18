@php
    $locale = app(\WebBlocks\Cms\Support\Translations\AdminLocaleResolver::class)->locale();
    $translator = app(\WebBlocks\Cms\Support\Translations\CmsTranslator::class);
    $text = static fn (string $key, array $parameters = []) => $translator->get('system_health.'.$key, $locale, $parameters);
    $message = static fn (array $check) => $text('messages.'.$check['message'], $check['parameters']);
    $badge = static fn (string $status) => match ($status) {
        'healthy' => 'wb-status-active', 'critical' => 'wb-status-error', 'warning' => 'wb-status-pending', default => 'wb-status-inactive',
    };
    $link = static fn (array $check) => route($check['route'], $check['route_parameters']).($check['code'] === 'scheduling' && $check['route'] === 'admin.system.health.index' ? '#health-scheduling' : '');
    $date = static fn (string $value) => \Carbon\CarbonImmutable::parse($value)->setTimezone(config('app.timezone', 'UTC'))->format('Y-m-d H:i');
    $siteOptions = collect($health['site_options'])->pluck('name', 'id')->all();
    $priority = array_slice($health['issues'], 0, 6);
@endphp

@extends('webblocks-cms::layouts.admin', ['title' => $text('title'), 'heading' => $text('title')])

@section('content')
    @include('webblocks-cms::admin.partials.page-header', ['title' => $text('title'), 'description' => $text('description')])
    @include('webblocks-cms::admin.partials.flash')
    @include('webblocks-cms::admin.partials.maintenance-refresh-feedback')
    <p><a class="wb-btn wb-btn--outline wb-btn--neutral" href="{{ route('admin.system.diagnostics.index') }}">{{ $translator->get('diagnostics.prepare', $locale) }}</a></p>

    <div class="wb-stack wb-stack-4">
        <div class="wb-card">
            <div class="wb-card-body wb-stack wb-stack-3">
                <div class="wb-stack wb-stack-1">
                    <strong>{{ $text('checked_at', ['time' => $date($health['checked_at'])]) }}</strong>
                    <span class="wb-text-sm wb-text-muted">{{ $text('snapshot_help') }}</span>
                </div>
                <div class="wb-cluster wb-min-w-0">
                    @include('webblocks-cms::admin.partials.maintenance-refresh-form', ['refreshSiteId' => $health['selected_site_id'], 'refreshScope' => 'checks'])
                    @include('webblocks-cms::admin.partials.maintenance-refresh-form', ['refreshSiteId' => $health['selected_site_id'], 'refreshScope' => 'maintenance'])
                </div>
                <p class="wb-text-sm wb-text-muted">{{ $translator->get('maintenance_workspace.checks_help', $locale) }}</p>
                <p class="wb-text-sm wb-text-muted">{{ $translator->get('maintenance_workspace.reports_help', $locale) }}</p>
            </div>
        </div>

        @include('webblocks-cms::admin.partials.listing-filters', [
            'action' => route('admin.system.health.index'),
            'selects' => [['id' => 'health-site', 'name' => 'site_id', 'label' => $text('site_filter'), 'placeholder' => $text('all_sites'), 'options' => $siteOptions, 'selected' => $health['selected_site_id']]],
            'showReset' => $health['selected_site_id'] !== null,
            'resetUrl' => route('admin.system.health.index'),
        ])
        <p class="wb-text-sm wb-text-muted">{{ $text('filter_help') }}</p>

        <div class="wb-card"><div class="wb-card-body"><div class="wb-table-wrap"><table class="wb-table"><tbody>
            @foreach (['critical', 'warning', 'unknown'] as $status)
                <tr><th scope="row" class="wb-table-key">{{ $text('summary.'.$status) }}</th><td>{{ number_format($health['counts'][$status]) }}</td></tr>
            @endforeach
        </tbody></table></div></div></div>

        <section class="wb-card" aria-labelledby="health-attention-title">
            <div class="wb-card-header"><h2 class="wb-card-title" id="health-attention-title">{{ $text('attention') }}</h2></div>
            @if ($priority === [])
                <div class="wb-card-body"><div class="wb-alert wb-alert--soft wb-alert-success"><div>{{ $text('no_attention') }}</div></div></div>
            @else
                <div class="wb-card-body"><div class="wb-table-wrap">
                    <table class="wb-table wb-table-striped">
                        <thead><tr><th scope="col">{{ $text('area') }}</th><th scope="col">{{ $text('what_to_review') }}</th><th scope="col" class="wb-table-actions">{{ $translator->admin('common.actions', $locale) }}</th></tr></thead>
                        <tbody>
                            @foreach ($priority as $issue)
                                <tr>
                                    <td><strong>{{ $text('categories.'.$issue['category']) }}</strong>@if (isset($issue['site_name']))<br><span class="wb-text-sm wb-text-muted">{{ $issue['site_name'] }}</span>@endif</td>
                                    <td><div class="wb-stack wb-stack-2"><div class="wb-cluster wb-cluster-2"><span class="wb-status-pill {{ $badge($issue['status']) }}">{{ $text('statuses.'.$issue['status']) }}</span></div><span>{{ $message($issue) }}</span></div></td>
                                    <td class="wb-table-actions"><div class="wb-action-group"><a href="{{ $link($issue) }}" class="wb-action-btn wb-action-btn-view" data-wb-tooltip="{{ $text('review') }}" aria-label="{{ $text('review') }}"><i class="wb-icon wb-icon-eye" aria-hidden="true"></i></a></div></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div></div>
                @if (count($health['issues']) > count($priority))
                    <div class="wb-card-footer wb-text-sm wb-text-muted">{{ $text('more_checks', ['shown' => count($priority), 'total' => count($health['issues'])]) }}</div>
                @endif
            @endif
        </section>

        <div id="health-scheduling">@include('webblocks-cms::admin.partials.automation-status', ['automationStatus' => $health['automation'], 'compact' => true])</div>

        <div class="wb-grid wb-grid-2 wb-gap-4">
            @foreach ($health['categories'] as $category => $result)
                @continue($category === 'scheduling')
                @php($lead = $result['lead'])
                <section class="wb-card" id="health-{{ $category }}">
                    <div class="wb-card-header wb-cluster wb-cluster-between wb-cluster-2 wb-flex-wrap"><h2 class="wb-card-title">{{ $text('categories.'.$category) }}</h2><span class="wb-status-pill {{ $badge($result['status']) }}">{{ $text('statuses.'.$result['status']) }}</span></div>
                    <div class="wb-card-body wb-stack wb-stack-3">
                        <p>{{ $message($lead) }}</p>
                        <div class="wb-accordion" data-wb-accordion>
                            <details class="wb-accordion-item">
                                <summary class="wb-accordion-trigger"><span>{{ $text('details') }}</span></summary><div class="wb-accordion-body">
                                <div id="health-{{ $category }}-details"><div class="wb-stack wb-stack-3">
                                    @foreach ($result['checks'] as $check)
                                        <div class="wb-stack wb-stack-1">
                                            <div class="wb-cluster wb-cluster-between wb-cluster-2 wb-flex-wrap"><span class="wb-status-pill {{ $badge($check['status']) }}">{{ $text('statuses.'.$check['status']) }}</span><a href="{{ $link($check) }}">{{ $text('review') }}</a></div>
                                            @if (isset($check['site_name']))<strong>{{ $check['site_name'] }}</strong>@endif
                                            <p class="wb-text-sm">{{ $message($check) }}</p>
                                        </div>
                                    @endforeach
                                </div></div>
                            </div>
                            </details>
                        </div>
                    </div>
                </section>
            @endforeach
        </div>

        <section class="wb-card" aria-labelledby="health-sites-title">
            <div class="wb-card-header"><h2 class="wb-card-title" id="health-sites-title">{{ $text('sites_title') }}</h2></div>
            @if ($health['sites'] === [])
                <div class="wb-card-body wb-text-muted">{{ $message($health['categories']['sites']['lead']) }}</div>
            @else
                <div class="wb-card-body"><div class="wb-table-wrap"><table class="wb-table wb-table-striped">
                    <thead><tr><th scope="col">{{ $text('site') }}</th><th scope="col">{{ $text('status') }}</th><th scope="col">{{ $text('content') }}</th><th scope="col">{{ $text('what_to_review') }}</th><th scope="col" class="wb-table-actions">{{ $translator->admin('common.actions', $locale) }}</th></tr></thead>
                    <tbody>
                        @foreach ($health['sites'] as $site)
                            @php($lead = $site['lead'])
                            <tr><th scope="row">{{ $site['name'] }}</th><td><span class="wb-status-pill {{ $badge($site['status']) }}">{{ $text('statuses.'.$site['status']) }}</span></td><td>{{ $text('page_count', ['published' => $site['published_pages'], 'total' => $site['pages']]) }}<br><span class="wb-text-sm wb-text-muted">{{ $text('history_size', ['size' => number_format($site['history_bytes'] / 1048576, 1).' MB']) }}</span></td><td>{{ $site['status'] === 'healthy' ? $text('site_ready') : $message($lead) }}</td><td class="wb-table-actions"><div class="wb-action-group"><a class="wb-action-btn wb-action-btn-view" href="{{ $link($lead) }}" data-wb-tooltip="{{ $text('review') }}" aria-label="{{ $text('review') }}"><i class="wb-icon wb-icon-eye" aria-hidden="true"></i></a></div></td></tr>
                        @endforeach
                    </tbody>
                </table></div></div>
            @endif
        </section>

        <div class="wb-card"><div class="wb-card-body">
            <div class="wb-accordion" data-wb-accordion>
                <details class="wb-accordion-item">
                    <summary class="wb-accordion-trigger"><span>{{ $text('recent_operations') }}</span></summary><div class="wb-accordion-body">
                    <div id="health-history"><div>
                        @if ($health['operations'] === [])
                            <p class="wb-text-muted">{{ $text('no_operations') }}</p>
                        @else
                            @include('webblocks-cms::admin.partials.date-timezone')
                            <div class="wb-table-wrap"><table class="wb-table"><thead><tr><th scope="col">{{ $text('operation') }}</th><th scope="col">{{ $text('status') }}</th><th scope="col">{{ $text('date') }}</th><th scope="col" class="wb-table-actions">{{ $translator->admin('common.actions', $locale) }}</th></tr></thead><tbody>
                                @foreach ($health['operations'] as $operation)
                                    <tr><td>{{ $text('operations.'.$operation['type']) }}</td><td><span class="wb-status-pill {{ $badge($operation['status']) }}">{{ $text('outcomes.'.$operation['outcome']) }}</span></td><td>@include('webblocks-cms::admin.partials.date-time', ['dateValue' => $operation['at'], 'dateSeconds' => true])</td><td class="wb-table-actions"><div class="wb-action-group"><a href="{{ route($operation['route']) }}" class="wb-action-btn wb-action-btn-view" data-wb-tooltip="{{ $text('review') }}" aria-label="{{ $text('review') }}"><i class="wb-icon wb-icon-eye" aria-hidden="true"></i></a></div></td></tr>
                                @endforeach
                            </tbody></table></div>
                        @endif
                    </div></div>
                </div>
                </details>
                <details class="wb-accordion-item">
                    <summary class="wb-accordion-trigger"><span>{{ $text('system_details') }}</span></summary><div class="wb-accordion-body">
                    <div id="health-information"><div>
                        <div class="wb-table-wrap"><table class="wb-table wb-table-striped"><thead><tr><th scope="col">{{ $translator->admin('system_information.property', $locale) }}</th><th scope="col">{{ $translator->admin('system_information.value', $locale) }}</th></tr></thead><tbody>
                            @foreach ($health['information'] as $key => $value)
                                <tr><th scope="row" class="wb-table-key">{{ $translator->admin('system_information.'.$key, $locale) }}</th><td>{{ $key === 'debug_mode' ? $translator->admin('system_information.'.($value ? 'enabled' : 'disabled'), $locale) : $value }}</td></tr>
                            @endforeach
                        </tbody></table></div>
                    </div></div>
                </div>
                </details>
            </div>
        </div></div>
    </div>
@endsection
