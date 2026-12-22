@php
  use WebBlocks\Cms\Support\Translations\AdminLocaleResolver;
  use WebBlocks\Cms\Support\Translations\CmsTranslator;

  $adminLocale = app(AdminLocaleResolver::class)->locale();
  $adminTranslator = app(CmsTranslator::class);
  $adminText = static fn (string $key, array $replace = []) => $adminTranslator->admin('shared_slots.'.$key, $adminLocale, $replace);
  $pageTitle = $adminText('revisions_title', ['name' => $sharedSlot->name]);
  $sharedSlotEditUrl = route('admin.shared-slots.edit', $sharedSlot);
@endphp

@extends('webblocks-cms::layouts.admin', ['title' => $pageTitle, 'heading' => $pageTitle])

@section('content')
    @include('webblocks-cms::admin.partials.page-header', [
        'title' => $pageTitle,
        'description' => null,
        'actions' => '<div class="wb-cluster wb-cluster-2"><a href="'.$sharedSlotEditUrl.'" class="wb-btn wb-btn--outline wb-btn--neutral">'.e($adminText('back_to_shared_slot')).'</a><a href="'.route('admin.shared-slots.blocks.edit', $sharedSlot).'" class="wb-btn wb-btn--outline wb-btn--neutral">'.e($adminText('edit_blocks')).'</a></div>',
    ])

    @include('webblocks-cms::admin.partials.flash')
    @if ($canDeleteHistory ?? false)<p><a class="wb-link" href="{{ route('admin.revision-maintenance.index', ['scope_type' => 'owner', 'site_id' => $sharedSlot->site_id, 'owner_kind' => 'shared_slot', 'owner_id' => $sharedSlot->id]) }}">{{ $adminTranslator->get('revision-storage.manage', $adminLocale) }}</a></p>@endif


    <div class="wb-card wb-card-muted">
        <div class="wb-card-body wb-stack wb-gap-1 wb-text-sm wb-text-muted">
            <div class="wb-table-wrap">
                <table class="wb-table wb-table-sm wb-table-striped wb-table-break wb-cms-detail-table" aria-label="{{ $pageTitle }}">
                    <tbody>
                        <tr><th scope="row">{{ rtrim($adminText('site_label'), ': ') }}</th><td>{{ $sharedSlot->site?->name ?? $adminText('fallback_site') }}</td></tr>
                        <tr><th scope="row">{{ rtrim($adminText('handle_label'), ': ') }}</th><td><code dir="ltr">{{ $sharedSlot->handle }}</code></td></tr>
                        <tr><th scope="row">{{ $adminText('total_revisions') }}</th><td>{{ $revisions->total() }}</td></tr>
                    </tbody>
                </table>
            </div>
            <span class="wb-text-danger">{{ $adminText('restore_warning') }}</span>
        </div>
    </div>

    <div class="wb-card">
        <div class="wb-card-header wb-cluster wb-cluster-between wb-cluster-2">
            <div>
                <strong>{{ $adminText('revision_history') }}</strong>
                <p class="wb-card-description">{{ $adminText('revisions_description') }}</p>
            </div>
            <span class="wb-text-sm wb-text-muted">{{ $adminText('newest_first') }}</span>
        </div>
        <div class="wb-card-body">
            @if ($revisions->isEmpty())
                <div class="wb-empty">
                    <div class="wb-empty-title">{{ $adminText('no_revisions_title') }}</div>
                    <div class="wb-empty-text">{{ $adminText('no_revisions_help') }}</div>
                </div>
            @else
                @include('webblocks-cms::admin.partials.date-timezone')
                <div class="wb-table-wrap">
                    <table class="wb-table wb-table-striped wb-table-hover">
                        <thead>
                            <tr>
                                <th>{{ $adminText('created') }}</th>
                                <th>{{ $adminText('event') }}</th>
                                <th>{{ $adminText('audit') }}</th>
                                <th>{{ $adminText('details') }}</th>
                                <th>{{ $adminTranslator->admin('common.actions', $adminLocale) }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($revisions as $revision)
                                <tr>
                                    <td>@include('webblocks-cms::admin.partials.date-time', ['dateValue' => $revision->created_at, 'dateSeconds' => true])</td>
                                    <td>
                                        <div class="wb-stack wb-gap-1">
                                            <strong><a class="wb-link" href="{{ route('admin.shared-slots.revisions.show', [$sharedSlot, $revision]) }}">{{ $revision->labelText() }}</a></strong>
                                            <span class="wb-text-sm wb-text-muted">{{ $revision->eventText() }}</span>
                                            @if ($revision->summary)
                                                <span class="wb-text-sm wb-text-muted">{{ $revision->summary }}</span>
                                            @endif
                                            @if ($revision->restoredFrom)
                                                <span class="wb-text-sm wb-text-muted">{{ $adminText('restored_from_revision', ['id' => $revision->restoredFrom->id]) }}</span>
                                            @endif
                                        </div>
                                    </td>
                                    <td>
                                        <div class="wb-stack wb-gap-1 wb-text-sm">
                                            <span>@include('webblocks-cms::admin.partials.audit-actor', ['actor' => $revision->createdByUser])</span>
                                            <span class="wb-text-muted">{{ $adminText('source') }}: {{ $revision->sourceText() }}</span>
                                            <span class="wb-text-muted">{{ $adminText('event') }}: {{ $revision->eventText() }}</span>
                                        </div>
                                    </td>
                                    <td>
                                        <a href="{{ route('admin.shared-slots.revisions.show', [$sharedSlot, $revision]) }}" class="wb-btn wb-btn--outline wb-btn--neutral">{{ $adminText('inspect') }}</a>
                                    </td>
                                    <td>
                                        @if ($canRestoreRevisions)
                                            <button
                                                type="button"
                                                class="wb-btn wb-btn--outline wb-btn--neutral"
                                                data-wb-toggle="modal"
                                                data-wb-target="#restore-shared-slot-revision-{{ $revision->id }}"
                                                aria-haspopup="dialog"
                                            >{{ $adminText('restore') }}</button>
                                        @else
                                            <span class="wb-text-sm wb-text-muted">{{ $adminText('view_only') }}</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
        @include('webblocks-cms::admin.partials.pagination', ['paginator' => $revisions, 'compact' => true])
    </div>
@endsection

@push('overlays')
    @if ($canRestoreRevisions)
        @foreach ($revisions as $revision)
            @include('webblocks-cms::admin.shared-slots.partials.restore-revision-modal', [
                'sharedSlot' => $sharedSlot,
                'revision' => $revision,
            ])
        @endforeach
    @endif
@endpush
