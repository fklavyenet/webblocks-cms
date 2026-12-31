@php
    use WebBlocks\Cms\Support\System\SystemSettings;
    use WebBlocks\Cms\Support\Translations\AdminLocaleResolver;
    use WebBlocks\Cms\Support\Translations\CmsTranslator;

    $adminLocale = app(AdminLocaleResolver::class)->locale();
    $adminTranslator = app(CmsTranslator::class);
    $adminText = static fn (string $key, array $replace = []) => $adminTranslator->admin($key, $adminLocale, $replace);
    $systemText = static fn (string $key, array $replace = []) => $adminTranslator->admin('system_settings.'.$key, $adminLocale, $replace);
    $installationText = static fn (string $key) => $adminTranslator->get('installation.'.$key, $adminLocale);
    $systemTabs = [
        'general' => $systemText('general'),
        'project' => $systemText('project_identity'),
        'appearance' => $systemText('panel_appearance'),
        ...($mediaLimits !== null ? ['media' => $adminText('media_index.limits_title')] : []),
        'mail' => $systemText('mail'),
        'privacy' => $systemText('privacy'),
        'security' => $systemText('security'),
        ...($canManageAntispam ? ['antispam' => __('webblocks-cms::antispam.title')] : []),
        ...($canManageLogFormat ? ['logging' => $systemText('logging')] : []),
        'mcp' => __('webblocks-cms::mcp.title'),
        'runtime' => $systemText('runtime_information'),
    ];
    $systemTab = old('section', request()->query('tab', 'general'));
    if (in_array($systemTab, ['mail_mode', 'mail_custom'], true)) {
        $systemTab = 'mail';
    }

    if ($errors->has('recipient_email')) {
        $systemTab = 'mail';
    } elseif ($errors->hasAny([...array_keys($securityDefinitions), 'mode', 'code', 'current_password', 'role_ids', 'require_super_admin'])) {
        $systemTab = 'security';
    }

    if (! is_string($systemTab) || ! array_key_exists($systemTab, $systemTabs)) {
        $systemTab = 'general';
    }
@endphp

@extends('webblocks-cms::layouts.admin', ['title' => $systemText('title'), 'heading' => $systemText('title')])

