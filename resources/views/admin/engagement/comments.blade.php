@php
    $adminLocaleCode = app(\WebBlocks\Cms\Support\Translations\AdminLocaleResolver::class)->locale();
    $adminTranslator = app(\WebBlocks\Cms\Support\Translations\CmsTranslator::class);
    $adminText = static fn (string $key, array $replace = []) => $adminTranslator->admin('engagement.'.$key, $adminLocaleCode, $replace);
    $hasActiveFilters = count(array_filter(array_diff_key($filters, ['sort' => true, 'direction' => true, 'page' => true]), fn ($value) => $value !== '' && $value !== null)) > 0;
    $returnQuery = $returnQuery ?? http_build_query(request()->query());
@endphp
@extends('webblocks-cms::layouts.admin', ['title' => $adminText('comments'), 'heading' => $adminText('comments')])
@section('content')
@php
    $tableSort = \WebBlocks\Cms\Queries\AdminTableSort::for('comments');
@endphp
<div class="wb-stack wb-gap-4">
    @include('webblocks-cms::admin.partials.page-header', ['title' => $adminText('comments'), 'description' => null])
    @include('webblocks-cms::admin.partials.flash')
    @if (! $tableReady)<div class="wb-alert wb-alert--soft wb-alert-warning">{{ $adminText('setup_guidance') }}</div>@endif
    @include('webblocks-cms::admin.engagement.filters', ['kind' => 'comments', 'filterRoute' => route('admin.engagement.comments.index')])
    <div class="wb-cluster wb-cluster-2 wb-flex-wrap">@foreach ($statuses as $status)<a class="wb-btn wb-btn--ghost wb-btn--neutral" href="{{ route('admin.engagement.comments.index', array_replace(array_diff_key($filters, ['page' => true]), ['status' => $status])) }}">{{ $adminText('status_'.$status) }} <span class="wb-badge">{{ $commentStatuses[$status] ?? 0 }}</span></a>@endforeach</div>
    <section class="wb-card">
        <div class="wb-card-header wb-cluster wb-cluster-between"><div>
<strong>{{ $adminText('comments') }} <span class="wb-badge">{{ $filteredCount }}</span></strong>
<p class="wb-card-description">{{ $adminText('comments_description') }}</p>
</div><span>{{ $adminText('total', ['count' => $totalCount]) }}</span></div>
        <div class="wb-card-body wb-stack wb-gap-3">
            <form id="engagement-bulk-moderation" method="POST" action="{{ route('admin.engagement.comments.bulk-status') }}" class="wb-cluster wb-cluster-2">
                @csrf
                <input type="hidden" name="return_query" value="{{ $returnQuery }}">
                <div class="wb-field"><label class="wb-label" for="bulk_comment_status">{{ $adminText('selected_action') }}</label><select id="bulk_comment_status" name="status" class="wb-select">@foreach ($statuses as $status)<option value="{{ $status }}">{{ $adminText('status_'.$status) }}</option>@endforeach</select></div>
                <button class="wb-btn wb-btn--outline wb-btn--neutral" type="submit" data-wb-action-label="{{ __('webblocks-cms::modal-submit.applying') }}" @disabled($comments->isEmpty())>{{ $adminText('apply_selected') }}</button>
            </form>
            <p class="wb-text-sm wb-text-muted">{{ $adminText('spam_help') }}</p>
            @include('webblocks-cms::admin.partials.date-timezone')
            <div class="wb-table-wrap"><table class="wb-table" @include('webblocks-cms::admin.partials.table-sort-attributes')>
                <thead><tr><th>{{ $adminText('select') }}</th><th>{{ $adminText('comment') }}</th>@include('webblocks-cms::admin.partials.table-sort-heading', ['key' => 'status', 'label' => $adminText('status')])<th>{{ $adminText('source') }}</th>@include('webblocks-cms::admin.partials.table-sort-heading', ['key' => 'spam_score', 'label' => $adminText('spam')])@include('webblocks-cms::admin.partials.table-sort-heading', ['key' => 'created_at', 'label' => $adminText('submitted')])<th>{{ $adminText('actions') }}</th></tr></thead>
                <tbody>@forelse ($comments as $comment)
                    <tr><td><label class="wb-check" for="comment-select-{{ $comment->id }}"><input id="comment-select-{{ $comment->id }}" type="checkbox" form="engagement-bulk-moderation" name="comment_ids[]" value="{{ $comment->id }}" aria-label="{{ $adminText('select_comment', ['id' => $comment->id]) }}"><span class="wb-sr-only">{{ $adminText('select_comment', ['id' => $comment->id]) }}</span></label></td>
                        <td><div class="wb-stack wb-gap-1"><strong><a class="wb-link" href="{{ route('admin.engagement.comments.show', ['commentEntry' => $comment] + request()->query()) }}">{{ $comment->author_name ?: $adminText('anonymous') }}</a></strong><span>{{ \Illuminate\Support\Str::limit($comment->body, 140) }}</span></div></td>
                        <td><span class="wb-status-pill {{ $comment->statusClass() }}">{{ $adminText('status_'.$comment->status) }}</span></td>
                        <td><div class="wb-stack wb-gap-1"><span>{{ $comment->sourceLabel() }}</span><span class="wb-text-sm wb-text-muted">{{ $comment->site?->name }}</span>@if (! $comment->block_id)<span class="wb-text-sm wb-text-muted">{{ $adminText('previous_block') }}</span>@endif</div></td>
                        <td>{{ $comment->spam_score }}</td><td>@include('webblocks-cms::admin.partials.date-time', ['dateValue' => $comment->created_at])</td>
                        <td class="wb-table-actions">@include('webblocks-cms::admin.engagement.comment-actions')</td>
                    </tr>
                @empty
                    <tr><td colspan="7"><div class="wb-empty">
                        <div class="wb-empty-title">{{ $adminText('no_comments') }}</div>
                        <div class="wb-empty-text">{{ $hasActiveFilters ? $adminText('no_comments_filtered_help') : $adminText('no_comments_help') }}</div>
                        @if ($hasActiveFilters)<div class="wb-empty-action"><a class="wb-btn wb-btn--outline wb-btn--neutral" href="{{ route('admin.engagement.comments.index') }}">{{ __('webblocks-cms::admin.common.reset') }}</a></div>@endif
                    </div></td></tr>
                @endforelse</tbody>
            </table></div>
        </div>
        @include('webblocks-cms::admin.partials.pagination', ['paginator' => $comments, 'compact' => true])
    </section>
</div>
@endsection
