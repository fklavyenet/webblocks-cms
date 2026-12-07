@php
    $pageFormLocale = app(\WebBlocks\Cms\Support\Translations\AdminLocaleResolver::class)->locale();
    $pageFormText = fn (string $key, array $replace = []) => app(\WebBlocks\Cms\Support\Translations\CmsTranslator::class)->admin('page_form.'.$key, $pageFormLocale, $replace);
    $pageTitle = $pageFormText('create_title');
@endphp

@extends('webblocks-cms::layouts.admin', ['title' => $pageTitle, 'heading' => $pageTitle])

@section('content')
    @include('webblocks-cms::admin.partials.page-header', [
        'title' => $pageTitle,
        'description' => $pageFormText('create_description'),
    ])

    @include('webblocks-cms::admin.partials.flash')

    <form method="POST" action="{{ route('admin.pages.store') }}" class="wb-stack wb-gap-3">
        @csrf
        @include('webblocks-cms::admin.pages.partials.page-layout-picker')

        <div class="wb-card">
            <div class="wb-card-body">
                @include('webblocks-cms::admin.partials.editor-recovery', ['editorRecovery' => app(\WebBlocks\Cms\Support\EditorRecovery\EditorFormRecovery::class)->form(request()->user(), ['form_kind' => 'new-page', 'site_id' => old('site_id', $selectedSiteId), 'locale' => \WebBlocks\Cms\Models\Locale::query()->where('is_default', true)->value('code')]), 'recoveryPage' => null])
                @include('webblocks-cms::admin.pages._form')
            </div>

            <div class="wb-card-footer">
                <x-webblocks-cms::admin.form-actions pending-operation="creating" :cancel-url="route('admin.pages.index')" :submit-label="$pageFormText('create')" />
            </div>
        </div>
    </form>
@endsection
