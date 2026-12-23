@php
    $adminLocale = app(\WebBlocks\Cms\Support\Translations\AdminLocaleResolver::class)->locale();
    $translator = app(\WebBlocks\Cms\Support\Translations\CmsTranslator::class);
    $text = static fn (string $key, array $replace = []) => $translator->admin('cleanup.'.$key, $adminLocale, $replace);
    $tableText = static fn (string $key) => $translator->get('retention-table.'.$key, $adminLocale);
    $storageText = static fn (string $key, array $replace = []) => $translator->get('storage.'.$key, $adminLocale, $replace);
    $actionsText = static fn (string $key) => $translator->get('cleanup-actions.'.$key, $adminLocale);
    $retentionText = static fn (string $key, array $replace = []) => $translator->get('backup-retention.'.$key, $adminLocale, $replace);
    $cleanupTab = old('_cleanup_tab', request()->query('tab', 'report'));
    $cleanupTab = in_array($cleanupTab, ['report', 'settings', 'actions'], true) ? $cleanupTab : 'report';
    $formatBytes = static function (int $bytes): string {
        if ($bytes < 1024) return number_format($bytes).' B';
        if ($bytes < 1048576) return number_format($bytes / 1024, 1).' KB';
        if ($bytes < 1073741824) return number_format($bytes / 1048576, 1).' MB';
        return number_format($bytes / 1073741824, 2).' GB';
    };
    $cards = $overview ? [
        'backups' => ['title' => $text('backups'), 'result' => $backupPreview, 'count' => $backupPreview->candidateCount(), 'bytes' => $backupPreview->candidateBytes, 'help' => $retentionText('cleanup_help')],
        'asset-revisions' => ['title' => $text('asset_revisions'), 'result' => $overview['asset_revisions'], 'count' => $overview['asset_revisions']->candidateCount, 'bytes' => $overview['asset_revisions']->candidateBytes, 'help' => $text('asset_revisions_help')],
        'media-variants' => ['title' => $text('media_variants'), 'result' => $overview['media_variants'], 'count' => $overview['media_variants']->candidateCount, 'bytes' => $overview['media_variants']->candidateBytes, 'help' => $text('media_variants_help')],
        'temporary-workspaces' => ['title' => $text('temporary_workspaces'), 'result' => $overview['temporary_workspaces'], 'count' => $overview['temporary_workspaces']->candidateCount, 'bytes' => $overview['temporary_workspaces']->candidateBytes, 'help' => $text('temporary_workspaces_help')],
        'page-revisions' => ['title' => $text('page_revisions'), 'result' => $overview['page_revision_cleanup'], 'count' => $overview['page_revision_cleanup']->candidateCount, 'bytes' => $overview['page_revision_cleanup']->candidateBytes, 'help' => $text('page_revisions_help')],
        'shared-slot-revisions' => ['title' => $text('shared_slot_revisions'), 'result' => $overview['shared_slot_revision_cleanup'], 'count' => $overview['shared_slot_revision_cleanup']->candidateCount, 'bytes' => $overview['shared_slot_revision_cleanup']->candidateBytes, 'help' => $text('shared_slot_revisions_help')],
    ] : [];
    $policyGroups = [
        'backups' => [
            'backup_cleanup_pre_update_days' => [$text('pre_update_days'), $settings['pre_update_days'], 3650],
            'backup_cleanup_keep_latest_pre_update' => [$text('keep_latest_backups'), $settings['keep_latest_pre_update'], 100],
            'backup_cleanup_restore_safety_days' => [$text('restore_safety_days'), $settings['restore_safety_days'], 3650],
            'backup_cleanup_content_apply_days' => [$text('content_apply_days'), $settings['content_apply_days'], 3650],
        ],
        'asset-revisions' => [
            'asset_revision_days' => [$text('asset_revision_days'), $settings['asset_revision_days'], 3650],
            'keep_latest_asset_revisions' => [$text('keep_latest_asset_revisions'), $settings['keep_latest_asset_revisions'], 1000],
        ],
        'page-revisions' => [
            'page_revision_days' => [$text('page_revision_days'), $settings['page_revision_days'], 3650],
            'keep_latest_page_revisions' => [$text('keep_latest_page_revisions'), $settings['keep_latest_page_revisions'], 1000],
        ],
        'shared-slot-revisions' => [
            'shared_slot_revision_days' => [$text('shared_slot_revision_days'), $settings['shared_slot_revision_days'], 3650],
            'keep_latest_shared_slot_revisions' => [$text('keep_latest_shared_slot_revisions'), $settings['keep_latest_shared_slot_revisions'], 1000],
        ],
        'temporary-workspaces' => [
            'temporary_workspace_hours' => [$text('temporary_workspace_hours'), $settings['temporary_workspace_hours'], 8760],
        ],
    ];
    $backupPolicyRows = [
        'pre_update' => [
            ['backup_cleanup_pre_update_days', ...$policyGroups['backups']['backup_cleanup_pre_update_days']],
            ['backup_cleanup_keep_latest_pre_update', ...$policyGroups['backups']['backup_cleanup_keep_latest_pre_update']],
        ],
        'restore_safety' => [
            ['backup_cleanup_restore_safety_days', ...$policyGroups['backups']['backup_cleanup_restore_safety_days']],
            ['keep_latest_restore_safety', $retentionText('keep_latest_restore_safety'), $settings['keep_latest_restore_safety'], 100],
        ],
        'content_apply' => [
            ['backup_cleanup_content_apply_days', ...$policyGroups['backups']['backup_cleanup_content_apply_days']],
            ['keep_latest_content_apply', $retentionText('keep_latest_content_apply'), $settings['keep_latest_content_apply'], 100],
        ],
        'manual' => [
            ['manual_days', $retentionText('manual_days'), $settings['manual_days'], 3650],
            ['keep_latest_manual', $retentionText('keep_latest_manual'), $settings['keep_latest_manual'], 100],
        ],
    ];
    $cleanupJobs = app(\WebBlocks\Cms\Support\Jobs\JobRegistry::class)->all();
    $scheduleTime = fn ($key) => (new \Cron\CronExpression($cleanupJobs[$key]->cron))->getNextRunDate(now(), 0, false, config('app.timezone'))->format('Y-m-d H:i T');
    $previewAvailable = ! ($maintenanceReport['invalidated'] ?? false);
    $allPreviewsAvailable = $cards !== [] && $previewAvailable && collect($cards)->every(fn ($card) => $card['result']->failures === []);
    $totalEligibleCount = array_sum(array_column($cards, 'count'));
    $totalEligibleBytes = array_sum(array_column($cards, 'bytes'));
