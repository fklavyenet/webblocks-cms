{{-- CMS-scoped compatibility for the physical geometry in the pinned UI.
     Shared WebBlocks overlay/focus/interaction ownership is unchanged. --}}
<link rel="stylesheet" href="{{ asset('cms/css/direction.css') }}?v={{ \WebBlocks\Cms\Support\WebBlocks::VERSION }}">
@unless (isset($themePreview))
  <script src="{{ asset('cms/js/direction.js') }}?v={{ \WebBlocks\Cms\Support\WebBlocks::VERSION }}" defer></script>
@endunless
