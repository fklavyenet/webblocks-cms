<!DOCTYPE html>
@php
    use WebBlocks\Cms\Support\System\SystemSettings;
    use WebBlocks\Cms\Support\Admin\DocumentationUrlResolver;
    use WebBlocks\Cms\Support\Translations\AdminLocaleResolver;
    use WebBlocks\Cms\Support\Translations\CmsTranslator;
    use WebBlocks\Cms\Support\WebBlocks;

    $adminLocale = app(AdminLocaleResolver::class)->locale();
    $adminTranslator = app(CmsTranslator::class);
    $adminText = static fn (string $key, array $replace = []) => $adminTranslator->admin($key, $adminLocale, $replace);
    $adminSlogan = $adminTranslator->get('admin-feedback.panel_copy.brand_slogan', $adminLocale);
@endphp
<html lang="{{ str_replace('_', '-', $adminLocale) }}" data-wb-cms-direction dir="{{ \WebBlocks\Cms\Support\Translations\LocaleDirection::for($adminLocale) }}">
    @php
        $resolvedAdminBrowserTitle = app(SystemSettings::class)->adminBrowserTitle($title ?? $heading ?? null);
        $adminCssPath = public_path('cms/css/admin.css');
        $publicCssPath = public_path('cms/css/public.css');
        $adminJsAssets = [
            'core' => public_path('cms/js/admin/core.js'),
            'recovery' => public_path('cms/js/admin/editor-recovery.js'),
            'preview' => public_path('cms/js/admin/editor-preview.js'),
        ];
    @endphp

    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        @include('webblocks-cms::partials.head-meta', [
            'title' => $resolvedAdminBrowserTitle,
            'brandName' => WebBlocks::name(),
            'faviconUrl' => '',
            'metaDescription' => $metaDescription ?? $adminSlogan,
        ])

        <link rel="stylesheet" href="{{ WebBlocks::uiCssUrl() }}">
        <link rel="stylesheet" href="{{ WebBlocks::iconsCssUrl() }}">
        @include('webblocks-cms::partials.direction-assets')
        @if (is_file($adminCssPath))
            <link rel="stylesheet" href="{{ asset('cms/css/admin.css') }}?v={{ filemtime($adminCssPath) }}">
        @endif
        {{-- Public theme tokens, scoped to [data-wb-public-theme-preview] so the
             Appearance preview shows the real preset colours. Nothing here
             matches admin chrome. --}}
        @if (is_file($publicCssPath))
            <link rel="stylesheet" href="{{ asset('cms/css/public.css') }}?v={{ filemtime($publicCssPath) }}">
        @endif
        @stack('styles')
        @include('webblocks-cms::partials.feedback-styles')
    </head>
        <body data-wb-action-progress="false" data-wb-action-feedback data-wb-action-label="{{ $adminTranslator->get('modal-submit.processing', $adminLocale) }}" class="wb-admin-dashboard-page" data-wb-admin-login-url="{{ route('webblocks.auth.login') }}">
        <a class="wb-cms-skip-link wb-btn wb-btn-primary" href="#wb-cms-admin-main">{{ $adminTranslator->get('accessibility.skip_content', $adminLocale) }}</a>
        @php
            $user = auth()->user();
            $userInitials = collect(preg_split('/\s+/', trim($user?->name ?? 'User')))
                ->filter()
                ->take(2)
                ->map(fn ($part) => mb_substr($part, 0, 1))
                ->implode('');

            ['menuItems' => $menuItems, 'sidebarGroups' => $sidebarGroups] = app(\WebBlocks\Cms\Support\Admin\AdminNavigation::class)->build($user, $adminLocale);

            $matchesActiveRoute = static fn (array $item): bool => collect($item['active'] ?? [])->contains(
                fn (string $pattern) => request()->routeIs($pattern)
            );

            $adminNavbarBreadcrumb = $breadcrumb ?? null;

            if (! $adminNavbarBreadcrumb) {
                $activeTopItem = collect($menuItems)->first(fn (array $item) => $matchesActiveRoute($item));
                $activeGroup = collect($sidebarGroups)
                    ->map(function (array $group) use ($matchesActiveRoute) {
                        $activeItem = collect($group['items'])->first(fn (array $item) => $matchesActiveRoute($item));

                        return $activeItem ? ['group' => $group, 'item' => $activeItem] : null;
                    })
                    ->filter()
                    ->first();
                $currentTitle = $title ?? $heading ?? $activeGroup['item']['label'] ?? $activeTopItem['label'] ?? $adminText('navigation.dashboard');

                if ($currentTitle === 'Dashboard') {
                    $currentTitle = $adminText('navigation.dashboard');
                }
                $breadcrumbItems = [];

                if (! request()->routeIs('admin.dashboard')) {
                    $breadcrumbItems[] = ['label' => $adminText('navigation.dashboard'), 'url' => route('admin.dashboard')];
                }

                if ($activeGroup) {
                    if ($activeGroup['group']['label'] !== $currentTitle) {
                    $breadcrumbItems[] = ['label' => $activeGroup['group']['label'], 'url' => null];
                    }
                    $activeItemLabel = $activeGroup['item']['label'] ?? $currentTitle;

                    if ($activeItemLabel !== $currentTitle) {
                        $breadcrumbItems[] = [
                            'label' => $activeItemLabel,
                            'url' => $activeGroup['item']['url'] ?? (isset($activeGroup['item']['route']) ? route($activeGroup['item']['route']) : null),
                        ];
                    }
                } elseif ($activeTopItem) {
                    $activeItemLabel = $activeTopItem['label'] ?? $currentTitle;

                    if ($activeItemLabel !== $currentTitle) {
                        $breadcrumbItems[] = ['label' => $activeItemLabel, 'url' => route($activeTopItem['route'])];
                    }
                }

                $breadcrumbItems[] = ['label' => $currentTitle, 'url' => null];

                $adminNavbarBreadcrumb = '<nav class="wb-breadcrumb" aria-label="'.e($adminText('page_layouts.breadcrumb')).'"><ol class="wb-breadcrumb-list">';

                foreach ($breadcrumbItems as $index => $item) {
                    $isLast = $index === array_key_last($breadcrumbItems);
                    $adminNavbarBreadcrumb .= '<li class="wb-breadcrumb-item">';

                    if (! $isLast && ! empty($item['url'])) {
                        $adminNavbarBreadcrumb .= '<a class="wb-breadcrumb-link" href="'.e($item['url']).'">'.e($item['label']).'</a>';
                    } else {
                        $adminNavbarBreadcrumb .= '<span class="wb-breadcrumb-current"'.($isLast ? ' aria-current="page"' : '').'>'.e($item['label']).'</span>';
                    }

                    $adminNavbarBreadcrumb .= '</li>';
                }

                $adminNavbarBreadcrumb .= '</ol></nav>';
            }
        @endphp

        <div class="wb-dashboard-shell wb-dashboard-shell--header">
            <header class="wb-dashboard-header wb-dashboard-header--split">
                <a href="{{ route('admin.dashboard') }}" class="wb-navbar-brand wb-dashboard-header-brand" aria-label="{{ WebBlocks::name() }}">
                    <x-webblocks-cms::brand-mark surface="sidebar" class="wb-sidebar-brand-logo" decorative="true" />
                    <span class="wb-navbar-identity">
                        <span class="wb-truncate">{{ WebBlocks::name() }}</span>
                        <span class="wb-navbar-brand-note wb-truncate">{{ $adminSlogan }}</span>
                    </span>
                </a>
                <div class="wb-navbar wb-navbar-stacked wb-dashboard-header-navbar wb-admin-navbar">
                    <div class="wb-navbar-row">
                        <div class="wb-navbar-start">
                            <button
                                class="wb-navbar-toggle"
                                data-wb-sidebar-desktop-toggle data-wb-sidebar-label-expanded="{{ $adminText('navigation.hide') }}" data-wb-sidebar-label-collapsed="{{ $adminText('navigation.show') }}"
                                type="button"
                                data-wb-toggle="sidebar"
                                data-wb-target="#admin-sidebar"
                                aria-expanded="false"
                                aria-controls="admin-sidebar"
                                data-wb-tooltip="{{ $adminText('navigation.show') }}" data-wb-tooltip-placement="bottom" aria-label="{{ $adminText('navigation.show') }}"
                            >
                                <i class="wb-icon wb-icon-panel-left wb-icon-lg" aria-hidden="true"></i>
                            </button>

                            <div class="wb-navbar-identity">
                                {!! $adminNavbarBreadcrumb !!}
                            </div>
                        </div>

                        <div class="wb-navbar-end wb-ms-auto" data-wb-admin-navbar-actions>
                            <div class="wb-cluster wb-cluster-2" data-wb-navbar-cluster>
                                @if ($user?->can('access-system') && Route::has('admin.system.updates.indicator'))
                                    <a
                                        href="{{ route('admin.system.updates.index') }}"
                                        class="wb-btn wb-btn--ghost wb-btn--neutral wb-btn-icon"
                                        data-wb-update-indicator
                                        data-wb-navbar-secondary
                                        data-wb-update-indicator-url="{{ route('admin.system.updates.indicator') }}"
                                        data-wb-update-indicator-state="unknown"
                                        aria-label="{{ $adminText('topbar.system_updates') }}"
                                        data-wb-tooltip="{{ $adminText('topbar.system_updates') }}"
                                        hidden
                                    >
                                        <i class="wb-icon wb-icon-download" aria-hidden="true"></i>
                                        <span class="wb-btn-dot" aria-hidden="true"></span>
                                        <span class="wb-sr-only" data-wb-update-indicator-label>{{ $adminText('topbar.system_updates') }}</span>
                                    </a>
                                @endif

                                @include('webblocks-cms::admin.partials.panel-notifications-indicator')
                                @include('webblocks-cms::admin.partials.public-site-menu')

                                <button type="button" class="wb-btn wb-btn--ghost wb-btn--neutral wb-btn-icon" data-wb-navbar-secondary data-wb-mode-cycle
                                    data-wb-mode-label-light="{{ $adminText('topbar.mode_light') }}"
                                    data-wb-mode-label-dark="{{ $adminText('topbar.mode_dark') }}"
                                    data-wb-mode-label-auto="{{ $adminText('topbar.mode_auto') }}"
                                    aria-label="{{ $adminText('topbar.color_mode') }}" data-wb-tooltip="{{ $adminText('topbar.color_mode') }}">
                                    <i class="wb-icon wb-icon-sun-moon" aria-hidden="true"></i>
                                </button>

                                @include('webblocks-cms::admin.partials.quick-settings')

                                @if (app(AdminLocaleResolver::class)->userPreferencesAvailable() && count(app(AdminLocaleResolver::class)->options()) > 1)
                                    @php
                                        $adminLanguageLabel = $adminText('settings.admin_locale').': '.\Illuminate\Support\Str::after(app(AdminLocaleResolver::class)->options()[$adminLocale], ' - ');
                                    @endphp
                                    <div class="wb-language-switcher wb-language-switcher--code wb-dropdown wb-dropdown-end" data-wb-navbar-secondary>
                                        <button
                                            class="wb-btn wb-btn--ghost wb-btn--neutral wb-language-switcher-trigger"
                                            type="button"
                                            data-wb-toggle="dropdown"
                                            data-wb-target="#admin-language-menu"
                                            data-wb-navbar-label="{{ $adminLanguageLabel }}"
                                            data-wb-tooltip="{{ $adminLanguageLabel }}"
                                            aria-label="{{ $adminLanguageLabel }}"
                                            aria-expanded="false"
                                        >
                                            <span class="wb-language-switcher-code" dir="ltr" lang="{{ $adminLocale }}" aria-hidden="true">{{ strtoupper($adminLocale) }}</span>
                                            <i class="wb-icon wb-icon-chevron-down wb-language-switcher-chevron" aria-hidden="true"></i>
                                        </button>

                                        <div class="wb-dropdown-menu" id="admin-language-menu" popover="manual">
                                            @foreach (app(AdminLocaleResolver::class)->options() as $localeCode => $localeLabel)
                                                <form method="POST" action="{{ route('admin.profile.locale.update') }}">
                                                    @csrf
                                                    @method('PATCH')
                                                    <input type="hidden" name="admin_locale" value="{{ $localeCode }}">
                                                    <button
                                                        type="submit" data-wb-action-label="{{ __('webblocks-cms::modal-submit.saving') }}"
                                                        class="wb-dropdown-item @if ($adminLocale === $localeCode) is-active @endif"
                                                        lang="{{ $localeCode }}"
                                                        @if ($adminLocale === $localeCode) aria-current="true" @endif
                                                    >
                                                        <span class="wb-language-switcher-item-code" dir="ltr">{{ strtoupper($localeCode) }}</span>
                                                        <bdi dir="auto">{{ in_array($localeCode, AdminLocaleResolver::SUPPORTED_LOCALES, true) ? $adminText('topbar.language_'.$localeCode) : \Illuminate\Support\Str::after($localeLabel, ' - ') }}</bdi>
                                                    </button>
                                                </form>
                                            @endforeach
                                        </div>
                                    </div>
                                @endif

                                <div class="wb-dropdown wb-dropdown-end" data-wb-navbar-more hidden>
                                    <button type="button" class="wb-btn wb-btn--ghost wb-btn--neutral wb-user-menu-trigger wb-gap-1"
                                        data-wb-toggle="dropdown" data-wb-target="#admin-navbar-more"
                                        aria-controls="admin-navbar-more" aria-expanded="false"
                                        aria-label="{{ $adminText('topbar.more_actions') }}"
                                        data-wb-tooltip="{{ $adminText('topbar.more_actions') }}">
                                        <span aria-hidden="true">⋯</span>
                                        <span class="wb-btn-dot" data-wb-navbar-update-dot hidden aria-hidden="true"></span>
                                        <i class="wb-icon wb-icon-chevron-down" aria-hidden="true"></i>
                                    </button>
                                    <div class="wb-dropdown-menu" id="admin-navbar-more" popover="manual" data-wb-navbar-more-menu></div>
                                </div>
                            </div>

                            <div class="wb-user-menu wb-user-menu--compact wb-dropdown wb-dropdown-end">
                                <button class="wb-btn wb-btn--ghost wb-btn--neutral wb-user-menu-trigger wb-gap-1" type="button" data-wb-toggle="dropdown" data-wb-target="#admin-user-menu" aria-controls="admin-user-menu" aria-expanded="false" data-wb-tooltip="{{ $adminText('topbar.user_menu') }}" aria-label="{{ $adminText('topbar.user_menu') }}">
                                    <span class="wb-avatar wb-avatar-sm" aria-hidden="true">{{ $userInitials }}</span>
                                    <i class="wb-icon wb-icon-chevron-down wb-user-menu-chevron" aria-hidden="true"></i>
                                </button>

                                <div class="wb-dropdown-menu" id="admin-user-menu">
                                    @if (Route::has('admin.profile.edit'))
                                        <a href="{{ route('admin.profile.edit') }}" class="wb-dropdown-item"><i class="wb-icon wb-icon-user-round" aria-hidden="true"></i>{{ $adminText('topbar.profile') }}</a>
                                        <hr class="wb-dropdown-divider">
                                    @endif
                                    <form class="wb-user-menu-form" method="POST" action="{{ route('webblocks.auth.logout') }}">
                                        @csrf
                                        <button type="submit" class="wb-dropdown-item wb-dropdown-item-danger" data-wb-action-label="{{ __('webblocks-cms::modal-submit.signing_out') }}"><i class="wb-icon wb-icon-log-out" aria-hidden="true"></i>{{ $adminText('topbar.logout') }}</button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </header>

            <div class="wb-sidebar-backdrop" data-wb-sidebar-backdrop></div>

            <aside class="wb-sidebar" id="admin-sidebar" data-wb-sidebar-desktop="collapsible" data-wb-sidebar-storage="webblocks-cms.admin.sidebar">
                <div class="wb-flex wb-justify-end wb-p-2 wb-visible-mobile">
                    <button class="wb-btn wb-btn--ghost wb-btn--neutral wb-btn-icon wb-btn-sm" type="button"
                            data-wb-toggle="sidebar" data-wb-target="#admin-sidebar" aria-controls="admin-sidebar"
                            aria-expanded="false" data-wb-tooltip="{{ $adminText('navigation.close') }}" aria-label="{{ $adminText('navigation.close') }}">
                        <i class="wb-icon wb-icon-x" aria-hidden="true"></i>
                    </button>
                </div>

                <nav class="wb-sidebar-nav" aria-label="{{ $adminText('navigation.aria') }}">
                    <div class="wb-stack wb-stack-1">
                        @foreach ($menuItems as $item)
                            <a
                                href="{{ route($item['route']) }}"
                                class="wb-sidebar-link {{ $matchesActiveRoute($item) ? 'is-active' : '' }}"
                                @if ($matchesActiveRoute($item)) aria-current="page" @endif
                            >
                                <i class="wb-icon {{ $item['icon'] }} wb-sidebar-icon" aria-hidden="true"></i>
                                <span>{{ $item['label'] }}</span>
                            </a>
                        @endforeach
                    </div>

                    <hr class="wb-divider">

                    @foreach ($sidebarGroups as $group)
                        @php
                            $groupIsActive = collect($group['items'])->contains(fn ($item) => $matchesActiveRoute($item));
                            $groupPlugins = str_starts_with($group['key'], 'plugin-')
                                ? collect($group['items'])->pluck('plugin_origin')->filter()->unique('handle')->values()
                                : collect();
                            $groupPluginOrigin = $groupPlugins->isEmpty() ? null : $adminTranslator->admin(
                                $groupPlugins->count() === 1 ? 'navigation.plugin_origin' : 'navigation.plugins_origin',
                                $adminLocale,
                                ['plugin' => $groupPlugins->pluck('label')->implode(', ')],
                            );
                        @endphp
                        <details class="wb-nav-group" data-wb-nav-group @if ($groupIsActive) open @endif>
                            <summary class="wb-nav-group-toggle {{ $groupIsActive ? 'is-active' : '' }}"
                                @if ($groupPluginOrigin) data-wb-tooltip="{{ $groupPluginOrigin }}" data-wb-tooltip-wrap aria-description="{{ $groupPluginOrigin }}" @endif>
                                <i class="wb-icon {{ $group['icon'] }} wb-nav-group-icon" aria-hidden="true"></i>
                                <span class="wb-nav-group-label">{{ $group['label'] }}@if ($groupPluginOrigin)<i class="wb-icon wb-icon-plug wb-cms-menu-origin" aria-hidden="true"></i>@endif</span>
                                <span class="wb-nav-group-arrow" aria-hidden="true"></span>
                            </summary>

                            <div class="wb-nav-group-items">
                                @foreach ($group['items'] as $item)
                                    @php($itemPluginOrigin = isset($item['plugin_origin']) ? $adminTranslator->admin('navigation.plugin_origin', $adminLocale, ['plugin' => $item['plugin_origin']['label']]) : null)
                                    <a
                                        href="{{ $item['url'] ?? route($item['route']) }}"
                                        class="wb-nav-group-item {{ $matchesActiveRoute($item) ? 'is-active' : '' }}"
                                        @if ($item['external'] ?? false) target="_blank" rel="noopener noreferrer" @endif
                                        @if ($matchesActiveRoute($item)) aria-current="page" @endif
                                        @if ($itemPluginOrigin) data-wb-tooltip="{{ $itemPluginOrigin }}" data-wb-tooltip-wrap aria-description="{{ $itemPluginOrigin }}" @endif
                                    >
                                        <i class="wb-icon {{ ($item['icon'] ?? null) ?: $group['icon'] }}" aria-hidden="true"></i>
                                        <span>{{ $item['label'] }}@if ($itemPluginOrigin)<i class="wb-icon wb-icon-plug wb-cms-menu-origin" aria-hidden="true"></i>@endif</span>
                                    </a>
                                @endforeach
                            </div>
                        </details>
                    @endforeach
                    <a href="{{ app(DocumentationUrlResolver::class)->url($adminLocale) }}" class="wb-sidebar-link" target="_blank" rel="noopener noreferrer">
                        <i class="wb-icon wb-icon-help-circle wb-sidebar-icon" aria-hidden="true"></i>
                        <span>{{ $adminText('navigation.help') }}</span>
                    </a>
                </nav>

                <div class="wb-sidebar-footer">
                    <div class="wb-text-sm wb-text-muted wb-text-center">{{ WebBlocks::name() }} v{{ WebBlocks::VERSION }}</div>
                    <div class="wb-text-sm wb-text-muted wb-text-center">
                        {!! $adminTranslator->get('admin.navigation.developed_by', $adminLocale, [
                            'company' => '<a href="https://fklavye.net" target="_blank" rel="noopener noreferrer">fklavye.net</a>',
                        ]) !!}
                    </div>
                </div>
            </aside>

            <div class="wb-dashboard-body">
                <main id="wb-cms-admin-main" class="wb-dashboard-main" tabindex="-1">
                    <div class="wb-stack wb-stack-6">
                        <div data-wb-page-feedback hidden></div>
                        @yield('content')
                        @if ($pluginAppearanceCard && ! ($pluginAppearanceEmbedded ?? false))
                            @include('webblocks-cms::admin.system.plugins.partials.appearance')
                        @endif
                    </div>
                </main>
            </div>
        </div>

        <div id="wb-overlay-root" class="wb-overlay-root"
             data-wb-dirty-title="{{ $adminTranslator->admin('dirty_close.title', $adminLocale) }}"
             data-wb-dirty-description="{{ $adminTranslator->admin('dirty_close.description', $adminLocale) }}"
             data-wb-dirty-keep-editing="{{ $adminTranslator->admin('dirty_close.keep_editing', $adminLocale) }}"
             data-wb-dirty-close="{{ $adminTranslator->admin('dirty_close.close_without_saving', $adminLocale) }}">
            @stack('overlays')
        </div>

        <script src="{{ WebBlocks::uiJsUrl() }}" defer></script>
        @include('webblocks-cms::partials.component-tooltip-assets')
        @if (is_file($adminJsAssets['core']))
            <script src="{{ asset('cms/js/admin/core.js') }}?v={{ filemtime($adminJsAssets['core']) }}" defer></script>
        @endif
        @if (is_file($adminJsAssets['recovery']))
            <script src="{{ asset('cms/js/admin/editor-recovery.js') }}?v={{ filemtime($adminJsAssets['recovery']) }}" defer></script>
        @endif
        @stack('admin-scripts')
        @if (is_file($adminJsAssets['preview']))
            <script src="{{ asset('cms/js/admin/editor-preview.js') }}?v={{ filemtime($adminJsAssets['preview']) }}" defer></script>
        @endif
        @stack('scripts')
    </body>
</html>
