@php
    $locale = app(\WebBlocks\Cms\Support\Translations\AdminLocaleResolver::class)->locale();
    $translator = app(\WebBlocks\Cms\Support\Translations\CmsTranslator::class);
    $r = fn ($key, $replace = []) => $translator->get('revision-storage.'.$key, $locale, $replace);
    $j = fn ($key, $replace = []) => $translator->get('jobs.'.$key, $locale, $replace);
    $query = ['scope_type' => $scope->scope_type, 'site_id' => $scope->site_id, 'owner_kind' => $scope->owner_kind, 'owner_id' => $scope->owner_id,
        'action' => $scope->activate_limit ? 'activate' : (($scope->page_keep ?? $scope->shared_keep) === 0 ? 'purge' : 'keep'), 'page_keep' => max(1, $scope->page_keep ?? 3), 'shared_keep' => max(1, $scope->shared_keep ?? 3)];
@endphp
@extends('webblocks-cms::layouts.admin', ['title' => $r('title')])
@section('content')
    @include('webblocks-cms::admin.partials.page-header', ['title' => $r('title'), 'description' => null])
    @include('webblocks-cms::admin.partials.flash')
    <section class="wb-card" data-wb-job-summary data-wb-job-record="{{ $run->id }}">
        <div class="wb-card-header"><h2 class="wb-m-0 wb-text-base">{{ $r('job') }} #{{ $run->id }}</h2></div>
        <div class="wb-card-body wb-stack wb-stack-3">
            <div class="wb-table-wrap"><table class="wb-table"><tbody>
                <tr><th scope="row" class="wb-table-key">{{ $j('state') }}</th><td data-wb-job-state>{{ \WebBlocks\Cms\Support\Jobs\JobProgress::stateLabel($run, $locale) }}</td></tr>
                <tr><th scope="row" class="wb-table-key">{{ $r('owners') }}</th><td data-wb-job-progress>{{ \WebBlocks\Cms\Support\Jobs\JobProgress::progressLabel($run, $locale) }}</td></tr>
                <tr><th scope="row" class="wb-table-key">{{ $r('deleted') }}</th><td>{{ number_format($scope->deleted_revisions) }}</td></tr>
                <tr><th scope="row" class="wb-table-key">{{ $r('converted') }}</th><td>{{ number_format($scope->converted_revisions) }}</td></tr>
            </tbody></table></div>
            @if (in_array($run->state, ['queued', 'running'], true))
                <div data-wb-job-runner data-run-id="{{ $run->id }}" data-label="{{ $r('job') }}" data-autostart="{{ (int) session('job_manual_run') === $run->id ? 'true' : 'false' }}" data-pause-url="{{ route('admin.jobs.transition', $run) }}" data-progress-url="{{ route('admin.jobs.progress', $run) }}" data-results-url="{{ route('admin.revision-maintenance.show', $run) }}"><button class="wb-btn wb-btn--solid wb-btn--primary" type="button" data-wb-job-start data-url="{{ route('admin.jobs.step', $run) }}">{{ $j('run') }}</button><p role="status" aria-live="polite" data-wb-job-status></p></div>
            @elseif ($run->state === 'complete')<p class="wb-alert wb-alert--soft wb-alert-success">{{ $r('completed', ['count' => $scope->deleted_revisions, 'converted' => $scope->converted_revisions]) }}</p>
            @else<p class="wb-alert wb-alert--soft wb-alert-warning">{{ $r('resume_preview') }}</p>@endif
        </div>
        <div class="wb-card-footer"><a class="wb-btn wb-btn--outline wb-btn--neutral" href="{{ route('admin.revision-maintenance.index', $query) }}">{{ $r('preview') }}</a></div>
    </section>
@endsection
@push('overlays')
    @include('webblocks-cms::admin.partials.job-progress')
@endpush
@push('scripts')
    <script src="{{ asset('cms/js/admin/jobs.js') }}" defer></script>
@endpush
