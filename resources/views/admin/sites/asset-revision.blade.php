@extends('webblocks-cms::layouts.admin', ['title' => __('webblocks-cms::site-assets.history_title', ['type' => $asset['label']]).' · '.$site->name])
@section('content')
  @include('webblocks-cms::admin.partials.page-header', ['title' => __('webblocks-cms::site-assets.history_title', ['type' => $asset['label']]), 'description' => $site->name])
  @include('webblocks-cms::admin.partials.flash')
  <section class="wb-card">
    <div class="wb-card-body wb-stack wb-stack-4">
      <label for="site-asset-revision">{{ __('webblocks-cms::site-assets.saved_contents') }}</label>
      <textarea id="site-asset-revision" class="wb-textarea wb-font-mono" rows="20" dir="ltr" readonly>{{ $snapshot['contents'] }}</textarea>
      <details class="wb-collapse-panel"><summary class="wb-collapse-trigger">{{ __('webblocks-cms::site-assets.checksum') }}</summary><div class="wb-collapse-body"><div class="wb-overflow-x-auto"><code dir="ltr">{{ $snapshot['checksum'] }}</code></div></div></details>
    </div>
    <div class="wb-card-footer wb-cluster wb-cluster-2">
      <a class="wb-btn wb-btn-secondary" href="{{ route('admin.sites.assets.history', [$site, $asset['type']]) }}">{{ __('webblocks-cms::site-assets.history') }}</a>
      <a class="wb-btn wb-btn-secondary" href="{{ route('admin.sites.assets.revision', [$site, $asset['type'], $snapshot['id'], 'download' => 1]) }}">{{ __('webblocks-cms::site-assets.download') }}</a>
      @if ($canRestore)
        <button type="button" class="wb-btn wb-btn-primary" data-wb-toggle="modal" data-wb-target="#site-asset-restore" aria-haspopup="dialog">{{ __('webblocks-cms::site-assets.restore') }}</button>
      @endif
    </div>
  </section>
  @if ($canRestore)
    <div class="wb-modal" id="site-asset-restore" role="dialog" aria-modal="true" aria-labelledby="site-asset-restore-title">
      <div class="wb-modal-dialog">
        <form method="POST" action="{{ route('admin.sites.assets.restore', [$site, $asset['type'], $snapshot['id']]) }}">
          @csrf
          <input type="hidden" name="expected_checksum" value="{{ $asset['checksum'] }}">
          <input type="hidden" name="confirmed" value="1">
          <div class="wb-modal-header"><h2 class="wb-modal-title" id="site-asset-restore-title">{{ __('webblocks-cms::site-assets.restore') }}</h2><button type="button" class="wb-modal-close" data-wb-dismiss="modal" aria-label="{{ __('webblocks-cms::site-assets.cancel') }}"></button></div>
          <div class="wb-modal-body"><p>{{ __('webblocks-cms::site-assets.restore_warning') }}</p></div>
          <div class="wb-modal-footer"><button type="button" class="wb-btn wb-btn-secondary" data-wb-dismiss="modal">{{ __('webblocks-cms::site-assets.cancel') }}</button><button type="submit" class="wb-btn wb-btn-primary" data-wb-action-label="{{ __('webblocks-cms::modal-submit.saving') }}">{{ __('webblocks-cms::site-assets.restore') }}</button></div>
        </form>
      </div>
    </div>
  @endif
@endsection
