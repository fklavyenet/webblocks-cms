@php
    $brandName = trim((string) ($brandName ?? config('app.name')));
    $siteName = trim((string) ($siteName ?? $brandName));
    $siteTagline = trim((string) ($siteTagline ?? config('app.slogan')));
    $resolvedTitle = (string) ($title ?? '');
    $fullTitle = trim($resolvedTitle) !== ''
        ? $resolvedTitle
        : ($siteName !== '' ? $siteName : $brandName);
    $metaDescription = trim((string) ($metaDescription ?? ''));
    $metaKeywords = trim((string) ($metaKeywords ?? ''));
    $faviconUrl = trim((string) ($faviconUrl ?? ''));
    $ogTitle = (string) ($ogTitle ?? $fullTitle);
    $ogDescription = trim((string) ($ogDescription ?? $metaDescription));
    $ogImage = trim((string) ($ogImage ?? ''));
    $canonicalUrl = trim((string) ($canonicalUrl ?? ''));
    $ogUrl = trim((string) ($ogUrl ?? $canonicalUrl));
    $ogSiteName = trim((string) ($ogSiteName ?? $siteName));
@endphp

<title>{{ $fullTitle }}</title>
@if ($metaDescription !== '')
    <meta name="description" content="{{ $metaDescription }}">
@endif
@if ($metaKeywords !== '')
    <meta name="keywords" content="{{ $metaKeywords }}">
@endif
@if ($canonicalUrl !== '')
    <link rel="canonical" href="{{ $canonicalUrl }}">
@endif
{{-- hreflang is keyed on an explicitly passed $hreflangPage, not the inherited
     $page: this partial is shared with the admin and guest layouts, whose views
     also have a $page in scope, and only the public layout opts in. --}}
@if (($hreflangPage ?? null) instanceof \WebBlocks\Cms\Models\Page)
    @php
        $hreflangSite = ($hreflangSite ?? null) ?? $hreflangPage->site;
        $hreflangDiscovery = app(\WebBlocks\Cms\Support\Pages\PublicPageDiscovery::class);
        $hreflangUrls = $hreflangSite ? $hreflangDiscovery->urls($hreflangPage, $hreflangSite, $hreflangAutomaticRule ?? null, $hreflangPreview ?? false) : [];
        $hreflangLinks = count($hreflangUrls) > 1 ? $hreflangDiscovery->alternates($hreflangUrls, $hreflangSite) : [];
    @endphp
    @foreach ($hreflangLinks as $hreflangCode => $hreflangUrl)
        <link rel="alternate" hreflang="{{ $hreflangCode }}" href="{{ $hreflangUrl }}{{ !empty($hreflangPagination) ? '?'.$hreflangPagination : '' }}">
    @endforeach
@endif
@php
    // Older public layouts pass the owning site for alternates and only a favicon URL.
    // Admin and guest views can inherit unrelated $page and $site variables.
    $iconSite = $faviconSite ?? $hreflangSite ?? null;
@endphp
@include('webblocks-cms::partials.site-favicons', [
    'faviconMedia' => $iconSite ? $iconSite->faviconAsset : ($faviconMedia ?? null),
    'darkFaviconMedia' => $iconSite ? $iconSite->darkFaviconMedia : ($darkFaviconMedia ?? null),
    'faviconUrl' => $faviconUrl,
])
@if ($ogTitle !== '')
    <meta property="og:title" content="{{ $ogTitle }}">
@endif
@if ($ogDescription !== '')
    <meta property="og:description" content="{{ $ogDescription }}">
@endif
@if ($ogImage !== '')
    <meta property="og:image" content="{{ $ogImage }}">
@endif
@if ($ogUrl !== '')
    <meta property="og:url" content="{{ $ogUrl }}">
@endif
<meta property="og:type" content="website">
@if ($ogSiteName !== '')
    <meta property="og:site_name" content="{{ $ogSiteName }}">
@endif
<meta name="twitter:card" content="summary_large_image">
@if ($ogTitle !== '')
    <meta name="twitter:title" content="{{ $ogTitle }}">
@endif
@if ($ogDescription !== '')
    <meta name="twitter:description" content="{{ $ogDescription }}">
@endif
@if ($ogImage !== '')
    <meta name="twitter:image" content="{{ $ogImage }}">
@endif
