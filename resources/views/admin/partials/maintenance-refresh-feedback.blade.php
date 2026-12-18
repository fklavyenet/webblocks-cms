@if (session('maintenance_refresh_pending'))
    <div class="wb-alert wb-alert--soft wb-alert-warning wb-mb-4" role="status">
        <div>{{ app(\WebBlocks\Cms\Support\Translations\CmsTranslator::class)->get('maintenance_reports.refresh_pending', app(\WebBlocks\Cms\Support\Translations\AdminLocaleResolver::class)->locale()) }} <a class="wb-link" href="{{ route('admin.jobs.index', ['tab' => 'history']) }}">{{ app(\WebBlocks\Cms\Support\Translations\CmsTranslator::class)->get('jobs.title', app(\WebBlocks\Cms\Support\Translations\AdminLocaleResolver::class)->locale()) }}</a></div>
    </div>
@endif
