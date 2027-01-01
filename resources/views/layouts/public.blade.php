<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', $publicLocaleCode ?? app()->getLocale()) }}"@isset($themePreview) data-mode="{{ $themePreview['mode'] }}"@endisset data-wb-cms-direction dir="{{ \WebBlocks\Cms\Support\Translations\LocaleDirection::for($publicLocaleCode ?? app()->getLocale()) }}">
    @php
        use WebBlocks\Cms\Support\Blocks\PublicBodyEndRegistry;
        use WebBlocks\Cms\Support\Blocks\PublicOverlayRegistry;
        use WebBlocks\Cms\Support\Plugins\PluginPublicAsset;
        use WebBlocks\Cms\Support\Plugins\PluginPublicAssetRegistry;
        use WebBlocks\Cms\Support\PublicRendering\SiteAssetResolver;
        use WebBlocks\Cms\Support\Translations\CmsTranslator;
            use WebBlocks\Cms\Support\WebBlocks;

        $publicTranslator = app(CmsTranslator::class);
        $skipMainSlot = collect($slots ?? [])->firstWhere('slug', 'main');
        $skipMainId = $skipMainSlot['wrapper']['attributes']['id'] ?? 'wb-cms-public-main';
        $publicText = static fn (string $key) => $publicTranslator->public($key, $publicLocaleCode ?? app()->getLocale());
        $cmsPublicCssPath = public_path('cms/css/public.css');
        $publicJsAssets = [
            'contact-form' => public_path('cms/js/public/contact-form.js'),
            'public-search-modal' => public_path('cms/js/public/public-search-modal.js'),
            'sidebar-navigation' => public_path('cms/js/public/sidebar-navigation.js'),
            'grouped-image-viewer' => public_path('cms/js/public/grouped-image-viewer.js'),
        ];

        $headPageAssets = collect($headPageAssets ?? collect());
        $bodyEndPageAssets = collect($bodyEndPageAssets ?? collect());
        $headCssPageAssets = $headPageAssets->where('type', 'css')->values();
        $headJsPageAssets = $headPageAssets->where('type', 'js')->values();
        $pluginPublicAssets = app(PluginPublicAssetRegistry::class);
        $headPluginAssets = collect($pluginPublicAssets->head());
        $bodyEndPluginAssets = collect($pluginPublicAssets->bodyEnd());
        $headCssPluginAssets = $headPluginAssets->filter(fn ($asset) => $asset->type() === PluginPublicAsset::TYPE_CSS)->values();
        $headJsPluginAssets = $headPluginAssets->filter(fn ($asset) => $asset->type() === PluginPublicAsset::TYPE_JS)->values();
        $deferredHeadJsPageAssets = $headJsPageAssets
            ->concat($bodyEndPageAssets->where('type', 'js')->values())
            ->values();
        $resolvedSite = isset($page) ? $page->site : ($site ?? ($resolvedPublicSite ?? null));
        $siteAssetResolver = app(SiteAssetResolver::class);
        $themePackage = isset($themePreview)
            ? $themePreview['theme']
            : app(\WebBlocks\Cms\Support\Theme\PublicThemes::class)->render($resolvedSite, $page ?? null);
        $siteCssPath = ($themePreview['omit_site_css'] ?? false) ? null : $siteAssetResolver->cssPathFor($resolvedSite);
        $siteJsPath = $siteAssetResolver->jsPathFor($resolvedSite);
        $publicThemePreset = $resolvedSite?->resolvedPublicThemePreset() ?? \WebBlocks\Cms\Models\Site::PUBLIC_THEME_CANVAS;
        $publicMeta = $publicMeta ?? [
            'site_name' => $resolvedSite?->publicDisplayName() ?? config('app.name'),
            'site_label' => trim((string) ($resolvedSite?->display_name ?? $resolvedSite?->seo_title ?? $resolvedSite?->name ?? config('app.name'))),
            'site_tagline' => trim((string) ($resolvedSite?->tagline ?? config('app.slogan'))),
            'title' => trim((string) ($title ?? ($resolvedSite?->display_name ?? $resolvedSite?->seo_title ?? $resolvedSite?->name ?? config('app.name')))),
            'canonical_url' => trim((string) ($canonicalUrl ?? '')),
            'meta_description' => trim((string) ($metaDescription ?? ($resolvedSite?->seo_description ?? ''))),
            'meta_keywords' => trim((string) ($metaKeywords ?? ($resolvedSite?->seo_keywords ?? ''))),
            'favicon_url' => $resolvedSite?->faviconAsset?->url(),
            'og_title' => trim((string) ($ogTitle ?? $title ?? ($resolvedSite?->display_name ?? $resolvedSite?->seo_title ?? $resolvedSite?->name ?? config('app.name')))),
            'og_description' => trim((string) ($ogDescription ?? ($metaDescription ?? $resolvedSite?->seo_description ?? ''))),
            'og_image' => trim((string) ($ogImage ?? ($resolvedSite?->socialImageAsset?->url() ?? ''))),
            'og_url' => trim((string) ($ogUrl ?? ($canonicalUrl ?? ''))),
            'og_site_name' => $resolvedSite?->publicDisplayName() ?? config('app.name'),
        ];
        // Operator-authored raw markup for the <head> (verification meta, SEO, analytics),
        // written through the internal content API. Emitted verbatim below, so it is trusted
        // operator input by design — never populate this from untrusted/visitor sources.
        $customHeadHtml = trim((string) ($resolvedSite?->custom_head_html ?? ''));
        $brandPaletteCss = app(\WebBlocks\Cms\Support\Theme\BrandPaletteRenderer::class)->render($resolvedSite, $themePackage !== null);
        $blockStylesCss = app(\WebBlocks\Cms\Support\Appearance\BlockStyles::class)->css($resolvedSite, $blockStyleCandidate ?? [], $themePackage, $blockStylePreviewState ?? null);
        $slotColorsCss = app(\WebBlocks\Cms\Support\Appearance\SlotColors::class)->css($resolvedSite, $slotColorCandidate ?? []);
        $appearanceCss = $slotColorsCss.$brandPaletteCss.($brandPaletteCss !== '' && $blockStylesCss !== '' ? "\n" : '').$blockStylesCss;
        $appearanceCss .= app(\WebBlocks\Cms\Support\Blocks\NavbarLogo::class)->css($slots ?? [], $block ?? null);
        // Candidate/theme preview CSS lives only in this private document. It must
        // never create a public cache file, even when the candidate equals saved data.
        $appearanceCssUrl = isset($themePreview) || ($appearancePreview ?? false) || request()->attributes->get('cms_editor_preview')
            ? ($appearanceCss !== '' ? 'data:text/css;base64,'.base64_encode($appearanceCss) : null)
            : app(\WebBlocks\Cms\Support\Appearance\SiteAppearanceStylesheet::class)->url($resolvedSite, $appearanceCss);
        $applicationAssets = $applicationAssets ?? ['css' => collect(), 'head_js' => collect(), 'body_end_js' => collect(), 'has_applications' => false];
        $applicationRuntimePath = public_path('cms/js/public/application-runtime.js');
    @endphp

    <head>
        <meta charset="utf-8">
        @if ($appearancePreview ?? false)
            <meta http-equiv="Content-Security-Policy" content="script-src 'none'; object-src 'none'; frame-src 'none'; form-action 'none'; base-uri 'none'">
        @endif
        <meta name="viewport" content="width=device-width, initial-scale=1">
        @unless (isset($themePreview))
            <meta name="csrf-token" content="{{ csrf_token() }}">
        @endunless

        @include('webblocks-cms::partials.head-meta', [
            'brandName' => WebBlocks::name(),
            'siteName' => $publicMeta['site_name'] ?? null,
            'siteTagline' => $publicMeta['site_tagline'] ?? null,
            'title' => $publicMeta['title'] ?? null,
            'canonicalUrl' => $publicMeta['canonical_url'] ?? null,
            'metaDescription' => $publicMeta['meta_description'] ?? null,
            'metaKeywords' => $publicMeta['meta_keywords'] ?? null,
            'faviconUrl' => $publicMeta['favicon_url'] ?? null,
            'faviconSite' => $resolvedSite,
            'faviconMedia' => $resolvedSite?->faviconAsset,
            'darkFaviconMedia' => $resolvedSite?->darkFaviconMedia,
            'ogTitle' => $publicMeta['og_title'] ?? null,
            'ogDescription' => $publicMeta['og_description'] ?? null,
            'ogImage' => $publicMeta['og_image'] ?? null,
            'ogUrl' => $publicMeta['og_url'] ?? null,
            'ogSiteName' => $publicMeta['og_site_name'] ?? null,
            'hreflangPage' => $page ?? null,
            'hreflangPagination' => $publicMeta['pagination_query'] ?? '',
            'hreflangSite' => $resolvedSite,
            'hreflangAutomaticRule' => $publicAutomaticRule ?? null,
            'hreflangPreview' => (bool) ($previewMode ?? false),
        ])
        @if (isset($themePreview) || ($previewMode ?? false) || ($systemPageRuntime ?? false))
            <meta name="robots" content="noindex, nofollow">
        @elseif (request()->boolean('cms_search'))
            <meta name="robots" content="noindex">
        @endif

        {{-- Public CSS assets --}}
        <link rel="stylesheet" href="{{ WebBlocks::uiCssUrl() }}">
        <link rel="stylesheet" href="{{ WebBlocks::iconsCssUrl() }}">
        @include('webblocks-cms::partials.direction-assets')
        @if (is_file($cmsPublicCssPath))
            <link rel="stylesheet" href="{{ asset('cms/css/public.css') }}?v={{ filemtime($cmsPublicCssPath) }}">
        @endif
        @if ($themePackage)
            <link rel="stylesheet" href="{{ $themePackage['url'] }}" data-wb-theme-stylesheet>
        @endif
        {{-- Generated palette and block defaults follow the theme, before custom CSS. --}}
        @if ($appearanceCssUrl)
            <link rel="stylesheet" href="{{ $appearanceCssUrl }}" data-wb-appearance-stylesheet>
        @endif
        @if ($siteCssPath)
            <link rel="stylesheet" href="{{ $siteCssPath }}">
        @endif
        @foreach ($headCssPageAssets as $pageAsset)
            <link rel="stylesheet" href="{{ $pageAsset->path }}">
        @endforeach
        @foreach ($headCssPluginAssets as $pluginAsset)
            <link rel="stylesheet" href="{{ $pluginAsset->url() }}" data-plugin-asset="{{ $pluginAsset->handle() }}" data-plugin-handle="{{ $pluginAsset->pluginHandle() }}">
        @endforeach
        @foreach ($applicationAssets['css'] as $applicationAsset)
            <link rel="stylesheet" href="{{ $applicationAsset['path'] }}" data-wb-application-asset>
        @endforeach

        {{-- Public JS assets --}}
        @unless (isset($themePreview))
            <script src="{{ WebBlocks::uiJsUrl() }}" defer></script>
            @if (is_file($publicJsAssets['contact-form']))
                <script src="{{ asset('cms/js/public/contact-form.js') }}?v={{ filemtime($publicJsAssets['contact-form']) }}" defer></script>
            @endif
            @if (is_file($publicJsAssets['public-search-modal']))
                <script src="{{ asset('cms/js/public/public-search-modal.js') }}?v={{ filemtime($publicJsAssets['public-search-modal']) }}" defer></script>
            @endif
            @if (is_file($publicJsAssets['sidebar-navigation']))
                <script src="{{ asset('cms/js/public/sidebar-navigation.js') }}?v={{ filemtime($publicJsAssets['sidebar-navigation']) }}" defer></script>
            @endif
            @if (is_file($publicJsAssets['grouped-image-viewer']))
                <script src="{{ asset('cms/js/public/grouped-image-viewer.js') }}?v={{ filemtime($publicJsAssets['grouped-image-viewer']) }}" defer></script>
            @endif
            @if ($siteJsPath)
                <script src="{{ $siteJsPath }}" defer></script>
            @endif
            @foreach ($deferredHeadJsPageAssets as $pageAsset)
                <script src="{{ $pageAsset->path }}" @if ($pageAsset->is_module) type="module" @endif @if ($pageAsset->is_async) async @else defer @endif></script>
            @endforeach
            @foreach ($headJsPluginAssets as $pluginAsset)
                <script src="{{ $pluginAsset->url() }}" data-plugin-asset="{{ $pluginAsset->handle() }}" data-plugin-handle="{{ $pluginAsset->pluginHandle() }}" @if ($pluginAsset->isModule()) type="module" @endif @if ($pluginAsset->isAsync()) async @else defer @endif></script>
            @endforeach
            @foreach ($applicationAssets['head_js'] as $applicationAsset)
                <script src="{{ $applicationAsset['path'] }}" @if (($applicationAsset['type'] ?? 'classic') === 'module') type="module" @else defer @endif data-wb-application-asset></script>
            @endforeach
        @endunless

        {{-- Operator-authored custom head markup (verification meta, SEO, analytics). Trusted, raw. --}}
        @if ($customHeadHtml !== '' && ! isset($themePreview))
            @if ($headSeoMarker = request()->attributes->get('cms_seo_marker'))<!--{{ $headSeoMarker }}:site-head-->@endif
        {!! $customHeadHtml !!}
        @if ($headSeoMarker)<!--/{{ $headSeoMarker }}:site-head-->@endif
        @endif
    </head>
    <body class="{{ $publicBodyClass ?? 'wb-public-body' }}" data-wb-public-theme="{{ $publicThemePreset }}"@if ($themePackage) data-wb-theme-package="{{ $themePackage['handle'] }}" data-wb-theme-corners="{{ $themePackage['corners'] }}"@endif @if (isset($themePreview)) inert @endif>
        @if (isset($page) && ($skipMainSlot !== null || ($systemPageRuntime ?? false)))
            <a class="wb-cms-skip-link wb-btn wb-btn-primary" href="#{{ $skipMainId }}">{{ $publicTranslator->get('accessibility.skip_content', $publicLocaleCode ?? app()->getLocale()) }}</a>
        @endif
        @if ($previewMode ?? false)
            <div class="wb-alert wb-alert-warning wb-m-0" role="status">
                <strong>{{ $publicText('preview.title') }}</strong> - {{ $publicText('preview.body') }}
            </div>
            @include('webblocks-cms::admin.pages.revisions.partials.locale-restore-notice', ['localeRestoreCandidate' => $localeRestoreCandidate ?? null])
            @include('webblocks-cms::admin.pages.revisions.partials.translation-removal-warning', ['translationRemovals' => $revisionTranslationRemovals ?? []])
        @endif

        @if (($systemPageRuntime ?? false) || (isset($page) && $page->isSystemPage() && ($previewMode ?? false)))
            @php
                $systemPageRuntime = true;
                $systemPageContent = ($systemPagePreview ?? false)
                    ? app(\WebBlocks\Cms\Support\SystemPages\SystemPageRenderer::class)->previewContent($page, $publicLocaleCode ?? app()->getLocale())
                    : $__env->yieldContent('content');
            @endphp
        @endif
        @if (! isset($page))
            @yield('content')
        @else
        @php
            $systemPageContent = $systemPageContent ?? null;
            $publicShell = $page->resolvedPublicShellType();
            $slotCollection = collect($slots ?? []);
            if (($systemPageRuntime ?? false) && ! $slotCollection->contains('slug', 'main')) {
                $main = ['slug' => 'main', 'blocks' => collect(), 'wrapper' => ['element' => 'main', 'attributes' => ['class' => 'wb-container wb-slot-main', 'data-wb-slot' => 'main']]];
                $footerIndex = $slotCollection->search(fn ($slot) => ($slot['slug'] ?? null) === 'footer');
                $slotCollection->splice($footerIndex === false ? $slotCollection->count() : $footerIndex, 0, [$main]);
            }
            $systemContentRendered = false;
            $slotContentDirection = \WebBlocks\Cms\Support\Translations\LocaleDirection::for($publicLocaleCode ?? app()->getLocale());
            $renderSlot = function (array $slot) use ($page, $publicShell, $slotContentDirection, $systemPageContent, &$systemContentRendered, $skipMainId) {
                $wrapper = is_array($slot['wrapper'] ?? null) ? $slot['wrapper'] : [];
                $tag = $wrapper['element'] ?? 'div';
                if ($systemPageContent !== null && ($slot['slug'] ?? null) === 'main' && $tag === 'main' && preg_match('/<main(?:\s|>)/i', $systemPageContent)) {
                    $tag = 'div';
                }
                $beforeHtml = $wrapper['before_html'] ?? null;
                $startHtml = $wrapper['start_html'] ?? null;
                $endHtml = $wrapper['end_html'] ?? null;
                $afterHtml = $wrapper['after_html'] ?? null;
                $slotAttributes = $wrapper['attributes'] ?? [];
                if (($slot['slug'] ?? null) === 'main') {
                    $slotAttributes['id'] ??= $skipMainId;
                    $slotAttributes['tabindex'] ??= '-1';
                }
                if ($publicShell === 'columns' && in_array($slot['slug'] ?? null, ['sidebar-left', 'main', 'sidebar-right'], true)) {
                    // These catalog slot names describe physical sides. Their
                    // LTR layout axis must not change the content's direction.
                    $slotAttributes['dir'] ??= $slotContentDirection;
                }
                $attributes = collect($slotAttributes)
                    ->map(fn ($value, $name) => e((string) $name).'="'.e((string) $value).'"')
                    ->values()
                    ->all();

                $content = view('webblocks-cms::pages.partials.slot', ['slot' => $slot, 'page' => $page, 'renderWrapper' => false])->render();
                if ($systemPageContent !== null && ($slot['slug'] ?? null) === 'main' && ! $systemContentRendered) {
                    $content .= $systemPageContent;
                    $systemContentRendered = true;
                }

                // A promoted header navbar (PublicPagePresenter) turns this wrapper
                // into the navbar element itself and renders the navbar's children
                // directly, so the sticky-navbar block that normally flushes pushed
                // mobile drawers never runs. Flush here too, after the content has
                // rendered, so the drawer still lands right after the navbar element
                // per the shipped wb-navbar-drawer contract. Non-promoted slots have
                // already been drained by sticky-navbar, so this is a no-op for them.
                $navbarDrawers = app(\WebBlocks\Cms\Support\Blocks\PublicNavbarDrawerRegistry::class)
                    ->flush()
                    ->implode('');

                return ($beforeHtml ? $beforeHtml : '')
                    .'<'.$tag.' '.implode(' ', $attributes).'>'
                    .($startHtml ? $startHtml : '')
                    .$content
                    .($endHtml ? $endHtml : '')
                    .'</'.$tag.'>'
                    .$navbarDrawers
                    .($afterHtml ? $afterHtml : '');
            };
        @endphp

        @if ($publicShell === 'docs')
            <div class="wb-sidebar-backdrop" data-wb-sidebar-backdrop></div>
            <div class="wb-dashboard-shell">
                @foreach ($slotCollection->where('slug', 'sidebar') as $slot)
                    {!! $renderSlot($slot) !!}
                @endforeach

                <div class="wb-dashboard-body wb-w-full">
                    @foreach (['header', 'main', 'footer'] as $slug)
                        @foreach ($slotCollection->where('slug', $slug) as $slot)
                            {!! $renderSlot($slot) !!}
                        @endforeach
                    @endforeach

                    @foreach ($slotCollection->reject(fn ($slot) => in_array($slot['slug'] ?? null, ['sidebar', 'header', 'main', 'footer'], true)) as $slot)
                        {!! $renderSlot($slot) !!}
                    @endforeach
                </div>
            </div>
        @elseif ($publicShell === 'columns')
            @foreach ($slotCollection->where('slug', 'header') as $slot)
                {!! $renderSlot($slot) !!}
            @endforeach

            <div class="wb-public-columns" dir="ltr">
                @foreach ($slotCollection->whereIn('slug', ['sidebar-left', 'main', 'sidebar-right']) as $slot)
                    {!! $renderSlot($slot) !!}
                @endforeach
            </div>

            @foreach ($slotCollection->reject(fn ($slot) => in_array($slot['slug'] ?? null, ['header', 'sidebar-left', 'main', 'sidebar-right'], true)) as $slot)
                {!! $renderSlot($slot) !!}
            @endforeach
        @else
            @foreach ($slotCollection as $slot)
                {!! $renderSlot($slot) !!}
            @endforeach
        @endif
        @endif

        @php
            $publicBodyEnd = app(PublicBodyEndRegistry::class)->all();
            $publicOverlays = app(PublicOverlayRegistry::class)->all();
        @endphp
        @unless (isset($themePreview))
            @foreach ($publicBodyEnd as $bodyEndHtml)
                {!! $bodyEndHtml !!}
            @endforeach
        @endunless
        @foreach ($bodyEndPluginAssets as $pluginAsset)
            @if ($pluginAsset->type() === PluginPublicAsset::TYPE_CSS)
                <link rel="stylesheet" href="{{ $pluginAsset->url() }}" data-plugin-asset="{{ $pluginAsset->handle() }}" data-plugin-handle="{{ $pluginAsset->pluginHandle() }}">
            @elseif (! isset($themePreview))
                <script src="{{ $pluginAsset->url() }}" data-plugin-asset="{{ $pluginAsset->handle() }}" data-plugin-handle="{{ $pluginAsset->pluginHandle() }}" @if ($pluginAsset->isModule()) type="module" @endif @if ($pluginAsset->isAsync()) async @else defer @endif></script>
            @endif
        @endforeach
        @unless (isset($themePreview))
            @foreach ($applicationAssets['body_end_js'] as $applicationAsset)
                <script src="{{ $applicationAsset['path'] }}" @if (($applicationAsset['type'] ?? 'classic') === 'module') type="module" @else defer @endif data-wb-application-asset></script>
            @endforeach
            @if ($applicationAssets['has_applications'] && \WebBlocks\Cms\Support\Applications\ApplicationCatalog::capabilities())
                <script src="{{ asset('cms/js/public/application-host.js') }}?v={{ filemtime(public_path('cms/js/public/application-host.js')) }}" defer></script>
            @endif
            @if ($applicationAssets['has_applications'] && is_file($applicationRuntimePath))
                <script src="{{ asset('cms/js/public/application-runtime.js') }}?v={{ filemtime($applicationRuntimePath) }}" defer></script>
            @endif
        @endunless
        @unless (($systemMaintenance ?? false) || isset($themePreview))
        @include('webblocks-cms::search.partials.noscript')
        @if ($resolvedSite)
            @php($consent = app(\WebBlocks\Cms\Support\Consent\ConsentPresenter::class)->forSite($resolvedSite, $publicLocaleCode ?? app()->getLocale(), (bool) ($previewMode ?? false)))
            @if ($consent['enabled'] && ! ($previewMode ?? false))
                @include('webblocks-cms::partials.consent-noscript')
            @endif
        @endif
        <div id="wb-overlay-root" class="wb-overlay-root">
            @include('webblocks-cms::search.partials.modal')

            @if ($resolvedSite)
                @php($consent = app(\WebBlocks\Cms\Support\Consent\ConsentPresenter::class)->forSite($resolvedSite, $publicLocaleCode ?? app()->getLocale(), (bool) ($previewMode ?? false)))
                @if ($consent['enabled'])
                    @include('webblocks-cms::partials.cookie-consent')
                @endif
            @endif

            @foreach ($publicOverlays as $overlayHtml)
                {!! $overlayHtml !!}
            @endforeach
        </div>
        @endunless
    </body>
</html>
