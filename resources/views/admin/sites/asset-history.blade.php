@extends('webblocks-cms::layouts.admin', ['title' => $screenTitle])
@section('content')
  @include('webblocks-cms::admin.partials.page-header', ['title' => $screenTitle, 'actions' => '<a class="wb-btn wb-btn--outline wb-btn--neutral" href="'.e(route('admin.site-assets.index', ['site' => $site, 'tab' => $asset['type']])).'">'.e(__('webblocks-cms::site-assets.back')).'</a>'])
  @include('webblocks-cms::admin.partials.flash')
  <section class="wb-card" data-wb-admin-bulk-listing>
    <div class="wb-card-body">
      <p class="wb-mb-4">{{ __('webblocks-cms::site-assets.history_help') }}</p>
      <p class="wb-mb-4">{{ __('webblocks-cms::site-assets.history_limit_summary', ['count' => $historyLimit]) }}</p>
      @if ($canManageHistory && $revisions->isNotEmpty())
        @include('webblocks-cms::admin.partials.listing-bulk-actions', ['label' => __('webblocks-cms::site-assets.selected'), 'deleteTarget' => '#delete-asset-history', 'deleteLabel' => __('webblocks-cms::site-assets.delete_selected')])
      @endif
      @include('webblocks-cms::admin.partials.date-timezone')
      <div class="wb-table-wrap"><table class="wb-table">
        <caption class="wb-sr-only">{{ __('webblocks-cms::site-assets.history') }}</caption>
        <thead><tr>@if ($canManageHistory)<th scope="col"><label class="wb-check"><input type="checkbox" @disabled($revisions->isEmpty()) data-wb-admin-select-all-visible aria-label="{{ __('webblocks-cms::site-assets.select_visible') }}"></label></th>@endif<th scope="col">{{ __('webblocks-cms::site-assets.saved_at') }}</th><th scope="col">{{ __('webblocks-cms::site-assets.size') }}</th><th scope="col">{{ __('webblocks-cms::site-assets.actions') }}</th></tr></thead>
        <tbody>
          @forelse ($revisions as $revision)
            @php($savedAt = \Carbon\Carbon::createFromFormat('YmdHis', $revision['created_at'])->format('Y-m-d H:i:s'))
            <tr>
              @if ($canManageHistory)<td><label class="wb-check"><input type="checkbox" value="{{ $revision['id'] }}" data-wb-admin-row-select aria-label="{{ __('webblocks-cms::site-assets.select_version', ['date' => $savedAt]) }}"></label></td>@endif
              <th scope="row" class="wb-table-nowrap">@include('webblocks-cms::admin.partials.date-time', ['dateValue' => \Carbon\CarbonImmutable::createFromFormat('YmdHis', $revision['created_at']), 'dateSeconds' => true])</th><td class="wb-table-nowrap">{{ number_format($revision['size']) }}</td>
              <td class="wb-table-actions"><div class="wb-action-group">
                <a class="wb-action-btn" href="{{ route('admin.sites.assets.revision', [$site, $asset['type'], $revision['id']]) }}" aria-label="{{ __('webblocks-cms::site-assets.review_named', ['date' => $savedAt]) }}" data-wb-tooltip="{{ __('webblocks-cms::site-assets.review') }}"><i class="wb-icon wb-icon-eye" aria-hidden="true"></i></a>
                <a class="wb-action-btn" href="{{ route('admin.sites.assets.revision', [$site, $asset['type'], $revision['id'], 'download' => 1]) }}" aria-label="{{ __('webblocks-cms::site-assets.download_named', ['date' => $savedAt]) }}" data-wb-tooltip="{{ __('webblocks-cms::site-assets.download') }}"><i class="wb-icon wb-icon-download" aria-hidden="true"></i></a>
              </div></td>
            </tr>
          @empty
            <tr><td colspan="{{ $canManageHistory ? 4 : 3 }}">{{ __('webblocks-cms::site-assets.no_history') }}</td></tr>
          @endforelse
        </tbody>
      </table></div>
    </div>
    @include('webblocks-cms::admin.partials.pagination', ['paginator' => $revisions])
  </section>
@endsection
@push('overlays')
  @if ($canManageHistory && $revisions->isNotEmpty())
    @component('webblocks-cms::admin.partials.destructive-confirmation-modal', [
      'id' => 'delete-asset-history', 'title' => __('webblocks-cms::site-assets.delete_selected'),
      'nativeDialog' => true,
      'description' => __('webblocks-cms::site-assets.delete_history_warning'), 'pendingOperation' => 'deleting',
      'action' => route('admin.sites.assets.history.delete', [$site, $asset['type']]), 'method' => 'DELETE',
      'submitLabel' => __('webblocks-cms::site-assets.delete_selected'),
      'formAttributes' => ['data-wb-admin-bulk-delete-form' => true, 'data-wb-admin-bulk-input-name' => 'revision_ids[]'],
      'submitAttributes' => ['data-wb-admin-bulk-delete-submit' => true, 'disabled' => true],
    ])
      <input type="hidden" name="confirmed" value="1">
      <p><span data-wb-admin-bulk-modal-count>0</span> {{ __('webblocks-cms::site-assets.selected') }}</p>
      <div data-wb-admin-bulk-inputs></div>
    @endcomponent
  @endif
@endpush
@push('scripts')<script src="{{ asset('cms/js/admin/listing-bulk-actions.js') }}?v={{ \WebBlocks\Cms\Support\WebBlocks::VERSION }}" defer></script>@endpush
