@php($siteIcons = app(\WebBlocks\Cms\Support\Media\BrandMedia::class)->icons($faviconMedia ?? null))
@if ($siteIcons !== [] && ! (($siteIcons[0]['name'] ?? '') === 'original'))
    @foreach ($siteIcons as $siteIcon)
        <link rel="{{ $siteIcon['name'] === 'apple-touch-icon' ? 'apple-touch-icon' : 'icon' }}" type="{{ $siteIcon['type'] }}" sizes="{{ $siteIcon['width'] }}x{{ $siteIcon['height'] }}" href="{{ $siteIcon['url'] }}">
    @endforeach
@elseif (($faviconUrl ?? '') !== '')
    <link rel="icon" href="{{ $faviconUrl }}">
    <link rel="shortcut icon" href="{{ $faviconUrl }}">
    <link rel="apple-touch-icon" href="{{ $faviconUrl }}">
@else
    @include('webblocks-cms::partials.product-favicons')
@endif
