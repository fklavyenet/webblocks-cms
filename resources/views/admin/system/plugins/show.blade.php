@php
    use WebBlocks\Cms\Support\Admin\AdminScreenTitle as ScreenTitle;

    use WebBlocks\Cms\Support\Translations\AdminLocaleResolver;
    use WebBlocks\Cms\Support\Translations\CmsTranslator;

    $adminLocale = app(AdminLocaleResolver::class)->locale();
    $adminTranslator = app(CmsTranslator::class);
    $adminText = static fn (string $key, array $replace = []) => $adminTranslator->admin('system_plugins_show.'.$key, $adminLocale, $replace);
    $systemPluginsIndexText = static fn (string $key, array $replace = []) => $adminTranslator->admin('system_plugins_index.'.$key, $adminLocale, $replace);
    $statusClass = match (true) {
        $plugin['database_setup_failed'], ! $plugin['compatible'], ! $plugin['files_available'] => 'wb-status-danger',
        $plugin['enabled'] && ! $plugin['migrations_pending'] => 'wb-status-active',
        default => 'wb-status-pending',
    };
    $uninstallModalId = 'plugin-uninstall-'.$plugin['handle'];
    $updateModalId = 'plugin-update-'.$plugin['handle'];
    $screenTitle = ScreenTitle::make('plugin', $plugin['label']);
@endphp

@extends('webblocks-cms::layouts.admin', ['title' => $screenTitle, 'heading' => $screenTitle])

