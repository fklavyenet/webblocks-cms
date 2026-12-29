{{-- Branded public 404. Rendered by the package's NotFoundHttpException
     renderable for non-JSON requests when the host app ships no
     resources/views/errors/404.blade.php of its own. Everything is resolved
     defensively: a 404 must never escalate into a 500, so any lookup that
     fails just falls back to the plainest working value. --}}
@php
    use WebBlocks\Cms\Support\WebBlocks;

    $notFoundRequest = $request ?? request();

    try {
        $notFoundSite = app(\WebBlocks\Cms\Support\Sites\SiteResolver::class)->current($notFoundRequest);
    } catch (\Throwable) {
        $notFoundSite = null;
    }

    try {
        $localeResolver = app(\WebBlocks\Cms\Support\Locales\LocaleResolver::class);
        $notFoundLocaleCode = $localeResolver->forError($notFoundRequest, $notFoundSite)->code;
    } catch (\Throwable) {
        $notFoundLocaleCode = null;
    }

    $translator = app(\WebBlocks\Cms\Support\Translations\CmsTranslator::class);
    $notFoundText = fn (string $key) => $translator->public('errors.not_found.'.$key, $notFoundLocaleCode);

    try {
        $notFoundHomePath = app(\WebBlocks\Cms\Support\Pages\PageRouteResolver::class)
            ->homePath($notFoundLocaleCode, $notFoundSite) ?? '/';
    } catch (\Throwable) {
        $notFoundHomePath = '/';
    }

    $notFoundSiteName = trim((string) ($notFoundSite?->publicDisplayName() ?? config('app.name')));
    $notFoundThemePreset = $notFoundSite?->resolvedPublicThemePreset() ?? \WebBlocks\Cms\Models\Site::PUBLIC_THEME_CANVAS;

    try {
        $notFoundBrandPaletteCss = app(\WebBlocks\Cms\Support\Theme\BrandPaletteRenderer::class)->render($notFoundSite);
    } catch (\Throwable) {
        $notFoundBrandPaletteCss = '';
    }

    $notFoundSiteCssPath = app(\WebBlocks\Cms\Support\PublicRendering\SiteAssetResolver::class)->cssPathFor($notFoundSite);
    $notFoundPublicCssPath = public_path('cms/css/public.css');

    $notFoundFaviconMedia = null;
    $notFoundDarkFaviconMedia = null;
    try {
        $notFoundFaviconMedia = $notFoundSite?->faviconAsset;
        $notFoundDarkFaviconMedia = $notFoundSite?->darkFaviconMedia;
        $notFoundFaviconUrl = trim((string) $notFoundFaviconMedia?->url());
    } catch (\Throwable) {
        $notFoundFaviconMedia = null;
        $notFoundFaviconUrl = '';
    }
@endphp
<!DOCTYPE html>
<html data-mode="auto" lang="{{ str_replace('_', '-', $notFoundLocaleCode ?? app()->getLocale()) }}" data-wb-cms-direction dir="{{ \WebBlocks\Cms\Support\Translations\LocaleDirection::for($notFoundLocaleCode ?? app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ $notFoundText('title') }}@if ($notFoundSiteName !== '') · {{ $notFoundSiteName }}@endif</title>
        <meta name="robots" content="noindex, nofollow">
        {{-- Same favicon resolution as head-meta: the site's own icon wins,
             the packaged brand icons are the fallback — the tab keeps its
             identity on error pages too. --}}
        @include('webblocks-cms::partials.site-favicons', ['faviconMedia' => $notFoundFaviconMedia, 'darkFaviconMedia' => $notFoundDarkFaviconMedia, 'faviconUrl' => $notFoundFaviconUrl])
        <link rel="stylesheet" href="{{ WebBlocks::uiCssUrl() }}">
        @if (is_file($notFoundPublicCssPath))
            <link rel="stylesheet" href="{{ asset('cms/css/public.css') }}?v={{ filemtime($notFoundPublicCssPath) }}">
        @endif
        @if ($notFoundBrandPaletteCss !== '')
            <style>{!! $notFoundBrandPaletteCss !!}</style>
        @endif
        @if ($notFoundSiteCssPath)
            <link rel="stylesheet" href="{{ $notFoundSiteCssPath }}">
        @endif
        <link rel="stylesheet" href="{{ WebBlocks::iconsCssUrl() }}">
        <script src="{{ WebBlocks::uiJsUrl() }}" defer></script>
    </head>
    <body class="wb-public-body" data-wb-public-theme="{{ $notFoundThemePreset }}">
        @include('webblocks-cms::errors.message', [
            'code' => 404, 'text' => $notFoundText, 'brand' => $notFoundSiteName, 'destination' => $notFoundHomePath,
        ])
    </body>
</html>
