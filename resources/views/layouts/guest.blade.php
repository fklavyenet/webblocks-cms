@php
    use WebBlocks\Cms\Support\Translations\AdminLocaleResolver;
    use WebBlocks\Cms\Support\Translations\CmsTranslator;

    $guestLocaleCode = $guestLocaleCode ?? app(AdminLocaleResolver::class)->locale();
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', $guestLocaleCode) }}" data-wb-cms-direction dir="{{ \WebBlocks\Cms\Support\Translations\LocaleDirection::for($guestLocaleCode) }}">
    @php
        use WebBlocks\Cms\Support\WebBlocks;

        $guestTranslator = app(CmsTranslator::class);
        $guestText = static fn (string $key, array $replace = []) => $guestTranslator->admin($key, $guestLocaleCode, $replace);
        $guestCssPath = public_path('cms/css/guest.css');
    @endphp

    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        @include('webblocks-cms::partials.head-meta', [
            'title' => WebBlocks::browserTitle($title ?? null),
            'brandName' => WebBlocks::name(),
            'faviconUrl' => '',
            'metaDescription' => $metaDescription ?? config('app.slogan'),
        ])

        <link rel="stylesheet" href="{{ WebBlocks::uiCssUrl() }}">
        <link rel="stylesheet" href="{{ WebBlocks::iconsCssUrl() }}">
        @include('webblocks-cms::partials.direction-assets')
        @if (is_file($guestCssPath))
            <link rel="stylesheet" href="{{ asset('cms/css/guest.css') }}?v={{ filemtime($guestCssPath) }}">
        @endif
        @include('webblocks-cms::partials.feedback-styles')
    </head>
    <body data-wb-action-progress="false" class="wb-cms-guest-page" data-wb-action-feedback data-wb-action-label="{{ $guestTranslator->get('modal-submit.processing', $guestLocaleCode) }}">
        <main>
            @yield('content')
        </main>

        <script src="{{ WebBlocks::uiJsUrl() }}" defer></script>
        @include('webblocks-cms::partials.component-tooltip-assets')
    </body>
</html>
