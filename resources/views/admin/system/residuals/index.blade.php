@extends('webblocks-cms::layouts.admin', ['title' => __('webblocks-cms::residuals.title'), 'heading' => __('webblocks-cms::residuals.title')])

@section('content')
    @php
        $text = static fn ($key, $args = []) => __('webblocks-cms::residuals.'.$key, $args);
        $url = route('admin.system.residuals.index');
        $active = array_diff_key($filters, ['page' => true]) !== [];
        $field = static fn ($name) => ['id' => 'residual-'.$name, 'name' => $name, 'label' => $text($name), 'value' => $filters[$name] ?? ''];
        $selects = [];
        foreach (\WebBlocks\Cms\Support\Extensions\Ownership\ResidualInventory::FILTERS as $fieldName => $values) {
            $selects[] = $field($fieldName) + ['placeholder' => $text('all'), 'options' => array_combine($values, array_map($text, $values))];
        }
    @endphp
    @include('webblocks-cms::admin.partials.page-header', ['title' => $text('title'), 'count' => $rows->total(), 'description' => $text(config('webblocks-plugins.removal_pilot') === true ? 'pilot_intro' : 'intro')])
    @include('webblocks-cms::admin.partials.flash')
    @include('webblocks-cms::admin.partials.listing-filters', [
        'action' => $url, 'search' => $field('package') + ['placeholder' => $text('package')],
        'extraSearches' => [$field('version'), $field('site')], 'selects' => $selects,
        'dates' => [$field('since')], 'showReset' => $active, 'resetUrl' => $url,
    ])
    <section class="wb-card" aria-labelledby="residual-list">
        <div class="wb-card-header">
            <h2 class="wb-card-title" id="residual-list">{{ $text('history_title') }}</h2>
            @include('webblocks-cms::admin.partials.date-timezone')
        </div>
        <div class="wb-card-body">
            @if ($rows->isEmpty())
                <p class="wb-text-muted">{{ $text($active ? 'filtered' : 'empty') }}</p>
            @else
                <div class="wb-table-wrap">
                    <table class="wb-table" aria-labelledby="residual-list">
                        <thead>
                            <tr>
                                @foreach (['package', 'kind', 'version', 'last_removed', 'sites', 'size', 'verification', 'blocker', 'actions'] as $label)
                                    <th scope="col">{{ $text($label) }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $item)
                                <tr>
                                    <th scope="row" class="wb-table-wrap-text"><bdi>{{ $item['package'] }}</bdi> <span class="wb-text-muted">#{{ $item['id'] }}</span></th>
                                    <td>{{ $text($item['kind']) }}</td>
                                    <td class="wb-table-wrap-text"><bdi>{{ implode(', ', array_map(fn ($v) => $v === 'unknown' ? $text('unknown') : $v, $item['versions'])) }}</bdi></td>
                                    <td>@include('webblocks-cms::admin.partials.date-time', ['dateValue' => $item['removed_at']])</td>
                                    <td>{{ $item['site_ids'] ? implode(', ', $item['site_ids']) : $text('unknown') }}</td>
                                    <td>{{ $item['estimated_bytes'] === null ? $text('unknown') : $text('bytes', ['count' => $item['estimated_bytes']]) }}</td>
                                    <td>{{ implode(', ', array_map($text, $item['verification'])) }}</td>
                                    <td>{{ $item['blockers'] ? implode(', ', array_map($text, $item['blockers'])) : $text('none') }}</td>
                                    <td class="wb-table-actions">
                                        <div class="wb-action-group">
                                            <form method="POST" action="{{ route('admin.system.residuals.preview', $item['id']) }}">
                                                @csrf
                                                <button type="submit" class="wb-btn wb-btn--outline wb-btn--neutral wb-btn-sm" aria-label="{{ $text('preview_for', ['package' => $item['package'].' #'.$item['id']]) }}" data-wb-action-label="{{ $text('working') }}">{{ $text('preview') }}</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
        @include('webblocks-cms::admin.partials.pagination', ['paginator' => $rows])
    </section>
@endsection
