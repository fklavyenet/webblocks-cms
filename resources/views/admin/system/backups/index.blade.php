@php
  use WebBlocks\Cms\Models\SystemBackup;
  use WebBlocks\Cms\Support\Translations\AdminLocaleResolver;
  use WebBlocks\Cms\Support\Translations\CmsTranslator;

  $adminLocale = app(AdminLocaleResolver::class)->locale();
  $adminTranslator = app(CmsTranslator::class);
  $adminText = static fn (string $key, array $replace = []) => $adminTranslator->admin($key, $adminLocale, $replace);
  $backupStatusLabel = static fn (?string $status) => $status ? $adminText('backups.statuses.'.$status) : '-';
  $backupTypeLabel = static fn (?string $type) => $type ? $adminText('backups.types.'.$type) : '-';
  $backupContentsLabel = static function (SystemBackup $backup) use ($adminText): string {
    return collect([
      $backup->includes_database ? $adminText('backups.contents.database') : null,
      $backup->includes_uploads ? $adminText('backups.contents.uploads') : null,
    ])->filter()->implode(' + ') ?: '-';
  };
  $archiveStatusLabel = static fn ($resolution) => $resolution ? $adminText('backups.archive_statuses.'.$resolution->status) : '';
  $archiveFeedback = static fn ($resolution) => $resolution ? $adminText('backups.archive_feedback.'.$resolution->status) : $adminText('backups.archive_unavailable');
  $filters = $filters ?? ['search' => '', 'type' => '', 'status' => ''];
  $hasActiveFilters = $filters['search'] !== '' || $filters['type'] !== '' || $filters['status'] !== '';
  $retentionText = static fn (string $key) => $adminTranslator->get('backup-retention.'.$key, $adminLocale);
  $retentionDecisions = collect($backupCleanupPreview->overview['items'] ?? [])->keyBy('id');
@endphp

@extends('webblocks-cms::layouts.admin', ['title' => $adminText('backups.title'), 'heading' => $adminText('backups.title')])

@section('content')
@php
    $tableSort = \WebBlocks\Cms\Queries\AdminTableSort::for('backups');
