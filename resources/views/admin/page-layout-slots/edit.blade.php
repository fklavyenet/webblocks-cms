@php
    use WebBlocks\Cms\Support\Admin\AdminScreenTitle as ScreenTitle;

    $pageLayoutUrl = route('admin.page-layouts.edit', $pageLayout);
    $adminLocale = app(\WebBlocks\Cms\Support\Translations\AdminLocaleResolver::class)->locale(request()->user());
    $adminTranslator = app(\WebBlocks\Cms\Support\Translations\CmsTranslator::class);
    $pageLayoutsText = fn (string $key, array $replace = []) => $adminTranslator->admin('page_layouts.'.$key, $adminLocale, $replace);
    $slotContext = $pageLayoutSlot->label ?: $pageLayoutSlot->slot_name;
    $screenTitle = ScreenTitle::make('edit_layout_slot', ScreenTitle::context($pageLayout->name, $slotContext));
    $screenBreadcrumb = view('webblocks-cms::admin.partials.screen-breadcrumb', ['label' => $pageLayoutsText('breadcrumb'), 'parents' => [['label' => $pageLayoutsText('title'), 'url' => route('admin.page-layouts.index')], ['label' => $pageLayout->name, 'url' => $pageLayoutUrl]], 'current' => $screenTitle])->render();
@endphp

@extends('webblocks-cms::layouts.admin', ['title' => $screenTitle, 'heading' => $screenTitle, 'breadcrumb' => $screenBreadcrumb])

@section('content')
    @include('webblocks-cms::admin.partials.page-header', [
        'title' => $screenTitle,
        'context' => '<span class="wb-status-pill wb-status-info">'.e($pageLayoutsText('slot_context')).'</span> <code dir="ltr">'.e($pageLayoutSlot->slot_name).'</code>',
    ])

    @include('webblocks-cms::admin.partials.flash')

    <div class="wb-card">
        <form method="POST" action="{{ route('admin.page-layouts.slots.update', [$pageLayout, $pageLayoutSlot]) }}" class="wb-stack wb-gap-0">
            @csrf
            @method('PUT')

            <div class="wb-card-body">
                @include('webblocks-cms::admin.page-layout-slots._form')
            </div>

            <div class="wb-card-footer">
                <x-webblocks-cms::admin.form-actions :cancel-url="$pageLayoutUrl" :submit-label="$pageLayoutsText('save_slot')" />
            </div>
        </form>
    </div>
@endsection
