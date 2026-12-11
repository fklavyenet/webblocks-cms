<section class="wb-card">
  <div class="wb-card-header"><h2 class="wb-card-title">{{ __('webblocks-cms::site-assets.fonts') }}</h2></div>
  <div class="wb-card-body wb-stack wb-stack-4">
    <p>{{ __('webblocks-cms::site-assets.font_help') }}</p>
    @if ($canManageSiteSettings)
      <form method="POST" action="{{ route('admin.sites.assets.fonts.store', $site) }}" enctype="multipart/form-data" class="wb-stack wb-stack-3">
        @csrf
        <div class="wb-field">
          <label for="site-font-file">{{ __('webblocks-cms::site-assets.font_file') }}</label>
          <input id="site-font-file" class="wb-file" type="file" name="file" accept=".woff2,font/woff2" required aria-describedby="site-font-help">
          <p id="site-font-help" class="wb-text-sm wb-text-muted">{{ __('webblocks-cms::site-assets.font_limit') }}</p>
          @error('file')<div class="wb-alert wb-alert-danger">{{ $message }}</div>@enderror
        </div>
        <div><button class="wb-btn wb-btn-primary" type="submit" data-wb-action-label="{{ __('webblocks-cms::modal-submit.saving') }}">{{ __('webblocks-cms::site-assets.upload_font') }}</button></div>
      </form>
    @endif
    <div class="wb-table-wrap">
      <table class="wb-table">
        <caption class="wb-sr-only">{{ __('webblocks-cms::site-assets.fonts') }}</caption>
        <thead><tr><th scope="col">{{ __('webblocks-cms::site-assets.filename') }}</th><th scope="col">{{ __('webblocks-cms::site-assets.size') }}</th><th scope="col">{{ __('webblocks-cms::site-assets.css_reference') }}</th></tr></thead>
        <tbody>
          @forelse ($siteFonts as $font)
            <tr><th scope="row" class="wb-table-wrap-text"><a href="{{ $font['public_path'] }}" download><bdi dir="ltr">{{ $font['filename'] }}</bdi></a></th><td>{{ number_format($font['size']) }}</td><td class="wb-table-wrap-text"><code dir="ltr">url("{{ $font['css_url'] }}") format("woff2")</code></td></tr>
          @empty
            <tr><td colspan="3">{{ __('webblocks-cms::site-assets.no_fonts') }}</td></tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </div>
  @include('webblocks-cms::admin.partials.pagination', ['paginator' => $siteFonts])
</section>