@endphp
    @include('webblocks-cms::admin.partials.page-header', [
        'title' => $adminText('backups.title'),
        'description' => null,
    ])

    @include('webblocks-cms::admin.partials.flash')
    @include('webblocks-cms::admin.partials.maintenance-report-status', ['report' => $maintenanceReport])
    @if ($backupCleanupPreview)
    @include('webblocks-cms::admin.system.backups.retention-summary', ['plan' => $backupCleanupPreview->overview])

    @endif

    <div class="wb-stack wb-stack-4">
        <div class="wb-alert wb-alert--soft wb-alert-info wb-flex wb-items-center wb-justify-between wb-gap-3 wb-flex-wrap">
            <div class="wb-stack wb-gap-1">
                <div class="wb-alert-title">{{ $adminText('backups.cleanup_status', ['status' => $backupCleanupSettings['enabled'] ? $adminText('common.enabled') : $adminText('common.disabled')]) }}</div>
                @if ($maintenanceReport['invalidated'] ?? false)
                <div>{{ $adminTranslator->get('maintenance_reports.cleanup_preview_stale', $adminLocale) }} <a href="{{ route('admin.system.cleanup.index', ['tab' => 'settings']) }}" class="wb-link">{{ $adminText('backups.manage_cleanup_settings') }}</a></div>
                @elseif ($backupCleanupPreview)
                <div>{{ $adminText('backups.cleanup_status_help', ['days' => $backupCleanupSettings['pre_update_days'], 'keep' => $backupCleanupSettings['keep_latest_pre_update'], 'count' => $backupCleanupPreview->candidateCount()]) }} <a href="{{ route('admin.system.cleanup.index', ['tab' => 'settings']) }}" class="wb-link">{{ $adminText('backups.manage_cleanup_settings') }}</a></div>
                @else
                <a href="{{ route('admin.system.cleanup.index', ['tab' => 'settings']) }}" class="wb-link">{{ $adminText('backups.manage_cleanup_settings') }}</a>
                @endif
            </div>
            <button
                type="button"
                class="wb-btn wb-btn--solid wb-btn--danger"
                data-wb-toggle="modal"
                data-wb-target="#backups-cleanup-run-modal"
                @disabled(($maintenanceReport['invalidated'] ?? false) || ($backupCleanupPreview?->candidateCount() ?? 0) === 0)
            >{{ $adminText('backups.clean_up_now') }}</button>
        </div>
        @if (! $backupTableExists)
            <div class="wb-alert wb-alert--soft wb-alert-warning">
                <div>
                    <div class="wb-alert-title">{{ $adminText('backups.storage_not_ready') }}</div>
                    <div>{{ $adminText('backups.storage_not_ready_help') }}</div>
                </div>
            </div>
        @endif

        <div class="wb-grid wb-grid-2">
            <div class="wb-card">
                <div class="wb-card-header wb-cluster wb-cluster-between wb-cluster-2">
                    <strong>{{ $adminText('backups.latest_status') }}</strong>
                    @if ($latestBackup)
                        <span class="wb-status-pill {{ $latestBackup->statusBadgeClass() }}">{{ $backupStatusLabel($latestBackup->status) }}</span>
                    @endif
                </div>

                <div class="wb-card-body wb-stack wb-gap-2">
                    @if ($latestBackup)
                        <div><strong>{{ $latestBackup->panelSummary($adminLocale) ?? $adminText('backups.record_available') }}</strong></div>
                        @include('webblocks-cms::admin.partials.date-timezone')
                        <div class="wb-table-wrap">
                            <table class="wb-table wb-table-sm wb-table-striped wb-table-break wb-cms-detail-table" aria-label="{{ $adminText('backups.latest_status') }}">
                                <tbody>
                                    <tr><th scope="row">{{ $adminText('backups.started') }}</th><td>@include('webblocks-cms::admin.partials.date-time', ['dateValue' => $latestBackup->started_at, 'dateSeconds' => true])</td></tr>
                                    <tr><th scope="row">{{ $adminText('backups.finished') }}</th><td>@include('webblocks-cms::admin.partials.date-time', ['dateValue' => $latestBackup->finished_at, 'dateSeconds' => true])</td></tr>
                                    <tr><th scope="row">{{ $adminText('backups.contents_label') }}</th><td>{{ $backupContentsLabel($latestBackup) }}</td></tr>
                                    <tr><th scope="row">{{ $adminText('backups.size') }}</th><td>{{ $latestBackup->humanArchiveSize() }}</td></tr>
                                    <tr><th scope="row">{{ $adminText('backups.duration') }}</th><td>{{ $latestBackup->durationLabel() }}</td></tr>
                                    @if ($latestBackup->triggeredBy)
                                        <tr><th scope="row">{{ $adminText('backups.triggered_by') }}</th><td>{{ $latestBackup->triggeredBy->name }}</td></tr>
                                    @endif
                                </tbody>
                            </table>
                        </div>

                        @if ($latestBackup->error_message)
                            <div class="wb-alert wb-alert--soft wb-alert-danger">
                                <div>
                                    <div class="wb-alert-title">{{ $adminText('backups.latest_failure') }}</div>
                                    <div>{{ $latestBackup->error_message }}</div>
                                </div>
                            </div>
                        @endif
                    @else
                        <div class="wb-empty wb-empty-sm">
                            <div class="wb-empty-title">{{ $adminText('backups.no_backups') }}</div>
                            <div class="wb-empty-text">{{ $adminText('backups.no_backups_help') }}</div>
                        </div>
                    @endif
                </div>
            </div>

            <div class="wb-card wb-card-muted">
                <div class="wb-card-header"><strong>{{ $adminText('backups.recommendation') }}</strong></div>

                <div class="wb-card-body wb-stack wb-gap-3">
                    @if ($freshness['has_recent_successful_backup'])
                        <div class="wb-alert wb-alert--soft wb-alert-success">
                            <div>
                                <div class="wb-alert-title">{{ $adminText('backups.recent_available') }}</div>
                                <div><bdi dir="ltr">{{ $adminText('backups.recent_available_help', ['date' => $freshness['latest_successful']?->finished_at?->format('Y-m-d H:i:s'), 'hours' => $freshness['hours']]) }}</bdi></div>
                            </div>
                        </div>
                    @else
                        <div class="wb-alert wb-alert--soft wb-alert-warning">
                            <div>
                                <div class="wb-alert-title">{{ $adminText('backups.create_before_risky_changes') }}</div>
                                <div>{{ $adminText('backups.create_before_risky_changes_help', ['hours' => $freshness['hours']]) }}</div>
                            </div>
                        </div>
                    @endif

                    <div class="wb-text-sm wb-text-muted">{{ $adminText('backups.recommendation_detail') }}</div>
                </div>
            </div>
        </div>

        <div class="wb-card wb-card-muted">
            <div class="wb-card-body">
                @include('webblocks-cms::admin.partials.listing-filters', [
                    'action' => route('admin.system.backups.index'),
                    'search' => [
                        'id' => 'backups_search',
                        'name' => 'search',
                        'label' => $adminText('common.search'),
                        'value' => $filters['search'],
                        'placeholder' => $adminText('backups.search_placeholder'),
                    ],
                    'selects' => [
                        [
                            'id' => 'backups_type',
                            'name' => 'type',
                            'label' => $adminText('backups.type'),
                            'selected' => $filters['type'],
                            'placeholder' => $adminText('backups.all_types'),
                            'options' => [
                                SystemBackup::TYPE_MANUAL => $adminText('backups.types.manual'),
                                SystemBackup::TYPE_UPLOADED => $adminText('backups.types.uploaded'),
                                SystemBackup::TYPE_RESTORE_SAFETY => $adminText('backups.types.restore_safety'),
                                SystemBackup::TYPE_PRE_UPDATE => $adminText('backups.types.pre_update'),
                                SystemBackup::TYPE_CONTENT_APPLY => $adminText('backups.types.content_apply'),
                            ],
                        ],
                        [
                            'id' => 'backups_status',
                            'name' => 'status',
                            'label' => $adminText('common.status'),
                            'selected' => $filters['status'],
                            'placeholder' => $adminText('common.all_statuses'),
                            'options' => [
                                SystemBackup::STATUS_COMPLETED => $adminText('backups.statuses.completed'),
                                SystemBackup::STATUS_RUNNING => $adminText('backups.statuses.running'),
                                SystemBackup::STATUS_FAILED => $adminText('backups.statuses.failed'),
                            ],
                        ],
                    ],
                    'showReset' => $hasActiveFilters,
                    'resetUrl' => route('admin.system.backups.index'),
                ])
            </div>
        </div>

        @if ($backups->isEmpty())
            <div class="wb-card">
                <div class="wb-card-header wb-cluster wb-cluster-between wb-flex-wrap">
                    <div>
                        <div class="wb-cluster wb-cluster-2 wb-flex-wrap">
                            <strong>{{ $adminText('backups.title') }}</strong>
                            <span class="wb-status-pill wb-status-info" data-admin-list-count>{{ $filteredCount }}</span>
                        </div>
                        <p class="wb-card-description">{{ $adminText('backups.description') }}</p>
                @include('webblocks-cms::admin.partials.listing-count-scope', ['totalRecords' => $totalCount, 'matchingRecords' => $filteredCount])
                    </div>

                    <div class="wb-cluster">
                        <button type="button" class="wb-btn wb-btn--solid wb-btn--primary" data-wb-toggle="modal" data-wb-target="#create-backup-retention-modal" @disabled(! $backupTableExists || ! $backupRetentionReady)>{{ $adminText('backups.create_backup') }}</button>
                        <a href="{{ route('admin.system.backups.upload') }}" class="wb-btn wb-btn--outline wb-btn--neutral">{{ $adminText('backups.upload_backup') }}</a>
                    </div>
                </div>

                <div class="wb-card-body">
                    <div class="wb-empty">
                        <div class="wb-empty-title">
                            {{ $hasActiveFilters ? $adminText('backups.no_backups_found') : $adminText('backups.no_history') }}
                        </div>
                        <div class="wb-empty-text">
                            {{ $hasActiveFilters ? $adminText('backups.no_history_filtered_help') : $adminText('backups.no_history_help') }}
                        </div>
                        @if ($hasActiveFilters)
                            <div class="wb-empty-action">
                                <a href="{{ route('admin.system.backups.index') }}" class="wb-btn wb-btn--outline wb-btn--neutral">{{ __('webblocks-cms::admin.common.reset') }}</a>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        @else
            <div class="wb-card" data-wb-admin-bulk-listing>
                <div class="wb-card-header wb-cluster wb-cluster-between wb-flex-wrap">
                    <div>
                        <div class="wb-cluster wb-cluster-2 wb-flex-wrap">
                            <strong>{{ $adminText('backups.title') }}</strong>
                            <span class="wb-status-pill wb-status-info" data-admin-list-count>{{ $filteredCount }}</span>
                        </div>
                        <p class="wb-card-description">{{ $adminText('backups.description') }}</p>
                @include('webblocks-cms::admin.partials.listing-count-scope', ['totalRecords' => $totalCount, 'matchingRecords' => $filteredCount])
                    </div>

                    <div class="wb-cluster">
                        <button type="button" class="wb-btn wb-btn--solid wb-btn--primary" data-wb-toggle="modal" data-wb-target="#create-backup-retention-modal" @disabled(! $backupTableExists || ! $backupRetentionReady)>{{ $adminText('backups.create_backup') }}</button>
                        <a href="{{ route('admin.system.backups.upload') }}" class="wb-btn wb-btn--outline wb-btn--neutral">{{ $adminText('backups.upload_backup') }}</a>
                    </div>
                </div>

                <div class="wb-card-body">
                    @include('webblocks-cms::admin.partials.listing-bulk-actions', [
                        'label' => $adminText('common.selected'),
                        'deleteTarget' => '#bulk-delete-backups-modal',
                        'deleteLabel' => $adminText('common.delete_selected'),
                    ])

                    @include('webblocks-cms::admin.partials.date-timezone')

                    <div class="wb-table-wrap">
                        <table class="wb-table wb-table-striped wb-table-hover" @include('webblocks-cms::admin.partials.table-sort-attributes')>
                            <thead>
                                <tr>
                                    <th>
                                        <label class="wb-check" for="select_all_visible_backups">
                                            <input id="select_all_visible_backups" type="checkbox" data-wb-admin-select-all-visible aria-label="{{ $adminText('backups.select_all_visible') }}">
                                            <span class="wb-sr-only">{{ $adminText('backups.select_all_visible') }}</span>
                                        </label>
                                    </th>
                                    @include('webblocks-cms::admin.partials.table-sort-heading', ['key' => 'archive_filename', 'label' => $adminText('backups.archive')])
                                    @include('webblocks-cms::admin.partials.table-sort-heading', ['key' => 'status', 'label' => $adminText('common.status')])
                                    <th>{{ $adminText('backups.contents_label') }}</th>
                                    <th>{{ $adminText('backups.triggered_by') }}</th>
                                    @include('webblocks-cms::admin.partials.table-sort-heading', ['key' => 'archive_size_bytes', 'label' => $adminText('backups.size')])
                                    @include('webblocks-cms::admin.partials.table-sort-heading', ['key' => 'created_at', 'label' => $adminText('backups.created_at')])
                                    <th>{{ $adminText('common.actions') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($backups as $backup)
                                    @php($archiveResolution = $backupArchiveStatuses[$backup->id] ?? null)
                                    <tr>
                                        <td>
                                            <label class="wb-check" for="backup_select_{{ $backup->id }}">
                                                <input id="backup_select_{{ $backup->id }}" type="checkbox" value="{{ $backup->id }}" data-wb-admin-row-select aria-label="{{ $adminText('backups.select_backup', ['name' => $backup->archive_filename ?? '#'.$backup->id]) }}">
                                                <span class="wb-sr-only">{{ $adminText('backups.select_backup', ['name' => $backup->archive_filename ?? '#'.$backup->id]) }}</span>
                                            </label>
                                        </td>
                                        <td>
                                            <div><a class="wb-link" href="{{ route('admin.system.backups.show', $backup) }}">{{ $backup->archive_filename ?? $adminText('backups.backup_number', ['id' => $backup->id]) }}</a></div>
                                            <div class="wb-text-sm wb-text-muted">{{ isset($retentionDecisions[$backup->id]['reason']) ? $retentionText('reason_'.$retentionDecisions[$backup->id]['reason']) : $adminTranslator->get('storage.preview_unavailable', $adminLocale) }}</div>
                                            @if ($backup->label)
                                                <div class="wb-text-sm wb-text-muted">{{ $adminText('backups.source') }} {{ $backup->label }}</div>
                                            @endif
                                            @if ($archiveResolution && ! $archiveResolution->isAvailable())
                                                <div class="wb-mt-1">
                                                    <span class="wb-status-pill {{ $archiveResolution->uiBadgeClass() }}">{{ $archiveStatusLabel($archiveResolution) }}</span>
                                                </div>
                                            @endif
                                        </td>
                                        <td><span class="wb-status-pill {{ $backup->statusBadgeClass() }}">{{ $backupStatusLabel($backup->status) }}</span></td>
                                        <td>{{ $backupContentsLabel($backup) }}</td>
                                        <td>{{ $backup->triggeredBy?->name ?? '-' }}</td>
                                        <td>{{ $backup->humanArchiveSize() }}</td>
                                        <td>@include('webblocks-cms::admin.partials.date-time', ['dateValue' => $backup->created_at, 'dateSeconds' => true])</td>
                                        <td class="wb-table-actions">
                                            <div class="wb-action-group">
                                                <a href="{{ route('admin.system.backups.show', $backup) }}#backup-retention" class="wb-action-btn wb-action-btn-edit" data-wb-tooltip="{{ $retentionText('manage') }}" aria-label="{{ $retentionText('manage') }}"><i class="wb-icon {{ $backup->is_protected ? 'wb-icon-lock' : 'wb-icon-settings' }}" aria-hidden="true"></i></a>
                                                <a href="{{ route('admin.system.backups.show', $backup) }}" class="wb-action-btn wb-action-btn-view" data-wb-tooltip="{{ $adminText('backups.details') }}" aria-label="{{ $adminText('backups.details') }}">
                                                    <i class="wb-icon wb-icon-eye" aria-hidden="true"></i>
                                                </a>

                                                @if ($archiveResolution?->isAvailable())
                                                    <a href="{{ route('admin.system.backups.download', $backup) }}" class="wb-action-btn wb-action-btn-download" data-wb-tooltip="{{ $adminText('backups.download_backup') }}" aria-label="{{ $adminText('backups.download_backup') }}">
                                                        <i class="wb-icon wb-icon-download" aria-hidden="true"></i>
                                                    </a>
                                                @elseif ($backup->isSuccessful() && $backup->archive_path)
                                                    <button type="button" class="wb-action-btn wb-action-btn-download" data-wb-tooltip="{{ $archiveFeedback($archiveResolution) }}" aria-label="{{ $archiveFeedback($archiveResolution) }}" disabled>
                                                        <i class="wb-icon wb-icon-download" aria-hidden="true"></i>
                                                    </button>
                                                @endif

                                                <button
                                                    type="button"
                                                    class="wb-action-btn wb-action-btn-delete"
                                                    data-wb-tooltip="{{ $backup->is_protected ? $retentionText('protected_error') : ($backup->isRunning() ? $adminText('backups.delete_stuck_running') : $adminText('backups.delete_backup')) }}"
                                                    aria-label="{{ $backup->is_protected ? $retentionText('protected_error') : ($backup->isRunning() ? $adminText('backups.delete_stuck_running') : $adminText('backups.delete_backup')) }}"
                                                    data-wb-toggle="modal"
                                                    data-wb-target="#delete-backup-{{ $backup->id }}-modal"
                                                    @disabled($backup->is_protected)
                                                >
                                                    <i class="wb-icon wb-icon-trash" aria-hidden="true"></i>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>

                                    @push('overlays')
                                        @component('webblocks-cms::admin.partials.destructive-confirmation-modal', [
                                            'id' => 'delete-backup-'.$backup->id.'-modal',
                                            'title' => $backup->isRunning() ? $adminText('backups.delete_stuck_running_title') : $adminText('backups.delete_backup_title'),
                                            'description' => $backup->isRunning()
                                                ? $adminText('backups.delete_stuck_running_description')
                                                : $adminText('backups.delete_backup_description'),
                                            'action' => route('admin.system.backups.destroy', $backup),
                                            'method' => 'DELETE',
                                            'submitLabel' => $backup->isRunning() ? $adminText('backups.delete_stuck_backup') : $adminText('backups.delete_backup'),
                                        ])
                                            @if ($backup->isRunning())
                                                <input type="hidden" name="force_running" value="1">
                                            @endif

                                            <div class="wb-card wb-card-muted">
                                                <div class="wb-card-body wb-stack wb-gap-2">
                                                    <div><strong>{{ $backup->archive_filename ?? $adminText('backups.backup_number', ['id' => $backup->id]) }}</strong></div>
                                                    <div class="wb-text-sm wb-text-muted">{{ $adminText('common.status') }} {{ $backupStatusLabel($backup->status) }} | {{ $adminText('backups.created') }} @include('webblocks-cms::admin.partials.date-time', ['dateValue' => $backup->created_at, 'dateSeconds' => true])</div>
                                                </div>
                                            </div>

                                            <p class="wb-text-sm wb-text-muted">{{ $adminText('backups.delete_warning') }}</p>
                                        @endcomponent
                                    @endpush
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>

                @include('webblocks-cms::admin.partials.pagination', ['paginator' => $backups])
            </div>

            @push('overlays')
                @component('webblocks-cms::admin.partials.destructive-confirmation-modal', [
                    'id' => 'bulk-delete-backups-modal',
                    'title' => $adminText('backups.delete_selected_title'),
                    'description' => $adminText('backups.delete_selected_description'),
                    'pendingOperation' => 'deleting',
                    'action' => route('admin.system.backups.bulk-destroy'),
                    'method' => 'DELETE',
                    'submitLabel' => $adminText('common.delete_selected'),
                    'formAttributes' => [
                        'data-wb-admin-bulk-delete-form' => true,
                        'data-wb-admin-bulk-input-name' => 'backup_ids[]',
                    ],
                    'submitAttributes' => [
                        'data-wb-admin-bulk-delete-submit' => true,
                        'disabled' => true,
                    ],
                ])
                    <div class="wb-card wb-card-muted">
                        <div class="wb-card-body wb-stack wb-gap-2">
                            <strong><span data-wb-admin-bulk-modal-count>0</span> {{ $adminText('backups.selected_backups_will_be_deleted') }}</strong>
                            <p class="wb-text-sm wb-text-muted">{{ $adminText('backups.bulk_delete_help') }}</p>
                        </div>
                    </div>

                    <div data-wb-admin-bulk-inputs></div>
                    <input type="hidden" name="backup_ids[]" value="" disabled data-wb-admin-bulk-empty-input>
                @endcomponent
            @endpush

            @push('scripts')
                @php($bulkActionsJsPath = public_path('cms/js/admin/listing-bulk-actions.js'))
                @if (is_file($bulkActionsJsPath))
                    <script src="{{ asset('cms/js/admin/listing-bulk-actions.js') }}?v={{ filemtime($bulkActionsJsPath) }}" defer></script>
                @endif
            @endpush
        @endif
    </div>
@endsection

@push('overlays')
    @component('webblocks-cms::admin.partials.destructive-confirmation-modal', [
        'id' => 'backups-cleanup-run-modal',
        'title' => $adminText('backups.clean_up_now'),
        'description' => $adminText('backups.cleanup_confirm_description'),
        'pendingOperation' => 'cleaning',
        'action' => route('admin.system.backups.cleanup'),
        'method' => 'POST',
        'submitLabel' => $adminText('backups.clean_up_now'),
    ])
        <p>{{ $adminText('backups.cleanup_preview_help', ['count' => $backupCleanupPreview?->candidateCount() ?? 0, 'size' => number_format(($backupCleanupPreview?->candidateBytes ?? 0) / 1048576, 1)]) }}</p>
        <p>{{ $retentionText('cleanup_help') }}</p>
    @endcomponent
@endpush

@push('overlays')
    <div class="wb-modal" id="create-backup-retention-modal" role="dialog" aria-modal="true" aria-labelledby="create-backup-retention-title">
        <div class="wb-modal-dialog"><form method="POST" action="{{ route('admin.system.backups.store') }}">
            @csrf
            <div class="wb-modal-header"><h2 class="wb-modal-title" id="create-backup-retention-title">{{ $retentionText('create') }}</h2><button type="button" class="wb-modal-close" data-wb-dismiss="modal" aria-label="{{ $adminText('common.cancel') }}"><i class="wb-icon wb-icon-x" aria-hidden="true"></i></button></div>
            <div class="wb-modal-body">@include('webblocks-cms::admin.system.backups.retention-fields', ['retentionBackup' => null])</div>
            <div class="wb-modal-footer"><button class="wb-btn wb-btn--solid wb-btn--primary" type="submit" data-wb-action-label="{{ __('webblocks-cms::modal-submit.backing_up') }}">{{ $retentionText('create') }}</button></div>
        </form></div>
    </div>
@endpush
