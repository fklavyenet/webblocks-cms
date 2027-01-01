@extends('webblocks-cms::layouts.admin', ['title' => __('webblocks-cms::residuals.preview'), 'heading' => __('webblocks-cms::residuals.preview')])

@section('content')
    @php($text = static fn ($key, $args = []) => __('webblocks-cms::residuals.'.$key, $args))
    @include('webblocks-cms::admin.partials.page-header', ['title' => $text('preview'), 'description' => $text(config('webblocks-plugins.removal_pilot') === true ? 'pilot_intro' : 'intro')])
    <div class="wb-stack wb-stack-4">
        <div class="wb-cluster wb-flex-wrap">
            <a class="wb-btn wb-btn--outline wb-btn--neutral" href="{{ route('admin.system.residuals.index') }}">{{ $text('title') }}</a>
            <a class="wb-btn wb-btn--outline wb-btn--neutral" href="{{ route('admin.system.backups.index') }}">{{ $text('backups') }}</a>
        </div>
        <div class="wb-alert wb-alert--soft wb-alert-info" role="status">
            {{ $text('result', ['count' => $report['measured_tables']]) }}
            {{ $text('expires') }} @include('webblocks-cms::admin.partials.date-time', ['dateValue' => $report['expires_at'], 'dateSeconds' => true])
        </div>
        @include('webblocks-cms::admin.partials.date-timezone')
        <section class="wb-card" aria-labelledby="package-heading">
            <div class="wb-card-header"><h2 class="wb-card-title" id="package-heading"><bdi>{{ $item['package'] }}</bdi> #{{ $item['id'] }}</h2></div>
            <div class="wb-card-body">
                <div class="wb-table-wrap">
                    <table class="wb-table" aria-labelledby="package-heading">
                        <tbody>
                            <tr><th scope="row" class="wb-table-key">{{ $text('kind') }}</th><td>{{ $text($item['kind']) }}</td></tr>
                            <tr><th scope="row" class="wb-table-key">{{ $text('version') }}</th><td class="wb-table-wrap-text"><bdi>{{ implode(', ', array_map(fn ($v) => $v === 'unknown' ? $text('unknown') : $v, $item['versions'])) }}</bdi></td></tr>
                            <tr><th scope="row" class="wb-table-key">{{ $text('sites') }}</th><td>{{ $item['site_ids'] ? implode(', ', $item['site_ids']) : $text('unknown') }}</td></tr>
                            <tr><th scope="row" class="wb-table-key">{{ $text('blocker') }}</th><td>{{ $item['blockers'] ? implode(', ', array_map($text, $item['blockers'])) : $text('none') }}</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
        @if (in_array($item['removal_status'] ?? null, ['partial', 'running', 'restored', 'complete'], true))
            <div class="wb-alert wb-alert--soft wb-alert-info" role="status">{{ $text('pilot_'.$item['removal_status']) }}</div>
        @endif
        <form class="wb-filter-bar wb-filter-bar--fields" method="POST" action="{{ route('admin.system.residuals.preview', $item['id']) }}">
            @csrf
            <div class="wb-filter-bar-fields">
                <div @class(['wb-field', 'is-filtered' => $report['scope'] !== 'all'])>
                    <label class="wb-label" for="residual-scope">{{ $text('scope') }}</label>
                    <select class="wb-select" id="residual-scope" name="scope">
                        @foreach (\WebBlocks\Cms\Support\Extensions\Ownership\ResidualInventory::SCOPES as $scope)
                            <option value="{{ $scope }}" @selected($report['scope'] === $scope)>{{ $text($scope === 'site' ? 'site_scope' : $scope) }}</option>
                        @endforeach
                    </select>
                </div>
                <label class="wb-check"><input type="checkbox" name="measure" value="1" @checked($measure)> {{ $text('measure') }}</label>
                <div class="wb-filter-bar-actions">
                    <button class="wb-btn wb-btn--solid wb-btn--primary" type="submit" data-wb-action-label="{{ $text('working') }}">{{ $text('refresh') }}</button>
                </div>
            </div>
        </form>
        @foreach ($report['groups'] as $group => $resources)
            <section class="wb-card" aria-labelledby="group-{{ $group }}">
                <div class="wb-card-header">
                    <h2 class="wb-card-title" id="group-{{ $group }}">{{ $text('group_'.$group) }} ({{ count($resources) }})</h2>
                </div>
                <div class="wb-card-body">
                    @if (!$resources)
                        <p class="wb-text-muted">{{ $text($group === 'delete' && config('webblocks-plugins.removal_pilot') !== true ? 'disabled' : 'no_resources') }}</p>
                    @else
                        <div class="wb-table-wrap">
                            <table class="wb-table" aria-labelledby="group-{{ $group }}">
                                <thead>
                                    <tr>
                                        <th scope="col">{{ $text('resource') }}</th>
                                        <th scope="col">{{ $text('verification') }}</th>
                                        <th scope="col">{{ $text($group === 'external' ? 'actions' : 'blocker') }}</th>
                                        @if ($group !== 'external')
                                            <th scope="col">{{ $text('size') }}</th>
                                            <th scope="col">{{ $text('rows') }}</th>
                                        @endif
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($resources as $resource)
                                        <tr>
                                            <th scope="row">{{ $text($resource['kind']) }} #{{ $resource['id'] }}</th>
                                            <td>{{ $text($resource['verification']) }}</td>
                                            @if ($group === 'external')
                                                <td>{{ $text($resource['responsible'] ?? 'unknown') }} · {{ $text($resource['check'] ?? 'manual') }}</td>
                                            @else
                                                <td>{{ $text($resource['blocker'] ?? 'none') }}</td>
                                                <td>{{ $resource['estimated_bytes'] === null ? $text('unknown') : $text('bytes', ['count' => $resource['estimated_bytes']]) }}</td>
                                                <td>{{ $resource['rows'] ? $text($resource['rows']['exact'] ? 'exact' : 'minimum', ['count' => $resource['rows']['value']]) : $text('unknown') }}</td>
                                            @endif
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </section>
        @endforeach
        @if (config('webblocks-plugins.removal_pilot') === true && $item['removed_at'] && $item['kind'] === 'plugin' && in_array($item['package'], ['webblocks-polls', 'webblocks-forms'], true) && auth()->user()?->isSuperAdmin())
            <form method="POST" action="{{ route('admin.system.residuals.plan', $item['id']) }}">
                @csrf
                <button class="wb-btn wb-btn--outline wb-btn--danger" type="submit" data-wb-action-label="{{ $text('working') }}">{{ $text('pilot_title') }}</button>
            </form>
        @endif
    </div>
@endsection
