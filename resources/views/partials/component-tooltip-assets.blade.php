@php($componentTooltipsPath = public_path('cms/js/component-tooltips.js'))
@if (is_file($componentTooltipsPath))
    <script src="{{ asset('cms/js/component-tooltips.js') }}?v={{ filemtime($componentTooltipsPath) }}" defer></script>
@endif
