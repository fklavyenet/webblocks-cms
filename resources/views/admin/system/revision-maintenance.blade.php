@php
    $locale = app(\WebBlocks\Cms\Support\Translations\AdminLocaleResolver::class)->locale();
    $translator = app(\WebBlocks\Cms\Support\Translations\CmsTranslator::class);
    $r = fn ($key, $replace = []) => $translator->get('revision-storage.'.$key, $locale, $replace);
    $action = request('action', 'purge');
    $pageKeep = (int) old('page_keep', $formLimits['page']);
    $sharedKeep = (int) old('shared_keep', $formLimits['shared']);
@endphp
@extends('webblocks-cms::layouts.admin', ['title' => $r('title')])
@section('content')
    @include('webblocks-cms::admin.partials.page-header', ['title' => $r('title'), 'description' => $r('help')])
    @include('webblocks-cms::admin.partials.flash')
    <form method="GET" action="{{ route('admin.revision-maintenance.index') }}" class="wb-card wb-mb-4">
        <div class="wb-card-header"><h2 class="wb-m-0 wb-text-base">{{ $r('scope') }}</h2></div>
        <div class="wb-card-body wb-stack wb-stack-3">
            @if ($owner)
                <p>{{ $owner instanceof \WebBlocks\Cms\Models\Page ? $owner->title : $owner->name }}</p>
                <input type="hidden" name="scope_type" value="owner"><input type="hidden" name="site_id" value="{{ $scope['site_id'] }}"><input type="hidden" name="owner_kind" value="{{ $scope['owner_kind'] }}"><input type="hidden" name="owner_id" value="{{ $scope['owner_id'] }}">
            @else
                <div class="wb-grid wb-grid-2 wb-gap-3">
                    <div class="wb-field"><label class="wb-label" for="revision-scope">{{ $r('scope') }}</label><select class="wb-select" id="revision-scope" name="scope_type">@if ($isSystem)<option value="installation" @selected($scope['scope_type'] === 'installation')>{{ $r('installation') }}</option>@endif<option value="site" @selected($scope['scope_type'] === 'site')>{{ $r('site') }}</option></select></div>
                    <div class="wb-field"><label class="wb-label" for="revision-site">{{ $r('site') }}</label><select class="wb-select" id="revision-site" name="site_id">@foreach ($sites as $site)<option value="{{ $site->id }}" @selected($scope['site_id'] === $site->id)>{{ $site->name }}</option>@endforeach</select></div>
                    <div class="wb-field"><label class="wb-label" for="revision-kind">{{ $r('kind') }}</label><select class="wb-select" id="revision-kind" name="owner_kind">@foreach (['both', 'page', 'shared_slot'] as $kind)<option value="{{ $kind }}" @selected($scope['owner_kind'] === $kind)>{{ $r($kind) }}</option>@endforeach</select></div>
                </div>
            @endif
            <div class="wb-field"><label class="wb-label" for="revision-action">{{ $r('operation') }}</label><select class="wb-select" id="revision-action" name="action">@foreach (['purge', 'keep', ...($isSystem && ! $owner ? ['activate'] : [])] as $choice)<option value="{{ $choice }}" @selected($action === $choice)>{{ $r($choice) }}</option>@endforeach</select></div>
            <p class="wb-text-muted" id="revision-limit-help">{{ $r('limit_help') }}</p>
            <div class="wb-grid wb-grid-2 wb-gap-3">
                <div class="wb-field"><label class="wb-label" for="revision-page-limit">{{ $r('page_limit') }}</label><input class="wb-input" id="revision-page-limit" type="number" name="page_keep" value="{{ $pageKeep }}" min="1" max="1000" required aria-describedby="revision-limit-help"></div>
                <div class="wb-field"><label class="wb-label" for="revision-shared-limit">{{ $r('shared_limit') }}</label><input class="wb-input" id="revision-shared-limit" type="number" name="shared_keep" value="{{ $sharedKeep }}" min="1" max="1000" required aria-describedby="revision-limit-help"></div>
            </div>
        </div>
        <div class="wb-card-footer"><button class="wb-btn wb-btn--solid wb-btn--primary" type="submit">{{ $r('preview') }}</button></div>
    </form>
    <section class="wb-card">
        <div class="wb-card-header"><h2 class="wb-m-0 wb-text-base">{{ $r('preview') }}</h2></div>
        <div class="wb-card-body wb-stack wb-stack-3">
            <div class="wb-table-wrap"><table class="wb-table"><tbody>
                <tr><th scope="row" class="wb-table-key">{{ $r('scope') }}</th><td>{{ $scopeLabel }}</td></tr>
                <tr><th scope="row" class="wb-table-key">{{ $r('operation') }}</th><td>{{ $r($action) }}</td></tr>
                <tr><th scope="row" class="wb-table-key">{{ $r('owners') }}</th><td>{{ number_format($preview['owner_count']) }}</td></tr>
                <tr><th scope="row" class="wb-table-key">{{ $r('revisions') }}</th><td>{{ number_format($preview['revision_count']) }}</td></tr>
                <tr><th scope="row" class="wb-table-key">{{ $r('logical_bytes') }}</th><td>{{ number_format($preview['logical_bytes']) }} B</td></tr>
                @if ($action !== 'purge')<tr><th scope="row" class="wb-table-key">{{ $r('page_limit') }}</th><td>{{ $scope['page_keep'] ?? '—' }}</td></tr><tr><th scope="row" class="wb-table-key">{{ $r('shared_limit') }}</th><td>{{ $scope['shared_keep'] ?? '—' }}</td></tr>@endif
            </tbody></table></div>
            <p>{{ $r('preview_help') }}</p>
            <p class="wb-alert wb-alert--soft wb-alert-warning">{{ $r('confirmation') }}</p>
        </div>
        <div class="wb-card-footer"><button type="button" class="wb-btn wb-btn--solid wb-btn--danger" data-wb-toggle="modal" data-wb-target="#revision-maintenance-confirm">{{ $r('start') }}</button></div>
    </section>
