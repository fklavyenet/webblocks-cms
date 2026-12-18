@php
    $refreshLocale = app(\WebBlocks\Cms\Support\Translations\AdminLocaleResolver::class)->locale();
    $refreshTranslator = app(\WebBlocks\Cms\Support\Translations\CmsTranslator::class);
@endphp
<form class="wb-cms-maintenance-refresh" method="POST" action="{{ route('admin.system.health.refresh') }}">
    @csrf
    @php($scope = $refreshScope ?? (($refreshCleanupTab ?? null) ? 'maintenance' : 'checks'))
    <input type="hidden" name="scope" value="{{ $scope }}">
    @if ($refreshSiteId ?? null)
        <input type="hidden" name="site_id" value="{{ $refreshSiteId }}">
    @endif
    @if ($refreshCleanupTab ?? null)
        <input type="hidden" name="cleanup_tab" value="{{ $refreshCleanupTab }}">
    @endif
    <button type="submit" class="wb-btn wb-btn--outline wb-btn--neutral" data-wb-busy data-wb-busy-label="{{ $refreshTranslator->get('maintenance_workspace.'.($scope === 'checks' ? 'checks_pending' : 'reports_pending'), $refreshLocale) }}">
        <i class="wb-icon wb-icon-refresh-cw" aria-hidden="true"></i>
        <span data-wb-busy-text>{{ $refreshTranslator->get('maintenance_workspace.'.($scope === 'checks' ? 'checks' : 'reports'), $refreshLocale) }}</span>
    </button>
</form>
