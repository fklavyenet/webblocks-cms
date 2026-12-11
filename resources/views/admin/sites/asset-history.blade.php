@extends('webblocks-cms::layouts.admin', ['title' => __('webblocks-cms::site-assets.history_title', ['type' => $asset['label']]).' · '.$site->name])
@section('content')
  @include('webblocks-cms::admin.partials.page-header', ['title' => __('webblocks-cms::site-assets.history_title', ['type' => $asset['label']]), 'description' => $site->name])
  @include('webblocks-cms::admin.partials.flash')
  <p class="wb-mb-4"><a class="wb-btn wb-btn-secondary" href="{{ route('admin.site-assets.index', ['site' => $site, 'tab' => $asset['type']]) }}">{{ __('webblocks-cms::site-assets.back') }}</a></p>
  <section class="wb-card">
    <div class="wb-card-body">
      <p class="wb-mb-4">{{ __('webblocks-cms::site-assets.history_help') }}</p>
      <div class="wb-table-wrap"><table class="wb-table">
        <caption class="wb-sr-only">{{ __('webblocks-cms::site-assets.history') }}</caption>
        <thead><tr><th scope="col">{{ __('webblocks-cms::site-assets.saved_at') }}</th><th scope="col">{{ __('webblocks-cms::site-assets.size') }}</th><th scope="col">{{ __('webblocks-cms::site-assets.actions') }}</th></tr></thead>
        <tbody>
          @forelse ($revisions as $revision)
            <tr><th scope="row"><bdi dir="ltr">{{ \Carbon\Carbon::createFromFormat('YmdHis', $revision['created_at'])->format('Y-m-d H:i:s') }}</bdi></th><td>{{ number_format($revision['size']) }}</td><td class="wb-table-actions"><div class="wb-action-group"><a class="wb-btn wb-btn-secondary wb-btn-sm" href="{{ route('admin.sites.assets.revision', [$site, $asset['type'], $revision['id']]) }}">{{ __('webblocks-cms::site-assets.review') }}</a></div></td></tr>
          @empty
            <tr><td colspan="3">{{ __('webblocks-cms::site-assets.no_history') }}</td></tr>
          @endforelse
        </tbody>
      </table></div>
    </div>
    @include('webblocks-cms::admin.partials.pagination', ['paginator' => $revisions])
  </section>
@endsection
