{{--
  The fleet-standard System Updates screen (design v3, owner-approved).
  ONE card, TWO states (up to date / update available); the card body reads
  preflight → state → release notes → Update history (a collapsed accordion at
  its foot, rendered only when runs exist); run logs open in wb-modal via the
  eye action.
  Pressing "Update to X" submits directly (no confirm) and shows a progress
  modal that polls the indicator route until the app answers again.
  WebBlocks UI classes only; CMS-owned $adminText i18n.

  Contract (SystemUpdateController@index / InternalAdminRenderController):
    'report'    => SystemUpdateInspector::report()
    'runs'      => SystemUpdateRunRetention::retainedRuns()
    'checkedAt' => Carbon instance of the last update check
    'preflight' => $report['checks'] (pass|fail entries with badge_class)
--}}
@php
  use WebBlocks\Cms\Support\System\Updates\SystemUpdateRunOutputSanitizer;
  use WebBlocks\Cms\Support\Translations\AdminLocaleResolver;
  use WebBlocks\Cms\Support\Translations\CmsTranslator;

  $adminLocale = app(AdminLocaleResolver::class)->locale();
  $adminTranslator = app(CmsTranslator::class);
  $adminText = static fn (string $key, array $replace = []) => $adminTranslator->admin($key, $adminLocale, $replace);
@endphp

@extends('webblocks-cms::layouts.admin', ['title' => $adminText('updates.title'), 'heading' => $adminText('updates.title')])