@endsection
@push('overlays')
    <dialog class="wb-modal" id="revision-maintenance-confirm" aria-labelledby="revision-maintenance-confirm-title">
        <div class="wb-modal-dialog">
            <div class="wb-modal-header"><h2 class="wb-modal-title" id="revision-maintenance-confirm-title">{{ $r($action) }}</h2><button type="button" class="wb-modal-close" data-wb-dismiss="modal" aria-label="{{ __('webblocks-cms::jobs.close') }}"><i class="wb-icon wb-icon-x" aria-hidden="true"></i></button></div>
            <form method="POST" action="{{ route('admin.revision-maintenance.store') }}">
                @csrf
                @foreach (['scope_type', 'site_id', 'owner_kind', 'owner_id'] as $key)
                    @if ($scope[$key] !== null)
                        <input type="hidden" name="{{ $key }}" value="{{ $scope[$key] }}">
                    @endif
                @endforeach
                <input type="hidden" name="action" value="{{ $action }}"><input type="hidden" name="page_keep" value="{{ $pageKeep }}"><input type="hidden" name="shared_keep" value="{{ $sharedKeep }}"><input type="hidden" name="preview_hash" value="{{ $preview['preview_hash'] }}">
                <div class="wb-modal-body wb-stack wb-stack-3">
                    <div class="wb-table-wrap"><table class="wb-table wb-table-sm"><tbody>
                        <tr><th scope="row">{{ $r('scope') }}</th><td>{{ $scopeLabel }}</td></tr>
                        <tr><th scope="row">{{ $r('revisions') }}</th><td>{{ number_format($preview['revision_count']) }}</td></tr>
                        @if ($action !== 'purge')
                            @if ($scope['page_keep'] !== null)<tr><th scope="row">{{ $r('page_limit') }}</th><td>{{ $scope['page_keep'] }}</td></tr>@endif
                            @if ($scope['shared_keep'] !== null)<tr><th scope="row">{{ $r('shared_limit') }}</th><td>{{ $scope['shared_keep'] }}</td></tr>@endif
                        @endif
                    </tbody></table></div>
                    <label class="wb-check"><input type="checkbox" name="confirmed" value="1" required><span>{{ $r('confirmation') }}</span></label></div>
                <div class="wb-modal-footer"><button class="wb-btn wb-btn--solid wb-btn--danger" type="submit" data-wb-action-label="{{ __('webblocks-cms::modal-submit.starting') }}">{{ $r('start') }}</button></div>
            </form>
        </div>
    </dialog>
@endpush