@section('content')
    @php(ob_start())
    <div class="wb-cluster wb-cluster-2">
        <a href="{{ route('admin.system.plugins.index') }}" class="wb-btn wb-btn--outline wb-btn--neutral">
            <i class="wb-icon wb-icon-arrow-left wb-cms-directional-icon" aria-hidden="true"></i>
            {{ $adminText('back_to_plugins') }}
        </a>

        @if ($plugin['settings_url'])
            <a class="wb-btn wb-btn--solid wb-btn--primary" href="{{ $plugin['settings_url'] }}">
                <i class="wb-icon wb-icon-settings" aria-hidden="true"></i>
                {{ $adminText('open_settings') }}
            </a>
        @endif

        @if ($plugin['can_enable'])
            <button type="button" class="wb-btn wb-btn--solid wb-btn--primary" data-wb-toggle="modal" data-wb-target="#plugin-enable-{{ $plugin['handle'] }}" aria-haspopup="dialog">
                <i class="wb-icon wb-icon-play" aria-hidden="true"></i> {{ $plugin['database_setup_failed'] ? $adminText('retry_database_update') : $adminText('enable_plugin') }}
            </button>
            @push('overlays')
                @include('webblocks-cms::admin.system.plugins.partials.state-confirmation', ['stateOperation' => 'enable'])
            @endpush
        @endif

        @if ($plugin['can_setup'] && $plugin['migrations_pending'])
            <form method="POST" action="{{ route('admin.system.plugins.setup', $plugin['handle']) }}">
                @csrf
                <button id="plugin-database-update" type="submit" class="wb-btn wb-btn--solid wb-btn--primary" data-wb-action-label="{{ __('webblocks-cms::modal-submit.updating') }}">
                    <i class="wb-icon wb-icon-settings" aria-hidden="true"></i>
                    {{ $adminText('run_plugin_migrations') }}
                </button>
            </form>
        @endif
    </div>
    @php($pageActions = ob_get_clean())

    @include('webblocks-cms::admin.partials.page-header', [
        'title' => $screenTitle,
        'description' => $plugin['description'] ?? $adminText('description'),
        'actions' => $pageActions,
    ])

    @include('webblocks-cms::admin.partials.flash')

    <div class="wb-cluster wb-cluster-4" aria-label="{{ $adminText('overview') }}">
        <span class="wb-status-pill {{ $statusClass }}">{{ $plugin['database_setup_failed'] ? $systemPluginsIndexText('database_update_failed') : ($plugin['migrations_pending'] ? $adminText('database_update_required') : $plugin['lifecycle_label']) }}</span>
        <span>{{ $adminText('version') }}: {{ $plugin['version'] ?? $adminText('not_declared') }}</span>
        @if ($plugin['can_setup'] && ! $plugin['migrations_pending'])
            <span class="wb-text-muted">{{ $adminText('migrations_up_to_date') }}</span>
        @endif
    </div>

    @if ($plugin['database_setup_failed'])
        <div class="wb-alert wb-alert--soft wb-alert-danger" role="status">{{ $adminText('database_update_failed') }}</div>
    @elseif ($plugin['migrations_pending'])
        <div class="wb-alert wb-alert--soft wb-alert-warning" role="status">
            <strong>{{ $adminText('database_update_required') }}</strong>
            <p class="wb-mb-0">{{ $adminText('database_update_help') }}</p>
        </div>
    @endif
    @if (! $plugin['compatible'])
        <div class="wb-alert wb-alert--soft wb-alert-danger" role="status">{{ $plugin['incompatibility_message'] }}</div>
    @elseif ($plugin['setup_required'] && ! $plugin['database_setup_failed'] && ! $plugin['migrations_pending'])
        <div class="wb-alert wb-alert--soft wb-alert-warning" role="status">{{ $adminText('setup_required_help') }}</div>
    @elseif (! $plugin['enabled'] && ! $plugin['database_setup_failed'])
        <p class="wb-text-muted wb-m-0">{{ $adminText('disabled_help') }}</p>
    @endif
    @foreach ($plugin['dependency_problems'] ?? [] as $problem)
        <div class="wb-alert wb-alert--soft wb-alert-warning" role="status">{{ $problem }}</div>
    @endforeach

    @if ($plugin['can_update_from_catalog'])
        <div class="wb-alert wb-alert--soft wb-alert-info" role="status">
            <div class="wb-cluster wb-cluster-between">
                <strong>{{ $systemPluginsIndexText('update_available', ['version' => $plugin['catalog_update']['version']]) }}</strong>
                <button type="button" class="wb-btn wb-btn--solid wb-btn--primary" data-wb-toggle="modal" data-wb-target="#{{ $updateModalId }}" aria-haspopup="dialog">
                    <i class="wb-icon wb-icon-download" aria-hidden="true"></i>
                    {{ $systemPluginsIndexText('update_from_catalog') }}
                </button>
            </div>
        </div>
        @push('overlays')
            @include('webblocks-cms::admin.system.plugins.partials.update-confirmation')
        @endpush
    @endif

    <section class="wb-card" aria-label="{{ $adminText('overview') }}">
        <div class="wb-card-body wb-stack wb-stack-4">
            @if ($plugin['settings'])
                <section class="wb-stack wb-stack-2" aria-labelledby="plugin-settings-heading">
                    <h2 class="wb-text-base wb-m-0" id="plugin-settings-heading">{{ $adminText('settings') }}</h2>
                    <p class="wb-text-muted wb-m-0">{{ $plugin['settings']['description'] ?? $adminText('settings_surface_declared') }}</p>
                </section>
            @endif

            @if (($plugin['optional_dependency_problems'] ?? []) !== [])
                <section class="wb-stack wb-stack-2" aria-labelledby="plugin-optional-integrations-heading">
                    <h2 class="wb-text-base wb-m-0" id="plugin-optional-integrations-heading">{{ $adminText('optional_integrations') }}</h2>
                    @foreach ($plugin['optional_dependency_problems'] as $problem)
                        <p class="wb-m-0">{{ $problem }}</p>
                    @endforeach
                    <p class="wb-text-sm wb-text-muted wb-m-0">{{ $adminText('optional_integration_help') }}</p>
                </section>
            @endif

            <div class="wb-accordion wb-accordion-flush">
                <details class="wb-accordion-item" id="plugin-technical-details">
                    <summary class="wb-accordion-trigger">{{ $adminText('technical_details') }}</summary>
                    <div class="wb-accordion-body">
                        <div class="wb-stack wb-stack-4">
                            <div class="wb-table-wrap">
                                <table class="wb-table wb-table-break" aria-label="{{ $adminText('technical_details') }}">
                                    <tbody>
                                    <tr><th scope="row" class="wb-table-key">{{ $adminText('handle') }}</th><td><code dir="ltr">{{ $plugin['handle'] }}</code></td></tr>
                                    <tr><th scope="row" class="wb-table-key">{{ __('webblocks-cms::admin.extensions_ui.installation_type') }}</th><td>{{ $plugin['manual_upload'] ? __('webblocks-cms::admin.extensions_ui.cms_managed_package') : $plugin['source'] }}</td></tr>
                                    <tr><th scope="row" class="wb-table-key">{{ $adminText('provider') }}</th><td>{{ $plugin['provider'] ?? $adminText('not_declared') }}</td></tr>
                                    <tr><th scope="row" class="wb-table-key">{{ $adminText('required_cms') }}</th><td>{{ $plugin['required_cms_version'] ?? $adminText('not_declared') }}</td></tr>
                                    @if (($plugin['requires'] ?? []) !== [])
                                        <tr><th scope="row" class="wb-table-key">{{ $adminText('requires') }}</th><td>
                                            @foreach ($plugin['requires'] as $requirement => $constraint)
                                                <div><code dir="ltr">{{ $requirement }}</code> {{ $constraint }}</div>
                                            @endforeach
                                        </td></tr>
                                    @endif
                                    <tr><th scope="row" class="wb-table-key">{{ $adminText('settings_namespace') }}</th><td><code dir="ltr">{{ $plugin['settings_namespace'] }}</code></td></tr>
                                    <tr><th scope="row" class="wb-table-key">{{ $adminText('database_prefix') }}</th><td><code dir="ltr">{{ $plugin['database_prefix'] }}</code></td></tr>
                                    <tr><th scope="row" class="wb-table-key">{{ $adminText('route_namespace') }}</th><td><code dir="ltr">{{ $plugin['route_name_prefix'] }}</code></td></tr>
                                    <tr><th scope="row" class="wb-table-key">{{ $adminText('install_path') }}</th><td>{{ $plugin['install_path'] ?? $adminText('not_installed_manual') }}</td></tr>
                                    @if ($plugin['settings'])
                                        <tr><th scope="row" class="wb-table-key">{{ $adminText('route_label') }}</th><td><code dir="ltr">{{ $plugin['settings_route'] ?? $adminText('available_after_enabling') }}</code></td></tr>
                                    @endif
                                    </tbody>
                                </table>
                            </div>

                            @foreach (['required', 'optional'] as $kind)
                                @if (($plugin['dependencies'][$kind] ?? []) !== [])
                                    <section class="wb-stack wb-stack-2" aria-labelledby="plugin-dependencies-{{ $kind }}">
                                        <h3 class="wb-text-sm wb-m-0" id="plugin-dependencies-{{ $kind }}">{{ __('webblocks-cms::admin.plugin_dependencies.'.$kind) }}</h3>
                                        <div class="wb-table-wrap">
                                            <table class="wb-table wb-table-break" aria-labelledby="plugin-dependencies-{{ $kind }}">
                                                <tbody>
                                                @foreach ($plugin['dependencies'][$kind] as $handle => $constraint)
                                                    <tr><th scope="row" class="wb-table-key"><code dir="ltr">{{ $handle }}</code></th><td>{{ $constraint }}</td></tr>
                                                @endforeach
                                                </tbody>
                                            </table>
                                        </div>
                                    </section>
                                @endif
                            @endforeach
                            @if (($plugin['dependents'] ?? []) !== [])
                                <p class="wb-m-0">{{ __('webblocks-cms::admin.plugin_dependencies.dependents') }}: {{ implode(', ', $plugin['dependents']) }}</p>
                            @endif

                            <section class="wb-stack wb-stack-2" aria-labelledby="plugin-capabilities-heading">
                                <h3 class="wb-text-sm wb-m-0" id="plugin-capabilities-heading">{{ $adminText('capabilities') }}</h3>
                                <div class="wb-table-wrap">
                                    <table class="wb-table wb-table-break" aria-labelledby="plugin-capabilities-heading">
                                        <tbody>
                                        <tr><th scope="row" class="wb-table-key">{{ $adminText('routes') }}</th><td>{{ $plugin['enabled'] ? $plugin['admin_routes_count'] : $adminText('available_after_enabling') }}</td></tr>
                                        <tr><th scope="row" class="wb-table-key">{{ $adminText('commands') }}</th><td>{{ $plugin['enabled'] ? $plugin['commands_count'] : $adminText('available_after_enabling') }}</td></tr>
                                        <tr><th scope="row" class="wb-table-key">{{ $adminText('permissions') }}</th><td>{{ $plugin['permissions_count'] }}</td></tr>
                                        <tr><th scope="row" class="wb-table-key">{{ $adminText('menu_items') }}</th><td>{{ $plugin['enabled'] ? $plugin['menu_items_count'] : $adminText('available_after_enabling') }}</td></tr>
                                        <tr><th scope="row" class="wb-table-key">{{ $adminText('settings') }}</th><td>{{ $plugin['settings'] ? ($plugin['enabled'] ? $adminText('declared') : $adminText('available_after_enabling')) : $adminText('not_declared') }}</td></tr>
                                        <tr><th scope="row" class="wb-table-key">{{ $adminText('migrations') }}</th><td>{{ $plugin['migrations_count'] ?? $adminText('manual_plugin_owned') }}</td></tr>
                                        <tr><th scope="row" class="wb-table-key">{{ $adminText('assets') }}</th><td>{{ $plugin['public_assets_count'] }}</td></tr>
                                        <tr><th scope="row" class="wb-table-key">{{ $adminText('dashboard_cards') }}</th><td>{{ $plugin['enabled'] ? $plugin['dashboard_widgets_count'] + $plugin['system_cards_count'] : $adminText('available_after_enabling') }}</td></tr>
                                        <tr><th scope="row" class="wb-table-key">{{ $adminText('blocks') }}</th><td>{{ $plugin['block_types_count'] + $plugin['block_packs_count'] }}</td></tr>
                                        </tbody>
                                    </table>
                                </div>
                            </section>
                        </div>
                    </div>
                </details>

                @if ($pluginAppearanceCard)
                    @include('webblocks-cms::admin.system.plugins.partials.appearance', ['accordion' => true])
                @endif

                @if (! empty($pluginUsage))
                    <details class="wb-accordion-item" id="plugin-usage">
                        <summary class="wb-accordion-trigger">{{ __('webblocks-cms::plugin-removal.usage') }}</summary>
                        <div class="wb-accordion-body">
                            <ul>
                                @foreach ($pluginUsage as $placement)
                                    <li>
                                        {{ $placement->site }} · {{ $placement->code ?? '—' }} · {{ $placement->type }}
                                        @if ($placement->slot)
                                            <a href="{{ route('admin.shared-slots.edit', $placement->slot) }}">{{ __('webblocks-cms::admin.shared_slots.title') }} #{{ $placement->slot }}</a>
                                        @elseif ($placement->page)
                                            <a href="{{ route('admin.pages.edit', $placement->page) }}">{{ $placement->page_type }} #{{ $placement->page }}</a>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    </details>
                @endif

                @if ($plugin['can_disable'] || $plugin['can_uninstall'])
                    <details class="wb-accordion-item" id="plugin-management">
                        <summary class="wb-accordion-trigger">{{ $adminText('manage_plugin') }}</summary>
                        <div class="wb-accordion-body">
                            <div class="wb-stack wb-stack-4">
                                @if ($plugin['can_disable'])
                                    <section class="wb-stack wb-stack-2" aria-labelledby="plugin-disable-heading">
                                        <h2 class="wb-text-base wb-m-0" id="plugin-disable-heading">{{ $adminText('disable_plugin') }}</h2>
                                        <p class="wb-m-0">{{ $adminText('disable_help') }}</p>
                                        <button type="button" class="wb-btn wb-btn--solid wb-btn--warning" data-wb-toggle="modal" data-wb-target="#plugin-disable-{{ $plugin['handle'] }}" aria-haspopup="dialog">
                                            <i class="wb-icon wb-icon-pause" aria-hidden="true"></i> {{ __('webblocks-cms::admin.system_plugins_show.disable_plugin') }}
                                        </button>
                                        @push('overlays')
                                            @include('webblocks-cms::admin.system.plugins.partials.state-confirmation', ['stateOperation' => 'disable'])
                                        @endpush
                                        </section>
                                @endif
                                @if ($plugin['can_uninstall'])
                                    <section class="wb-stack wb-stack-2" aria-labelledby="plugin-uninstall-heading">
                                        <h2 class="wb-text-base wb-m-0" id="plugin-uninstall-heading">{{ $adminText('uninstall_plugin') }}</h2>
                                        <p class="wb-m-0">{{ $adminText('uninstall_help') }}</p>
                                        @if ($plugin['enabled'])
                                            <p class="wb-text-sm wb-m-0" id="plugin-uninstall-help">{{ $adminText('disable_before_uninstall') }}</p>
                                        @endif
                                        <div class="wb-cluster">
                                            <button type="button" class="wb-btn wb-btn--solid wb-btn--danger" data-wb-toggle="modal" data-wb-target="#{{ $uninstallModalId }}" @disabled($plugin['enabled']) @if ($plugin['enabled']) aria-describedby="plugin-uninstall-help" @endif>
                                                <i class="wb-icon wb-icon-trash" aria-hidden="true"></i>
                                                {{ $adminText('uninstall_plugin') }}
                                            </button>
                                        </div>
                                    </section>
                                @endif
                            </div>
                        </div>
                    </details>
                @endif
            </div>
        </div>
    </section>

    @if ($plugin['can_uninstall'])
        @push('overlays')
            @component('webblocks-cms::admin.partials.destructive-confirmation-modal', [
                'id' => $uninstallModalId,
                'title' => $adminText('uninstall_title', ['plugin' => $plugin['label']]),
                'description' => $adminText('uninstall_description'),
                'pendingOperation' => 'uninstalling',
                'action' => route('admin.system.plugins.uninstall', $plugin['handle']),
                'method' => 'DELETE',
                'submitLabel' => $adminText('uninstall_plugin'),
                'submitAttributes' => $plugin['enabled'] ? ['disabled' => true] : [],
            ])
                @if ($plugin['enabled'])
                    <div class="wb-alert wb-alert--soft wb-alert-danger">{{ $adminText('disable_before_uninstall') }}</div>
                @else
                    <p>{{ __('webblocks-cms::plugin-removal.versions', ['versions' => implode(', ', $plugin['code_versions'] ?? [$plugin['version']])]) }}</p>
                    <div class="wb-alert wb-alert--soft wb-alert-warning">{{ __('webblocks-cms::plugin-removal.external') }}</div>
                    <p class="wb-text-sm wb-text-muted">{{ $adminText('uninstall_help') }}</p>
                @endif
            @endcomponent
        @endpush
    @endif
@endsection