@endphp

@extends('webblocks-cms::layouts.admin', ['title' => $text('title'), 'heading' => $text('title')])

@section('content')
    @include('webblocks-cms::admin.partials.page-header', ['title' => $text('title'), 'description' => $text('description')])

    @if ($cleanupResult = session('cleanup_result'))
        <div class="wb-alert wb-alert--soft {{ $cleanupResult['failures'] === [] ? 'wb-alert-success' : 'wb-alert-warning' }}" role="{{ $cleanupResult['failures'] === [] ? 'status' : 'alert' }}">
            <div>
                <strong>{{ $actionsText($cleanupResult['failures'] === [] ? 'completed' : 'incomplete') }}</strong>
                <p>{{ $storageText('execution_result', ['count' => number_format($cleanupResult['count']), 'bytes' => number_format($cleanupResult['bytes']), 'failures' => count($cleanupResult['failures'])]) }} ({{ $formatBytes($cleanupResult['bytes']) }})</p>
                @if ($cleanupResult['failures'] !== [])
                    <ul>
                        @foreach (collect($cleanupResult['failures'])->unique(fn ($failure) => $failure['category'].':'.$failure['code']) as $failure)
                            <li>{{ $failure['category'] === 'all' ? $actionsText('title') : $text(str_replace('-', '_', $failure['category'])) }}: {{ $actionsText('failure_'.$failure['code']) }}</li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>
    @endif
    @include('webblocks-cms::admin.partials.flash')
    @include('webblocks-cms::admin.partials.maintenance-refresh-feedback')

    @include('webblocks-cms::admin.partials.maintenance-report-status', ['report' => $maintenanceReport])
    @include('webblocks-cms::admin.partials.automation-status', ['automationStatus' => $automation['status'], 'compact' => true])
    @foreach ($overview['capacity_warnings'] ?? [] as $warning)
        <div class="wb-alert wb-alert--soft wb-alert-warning wb-mb-4"><div><div class="wb-alert-title">{{ $text('capacity_warning_title') }}</div><div>{{ $text('capacity_warning_'.$warning) }}</div></div></div>
    @endforeach

    <div class="wb-tabs" data-wb-tabs>
        <div class="wb-tabs-nav" role="tablist" aria-label="{{ $retentionText('tabs') }}">
            @foreach (['report', 'settings', 'actions'] as $tab)
                <button type="button" class="wb-tabs-btn {{ $cleanupTab === $tab ? 'is-active' : '' }}" data-wb-tab="cleanup-{{ $tab }}-panel" aria-selected="{{ $cleanupTab === $tab ? 'true' : 'false' }}" @if ($cleanupTab !== $tab) tabindex="-1" @endif>{{ $retentionText($tab.'_tab') }}</button>
            @endforeach
        </div>
        <div class="wb-tabs-panels">
            <div class="wb-tabs-panel {{ $cleanupTab === 'report' ? 'is-active' : '' }}" id="cleanup-report-panel" @if ($cleanupTab !== 'report') hidden @endif>
    @if ($overview)
    <div class="wb-card wb-mb-4">
        <div class="wb-card-header"><strong>{{ $storageText('report_title') }}</strong></div>
        <div class="wb-card-body wb-stack wb-gap-3">
            <p class="wb-text-muted">{{ $storageText('report_help', ['time' => $overview['storage_report']['measured_at']]) }}</p>
            <div class="wb-table-wrap">
                <table class="wb-table wb-table-striped">
                    <thead><tr><th scope="col">{{ $text('history_type') }}</th><th scope="col">{{ $storageText('files') }}</th><th scope="col">{{ $text('storage_size') }}</th><th scope="col">{{ $storageText('status') }}</th><th scope="col">{{ $storageText('eligible_bytes') }}</th></tr></thead>
                    <tbody>
                        @foreach ($overview['storage_report']['categories'] as $category => $measurement)
                            @php
                                $eligibleBytes = match ($category) {
                                    'backups' => $backupPreview->candidateBytes,
                                    'asset_revisions' => $overview['asset_revisions']->failures === [] ? $overview['asset_revisions']->candidateBytes : null,
                                    'media_variants' => $overview['media_variants']->failures === [] ? $overview['media_variants']->candidateBytes : null,
                                    'temporary_workspaces' => $overview['temporary_workspaces']->failures === [] ? $overview['temporary_workspaces']->candidateBytes : null,
                                    default => null,
                                };
                            @endphp
                            <tr>
                                <td>{{ $storageText($category) }}</td>
                                <td>{{ in_array($measurement['status'], ['available', 'missing', 'partial'], true) ? number_format($measurement['files']) : '—' }}</td>
                                <td>{{ in_array($measurement['status'], ['available', 'missing', 'partial'], true) ? $formatBytes($measurement['bytes']) : '—' }}</td>
                                <td>{{ $storageText($measurement['status']) }}</td>
                                <td>{{ $eligibleBytes === null ? '—' : $formatBytes($eligibleBytes) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="wb-text-sm wb-text-muted">{{ $storageText('backup_policy') }}</p>
        </div>
    </div>

    @include('webblocks-cms::admin.system.backups.retention-summary', ['plan' => $backupPreview->overview])
    <div class="wb-grid wb-grid-2 wb-gap-4 wb-mt-4">
        <div class="wb-card">
            <div class="wb-card-header"><strong>{{ $text('block_growth') }}</strong></div>
            <div class="wb-card-body wb-stack wb-gap-2">
                <div class="wb-table-wrap">
                    <table class="wb-table wb-table-sm wb-table-striped wb-table-break" aria-label="{{ $text('block_growth') }}">
                        <tbody>
                            <tr><th scope="row" class="wb-table-key">{{ $text('live_blocks') }}</th><td>{{ number_format($overview['block_storage']['live_count']) }}</td></tr>
                            <tr><th scope="row" class="wb-table-key">{{ $text('highest_block_id') }}</th><td>{{ number_format($overview['block_storage']['highest_id']) }}</td></tr>
                        </tbody>
                    </table>
                </div>
                <p class="wb-text-sm wb-text-muted">{{ $text('block_growth_help', ['count' => number_format($overview['block_storage']['id_gap'])]) }}</p>
            </div>
        </div>
        <div class="wb-card">
            <div class="wb-card-header"><strong>{{ $text('media_storage') }}</strong></div>
            <div class="wb-card-body wb-stack wb-gap-2">
                <div class="wb-table-wrap">
                    <table class="wb-table wb-table-sm wb-table-striped wb-table-break" aria-label="{{ $text('media_storage') }}">
                        <tbody>
                            <tr><th scope="row" class="wb-table-key">{{ $text('media_originals') }}</th><td>{{ number_format($overview['media_storage']['items']) }} · {{ $formatBytes($overview['media_storage']['original_bytes']) }}</td></tr>
                            <tr><th scope="row" class="wb-table-key">{{ $text('media_generated') }}</th><td>{{ number_format($overview['media_storage']['variant_files']) }} · {{ $formatBytes($overview['media_storage']['variant_bytes']) }}</td></tr>
                        </tbody>
                    </table>
                </div>
                @if (($overview['media_storage']['variant_measurement_status'] ?? 'available') !== 'available')
                    <p class="wb-text-sm wb-text-muted">{{ $storageText('partial') }}</p>
                @endif
                <p class="wb-text-sm wb-text-muted">{{ $text('media_storage_help') }}</p>
            </div>
        </div>
    </div>

    <div class="wb-card wb-mt-4">
        <div class="wb-card-header"><strong>{{ $text('site_growth') }}</strong></div>
        <div class="wb-card-body">
            <div class="wb-table-wrap">
                <table class="wb-table wb-table-striped">
                    <thead><tr><th>{{ $text('site') }}</th><th>{{ $text('pages') }}</th><th>{{ $text('live_blocks') }}</th><th>{{ $text('page_revisions') }}</th><th>{{ $text('shared_slot_revisions') }}</th><th>{{ $text('storage_size') }}</th></tr></thead>
                    <tbody>
                        @foreach ($overview['site_growth'] as $site)
                            <tr>
                                <td><strong>{{ $site['name'] }}</strong><br><span class="wb-text-sm wb-text-muted">{{ $site['handle'] }}</span></td>
                                <td>{{ number_format($site['pages']) }}</td>
                                <td>{{ number_format($site['blocks']) }}</td>
                                <td>{{ number_format($site['page_revisions']) }}</td>
                                <td>{{ number_format($site['shared_slot_revisions']) }}</td>
                                <td>{{ $formatBytes($site['page_revision_bytes'] + $site['shared_slot_revision_bytes']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="wb-card wb-mt-4">
        <div class="wb-card-header"><strong>{{ $text('retained_history') }}</strong></div>
        <div class="wb-card-body">
            <div class="wb-table-wrap">
                <table class="wb-table wb-table-striped">
                    <thead>
                        <tr>
                            <th scope="col">{{ $text('history_type') }}</th>
                            <th scope="col">{{ $text('item_count') }}</th>
                            <th scope="col">{{ $text('storage_size') }}</th>
                            <th scope="col" class="wb-table-actions">{{ $text('actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>{{ $text('page_revisions') }}<div class="wb-text-sm wb-text-muted">{{ $text('policy_managed') }}</div></td>
                            <td>{{ number_format($overview['page_revisions']) }}</td>
                            <td>{{ $formatBytes($overview['page_revision_bytes']) }}</td>
                            <td class="wb-table-actions">
                                <div class="wb-action-group">
                                    <a href="{{ route('admin.system.cleanup.index', ['tab' => 'settings']) }}#cleanup-page-revisions-policy" class="wb-action-btn wb-action-btn-edit" data-wb-tooltip="{{ $storageText('configure_policy', ['category' => $text('page_revisions')]) }}" aria-label="{{ $storageText('configure_policy', ['category' => $text('page_revisions')]) }}"><i class="wb-icon wb-icon-settings" aria-hidden="true"></i></a>
                                </div>
                            </td>
                        </tr>
                        <tr>
                            <td>{{ $text('shared_slot_revisions') }}<div class="wb-text-sm wb-text-muted">{{ $text('policy_managed') }}</div></td>
                            <td>{{ number_format($overview['shared_slot_revisions']) }}</td>
                            <td>{{ $formatBytes($overview['shared_slot_revision_bytes']) }}</td>
                            <td class="wb-table-actions">
                                <div class="wb-action-group">
                                    <a href="{{ route('admin.system.cleanup.index', ['tab' => 'settings']) }}#cleanup-shared-slot-revisions-policy" class="wb-action-btn wb-action-btn-edit" data-wb-tooltip="{{ $storageText('configure_policy', ['category' => $text('shared_slot_revisions')]) }}" aria-label="{{ $storageText('configure_policy', ['category' => $text('shared_slot_revisions')]) }}"><i class="wb-icon wb-icon-settings" aria-hidden="true"></i></a>
                                </div>
                            </td>
                        </tr>
                        <tr>
                            <td>{{ $text('transfer_packages') }}</td>
                            <td>{{ number_format($overview['transfer_packages']) }}</td>
                            <td>—</td>
                            <td class="wb-table-actions">
                                <div class="wb-action-group">
                                    <a class="wb-action-btn wb-action-btn-view" href="{{ route('admin.site-transfers.exports.index') }}" data-wb-tooltip="{{ $storageText('manage_transfers') }}" aria-label="{{ $storageText('manage_transfers') }}"><i class="wb-icon wb-icon-eye" aria-hidden="true"></i></a>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
        <div class="wb-card-footer wb-text-sm wb-text-muted">{{ $storageText('history_help') }}</div>
    </div>
            @else
                @include('webblocks-cms::admin.partials.cleanup-report-unavailable', ['refreshCleanupTab' => 'report'])
            @endif
            </div>
            <div class="wb-tabs-panel {{ $cleanupTab === 'settings' ? 'is-active' : '' }}" id="cleanup-settings-panel" @if ($cleanupTab !== 'settings') hidden @endif>
    <form method="POST" action="{{ route('admin.system.cleanup.update') }}" class="wb-card wb-stack wb-gap-0">
        @csrf
        @method('PUT')
        <input type="hidden" name="_cleanup_tab" value="settings">
        <div class="wb-card-header"><strong>{{ $text('retention_policy') }}</strong></div>
        <div class="wb-card-body wb-stack wb-gap-4">
            <section class="wb-stack wb-gap-3" role="group" aria-labelledby="cleanup-automatic-title">
                <h3 class="wb-m-0 wb-text-base wb-font-semibold" id="cleanup-automatic-title">{{ $storageText('automatic_title') }}</h3>
                <p class="wb-text-muted">{{ $storageText('automatic_help') }}</p>
                <p>{{ trans('webblocks-cms::maintenance_workspace.policy_help', [], $adminLocale) }}</p>
                @unless ($automation['ready'])
                    <div class="wb-alert wb-alert--soft wb-alert-warning"><div>{{ $storageText('schema_missing') }}</div></div>
                @endunless
                <p><a class="wb-link" href="{{ route('admin.jobs.index', ['tab' => 'automation']) }}">{{ $translator->get('maintenance_workspace.activity', $adminLocale) }}</a></p>
                <div class="wb-table-wrap">
                    <table class="wb-table wb-table-striped wb-cms-policy-table" aria-labelledby="cleanup-automatic-title">
                        <thead><tr><th scope="col">{{ $tableText('category') }}</th><th scope="col">{{ $tableText('enabled') }}</th><th scope="col">{{ $tableText('schedule') }}</th></tr></thead>
                        <tbody>
                            <tr>
                                <th scope="row" class="wb-table-key">{{ $text('backups') }}</th>
                                <td><span class="wb-cms-policy-label" aria-hidden="true">{{ $tableText('enabled') }}</span><input type="hidden" name="backup_cleanup_enabled" value="0"><label class="wb-check"><input name="backup_cleanup_enabled" type="checkbox" value="1" @checked(old('backup_cleanup_enabled', $settings['enabled']))><span class="wb-sr-only">{{ $text('automatic_backup_cleanup') }}</span></label></td>
                                <td><span class="wb-cms-policy-label" aria-hidden="true">{{ $tableText('schedule') }}</span>{{ $scheduleTime('backups-cleanup') }}</td>
                            </tr>
                            @foreach ($automation['enabled'] as $category => $enabled)
                                <tr>
                                    <th scope="row" class="wb-table-key">{{ $text(str_replace('-', '_', $category)) }}</th>
                                    <td><span class="wb-cms-policy-label" aria-hidden="true">{{ $tableText('enabled') }}</span><input type="hidden" name="automatic[{{ $category }}]" value="0"><label class="wb-check"><input name="automatic[{{ $category }}]" type="checkbox" value="1" @checked(old('automatic.'.$category, $enabled)) @disabled(! $automation['ready'])><span class="wb-sr-only">{{ $text(str_replace('-', '_', $category)) }}</span></label></td>
                                    <td><span class="wb-cms-policy-label" aria-hidden="true">{{ $tableText('schedule') }}</span>{{ $scheduleTime('cleanup-'.$category) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
            <p class="wb-text-sm wb-text-muted" id="cleanup-retention-help">{{ $storageText('retention_help') }}</p>
            <section class="wb-stack wb-gap-3" role="group" aria-labelledby="cleanup-backups-title" id="cleanup-backups-policy" tabindex="-1" aria-describedby="cleanup-retention-help">
                <h3 class="wb-m-0 wb-text-base wb-font-semibold" id="cleanup-backups-title">{{ $text('backups') }}</h3>
                <div class="wb-table-wrap">
                    <table class="wb-table wb-table-striped wb-cms-policy-table" aria-labelledby="cleanup-backups-title">
                        <thead><tr><th scope="col">{{ $tableText('category') }}</th><th scope="col">{{ $tableText('retention') }}</th><th scope="col">{{ $tableText('minimum') }}</th></tr></thead>
                        <tbody>
                            @foreach ($backupPolicyRows as $kind => [$ageField, $countField])
                                <tr>
                                    <th scope="row" class="wb-table-key">{{ $tableText($kind) }}
                                        @if ($kind === 'manual')
                                            <div class="wb-mt-2"><input type="hidden" name="manual_enabled" value="0"><label class="wb-check"><input name="manual_enabled" type="checkbox" value="1" @checked(old('manual_enabled', $settings['manual_enabled']))><span class="wb-text-sm">{{ $retentionText('manual_enabled') }}</span></label></div>
                                        @endif
                                    </th>
                                    <td><span class="wb-cms-policy-label" aria-hidden="true">{{ $tableText('retention') }}</span><div class="wb-cms-policy-cell">@include('webblocks-cms::admin.partials.cleanup-policy-input', ['field' => $ageField])<span>{{ $tableText('days') }}</span></div></td>
                                    <td><span class="wb-cms-policy-label" aria-hidden="true">{{ $tableText('minimum') }}</span>@include('webblocks-cms::admin.partials.cleanup-policy-input', ['field' => $countField])</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="wb-field wb-stack-2 wb-cms-policy-budget"><label for="cleanup_budget_gb">{{ $retentionText('budget_gb') }}</label><input class="wb-input" id="cleanup_budget_gb" name="budget_gb" type="number" min="0.01" max="10240" step="0.01" value="{{ old('budget_gb', $settings['budget_gb'] ?: '') }}" aria-describedby="cleanup-budget-help"></div>
                <p class="wb-text-sm wb-text-muted" id="cleanup-budget-help">{{ $retentionText('budget_help') }}</p>
            </section>
            <section class="wb-stack wb-gap-3" role="group" aria-labelledby="cleanup-history-title">
                <h3 class="wb-m-0 wb-text-base wb-font-semibold" id="cleanup-history-title">{{ $tableText('history_title') }}</h3>
                <div class="wb-table-wrap">
                    <table class="wb-table wb-table-striped wb-cms-policy-table" aria-labelledby="cleanup-history-title" aria-describedby="cleanup-retention-help">
                        <thead><tr><th scope="col">{{ $tableText('category') }}</th><th scope="col">{{ $tableText('retention') }}</th><th scope="col">{{ $tableText('minimum') }}</th></tr></thead>
                        <tbody>
                            @foreach ($policyGroups as $category => $fields)
                                @continue(in_array($category, ['backups', 'page-revisions', 'shared-slot-revisions'], true))
                                @php($fieldNames = array_keys($fields))
                                <tr id="cleanup-{{ $category }}-policy" tabindex="-1" aria-describedby="cleanup-retention-help">
                                    <th scope="row" id="cleanup-{{ $category }}-title">{{ $text(str_replace('-', '_', $category)) }}</th>
                                    <td><span class="wb-cms-policy-label" aria-hidden="true">{{ $tableText('retention') }}</span><div class="wb-cms-policy-cell">@include('webblocks-cms::admin.partials.cleanup-policy-input', ['field' => [$fieldNames[0], ...$fields[$fieldNames[0]]]])<span>{{ $tableText($category === 'temporary-workspaces' ? 'hours' : 'days') }}</span></div></td>
                                    <td><span class="wb-cms-policy-label" aria-hidden="true">{{ $tableText('minimum') }}</span>@if (isset($fieldNames[1])) @include('webblocks-cms::admin.partials.cleanup-policy-input', ['field' => [$fieldNames[1], ...$fields[$fieldNames[1]]]]) @else <span>—</span> @endif</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p id="revision-policy-help">{{ $translator->get('revision-storage.mode_help', $adminLocale) }}</p>
                <div class="wb-table-wrap"><table class="wb-table wb-table-striped" aria-describedby="revision-policy-help"><thead><tr><th scope="col">{{ $tableText('category') }}</th><th scope="col">{{ $translator->get('revision-storage.mode', $adminLocale) }}</th><th scope="col">{{ $translator->get('revision-storage.limit_column', $adminLocale) }}</th><th scope="col">{{ $tableText('retention') }}</th></tr></thead><tbody>
                    @foreach (['page' => ['page-revisions', 'page_revision_mode', 'page_revision_days', 'keep_latest_page_revisions'], 'shared_slot' => ['shared-slot-revisions', 'shared_slot_revision_mode', 'shared_slot_revision_days', 'keep_latest_shared_slot_revisions']] as $kind => [$category, $modeField, $daysField, $limitField])
                        @php($countMode = $settings[$modeField] === \WebBlocks\Cms\Support\Revisions\RevisionRetention::COUNT)
                        <tr id="cleanup-{{ $category }}-policy" tabindex="-1" aria-describedby="revision-policy-help"><th scope="row" id="cleanup-{{ $category }}-title">{{ $text(str_replace('-', '_', $category)) }}</th>
                            <td><label class="wb-sr-only" for="cleanup_{{ $modeField }}">{{ $translator->get('revision-storage.mode', $adminLocale) }}: {{ $text(str_replace('-', '_', $category)) }}</label><select class="wb-select" id="cleanup_{{ $modeField }}" name="{{ $modeField }}">@unless ($countMode)<option value="legacy_age_and_floor" @selected(old($modeField, $settings[$modeField]) === 'legacy_age_and_floor')>{{ $translator->get('revision-storage.mode_legacy', $adminLocale) }}</option>@endunless<option value="count_limit" @selected(old($modeField, $settings[$modeField]) === 'count_limit')>{{ $translator->get('revision-storage.mode_count', $adminLocale) }}</option></select></td>
                            <td>@include('webblocks-cms::admin.partials.cleanup-policy-input', ['field' => [$limitField, $translator->get('revision-storage.'.($kind === 'page' ? 'page_limit' : 'shared_limit'), $adminLocale), $settings[$limitField], 1000]])</td>
                            <td>@if ($countMode)<input type="hidden" name="{{ $daysField }}" value="{{ $settings[$daysField] }}">—@else @include('webblocks-cms::admin.partials.cleanup-policy-input', ['field' => [$daysField, $text($daysField), $settings[$daysField], 3650]]) {{ $tableText('days') }}@endif</td>
                        </tr>
                    @endforeach
                </tbody></table></div>
                <p><a class="wb-link" href="{{ route('admin.revision-maintenance.index') }}">{{ $translator->get('revision-storage.manage', $adminLocale) }}</a></p>
            </section>
        </div>
        <div class="wb-card-footer"><button class="wb-btn wb-btn--solid wb-btn--primary" type="submit" data-wb-action-label="{{ __('webblocks-cms::modal-submit.saving') }}">{{ $text('save') }}</button></div>
    </form>

            </div>
            <div class="wb-tabs-panel {{ $cleanupTab === 'actions' ? 'is-active' : '' }}" id="cleanup-actions-panel" @if ($cleanupTab !== 'actions') hidden @endif>
    <section class="wb-card wb-mt-4" aria-labelledby="cleanup-actions-title">
        <div class="wb-card-header"><h2 id="cleanup-actions-title" class="wb-card-title">{{ $actionsText('title') }}</h2></div>
        <div class="wb-card-body wb-stack wb-gap-3">
            <p class="wb-text-muted">{{ $actionsText('remaining_help') }}</p>
            <p><a class="wb-link" href="{{ route('admin.revision-maintenance.index') }}">{{ $translator->get('revision-storage.manage', $adminLocale) }}</a></p>
            @if (! $allPreviewsAvailable)
                <div class="wb-alert wb-alert--soft wb-alert-warning" role="status"><div>{{ $translator->get(! $overview ? 'maintenance_reports.cleanup_actions_unavailable' : (! $previewAvailable ? 'maintenance_reports.cleanup_preview_stale' : 'storage.preview_unavailable'), $adminLocale) }}</div></div>
                @include('webblocks-cms::admin.partials.maintenance-refresh-form', ['refreshCleanupTab' => 'actions'])
            @endif
            @if ($cards)
                <div class="wb-table-wrap">
                    <table class="wb-table wb-cms-cleanup-table" aria-labelledby="cleanup-actions-title">
                        <thead><tr><th scope="col">{{ $actionsText('category') }}</th><th scope="col" class="wb-text-end">{{ $actionsText('eligible_items') }}</th><th scope="col" class="wb-text-end">{{ $actionsText('reclaimable_space') }}</th></tr></thead>
                        <tbody>
                            @foreach ($cards as $category => $card)
                                @php($rowAvailable = $previewAvailable && $card['result']->failures === [])
                                <tr data-cleanup-category="{{ $category }}">
                                    <th scope="row">{{ $card['title'] }}</th>
                                    <td class="wb-text-end">{{ $rowAvailable ? number_format($card['count']) : $storageText('unavailable') }}</td>
                                    <td class="wb-text-end">{{ $rowAvailable ? $formatBytes($card['bytes']) : '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot><tr><th scope="row">{{ $actionsText('total') }}</th><td class="wb-text-end">{{ $allPreviewsAvailable ? number_format($totalEligibleCount) : $storageText('unavailable') }}</td><td class="wb-text-end">{{ $allPreviewsAvailable ? $formatBytes($totalEligibleBytes) : '—' }}</td></tr></tfoot>
                    </table>
                </div>
            @endif
        </div>
        <div class="wb-card-footer wb-flex wb-items-center wb-justify-between wb-gap-3 wb-flex-wrap">
            <p class="wb-text-sm wb-text-muted">{{ $allPreviewsAvailable && $totalEligibleCount === 0 ? $storageText('nothing_to_clean') : $actionsText('protection_help') }}</p>
            <button type="button" class="wb-btn wb-btn--solid wb-btn--danger" @if ($allPreviewsAvailable && $totalEligibleCount > 0) data-wb-toggle="modal" data-wb-target="#cleanup-all-modal" @else disabled @endif>{{ $text('clean_now') }}</button>
        </div>
    </section>

            </div>
        </div>
    </div>
@endsection

@push('overlays')
    @if ($allPreviewsAvailable && $totalEligibleCount > 0)
        @component('webblocks-cms::admin.partials.destructive-confirmation-modal', [
            'id' => 'cleanup-all-modal', 'title' => $actionsText('confirm_title'), 'description' => $actionsText('confirm_help'),
            'pendingOperation' => 'cleaning',
            'action' => route('admin.system.cleanup.run', 'all'), 'method' => 'POST', 'submitLabel' => $text('clean_now'),
        ])
            <p>{{ $text('eligible', ['count' => number_format($totalEligibleCount), 'size' => $formatBytes($totalEligibleBytes)]) }}</p>
            <p>{{ $actionsText('protection_help') }}</p>
        @endcomponent
    @endif
@endpush