@section('content')
    <p><a class="wb-link" href="{{ route('admin.system.installation.show') }}">{{ __('webblocks-cms::installation.title') }}</a></p>

  @php
    $check = $report['version'] ?? [];
    $installedVersion = $report['installed_version'] ?? ($check['installed_version'] ?? '');
    $runs = $runs ?? collect();
    $preflight = collect($preflight ?? ($report['checks'] ?? []));
    $failingChecks = $preflight->filter(fn ($item) => ($item['status'] ?? '') !== 'pass' && ($item['key'] ?? '') !== 'update_chain_schema')->values();
    $canUpdate = ($report['can_update'] ?? false) === true;
    $state = (string) ($check['state'] ?? 'unknown');
    $latestVersion = $check['latest_version'] ?? null;
    if ((bool) config('webblocks-updates.chains.enabled', true)) {
      $latestVersion = $check['release']['update_path']['latest_version'] ?? $latestVersion;
    }
    $updateAvailable = $state === 'update_available' && ! empty($latestVersion);
    $localNewer = $state === 'up_to_date'
      && is_string($latestVersion) && $latestVersion !== ''
      && version_compare((string) $installedVersion, $latestVersion, '>');
    $stateKey = $localNewer ? 'local_newer' : $state;
    $stateLabel = $adminTranslator->admin('updates.states.'.$stateKey, $adminLocale);
    $stateLabel = $stateLabel === 'admin.updates.states.'.$stateKey ? (string) ($check['label'] ?? $stateKey) : $stateLabel;
    $stateMessage = $adminTranslator->admin('updates.messages.'.$stateKey, $adminLocale);
    $stateMessage = $stateMessage === 'admin.updates.messages.'.$stateKey ? (string) ($check['message'] ?? '') : $stateMessage;
    $calloutTone = $updateAvailable
      ? 'wb-callout-info'
      : (in_array($stateKey, ['up_to_date', 'local_newer'], true) ? 'wb-callout-success' : 'wb-callout-warning');
    $changelog = $check['release']['changelog_entries'] ?? [];
    $currentNotes = $check['release']['release_details'] ?? null;
    $checkedAtText = ($checkedAt ?? null) instanceof \DateTimeInterface ? $checkedAt->format('Y-m-d H:i') : null;
    $sanitizer = app(SystemUpdateRunOutputSanitizer::class);
    $trackedOperation = ($updateProgress['terminal'] ?? true) === false
      && in_array($updateProgress['state'] ?? '', ['queued', 'running', 'interrupted'], true)
      ? ($updateProgress['operation_id'] ?? null) : null;
    $canTrackUpdate = $canUpdate || auth()->user()?->can('access-system');
  @endphp

  @include('webblocks-cms::admin.partials.page-header', [
    'title' => $adminText('updates.title'),
    'description' => $adminText('updates.description'),
  ])

  <div class="wb-stack wb-stack-4" data-webblocks-updates-flash>
    @include('webblocks-cms::admin.partials.flash')
  </div>
  @if ($completedVersion ?? null)
    <div class="wb-alert wb-alert--soft wb-alert-success wb-mb-4" role="status">
      {{ $adminText('update_chain.complete', ['version' => $completedVersion]) }}
    </div>
  @endif
  @if ($canTrackUpdate)
    <div class="wb-alert wb-alert--soft wb-alert-info wb-mb-4" data-pc-update-result hidden>
      <p role="status" aria-atomic="true" data-pc-update-result-text></p>
    </div>
  @endif

  <section class="wb-card">
    <div class="wb-card-header wb-cluster wb-cluster-between">
      <h2 class="wb-card-title">{{ $adminText('updates.title') }}</h2>
      <a href="{{ route('admin.system.updates.check') }}" data-wb-action-link data-wb-action-label="{{ $adminTranslator->get('modal-submit.checking', $adminLocale) }}" class="wb-btn wb-btn--outline wb-btn--neutral">{{ $adminText('updates.check_button') }}</a>
    </div>

    <div class="wb-card-body wb-stack wb-stack-4">
      @if (is_array($checkResult ?? null))
        <div class="wb-alert wb-alert--soft wb-alert-{{ in_array($checkResult['tone'] ?? '', ['info', 'success', 'warning', 'danger'], true) ? $checkResult['tone'] : 'info' }}" role="status" data-wb-update-check-result>{{ $checkResult['message'] }}</div>
      @endif
      @include('webblocks-cms::admin.system.partials.update-attention')
      @include('webblocks-cms::admin.system.partials.update-schema')
      <p class="wb-text-sm wb-text-muted">{{ $adminText('update_cli.composer_notice') }}</p>
      <p class="wb-text-sm wb-text-muted">{{ __('webblocks-cms::dependency_security.privacy', [], $adminLocale) }}</p>
      @if ($failingChecks->isNotEmpty())
        <div class="wb-callout wb-callout-warning wb-stack wb-stack-2" data-webblocks-updates-preflight>
          <strong class="wb-callout-title">{{ $adminText('updates.preflight_title') }}</strong>
          <span class="wb-text-sm">{{ $adminText('updates.preflight_help') }}</span>
          <div class="wb-table-wrap">
            <table class="wb-table wb-table-sm wb-table-break" aria-label="{{ $adminText('updates.preflight_title') }}">
              <thead>
                <tr>
                  <th scope="col">{{ $adminTranslator->admin('record_tables.check', $adminLocale) }}</th>
                  <th scope="col">{{ $adminTranslator->admin('common.status', $adminLocale) }}</th>
                  <th scope="col">{{ $adminTranslator->admin('record_tables.details', $adminLocale) }}</th>
                </tr>
              </thead>
              <tbody>
                @foreach ($failingChecks as $failingCheck)
                  <tr>
                    <th scope="row">{{ $failingCheck['label'] ?? '' }}</th>
                    <td><span class="wb-status-pill {{ $failingCheck['badge_class'] ?? 'wb-status-danger' }}">{{ $failingCheck['status'] ?? 'fail' }}</span></td>
                    <td>{{ $failingCheck['message'] ?? '' }}</td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>
        </div>
      @endif

      @if ($updateAvailable)
        <div class="wb-callout {{ $calloutTone }} wb-cluster wb-cluster-4 wb-cluster-between">
          <div class="wb-cluster wb-cluster-4">
            <span class="wb-avatar wb-avatar-lg wb-avatar-info" aria-hidden="true">
              <i class="wb-icon wb-icon-lg wb-icon-arrow-up-circle" aria-hidden="true"></i>
            </span>
            <div class="wb-stack wb-stack-2">
              <div class="wb-stack wb-stack-1">
                <strong class="wb-callout-title">{{ $stateLabel }}</strong>
                <span class="wb-text-sm wb-text-muted">{{ $adminText('updates.available_help') }}</span>
              </div>
              <h3>{{ $installedVersion ?: '—' }} → {{ $latestVersion }}</h3>
            </div>
          </div>
          <div class="wb-stack wb-stack-2">
            @includeWhen($canTrackUpdate, 'webblocks-cms::admin.system.partials.update-status-button')
            @if ($canUpdate && ! $trackedOperation)
              <form id="wb-system-update" method="POST" action="{{ route('admin.system.updates.store') }}" data-pc-update-form data-wb-action-feedback="off">
                @csrf
                <button type="submit" class="wb-btn wb-btn--solid wb-btn--primary" data-wb-update-submit data-update-title="{{ $adminText('updates.progress_title', ['version' => $latestVersion]) }}">
                  {{ $adminText('updates.update_button', ['version' => $latestVersion ?? ($version['current_version'] ?? '')]) }}
                </button>
              </form>
            @endif
            @if (($unfinishedUpdates ?? collect())->isNotEmpty())
              <p class="wb-text-sm">{{ __('webblocks-cms::update_recovery.blocked') }}</p>
            @endif
            <span class="wb-text-xs wb-text-muted">{{ $adminText('updates.backup_note') }}</span>
            <span class="wb-text-xs wb-text-muted">
              {{ $adminText('updates.server_backup_advisory') }}
              <a href="{{ route('admin.system.backups.index') }}" class="wb-link">{{ $adminText('updates.server_backup_advisory_link') }}</a>
            </span>
          </div>
        </div>

        @if (! empty($changelog))
          <div class="wb-stack wb-stack-2">
            <h3 class="wb-card-title">{{ $adminText('updates.whats_new', ['version' => $installedVersion]) }}</h3>
            <div class="wb-accordion" data-wb-accordion>
              @foreach ($changelog as $entry)
                @php
                  $hasBody = ! empty($entry['groups']) || ! empty($entry['fallback_notes']);
                  $open = $loop->first && $hasBody;
                @endphp
                @if ($hasBody)
                <details class="wb-accordion-item" @if ($open) open @endif>
                    <summary class="wb-accordion-trigger">
                      <span class="wb-cluster wb-cluster-2">
                        <strong>{{ $entry['version'] }}</strong>
                        @if (! empty($entry['summary']))
                          <span class="wb-text-sm wb-text-muted">{{ $entry['summary'] }}</span>
                        @endif
                      </span>
                    </summary>
                    <div class="wb-accordion-body">
                    <div id="wb-release-{{ $loop->iteration }}">
                      <div class="wb-stack wb-stack-2">
                        @foreach (($entry['groups'] ?? []) as $group)
                          <h4 class="wb-text-sm"><strong>{{ $group['label'] }}</strong></h4>
                          <ul class="wb-marker-list wb-text-sm">
                            @foreach ($group['items'] as $item)
                              <li>{{ $item }}</li>
                            @endforeach
                          </ul>
                        @endforeach
                        @foreach (($entry['fallback_notes'] ?? []) as $note)
                          <p class="wb-text-sm">{{ $note }}</p>
                        @endforeach
                      </div>
                    </div>
                  </div>
                  </details>
                  @else
                    {{-- Version-only entry: a plain padded row, not a clickable trigger. --}}
                    <div class="wb-list-item wb-cluster wb-cluster-2">
                      <strong>{{ $entry['version'] }}</strong>
                      @if (! empty($entry['summary']))
                        <span class="wb-text-sm wb-text-muted">{{ $entry['summary'] }}</span>
                      @endif
                    </div>
                  @endif
              @endforeach
            </div>
          </div>
        @elseif (! empty($check['release']['changelog']))
          <p class="wb-text-sm">{{ $check['release']['changelog'] }}</p>
        @endif
      @else
        @php
          $stateIcon = $calloutTone === 'wb-callout-success' ? 'wb-icon-check' : 'wb-icon-triangle-alert';
          $avatarTone = $calloutTone === 'wb-callout-success' ? 'wb-avatar-success' : 'wb-avatar-warning';
        @endphp
        <div class="wb-callout {{ $calloutTone }}">
          <div class="wb-cluster wb-cluster-4">
            <span class="wb-avatar wb-avatar-lg {{ $avatarTone }}" aria-hidden="true">
              <i class="wb-icon wb-icon-lg {{ $stateIcon }}" aria-hidden="true"></i>
            </span>
            <div class="wb-stack wb-stack-1">
              <strong class="wb-callout-title">{{ $stateLabel }}</strong>
              <span class="wb-text-sm wb-text-muted">{{ $stateMessage }}</span>
              <span class="wb-text-sm wb-text-muted">
                {{ $adminText('updates.installed_version') }} <strong>{{ $installedVersion ?: '—' }}</strong>@if ($checkedAtText) · {{ $adminText('updates.last_checked') }} <strong>{{ $checkedAtText }}</strong>@endif
              </span>
            </div>
          </div>
        </div>

        @includeWhen($canTrackUpdate, 'webblocks-cms::admin.system.partials.update-status-button')

        @if (! empty($check['error_message']))
          <div class="wb-callout wb-callout-warning">
            <div class="wb-stack wb-stack-1">
              <strong class="wb-callout-title">{{ $adminText('updates.server_detail') }}</strong>
              <span class="wb-text-sm">{{ $state === 'client_disabled' ? $stateMessage : $check['error_message'] }}</span>
            </div>
          </div>
        @endif

        @if (! empty($currentNotes['has_notes']) && (! empty($currentNotes['groups']) || ! empty($currentNotes['summary'])))
          <div class="wb-accordion" data-wb-accordion>
            <details class="wb-accordion-item">
              <summary class="wb-accordion-trigger">
                <span>{{ $adminText('updates.whats_in_this', ['version' => $installedVersion]) }}</span>
              </summary>
              <div class="wb-accordion-body">
              <div id="wb-current-notes">
                <div class="wb-stack wb-stack-2">
                  @if (! empty($currentNotes['summary']))
                    <p class="wb-text-sm">{{ $currentNotes['summary'] }}</p>
                  @endif
                  @foreach (($currentNotes['groups'] ?? []) as $group)
                    <h4 class="wb-text-sm"><strong>{{ $group['label'] }}</strong></h4>
                    <ul class="wb-marker-list wb-text-sm">
                      @foreach ($group['items'] as $item)
                        <li>{{ $item }}</li>
                      @endforeach
                    </ul>
                  @endforeach
                </div>
              </div>
            </div>
            </details>
          </div>
        @endif
      @endif

      @include('webblocks-cms::admin.system.partials.dependency-security')

      @if ($runs->isNotEmpty())
        <div class="wb-accordion" data-wb-accordion>
          <details class="wb-accordion-item">
            <summary class="wb-accordion-trigger">
              <span>{{ $adminText('updates.history_title') }} ({{ $runs->count() }})</span>
            </summary>
            <div class="wb-accordion-body">
            <div id="wb-update-history">
              <div>
                @include('webblocks-cms::admin.partials.date-timezone')
                <div class="wb-table-wrap wb-mt-3">
                  <table class="wb-table">
                    <thead>
                      <tr>
                        <th>{{ $adminText('updates.history.from') }}</th>
                        <th>{{ $adminText('updates.history.to') }}</th>
                        <th>{{ $adminText('updates.history.status') }}</th>
                        <th>{{ $adminText('updates.duration') }}</th>
                        <th>{{ __('webblocks-cms::dates.started') }}</th>
                        <th>{{ __('webblocks-cms::dates.finished') }}</th>
                        <th class="wb-table-actions">{{ $adminText('updates.history.actions') }}</th>
                      </tr>
                    </thead>
                    <tbody>
                      @foreach ($runs as $run)
                        <tr>
                          <td><strong>{{ $run->from_version ?: '—' }}</strong>@if ($run->operation_kind === 'dependencies')<div class="wb-text-sm">{{ __('webblocks-cms::dependency_security.title') }}</div>@endif</td>
                          <td><strong>{{ $run->to_version ?: '—' }}</strong></td>
                          @php
                            $needsReview = in_array($run->status, ['pending', 'running'], true)
                              && app(\WebBlocks\Cms\Support\System\Updates\SystemUpdateLiveness::class)->inspect($run)['state'] !== 'active';
                          @endphp
                          <td><span class="wb-status-pill {{ $run->statusBadgeClass() }}">{{ $needsReview ? __('webblocks-cms::update_recovery.attention') : ($run->operation_kind === 'dependencies' && $run->status === 'restored' ? __('webblocks-cms::dependency_security.status.restored') : $adminText('updates.statuses.'.$run->status)) }}</span></td>
                          <td class="wb-text-sm">{{ $run->durationLabel() }}</td>
                          <td class="wb-text-sm">@include('webblocks-cms::admin.partials.date-time', ['dateValue' => $run->started_at, 'dateSeconds' => true, 'dateMissing' => 'not_started'])</td>
                          <td class="wb-text-sm">@include('webblocks-cms::admin.partials.date-time', ['dateValue' => $run->finished_at, 'dateSeconds' => true, 'dateMissing' => 'not_finished'])</td>
                          <td class="wb-table-actions">
                            <div class="wb-action-group">
                              @if ($run->output)
                                <button type="button" class="wb-action-btn" data-wb-toggle="modal" data-wb-target="#wb-run-log-{{ $run->id }}" data-wb-tooltip="{{ $adminText('updates.view_log') }}" aria-label="{{ $adminText('updates.view_log') }}">
                                  <i class="wb-icon wb-icon-eye" aria-hidden="true"></i>
                                </button>
                              @endif
                              <a class="wb-action-btn" href="{{ route('admin.system.diagnostics.index', ['run_id' => $run->id]) }}" data-wb-tooltip="{{ $adminTranslator->get('diagnostics.title', $adminLocale) }}" aria-label="{{ $adminTranslator->get('diagnostics.title', $adminLocale) }}"><i class="wb-icon wb-icon-file-text" aria-hidden="true"></i></a>
                            </div>
                          </td>
                        </tr>
                      @endforeach
                    </tbody>
                  </table>
                </div>
              </div>
            </div>
          </div>
          </details>
        </div>
      @endif
    </div>
  </section>

  {{-- Run logs for the history rows above; modals live outside the card. --}}
  @foreach ($runs as $run)
    @if ($run->output)
      <div id="wb-run-log-{{ $run->id }}" class="wb-modal wb-modal-lg" role="dialog" aria-modal="true" aria-labelledby="wb-run-log-{{ $run->id }}-title">
        <div class="wb-modal-dialog">
          <div class="wb-modal-header">
            <div>
              <h3 class="wb-modal-title" id="wb-run-log-{{ $run->id }}-title">{{ $adminText('updates.log_title') }}</h3>
              <p class="wb-card-description">@if ($run->operation_kind === 'dependencies'){{ __('webblocks-cms::dependency_security.title') }} · @endif{{ $run->from_version ?: '—' }} → {{ $run->to_version ?: '—' }} · {{ $run->operation_kind === 'dependencies' && $run->status === 'restored' ? __('webblocks-cms::dependency_security.status.restored') : $adminText('updates.statuses.'.$run->status) }}</p>
            </div>
            <button type="button" class="wb-icon-btn wb-modal-close wb-ms-auto" data-wb-dismiss="modal" aria-label="{{ $adminText('updates.close') }}">
              <i class="wb-icon wb-icon-x" aria-hidden="true"></i>
            </button>
          </div>
          <div class="wb-modal-body">
            <p>{{ $sanitizer->sanitize($run->summary) }}</p>
            <pre class="wb-cms-update-log wb-text-xs" dir="ltr">{{ $sanitizer->sanitize($run->output, 20000) }}</pre>
          </div>
        </div>
      </div>
    @endif
  @endforeach

  @php
    $modalVersion = ($trackedOperation ? ($updateProgress['target_version'] ?? null) : null)
      ?? $latestVersion ?? ($version['current_version'] ?? '');
    $healthRoute = route('admin.system.updates.indicator');
  @endphp
