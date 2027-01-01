@php
    $locale = app(\WebBlocks\Cms\Support\Translations\AdminLocaleResolver::class)->locale();
    $text = fn (string $key) => app(\WebBlocks\Cms\Support\Translations\CmsTranslator::class)->admin('embedded_applications.'.$key, $locale);
@endphp

@extends('webblocks-cms::layouts.admin', ['title' => $text('title'), 'heading' => $text('title')])

@section('content')
@php
    $tableSort = \WebBlocks\Cms\Queries\AdminTableSort::for('embedded-applications');
@endphp
    @include('webblocks-cms::admin.partials.page-header', ['title' => $text('title'), 'description' => null, 'count' => $applications->count()])
    @include('webblocks-cms::admin.partials.flash')

    <div class="wb-card">
        <div class="wb-card-header wb-cluster wb-cluster-between wb-flex-wrap">
            <div>
                <strong>{{ $text('title') }}</strong>
                <p class="wb-card-description">{{ $text('description') }}</p>
            </div>
            @if (\WebBlocks\Cms\Support\Applications\ApplicationCatalog::enabled())
                <a class="wb-btn wb-btn--outline wb-btn--neutral" href="{{ route('admin.embedded-applications.catalog.index') }}">{{ app(\WebBlocks\Cms\Support\Translations\CmsTranslator::class)->get('application-catalog.title', $locale) }}</a>
            @endif
            <a href="{{ route('admin.embedded-applications.create') }}" class="wb-btn wb-btn--solid wb-btn--primary">{{ $text('create') }}</a>
        </div>
        <div class="wb-card-body">
            <div class="wb-table-wrap">
                <table class="wb-table" @include('webblocks-cms::admin.partials.table-sort-attributes')>
                <thead><tr>@include('webblocks-cms::admin.partials.table-sort-heading', ['key' => 'name', 'label' => $text('name')])@include('webblocks-cms::admin.partials.table-sort-heading', ['key' => 'is_enabled', 'label' => $text('status')])@include('webblocks-cms::admin.partials.table-sort-heading', ['key' => 'handle', 'label' => $text('handle')])@include('webblocks-cms::admin.partials.table-sort-heading', ['key' => 'render_mode', 'label' => $text('mode')])<th>{{ $text('actions') }}</th></tr></thead>
                <tbody>
                @forelse ($applications as $application)
                    @php($editUrl = route('admin.embedded-applications.edit', $application))
                    <tr>
                        <td><strong><a href="{{ $editUrl }}" class="wb-link">{{ $application->name }}</a></strong><div class="wb-text-sm wb-text-muted">{{ $application->version }}</div></td>
                        <td><span class="wb-status-pill {{ $application->is_enabled ? 'wb-status-success' : 'wb-status-muted' }}">{{ $application->is_enabled ? $text('enabled') : $text('disabled') }}</span></td>
                        <td><code dir="ltr">{{ $application->handle }}</code></td>
                        <td>{{ $text('render_mode_'.$application->render_mode) }}</td>
                        <td><a class="wb-btn wb-btn--outline wb-btn--neutral" href="{{ $editUrl }}">{{ $text('edit') }}</a></td>
                    </tr>
                @empty
                    <tr><td colspan="5">{{ $text('empty') }}</td></tr>
                @endforelse
                </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
