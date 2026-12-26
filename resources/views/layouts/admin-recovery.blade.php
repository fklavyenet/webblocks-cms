@php
    use WebBlocks\Cms\Support\Translations\AdminLocaleResolver;
    use WebBlocks\Cms\Support\Translations\CmsTranslator;
    use WebBlocks\Cms\Support\WebBlocks;

    $adminLocale = app(AdminLocaleResolver::class)->locale();
    $translator = app(CmsTranslator::class);
    $text = static fn (string $key) => $translator->admin($key, $adminLocale);
    $adminCssPath = public_path('cms/css/admin.css');
    $pluginsUrl = Route::has('admin.system.plugins.index') ? route('admin.system.plugins.index') : null;
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', $adminLocale) }}" data-wb-cms-direction dir="{{ \WebBlocks\Cms\Support\Translations\LocaleDirection::for($adminLocale) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        @include('webblocks-cms::partials.head-meta', ['title' => WebBlocks::browserTitle($title ?? null), 'brandName' => WebBlocks::name(), 'faviconUrl' => ''])
        <link rel="stylesheet" href="{{ WebBlocks::uiCssUrl() }}">
        <link rel="stylesheet" href="{{ WebBlocks::iconsCssUrl() }}">
        @include('webblocks-cms::partials.direction-assets')
        @if (is_file($adminCssPath))
            <link rel="stylesheet" href="{{ asset('cms/css/admin.css') }}?v={{ filemtime($adminCssPath) }}">
        @endif
        @include('webblocks-cms::partials.feedback-styles')
    </head>
    <body data-wb-action-progress="false" class="wb-admin-dashboard-page" data-wb-action-feedback data-wb-action-label="{{ $translator->get('modal-submit.processing', $adminLocale) }}">
        {{-- Use CMS-owned chrome here. The normal admin layout resolves extension and site features. --}}
        <div class="wb-dashboard-shell wb-dashboard-shell--header">
            <header class="wb-dashboard-header wb-dashboard-header--split">
                <a href="{{ route('admin.dashboard') }}" class="wb-navbar-brand wb-dashboard-header-brand" aria-label="{{ WebBlocks::name() }}">
                    <x-webblocks-cms::brand-mark surface="sidebar" class="wb-sidebar-brand-logo" decorative="true" />
                    <span class="wb-navbar-identity">
                        <span class="wb-truncate">{{ WebBlocks::name() }}</span>
                    </span>
                </a>
                <div class="wb-navbar wb-navbar-stacked wb-dashboard-header-navbar wb-admin-navbar">
                    <div class="wb-navbar-row">
                        <div class="wb-navbar-start">
                            <button class="wb-navbar-toggle" data-wb-sidebar-desktop-toggle data-wb-sidebar-label-expanded="{{ $text('navigation.hide') }}" data-wb-sidebar-label-collapsed="{{ $text('navigation.show') }}" type="button" data-wb-toggle="sidebar" data-wb-target="#admin-sidebar"
                                    aria-controls="admin-sidebar" aria-expanded="false" data-wb-tooltip="{{ $text('navigation.show') }}" data-wb-tooltip-placement="bottom" aria-label="{{ $text('navigation.show') }}">
                                <i class="wb-icon wb-icon-panel-left wb-icon-lg" aria-hidden="true"></i>
                            </button>
                            <div class="wb-navbar-identity">
                                <nav class="wb-breadcrumb" aria-label="{{ $text('page_layouts.breadcrumb') }}">
                                    <ol class="wb-breadcrumb-list">
                                        <li class="wb-breadcrumb-item">{{ $text('navigation.extensions') }}</li>
                                        @if ($pluginsUrl)
                                            <li class="wb-breadcrumb-item"><a class="wb-breadcrumb-link" href="{{ $pluginsUrl }}">{{ $text('navigation.plugins') }}</a></li>
                                        @endif
                                        <li class="wb-breadcrumb-item"><span class="wb-breadcrumb-current" aria-current="page">{{ $title }}</span></li>
                                    </ol>
                                </nav>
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
                            aria-expanded="false" data-wb-tooltip="{{ $text('navigation.close') }}" aria-label="{{ $text('navigation.close') }}">
                        <i class="wb-icon wb-icon-x" aria-hidden="true"></i>
                    </button>
                </div>

                <nav class="wb-sidebar-nav" aria-label="{{ $text('navigation.aria') }}">
                    <details class="wb-nav-group" data-wb-nav-group open>
                        <summary class="wb-nav-group-toggle is-active">
                            <i class="wb-icon wb-icon-plug wb-nav-group-icon" aria-hidden="true"></i>
                            <span class="wb-nav-group-label">{{ $text('navigation.extensions') }}</span>
                            <span class="wb-nav-group-arrow" aria-hidden="true"></span>
                        </summary>
                        <div class="wb-nav-group-items">
                            @if ($pluginsUrl)
                                <a class="wb-nav-group-item" href="{{ $pluginsUrl }}">
                                    <i class="wb-icon wb-icon-plug" aria-hidden="true"></i>
                                    <span>{{ $text('navigation.plugins') }}</span>
                                </a>
                            @endif
                            <a class="wb-nav-group-item is-active" href="{{ route('admin.plugins.recovery.index') }}" aria-current="page">
                                <i class="wb-icon wb-icon-shield-check" aria-hidden="true"></i>
                                <span>{{ $title }}</span>
                            </a>
                        </div>
                    </details>
                </nav>
            </aside>

            <div class="wb-dashboard-body">
                <main class="wb-dashboard-main">
                    <div class="wb-stack wb-stack-4">
                        @yield('content')
                    </div>
                </main>
            </div>
        </div>
        <div id="wb-overlay-root" class="wb-overlay-root">@stack('overlays')</div>
        <script src="{{ WebBlocks::uiJsUrl() }}" defer></script>
        @include('webblocks-cms::partials.component-tooltip-assets')
    </body>
</html>
