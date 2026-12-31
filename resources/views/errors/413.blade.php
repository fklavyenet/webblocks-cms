@php
    use WebBlocks\Cms\Support\WebBlocks;
    use WebBlocks\Cms\Support\Translations\LocaleDirection;

    $brand = $panel ? WebBlocks::name() : trim((string) $site?->publicDisplayName());
@endphp
<!DOCTYPE html>
<html data-mode="auto" lang="{{ str_replace('_', '-', $locale) }}" data-wb-cms-direction dir="{{ LocaleDirection::for($locale) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex, nofollow">
        <title>{{ $panel ? WebBlocks::browserTitle($text('title')) : $text('title').($brand !== '' ? ' · '.$brand : '') }}</title>
        @if ($panel)
            @include('webblocks-cms::partials.product-favicons')
        @else
            @include('webblocks-cms::partials.site-favicons', ['faviconMedia' => $site?->faviconAsset, 'darkFaviconMedia' => $site?->darkFaviconMedia])
        @endif
        <link rel="stylesheet" href="{{ WebBlocks::uiCssUrl() }}">
        <link rel="stylesheet" href="/cms/css/public.css">
        <link rel="stylesheet" href="{{ WebBlocks::iconsCssUrl() }}">
        <script src="{{ WebBlocks::uiJsUrl() }}" defer></script>
    </head>
    <body class="wb-public-body" data-wb-public-theme="canvas">
        @include('webblocks-cms::errors.message', ['code' => 413])
    </body>
</html>