@section('content')
    @include('webblocks-cms::admin.partials.page-header', [
        'title' => $systemText('title'),
        'description' => $systemText('description'),
    ])

    @include('webblocks-cms::admin.partials.flash')

    @if (session('two_factor_requirement_removed'))
        <div class="wb-alert wb-alert--soft wb-alert-info wb-stack-2" role="status">
            <p>{{ __('webblocks-cms::two-factor.policy_removed_notice') }}</p>
            <a class="wb-link" href="{{ route('webblocks.two-factor.show') }}">{{ __('webblocks-cms::two-factor.manage') }}</a>
        </div>
    @endif

    <div class="wb-card">
        <div class="wb-card-header"><strong>{{ $systemText('settings') }}</strong></div>

        <div class="wb-card-body">
            <div class="wb-tabs" data-wb-tabs>
                <div class="wb-tabs-nav" role="tablist" aria-label="{{ $systemText('sections') }}">
                    @foreach ($systemTabs as $tabKey => $tabLabel)
                        <button
                            type="button"
                            class="wb-tabs-btn {{ $systemTab === $tabKey ? 'is-active' : '' }}"
                            data-wb-tab="system-settings-{{ $tabKey }}-panel"
                            aria-selected="{{ $systemTab === $tabKey ? 'true' : 'false' }}"
                            @if ($systemTab !== $tabKey) tabindex="-1" @endif
                        >{{ $tabLabel }}</button>
                    @endforeach
                </div>

                <div class="wb-tabs-panels">
                    <div class="wb-tabs-panel {{ $systemTab === 'general' ? 'is-active' : '' }}" id="system-settings-general-panel">
        <div class="wb-card wb-card-muted">
            <form method="POST" action="{{ route('admin.system.settings.update') }}" class="wb-stack wb-gap-0">
                @csrf
                @method('PUT')
                <input type="hidden" name="section" value="general">

                <div class="wb-card-header"><strong>{{ $systemText('general') }}</strong></div>

                <div class="wb-card-body wb-grid wb-grid-2 wb-gap-4">
                    <div class="wb-stack-2 wb-field">
                        <label for="settings_default_locale">{{ $systemText('default_locale') }}</label>
                        <select id="settings_default_locale" name="default_locale" class="wb-select" required>
                            @foreach ($localeOptions as $code => $label)
                                <option value="{{ $code }}" @selected($settings['default_locale'] === $code)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="wb-stack-2 wb-field">
                        <label for="settings_timezone">{{ $systemText('timezone') }}</label>
                        <select id="settings_timezone" name="timezone" class="wb-select" required>
                            @foreach ($timezoneOptions as $timezone => $label)
                                <option value="{{ $timezone }}" @selected($settings['timezone'] === $timezone)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="wb-stack-2 wb-field">
                        <label for="settings_admin_listing_per_page">{{ $systemText('admin_listing_per_page') }}</label>
                        <input
                            id="settings_admin_listing_per_page"
                            name="admin_listing_per_page"
                            type="number"
                            class="wb-input"
                            min="1"
                            max="100"
                            step="1"
                            required
                            value="{{ $settings['admin_listing_per_page'] }}"
                        >
                        <div class="wb-text-sm wb-text-muted">{{ $systemText('admin_listing_per_page_help') }}</div>
                    </div>

                </div>

                <div class="wb-card-footer">
                    <x-webblocks-cms::admin.form-actions :cancel-url="route('admin.system.settings.edit')" :submit-label="$systemText('save_changes')" />
                </div>
            </form>
        </div>

        </div>

                    <div class="wb-tabs-panel {{ $systemTab === 'project' ? 'is-active' : '' }}" id="system-settings-project-panel">
        <div class="wb-card wb-card-muted">
            <form method="POST" action="{{ route('admin.system.settings.update') }}" class="wb-stack wb-gap-0">
                @csrf
                @method('PUT')
                <input type="hidden" name="section" value="project">

                <div class="wb-card-header"><strong>{{ $systemText('project_identity') }}</strong></div>

                <div class="wb-card-body wb-stack wb-gap-3">
                    <div class="wb-text-sm wb-text-muted">
                        {{ $systemText('project_identity_help') }}
                    </div>

                    <div class="wb-grid wb-grid-2 wb-gap-4">
                        <div class="wb-stack-2 wb-field">
                            <label for="settings_project_name">{{ $systemText('project_name') }}</label>
                            <input id="settings_project_name" name="project_name" type="text" class="wb-input" maxlength="255" value="{{ $settings['project_name'] }}">
                            <div class="wb-text-sm wb-text-muted">{{ $systemText('project_name_help') }}</div>
                        </div>

                        <div class="wb-stack-2 wb-field">
                            <label for="settings_project_tagline">{{ $systemText('project_tagline') }}</label>
                            <input id="settings_project_tagline" name="project_tagline" type="text" class="wb-input" maxlength="255" value="{{ $settings['project_tagline'] }}">
                            <div class="wb-text-sm wb-text-muted">{{ $systemText('project_tagline_help') }}</div>
                        </div>
                    </div>

                    <div class="wb-text-sm wb-text-muted">
                        {{ $systemText('project_identity_scope') }}
                    </div>
                </div>

                <div class="wb-card-footer">
                    <x-webblocks-cms::admin.form-actions :cancel-url="route('admin.system.settings.edit')" :submit-label="$systemText('save_changes')" />
                </div>
            </form>
        </div>

        </div>

                    <div class="wb-tabs-panel {{ $systemTab === 'appearance' ? 'is-active' : '' }}" id="system-settings-appearance-panel">
                        @include('webblocks-cms::admin.system.partials.panel-appearance')
                    </div>

                    @if ($mediaLimits !== null)
                    <div class="wb-tabs-panel {{ $systemTab === 'media' ? 'is-active' : '' }}" id="system-settings-media-panel">
                        @include('webblocks-cms::admin.system.partials.media-limits')
                    </div>
                    @endif
                    <div class="wb-tabs-panel {{ $systemTab === 'mail' ? 'is-active' : '' }}" id="system-settings-mail-panel">
        <div class="wb-card wb-card-muted">
            <div class="wb-card-header wb-cluster wb-cluster-between wb-cluster-2 wb-flex-wrap">
                <h2 class="wb-card-title">{{ $systemText('mail') }}</h2>
                <div class="wb-cluster wb-cluster-2">
                    <button type="button" class="wb-btn wb-btn--outline wb-btn--neutral" data-wb-toggle="modal" data-wb-target="#settings-mail-diagnostics-modal" aria-haspopup="dialog">{{ $systemText('diagnostics') }}</button>
                    <button type="button" class="wb-btn wb-btn--outline wb-btn--neutral" data-wb-toggle="modal" data-wb-target="#settings-mail-test-modal" aria-haspopup="dialog">{{ $systemText('send_test_email') }}</button>
                </div>
            </div>

            @include('webblocks-cms::admin.system.partials.mail-settings')

            @php
                $mailDiagnosticItems = [
                    ['label' => $systemText('mode'), 'value' => __($mailDiagnostics['mode'] === SystemSettings::CMS_MAIL_MODE_CUSTOM
                        ? 'webblocks-cms::admin-feedback.panel_copy.mail_mode_custom'
                        : 'webblocks-cms::admin-feedback.panel_copy.mail_mode_environment')],
                    ['label' => $systemText('mailer'), 'value' => $mailDiagnostics['mailer']],
                    ['label' => $systemText('host'), 'value' => $mailDiagnostics['host'] ?: $systemText('not_configured')],
                    ['label' => $systemText('port'), 'value' => $mailDiagnostics['port'] ?: $systemText('not_configured')],
                    ['label' => $systemText('encryption'), 'value' => $mailDiagnostics['encryption'] ?: $systemText('none')],
                    ['label' => $systemText('username_configured'), 'value' => $mailDiagnostics['username_configured'] ? $systemText('yes') : $systemText('no')],
                    ['label' => $systemText('password_configured'), 'value' => $mailDiagnostics['password_configured'] ? $systemText('yes') : $systemText('no')],
                    ['label' => $systemText('from_address'), 'value' => $mailDiagnostics['from_address'] ?: $systemText('not_configured'), 'mailto' => filled($mailDiagnostics['from_address'])],
                    ['label' => $systemText('from_name'), 'value' => $mailDiagnostics['from_name'] ?: $systemText('not_configured')],
                    ['label' => $systemText('config_cached'), 'value' => $mailDiagnostics['config_cached'] ? $systemText('yes') : $systemText('no')],
                    ['label' => $systemText('environment'), 'value' => $mailDiagnostics['environment']],
                    ['label' => $systemText('status'), 'value' => __($mailDiagnostics['ready']
                        ? 'webblocks-cms::admin-feedback.panel_copy.mail_status_ready'
                        : 'webblocks-cms::admin-feedback.panel_copy.mail_status_incomplete')],
                ];
            @endphp

        </div>

            @if ($canManageVerificationEmail)
                @include('webblocks-cms::admin.system.partials.verification-email')
            @endif
        </div>

                    <div class="wb-tabs-panel {{ $systemTab === 'privacy' ? 'is-active' : '' }}" id="system-settings-privacy-panel">
        <div class="wb-card wb-card-muted">
            <div class="wb-card-header"><strong>{{ $systemText('privacy') }}</strong></div>
            <div class="wb-card-body wb-stack-3">
                <p>{{ $adminTranslator->get('consent.site_settings_help', $adminLocale) }}</p>
                <a class="wb-btn wb-btn--solid wb-btn--primary" href="{{ route('admin.consent.settings') }}">{{ $adminTranslator->get('consent.menu', $adminLocale) }}</a>
            </div>
        </div>

        </div>

                    <div class="wb-tabs-panel {{ $systemTab === 'security' ? 'is-active' : '' }}" id="system-settings-security-panel">
                        <div class="wb-row wb-items-start">
                            @if ($twoFactorAvailable ?? false)
                                <div class="wb-col-xl-5">
                                    @include('webblocks-cms::admin.system.partials.two-factor-policy')
                                </div>
                            @endif
                            <div class="{{ ($twoFactorAvailable ?? false) ? 'wb-col-xl-7' : 'wb-col-12' }}">
                                <form method="POST" action="{{ route('admin.system.settings.security.update') }}" class="wb-card wb-card-muted wb-stack wb-gap-0">
                                    @csrf
                                    @method('PUT')
                                    <input type="hidden" name="section" value="security">
                                    <div class="wb-card-header"><strong>{{ $systemText('security') }}</strong></div>
                                    <div class="wb-card-body wb-stack wb-gap-4">
                                        <p class="wb-text-sm wb-text-muted">{{ $systemText('security_help') }}</p>
                                        <p class="wb-text-sm wb-text-muted">{{ $systemText($securityHasOverrides ? 'security_custom_active' : 'security_defaults_active') }}</p>
                                        @foreach ([
                                            'pages' => ['pages_per_minute', 'pages_per_hour'],
                                            'search' => ['search_per_minute', 'search_per_hour'],
                                            'api' => ['api_per_minute', 'api_ip_per_minute'],
                                            'query' => ['search_max_characters', 'search_max_words'],
                                        ] as $securityGroup => $securityFields)
                                            <section class="wb-stack wb-gap-3" role="group" aria-labelledby="settings-security-{{ $securityGroup }}-title">
                                                <h3 class="wb-m-0 wb-text-base wb-font-semibold" id="settings-security-{{ $securityGroup }}-title">{{ $systemText('security_group_'.$securityGroup) }}</h3>
                                                <div class="wb-grid wb-grid-2 wb-gap-4">
                                                    @foreach ($securityFields as $securityField)
                                                        <div class="wb-stack-2 wb-field">
                                                            <label for="settings_security_{{ $securityField }}">{{ $systemText('security_'.$securityField) }}</label>
                                                            <input id="settings_security_{{ $securityField }}" name="{{ $securityField }}" type="number" class="wb-input" min="1" max="{{ $securityDefinitions[$securityField]['max'] }}" step="1" required value="{{ is_scalar($securityValue = old($securityField, $securityLimits[$securityField])) ? $securityValue : $securityLimits[$securityField] }}">
                                                        </div>
                                                    @endforeach
                                                </div>
                                            </section>
                                        @endforeach
                                        <p class="wb-text-sm wb-text-muted">{{ $systemText('security_positive_help') }}</p>
                                    </div>
                                    <div class="wb-card-footer wb-cluster wb-cluster-between wb-cluster-2 wb-flex-wrap">
                                        <button type="submit" data-wb-action-label="{{ __('webblocks-cms::modal-submit.saving') }}" name="mode" value="custom" class="wb-btn wb-btn--solid wb-btn--primary">{{ $systemText('save_changes') }}</button>
                                        <button type="submit" data-wb-action-label="{{ __('webblocks-cms::modal-submit.resetting') }}" name="mode" value="defaults" formnovalidate class="wb-btn wb-btn--outline wb-btn--neutral">{{ $systemText('security_restore_defaults') }}</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>

                    @if ($canManageAntispam)
                    <div class="wb-tabs-panel {{ $systemTab === 'antispam' ? 'is-active' : '' }}" id="system-settings-antispam-panel">
                        @include('webblocks-cms::admin.system.partials.antispam')
                    </div>
                    @endif
                    @if($canManageLogFormat)
                    <div class="wb-tabs-panel {{ $systemTab === 'logging' ? 'is-active' : '' }}" id="system-settings-logging-panel">
                        <form method="POST" action="{{ route('admin.system.settings.update') }}" class="wb-card wb-card-muted">
                            @csrf
                            @method('PUT')
                            <input type="hidden" name="section" value="logging">
                            <div class="wb-card-header"><h2 class="wb-card-title">{{ $systemText('logging') }}</h2></div>
                            <div class="wb-card-body wb-stack-4">
                                <div class="wb-field">
                                    <label class="wb-label" for="settings-log-format">{{ $systemText('log_format') }}</label>
                                    <select class="wb-select" id="settings-log-format" name="log_format" aria-describedby="settings-log-help" required>
                                        @if($settings['log_format'] === null)<option value="" selected disabled>{{ $systemText('logging_unset') }}</option>@endif
                                        <option value="compact" @selected($settings['log_format'] === 'compact')>{{ $systemText('logging_compact') }}</option>
                                        <option value="full" @selected($settings['log_format'] === 'full')>{{ $systemText('logging_full') }}</option>
                                    </select>
                                    @error('log_format')<p class="wb-field-error">{{ $message }}</p>@enderror
                                </div>
                                <p class="wb-field-hint" id="settings-log-help">{{ $systemText('logging_help') }}</p>
                            </div>
                            <div class="wb-card-footer"><button class="wb-btn wb-btn--solid wb-btn--primary" type="submit" data-wb-action-label="{{ __('webblocks-cms::modal-submit.saving') }}">{{ $systemText('logging_save') }}</button></div>
                        </form>
                    </div>
                    @endif
                    <div class="wb-tabs-panel {{ $systemTab === 'mcp' ? 'is-active' : '' }}" id="system-settings-mcp-panel">
                        @include('webblocks-cms::admin.system.partials.mcp-settings')
                    </div>
                    <div class="wb-tabs-panel {{ $systemTab === 'runtime' ? 'is-active' : '' }}" id="system-settings-runtime-panel">
        <div class="wb-card wb-card-muted">
            <div class="wb-card-header"><strong>{{ $systemText('runtime_information') }}</strong></div>

            <div class="wb-card-body wb-stack wb-gap-3">
                <div class="wb-table-wrap">
                    <table class="wb-table wb-table-sm wb-table-striped wb-table-break wb-cms-detail-table" aria-label="{{ $systemText('runtime_information') }}">
                        <tbody>
                            <tr>
                                <th scope="row" class="wb-table-key wb-table-wrap-text">
                                    {{ $installationText('installation_id') }}
                                    <span class="wb-block wb-text-sm wb-text-muted">{{ $installationText('identity_help') }}</span>
                                </th>
                                <td class="wb-table-wrap-text">
                                    <div class="wb-cluster wb-action-feedback">
                                        <bdi dir="ltr" id="installation-uuid">{{ $installationId ?? $installationText('not_recorded') }}</bdi>
                                        @if ($installationId)
                                            <button class="wb-btn wb-btn-sm wb-btn--outline wb-btn--neutral" type="button" data-wb-copy data-wb-target="#installation-uuid" data-wb-action-feedback="adjacent" data-wb-copy-status="#installation-copy-status" data-wb-copy-success="{{ $installationText('copied') }}" data-wb-copy-error="{{ $installationText('copy_failed') }}">{{ $installationText('copy') }}</button>
                                            <span class="wb-action-result" id="installation-copy-status" role="status" aria-live="polite"></span>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">
                                    {{ $systemText('application_version') }}
                                    <span class="wb-block wb-text-sm wb-text-muted">{{ $systemText('application_version_help') }}</span>
                                </th>
                                <td>
                                    <span>{{ $installedVersionDisplay }}</span>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">
                                    {{ $systemText('environment') }}
                                    <span class="wb-block wb-text-sm wb-text-muted">{{ $systemText('environment_help') }}</span>
                                </th>
                                <td>
                                    <span>{{ $environment }}</span>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">
                                    {{ $systemText('config_cached') }}
                                    <span class="wb-block wb-text-sm wb-text-muted">{{ $systemText('config_cached_help') }}</span>
                                </th>
                                <td>
                                    <span>{{ $mailDiagnostics['config_cached'] ? $systemText('yes') : $systemText('no') }}</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('overlays')
    <div class="wb-modal wb-modal-lg" id="settings-mail-diagnostics-modal" role="dialog" aria-modal="true" aria-labelledby="settings-mail-diagnostics-title">
        <div class="wb-modal-dialog">
            <div class="wb-modal-header">
                <h2 class="wb-modal-title" id="settings-mail-diagnostics-title">{{ $systemText('diagnostics') }}</h2>
                <button type="button" class="wb-modal-close" data-wb-dismiss="modal" aria-label="{{ $adminText('common.close') }}"><i class="wb-icon wb-icon-x" aria-hidden="true"></i></button>
            </div>
            <div class="wb-modal-body wb-stack wb-gap-4" data-wb-mail-diagnostics>
                <div class="wb-table-wrap" data-wb-mail-diagnostics-table>
                    <table class="wb-table wb-table-striped">
                        <thead>
                            <tr>
                                <th scope="col">{{ $systemText('setting') }}</th>
                                <th scope="col">{{ $systemText('value') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($mailDiagnosticItems as $item)
                                <tr data-wb-mail-diagnostic-item>
                                    <th scope="row" class="wb-table-key wb-text-muted" data-wb-mail-diagnostic-label>{{ $item['label'] }}</th>
                                    <td class="wb-admin-break-anywhere" data-wb-mail-diagnostic-value>
                                        @if (($item['mailto'] ?? false) && $item['value'] !== $systemText('not_configured'))
                                            <a href="mailto:{{ $item['value'] }}">{{ $item['value'] }}</a>
                                        @else
                                            {{ $item['value'] }}
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="wb-text-sm wb-text-muted">{{ $systemText('secret_values_hidden') }}</div>
            </div>
            <div class="wb-modal-footer">
                <button type="button" class="wb-btn wb-btn--outline wb-btn--neutral" data-wb-dismiss="modal">{{ $adminText('common.close') }}</button>
            </div>
        </div>
    </div>

    <div class="wb-modal" id="settings-mail-test-modal" role="dialog" aria-modal="true" aria-labelledby="settings-mail-test-title" @if ($errors->has('recipient_email')) data-wb-admin-autoload-overlay @endif>
        <div class="wb-modal-dialog">
            <form method="POST" action="{{ route('admin.system.settings.mail.test') }}" data-wb-action-progress="false" data-wb-action-label="{{ __('webblocks-cms::modal-submit.sending') }}">
                @csrf
                <div class="wb-modal-header">
                    <h2 class="wb-modal-title" id="settings-mail-test-title">{{ $systemText('send_test_email') }}</h2>
                    <button type="button" class="wb-modal-close" data-wb-dismiss="modal" aria-label="{{ $adminText('common.close') }}"><i class="wb-icon wb-icon-x" aria-hidden="true"></i></button>
                </div>
                <div class="wb-modal-body">
                    <div class="wb-stack-2 wb-field">
                        <label for="settings_mail_test_recipient_email">{{ $systemText('recipient_email') }}</label>
                        <input id="settings_mail_test_recipient_email" name="recipient_email" type="email" class="wb-input" maxlength="255" required value="{{ old('recipient_email') }}" @error('recipient_email') aria-invalid="true" aria-describedby="settings_mail_test_recipient_email_error" @enderror dir="ltr">
                        @error('recipient_email')
                            <div id="settings_mail_test_recipient_email_error" class="wb-field-error">{{ $message }}</div>
                        @enderror
                    </div>
                </div>
                <div class="wb-modal-footer wb-flex wb-items-center wb-gap-3 wb-flex-wrap">
                    <button type="submit" class="wb-btn wb-btn--solid wb-btn--primary" data-wb-action-label="{{ __('webblocks-cms::modal-submit.sending') }}">{{ $systemText('send_test_email_button') }}</button>
                    <button type="button" class="wb-btn wb-btn--outline wb-btn--neutral" data-wb-dismiss="modal">{{ $adminText('common.cancel') }}</button>
                </div>
            </form>
        </div>
    </div>
@endpush
