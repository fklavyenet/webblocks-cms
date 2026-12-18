<section class="wb-card">
  <div class="wb-card-header wb-cluster wb-cluster-between wb-flex-wrap">
    <h2 class="wb-card-title">{{ __('webblocks-cms::site-assets.fonts') }}</h2>
    @if ($canManageSiteSettings)
      <button type="button" class="wb-btn wb-btn--solid wb-btn--primary" data-wb-toggle="modal" data-wb-target="#site-font-upload" aria-haspopup="dialog"><i class="wb-icon wb-icon-plus" aria-hidden="true"></i> {{ __('webblocks-cms::site-assets.upload_font') }}</button>
    @endif
  </div>
  <div class="wb-card-body wb-stack wb-stack-4">
    <p>{{ __('webblocks-cms::site-assets.font_help') }}</p>
    <div class="wb-table-wrap">
      <table class="wb-table">
        <caption class="wb-sr-only">{{ __('webblocks-cms::site-assets.fonts') }}</caption>
        <thead><tr><th scope="col">{{ __('webblocks-cms::site-assets.filename') }}</th><th scope="col">{{ __('webblocks-cms::site-assets.size') }}</th><th scope="col">{{ __('webblocks-cms::site-assets.css_reference') }}</th>@if ($canManageSiteSettings)<th scope="col">{{ __('webblocks-cms::site-assets.actions') }}</th>@endif</tr></thead>
        <tbody>
          @forelse ($siteFonts as $font)
            <tr>
              <th scope="row" class="wb-table-wrap-text"><a href="{{ $font['public_path'] }}" download><bdi dir="ltr">{{ $font['filename'] }}</bdi></a></th>
              <td>{{ number_format($font['size']) }}</td>
              <td class="wb-table-wrap-text"><code dir="ltr">url("{{ $font['css_url'] }}") format("woff2")</code></td>
              @if ($canManageSiteSettings)
                <td class="wb-table-actions"><div class="wb-action-group"><button type="button" class="wb-action-btn wb-action-btn-delete" data-wb-toggle="modal" data-wb-target="#site-font-delete-{{ $font['checksum'] }}" aria-haspopup="dialog" data-wb-tooltip="{{ __('webblocks-cms::site-assets.delete_font') }}" aria-label="{{ __('webblocks-cms::site-assets.delete_font_named', ['filename' => $font['filename']]) }}"><i class="wb-icon wb-icon-trash" aria-hidden="true"></i></button></div></td>
              @endif
            </tr>
          @empty
            <tr><td colspan="{{ $canManageSiteSettings ? 4 : 3 }}">{{ __('webblocks-cms::site-assets.no_fonts') }}</td></tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </div>
  @include('webblocks-cms::admin.partials.pagination', ['paginator' => $siteFonts])
</section>

@if ($canManageSiteSettings)
  @push('overlays')
    <dialog class="wb-modal" id="site-font-upload" aria-labelledby="site-font-upload-title" @if ($errors->has('file')) data-wb-admin-autoload-overlay @endif>
      <div class="wb-modal-dialog">
        <div class="wb-modal-header">
          <h2 class="wb-modal-title" id="site-font-upload-title">{{ __('webblocks-cms::site-assets.upload_font') }}</h2>
          <button type="button" class="wb-modal-close" data-wb-dismiss="modal" aria-label="{{ __('webblocks-cms::admin.common.close_named', ['name' => __('webblocks-cms::site-assets.upload_font')]) }}"><i class="wb-icon wb-icon-x" aria-hidden="true"></i></button>
        </div>
        <form method="POST" action="{{ route('admin.sites.assets.fonts.store', $site) }}" enctype="multipart/form-data" data-wb-action-label="{{ __('webblocks-cms::modal-submit.saving') }}">
          @csrf
          <input type="hidden" name="_site_asset_type" value="fonts">
          <div class="wb-modal-body wb-stack wb-stack-3">
            <div class="wb-field">
              <label for="site-font-file">{{ __('webblocks-cms::site-assets.font_file') }}</label>
              <input id="site-font-file" class="wb-file" type="file" name="file" accept=".woff2,font/woff2" required aria-describedby="site-font-help" @if ($errors->has('file')) aria-invalid="true" @endif>
              <p id="site-font-help" class="wb-text-sm wb-text-muted">{{ __('webblocks-cms::site-assets.font_limit') }}</p>
              @error('file')<div class="wb-alert wb-alert--soft wb-alert-danger" role="alert">{{ $message }}</div>@enderror
            </div>
          </div>
          <div class="wb-modal-footer"><button class="wb-btn wb-btn--solid wb-btn--primary" type="submit">{{ __('webblocks-cms::site-assets.upload_font') }}</button><button type="button" class="wb-btn wb-btn--outline wb-btn--neutral" data-wb-dismiss="modal">{{ __('webblocks-cms::site-assets.cancel') }}</button></div>
        </form>
      </div>
    </dialog>
    @foreach ($siteFonts as $font)
      @component('webblocks-cms::admin.partials.destructive-confirmation-modal', [
        'id' => 'site-font-delete-'.$font['checksum'],
        'nativeDialog' => true,
        'title' => __('webblocks-cms::site-assets.delete_font'),
        'description' => __('webblocks-cms::site-assets.delete_font_warning'),
        'action' => route('admin.sites.assets.fonts.destroy', [$site, $font['filename']]),
        'submitLabel' => __('webblocks-cms::site-assets.delete_font'),
        'cancelLabel' => __('webblocks-cms::site-assets.cancel'),
      ])
        <p class="wb-overflow-x-auto"><code dir="ltr">{{ $font['filename'] }}</code></p>
        <input type="hidden" name="confirmed" value="1">
        <input type="hidden" name="expected_checksum" value="{{ $font['checksum'] }}">
      @endcomponent
    @endforeach
  @endpush
@endif
