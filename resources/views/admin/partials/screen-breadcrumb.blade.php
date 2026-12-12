<nav class="wb-breadcrumb" aria-label="{{ $label }}">
    <ol class="wb-breadcrumb-list">
        @foreach ($parents as $parent)
            <li class="wb-breadcrumb-item"><a class="wb-breadcrumb-link" href="{{ $parent['url'] }}">{{ $parent['label'] }}</a></li>
        @endforeach
        <li class="wb-breadcrumb-item"><span class="wb-breadcrumb-current" aria-current="page">{{ $current }}</span></li>
    </ol>
</nav>
