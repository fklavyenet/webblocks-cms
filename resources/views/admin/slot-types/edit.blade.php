@php
    use WebBlocks\Cms\Support\Admin\AdminScreenTitle as ScreenTitle;

    $adminLocale = app(\WebBlocks\Cms\Support\Translations\AdminLocaleResolver::class)->locale();
    $adminTranslator = app(\WebBlocks\Cms\Support\Translations\CmsTranslator::class);
    $adminText = static fn (string $key, array $replace = []) => $adminTranslator->admin('slot_types.'.$key, $adminLocale, $replace);
    $screenTitle = ScreenTitle::make('edit_slot_type', $slotType->name);
@endphp

@extends('webblocks-cms::layouts.admin', ['title' => $screenTitle, 'heading' => $screenTitle])

@section('content')
    @include('webblocks-cms::admin.partials.page-header', [
        'title' => $screenTitle,
        'description' => $adminText('edit_description'),
    ])

    <div class="wb-card">
        <div class="wb-card-body wb-stack wb-gap-3">
            <div class="wb-alert wb-alert--soft wb-alert-info">
                <div>
                    <div class="wb-alert-title">{{ $adminText('read_only') }}</div>
                    <div>{{ $adminText('catalog_help') }}</div>
                </div>
            </div>
        </div>
    </div>
@endsection
