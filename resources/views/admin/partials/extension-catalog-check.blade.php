<div class="wb-cluster wb-flex-wrap">
    @if ($catalogUpdateStatus['available'])
        @if ($catalogUpdateStatus['checked_at'])
            <span class="wb-text-sm wb-text-muted">{{ __('webblocks-cms::admin.system_plugins_index.catalog_checked_at', ['time' => \Illuminate\Support\Carbon::createFromTimestamp($catalogUpdateStatus['checked_at'], config('app.timezone'))->format('Y-m-d H:i')]) }}</span>
        @endif
        <form method="POST" action="{{ route($catalogRoute.'.check-catalog-updates', $searchQuery) }}" data-wb-action-label="{{ __('webblocks-cms::modal-submit.checking') }}">
            @csrf
            <button type="submit" class="wb-btn wb-btn--outline wb-btn--neutral wb-btn-sm">
                <i class="wb-icon wb-icon-refresh-cw" aria-hidden="true"></i>
                {{ __('webblocks-cms::admin.system_plugins_index.check_catalog_updates') }}
            </button>
        </form>
    @endif
    @if ($uploadAvailable)
        @include('webblocks-cms::admin.partials.extension-upload-button', ['target' => $uploadTarget])
    @endif
</div>
