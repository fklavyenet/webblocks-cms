@php
    $brandMedia = app(\WebBlocks\Cms\Support\Media\BrandMedia::class);
    $lightIcons = $brandMedia->icons($faviconMedia ?? null);
    $darkIcons = $brandMedia->icons($darkFaviconMedia ?? null);
    $paired = $lightIcons && $darkIcons && $lightIcons !== $darkIcons;
    $sets = $paired ? ['light' => $lightIcons, 'dark' => $darkIcons] : ['default' => $lightIcons ?: $darkIcons];
@endphp
@if ($lightIcons || $darkIcons)
    @foreach ($sets as $mode => $icons)
        @foreach ($icons as $icon)
            @if ($icon['name'] === 'original')
                <link rel="icon" type="{{ $icon['type'] }}" sizes="any" href="{{ $icon['url'] }}" @if ($paired) media="(prefers-color-scheme: {{ $mode }})" @endif>
            @elseif ($icon['name'] === 'apple-touch-icon')
                @if ($loop->parent->first)
                    <link rel="apple-touch-icon" type="{{ $icon['type'] }}" sizes="180x180" href="{{ $icon['url'] }}">
                @endif
            @else
                <link rel="icon" type="{{ $icon['type'] }}" sizes="{{ $icon['width'] }}x{{ $icon['height'] }}" href="{{ $icon['url'] }}" @if ($paired) media="(prefers-color-scheme: {{ $mode }})" @endif>
            @endif
        @endforeach
    @endforeach
@elseif (($faviconUrl ?? '') !== '')
    <link rel="icon" href="{{ $faviconUrl }}">
    <link rel="shortcut icon" href="{{ $faviconUrl }}">
    <link rel="apple-touch-icon" href="{{ $faviconUrl }}">
@else
    @include('webblocks-cms::partials.product-favicons')
@endif
