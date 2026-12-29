@php
    $systemMaintenancePath = \WebBlocks\Cms\Support\SystemPages\SystemPageRenderer::maintenancePath();
@endphp
@if (! isset($maintenanceSite) && ! isset($maintenanceLocale) && is_file($systemMaintenancePath))
{!! file_get_contents($systemMaintenancePath) !!}
@else
{{-- The update variant has no site or database. A live site must never
     read the primary site's saved update HTML. --}}
@php

    $maintenanceLocale = str_replace('_', '-', $maintenanceLocale ?? app()->getLocale());
    $maintenanceName = ($maintenanceSite ?? null)?->publicDisplayName() ?? '';
    $maintenanceTranslator = app(\WebBlocks\Cms\Support\Translations\CmsTranslator::class);
    $maintenanceText = static fn (string $key) => $maintenanceTranslator->public('errors.maintenance.'.$key, $maintenanceLocale);
@endphp
<!DOCTYPE html>
<html data-mode="auto" lang="{{ $maintenanceLocale }}" data-wb-cms-direction dir="{{ \WebBlocks\Cms\Support\Translations\LocaleDirection::for($maintenanceLocale) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        @isset($maintenanceSite)
            <title>{{ $maintenanceText('title') }} · {{ $maintenanceName }}</title>
            @include('webblocks-cms::partials.site-favicons', [
                'faviconMedia' => $maintenanceSite->faviconAsset, 'darkFaviconMedia' => $maintenanceSite->darkFaviconMedia,
            ])
        @else
            <title>{{ \WebBlocks\Cms\Support\WebBlocks::browserTitle($maintenanceText('title')) }}</title>
            @include('webblocks-cms::partials.product-favicons', ['rootRelative' => true])
        @endisset
        <link rel="stylesheet" href="{{ \WebBlocks\Cms\Support\WebBlocks::uiCssUrl() }}">
        <link rel="stylesheet" href="/cms/css/public.css">
        <link rel="stylesheet" href="{{ \WebBlocks\Cms\Support\WebBlocks::iconsCssUrl() }}">
        @isset($maintenanceSite)
            <script src="{{ \WebBlocks\Cms\Support\WebBlocks::uiJsUrl() }}" defer></script>
        @endisset
    </head>
    <body class="wb-public-body" data-wb-public-theme="canvas">
        @include('webblocks-cms::errors.message', [
            'code' => 503, 'text' => $maintenanceText, 'brand' => $maintenanceName, 'destination' => '',
        ])
    </body>
</html>
@endif
