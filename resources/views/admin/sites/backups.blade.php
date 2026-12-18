@php
    use WebBlocks\Cms\Support\Admin\AdminScreenTitle as ScreenTitle;
    $screenTitle = ScreenTitle::workspace('site_backups', $site);
@endphp
@extends('webblocks-cms::layouts.admin', ['title' => $screenTitle])
@section('content')
  @include('webblocks-cms::admin.partials.page-header', ['title' => $screenTitle])
  @include('webblocks-cms::admin.partials.flash')
  <div class="wb-stack wb-stack-4">
    <p>{{ __('webblocks-cms::site-backups.help') }}</p>
    <p><a class="wb-btn wb-btn--outline wb-btn--neutral" href="{{ route('admin.sites.index') }}">{{ __('webblocks-cms::site-backups.back') }}</a></p>
    @if ($canCreate)
      <section class="wb-card">
        <form method="POST" action="{{ route('admin.sites.backups.store', $site) }}">
          @csrf
          <div class="wb-card-body"><button class="wb-btn wb-btn--solid wb-btn--primary" type="submit" data-wb-action-label="{{ __('webblocks-cms::site-backups.creating') }}">{{ __('webblocks-cms::site-backups.create') }}</button></div>
        </form>
      </section>
    @endif
    <section class="wb-card">
      <div class="wb-card-body">@include('webblocks-cms::admin.partials.date-timezone')
<div class="wb-table-wrap"><table class="wb-table">
        <caption class="wb-sr-only">{{ __('webblocks-cms::site-backups.title') }}</caption>
        <thead><tr><th scope="col">{{ __('webblocks-cms::site-backups.created_at') }}</th><th scope="col">{{ __('webblocks-cms::site-backups.status') }}</th><th scope="col">{{ __('webblocks-cms::site-backups.size') }}</th><th scope="col">{{ __('webblocks-cms::site-backups.actions') }}</th></tr></thead>
        <tbody>
          @forelse ($backups as $backup)
            <tr><th scope="row">@include('webblocks-cms::admin.partials.date-time', ['dateValue' => $backup->created_at, 'dateSeconds' => true, 'dateMissing' => 'not_recorded'])</th><td>{{ __('webblocks-cms::site-backups.status_'.$backup->status) }}</td><td>{{ $backup->humanArchiveSize() }}</td><td class="wb-table-actions"><div class="wb-action-group">@if ($backup->isCompleted())<a class="wb-btn wb-btn--outline wb-btn--neutral wb-btn-sm" href="{{ route('admin.sites.backups.download', [$site, $backup]) }}">{{ __('webblocks-cms::site-backups.download') }}</a>@endif</div></td></tr>
          @empty
            <tr><td colspan="4">{{ __('webblocks-cms::site-backups.empty') }}</td></tr>
          @endforelse
        </tbody>
      </table></div></div>
      @include('webblocks-cms::admin.partials.pagination', ['paginator' => $backups])
    </section>
  </div>
@endsection
