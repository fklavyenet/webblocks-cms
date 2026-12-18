@php
  $siteAssets = collect($siteAssets ?? []);
@endphp

<div class="wb-card wb-card-muted">
  <div class="wb-card-header">
    <div class="wb-stack wb-gap-1">
      <strong>{{ $adminText('site_assets') }}</strong>
      <span class="wb-text-sm wb-text-muted">{{ $adminText('site_assets_help') }}</span>
    </div>
  </div>

  <div class="wb-card-body wb-stack wb-gap-4">
    @if (! $site->exists)
      <div class="wb-empty-state">
        <div class="wb-empty-title">{{ $adminText('save_site_first') }}</div>
        <div class="wb-empty-text">{{ $adminText('site_assets_existing_help') }}</div>
      </div>
    @else
      @if (! $canManageSiteSettings)
        <div class="wb-alert wb-alert--soft wb-alert-info">
          <div>
            <div class="wb-alert-title">{{ $adminText('read_only') }}</div>
            <div>{{ $adminText('site_assets_read_only_help') }}</div>
          </div>
        </div>
      @endif

      @foreach ($siteAssets as $asset)
        @php($isFailedAsset = old('_site_asset_type') === $asset['type'])
        @php($readiness = $asset['readiness'] ?? [])
        @php($isWritable = (bool) ($readiness['writable'] ?? true))
        <form method="POST" action="{{ route('admin.sites.assets.update', ['site' => $site, 'type' => $asset['type']]) }}" class="wb-card">
          @csrf
          @method('PUT')
          <input type="hidden" name="expected_checksum" value="{{ $asset['checksum'] }}">
          <input type="hidden" name="_site_asset_type" value="{{ $asset['type'] }}">

          <div class="wb-card-header wb-cluster wb-cluster-between wb-cluster-2">
            <div class="wb-stack wb-gap-1">
              <strong>{{ $asset['label'] }} {{ $adminText('override_suffix') }}</strong>
              <span class="wb-text-sm wb-text-muted"><code dir="ltr">/{{ $asset['relative_path'] }}</code></span>
            </div>

            <div class="wb-cluster wb-cluster-2 wb-flex-wrap">
              <span class="wb-text-sm wb-text-muted">
                @if ($asset['exists'])
                  {{ $adminText('file_size', ['size' => number_format((int) $asset['size'])]) }}
                @else
                  {{ $adminText('file_created_on_save') }}
                @endif
              </span>
              <span class="wb-status-pill {{ $isWritable ? ($asset['exists'] ? 'wb-status-active' : 'wb-status-pending') : 'wb-status-danger' }}">{{ $isWritable ? ($asset['exists'] ? $adminText('file_exists') : $adminText('ready_to_create')) : $adminText('not_writable') }}</span>
              <div class="wb-action-group">
                <a class="wb-btn wb-btn--outline wb-btn--neutral" href="{{ route('admin.sites.assets.history', [$site, $asset['type']]) }}"><i class="wb-icon wb-icon-history" aria-hidden="true"></i> {{ __('webblocks-cms::site-assets.history') }}</a>
                <a class="wb-btn wb-btn--outline wb-btn--neutral" href="{{ route('admin.sites.assets.download', [$site, $asset['type']]) }}"><i class="wb-icon wb-icon-download" aria-hidden="true"></i> {{ __('webblocks-cms::site-assets.download') }}</a>
              </div>
            </div>
          </div>

          <div class="wb-card-body wb-stack wb-gap-3">
            @if (! $isWritable)
              <div class="wb-alert wb-alert--soft wb-alert-warning">
                <div>
                  <div class="wb-alert-title">{{ $adminText('asset_not_writable') }}</div>
                  <div>{{ $readiness['problem'] ?? $adminText('asset_not_writable_help') }}</div>
                </div>
              </div>
            @endif

            <div class="wb-stack-2 wb-field">
              <label for="site_asset_{{ $asset['type'] }}_contents">{{ $asset['label'] }} {{ $adminText('contents_suffix') }}</label>
              <textarea dir="ltr"
                id="site_asset_{{ $asset['type'] }}_contents"
                name="contents"
                class="wb-input"
                rows="16"
                spellcheck="false"
                @disabled(! $canManageSiteSettings || ! $isWritable)
              >{{ $isFailedAsset ? old('contents', $asset['contents']) : $asset['contents'] }}</textarea>
              <div class="wb-text-sm wb-text-muted">{{ $adminText('asset_contents_help', ['label' => $asset['label']]) }}</div>
              <div class="wb-text-sm wb-text-muted">{{ __('webblocks-cms::site-assets.character_limit', ['count' => mb_strlen($asset['contents']), 'limit' => 300000]) }}</div>
              @if ($isFailedAsset)
                @error('contents')
                  <div class="wb-alert wb-alert--soft wb-alert-danger">{{ $message }}</div>
                @enderror
              @endif
            </div>
          </div>

          @if ($canManageSiteSettings)
            <div class="wb-card-footer wb-cluster wb-cluster-between wb-cluster-2">
              <span class="wb-text-sm wb-text-muted">{{ $adminText('checksum_guard', ['checksum' => $asset['checksum'] ? str($asset['checksum'])->limit(16, '') : $adminText('new_file')]) }}</span>
              <button type="submit" class="wb-btn wb-btn--solid wb-btn--primary" data-wb-action-label="{{ __('webblocks-cms::modal-submit.saving') }}" @disabled(! $isWritable)>{{ $adminText('save_asset', ['label' => $asset['label']]) }}</button>
            </div>
          @endif
        </form>
      @endforeach
    @endif
  </div>
</div>