@if ($canTrackUpdate)
    <div id="pc-update-progress" data-pc-update-modal class="wb-modal wb-modal-lg" role="dialog" aria-modal="true" aria-labelledby="pc-update-progress-title">
        <div class="wb-modal-dialog" id="pc-update-progress-dialog">
            <div class="wb-modal-header">
                <h3 class="wb-modal-title" id="pc-update-progress-title" data-pc-update-title="{{ $trackedOperation && ($updateProgress['operation_kind'] ?? '') === 'dependencies' ? __('webblocks-cms::dependency_security.title', [], $adminLocale) : $adminText('updates.progress_title', ['version' => '__version__']) }}">{{ $trackedOperation && ($updateProgress['operation_kind'] ?? '') === 'dependencies' ? __('webblocks-cms::dependency_security.title', [], $adminLocale) : $adminText('updates.progress_title', ['version' => $modalVersion]) }}</h3>
                <button type="button" class="wb-btn wb-btn--outline wb-btn--neutral" data-pc-update-hide>{{ $adminText('updates.hide_progress') }}</button>
            </div>
            <div class="wb-modal-body wb-stack wb-stack-3">
                <p data-update-chain hidden class="wb-text-sm wb-text-muted" role="status"></p>
                <div data-update-loading class="wb-stack wb-stack-3">
                    <strong data-update-stage id="pc-update-progress-stage" role="status" aria-live="polite" aria-atomic="true">{{ __('publisher-client::updates.progress.running') }}</strong>
                    <div class="wb-progress-bar wb-progress-bar-indeterminate" role="progressbar" aria-labelledby="pc-update-progress-stage">
                        <div class="wb-progress-bar-fill"></div>
                    </div>
                    <p data-update-running-help class="wb-text-sm wb-text-muted">{{ $adminText('updates.keep_open') }}</p>
                </div>
                <p class="wb-text-sm wb-text-muted">{{ __('publisher-client::updates.elapsed') }}: <span data-update-elapsed role="timer" aria-live="off">0:00</span></p>
                <p data-update-message hidden role="status" aria-live="polite">{{ __('publisher-client::updates.progress.running') }}</p>
            </div>
            <div class="wb-modal-footer" data-update-footer hidden>
                <a href="{{ $healthRoute ?? '' }}" data-update-recheck class="wb-btn wb-btn--outline wb-btn--neutral" hidden>{{ __('publisher-client::updates.progress.recheck') }}</a>
                <a href="{{ route('admin.system.updates.index') }}" data-update-return class="wb-btn wb-btn--outline wb-btn--neutral" hidden>{{ __('publisher-client::updates.progress.return') }}</a>
            </div>
        </div>
    </div>
    <button type="button" hidden id="pc-update-progress-open"
            data-wb-toggle="modal" data-wb-target="#pc-update-progress"
            data-active-operation="{{ $trackedOperation }}"
            data-pc-admission="server" data-pc-max-wait-seconds="21600" data-pc-health-url="{{ $healthRoute ?? '' }}"
            data-pc-active-url="{{ route('admin.system.updates.indicator', ['active' => 1]) }}"
            data-pc-refresh-on-success
            data-progress-unknown="{{ __('publisher-client::updates.progress.unknown') }}"
            data-progress-interrupted="{{ __('publisher-client::updates.progress.interrupted') }}"
            data-progress-auth="{{ __('publisher-client::updates.progress.auth') }}"
            data-progress-unreachable="{{ __('publisher-client::updates.progress.unreachable') }}"
            data-progress-reconnecting="{{ $adminText('updates.reconnecting') }}"
            data-progress-running="{{ __('publisher-client::updates.progress.running') }}"
            data-progress-complete="{{ __('publisher-client::updates.progress.complete') }}"
            data-progress-failed="{{ __('publisher-client::updates.progress.failed') }}"
            data-progress-step-interrupted="{{ __('publisher-client::updates.progress.step_interrupted') }}"
            data-progress-step-running="{{ __('publisher-client::updates.progress.step_running') }}"
            data-pc-waiting-label="{{ __('publisher-client::updates.waiting_body') }}"
            data-pc-error-label="{{ __('publisher-client::updates.update_failed_generic') }}"
            aria-hidden="true" tabindex="-1"></button>

@endif

@endsection

@if ($canTrackUpdate)
@push('admin-scripts')
  <script src="{{ asset('cms/js/admin/dependency-security.js') }}?v={{ \WebBlocks\Cms\Support\WebBlocks::VERSION }}" defer></script>
  <script src="{{ \WebBlocks\Cms\Support\Updates\Client\Updates\ProgressAssets::url() }}?v={{ \WebBlocks\Cms\Support\WebBlocks::VERSION }}" defer></script>
@endpush
@endif
