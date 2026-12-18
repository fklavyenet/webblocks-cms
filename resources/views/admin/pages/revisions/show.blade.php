@php
  use WebBlocks\Cms\Support\Translations\AdminLocaleResolver;
  use WebBlocks\Cms\Support\Translations\CmsTranslator;

  $adminLocale = app(AdminLocaleResolver::class)->locale();
  $translator = app(CmsTranslator::class);
  $text = static fn (string $key, array $replace = []) => $translator->admin('page_revisions.'.$key, $adminLocale, $replace);
  $title = $text('review_title', ['id' => $revision->id, 'title' => $page->title]);
@endphp

@extends('webblocks-cms::layouts.admin', ['title' => $title, 'heading' => $title])

@section('content')
    @include('webblocks-cms::admin.partials.page-header', [
        'title' => $title,
        'description' => $text('review_description'),
        'actions' => '<a href="'.route('admin.pages.revisions.index', $page).'" class="wb-btn wb-btn--outline wb-btn--neutral">'.e($text('back_to_version_history')).'</a>',
    ])
    @include('webblocks-cms::admin.partials.flash')
    @include('webblocks-cms::admin.pages.revisions.partials.locale-restore-review')

    <div class="wb-grid wb-grid-2 wb-gap-4">
        <div class="wb-card wb-card-muted">
            <div class="wb-card-header"><strong>{{ $text('version_details') }}</strong></div>
            <div class="wb-card-body wb-stack wb-gap-2 wb-text-sm">
                @include('webblocks-cms::admin.partials.date-timezone')
                <div class="wb-table-wrap">
                    <table class="wb-table wb-table-sm wb-table-striped wb-table-break wb-cms-detail-table" aria-label="{{ $text('version_details') }}">
                        <tbody>
                            <tr><th scope="row">{{ $text('saved_at') }}</th><td>@include('webblocks-cms::admin.partials.date-time', ['dateValue' => $revision->created_at, 'dateSeconds' => true])</td></tr>
                            <tr><th scope="row">{{ $text('saved_by') }}</th><td>@include('webblocks-cms::admin.partials.audit-actor', ['actor' => $revision->createdByUser])</td></tr>
                            <tr><th scope="row">{{ $text('source') }}</th><td>{{ $revision->sourceText() }}</td></tr>
                            <tr><th scope="row">{{ $text('event') }}</th><td>{{ $revision->eventText() }}</td></tr>
                            <tr><th scope="row">{{ $text('summary') }}</th><td>{{ $revision->reason ?: $revision->labelText() }}</td></tr>
                            <tr><th scope="row">{{ $text('snapshot_schema') }}</th><td>{{ $inspection['snapshot']['schema_version'] ?? '—' }}</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        @if ($restoreScope === 'full_page')
        <div class="wb-card wb-card-muted">
            <div class="wb-card-header"><strong>{{ $text('restore_readiness') }}</strong></div>
            <div class="wb-card-body wb-stack wb-gap-3">
                <div class="wb-alert wb-alert--soft {{ $inspection['health']['status'] === 'blocked' ? 'wb-alert-danger' : ($inspection['health']['status'] === 'warning' ? 'wb-alert-warning' : 'wb-alert-success') }}">
                    <div>
                        <div class="wb-alert-title">{{ $text('health_'.$inspection['health']['status']) }}</div>
                        <div>{{ $text('health_'.$inspection['health']['status'].'_help') }}</div>
                    </div>
                </div>
                @foreach ($inspection['health']['issues'] as $issue)
                    @php
                        $issueReplace = $issue['replace'];
                        if (isset($issueReplace['type_key'])) {
                            $issueReplace['type'] = $text($issueReplace['type_key']);
                        }
                    @endphp
                    <div class="wb-text-sm {{ $issue['level'] === 'blocking' ? 'wb-text-danger' : 'wb-text-muted' }}">{{ $text($issue['message_key'], $issueReplace) }}</div>
                @endforeach
                <div class="wb-text-sm wb-text-muted">{{ $text('shared_slot_boundary') }}</div>
            </div>
        </div>
        @endif
    </div>

    @if ($inspection['translation_removals'] !== [])
        <div class="wb-alert wb-alert--soft wb-alert-warning" role="alert">
            <div>
                <div class="wb-alert-title">{{ $text('translation_removal_title') }}</div>
                <p>{{ $text('translation_removal_help') }}</p>
                <ul>
                    @foreach ($inspection['translation_removals'] as $translation)
                        <li>{{ $translation['name'] }} ({{ $translation['code'] }}) — {{ $translation['path'] }}</li>
                    @endforeach
                </ul>
            </div>
        </div>
    @endif

    @if ($candidate)
        <div class="wb-alert wb-alert--soft wb-alert-info">
            <div>
                <div class="wb-alert-title">{{ $text('candidate_ready') }}</div>
                <div><bdi dir="ltr">{{ $text('candidate_ready_help', ['time' => $candidate->created_at?->format('Y-m-d H:i') ?? '—']) }}</bdi></div>
            </div>
        </div>
    @endif

    @if ($restoreScope === 'full_page')
    <div class="wb-card">
        <div class="wb-card-header"><strong>{{ $text('current_vs_version') }}</strong></div>
        <div class="wb-card-body">
            <div class="wb-table-wrap">
                <table class="wb-table wb-table-striped">
                    <thead><tr><th>{{ $text('field') }}</th><th>{{ $text('current_page') }}</th><th>{{ $text('selected_version') }}</th><th>{{ $text('result') }}</th></tr></thead>
                    <tbody>
                        @foreach ($inspection['comparison'] as $row)
                            <tr>
                                <td><strong>{{ $text($row['label_key']) }}</strong></td>
                                <td>{{ $row['current'] }}</td>
                                <td>{{ $row['selected'] }}</td>
                                <td><span class="wb-badge">{{ $row['current'] === $row['selected'] ? $text('unchanged') : $text('will_change') }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="wb-card">
        <div class="wb-card-header"><strong>{{ $text('restore_scope') }}</strong></div>
        <div class="wb-card-body">
            <div class="wb-table-wrap">
                <table class="wb-table wb-table-striped">
                    <thead><tr><th>{{ $text('category') }}</th><th>{{ $text('contents') }}</th><th>{{ $text('result') }}</th></tr></thead>
                    <tbody>
                        @foreach ($inspection['changes'] as $change)
                            <tr>
                                <td><strong>{{ $text($change['label_key']) }}</strong></td>
                                <td>
                                    @if ($change['before_count'] !== null)
                                        {{ $text('count_change', ['current' => $change['before_count'], 'selected' => $change['after_count']]) }}
                                    @else
                                        {{ $text('complete_category') }}
                                    @endif
                                </td>
                                <td><span class="wb-badge">{{ $change['changed'] ? $text('will_change') : $text('unchanged') }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
    @if ($restoreScope !== 'full_page')
        <div class="wb-card">
    @endif
        <div class="wb-card-footer wb-cluster wb-cluster-between wb-cluster-2 wb-flex-wrap">
            <span class="wb-text-sm wb-text-muted">{{ $text('candidate_first_help') }}</span>
            @if ($canRestoreRevisions && ! $candidate)
                <form method="POST" action="{{ route('admin.pages.revisions.candidate.prepare', [$page, $revision]) }}">
                    @csrf
                    <input type="hidden" name="restore_scope" value="{{ $restoreScope }}">
                    @if ($restoreLocaleId)<input type="hidden" name="locale_id" value="{{ $restoreLocaleId }}">@endif
                    <button type="submit" class="wb-btn wb-btn--solid wb-btn--primary" data-wb-action-label="{{ __('webblocks-cms::modal-submit.preparing') }}" @disabled($restoreScope === 'full_page' ? $inspection['health']['status'] === 'blocked' : ! ($localePlan['ok'] ?? false))>{{ $text('prepare_candidate') }}</button>
                </form>
            @elseif ($candidate)
                <div class="wb-cluster wb-cluster-2 wb-flex-wrap">
                    <a href="{{ $candidate->previewUrl() }}" class="wb-btn wb-btn--solid wb-btn--primary" target="_blank" rel="noopener noreferrer"><i class="wb-icon wb-icon-eye" aria-hidden="true"></i> <span>{{ $text('preview_candidate') }}</span></a>
                    <button type="button" class="wb-btn wb-btn--outline wb-btn--neutral" data-wb-toggle="modal" data-wb-target="#discard-page-version-candidate-modal">{{ $text('discard_candidate') }}</button>
                    <button type="button" class="wb-btn wb-btn--solid wb-btn--danger" data-wb-toggle="modal" data-wb-target="#apply-page-version-candidate-modal" @disabled($restoreScope !== 'full_page' && ! ($localePlan['ok'] ?? false))>{{ $text('apply_candidate') }}</button>
                </div>
            @else
                <span class="wb-text-sm wb-text-muted">{{ $inspection['health']['status'] === 'blocked' ? $text('restore_blocked') : $text('view_only') }}</span>
            @endif
        </div>
    </div>
@endsection

@push('overlays')
    @if ($candidate)
        @component('webblocks-cms::admin.partials.destructive-confirmation-modal', [
            'id' => 'apply-page-version-candidate-modal',
            'title' => $text('apply_candidate'),
            'description' => $text('apply_candidate_description'),
            'pendingOperation' => 'restoring',
            'action' => route('admin.pages.revisions.candidate.apply', [$page, $candidate]),
            'method' => 'POST',
            'submitLabel' => $text('apply_candidate'),
        ])
            @include('webblocks-cms::admin.pages.revisions.partials.apply-confirmation')
        @endcomponent

        @component('webblocks-cms::admin.partials.destructive-confirmation-modal', [
            'id' => 'discard-page-version-candidate-modal',
            'title' => $text('discard_candidate'),
            'description' => $text('discard_candidate_description'),
            'action' => route('admin.pages.revisions.candidate.discard', [$page, $candidate]),
            'method' => 'DELETE',
            'submitLabel' => $text('discard_candidate'),
        ])
            <p>{{ $text('discard_candidate_help') }}</p>
        @endcomponent
    @endif
@endpush
