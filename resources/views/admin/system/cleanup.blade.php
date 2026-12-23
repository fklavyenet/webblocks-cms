@php
    $errors = $errors ?? new \Illuminate\Support\ViewErrorBag;
    $adminLocale = app(\WebBlocks\Cms\Support\Translations\AdminLocaleResolver::class)->locale();
    $translator = app(\WebBlocks\Cms\Support\Translations\CmsTranslator::class);
    $text = static fn (string $key) => $translator->get('count-retention.'.$key, $adminLocale);
    $title = $translator->admin('cleanup.title', $adminLocale);
@endphp

@extends('webblocks-cms::layouts.admin', ['title' => $title, 'heading' => $title])

@section('content')
    @include('webblocks-cms::admin.partials.page-header', ['title' => $title, 'description' => $text('description')])
    @include('webblocks-cms::admin.partials.flash')

    <form method="POST" action="{{ route('admin.system.cleanup.update') }}" class="wb-card">
        @csrf
        @method('PUT')
        <div class="wb-card-body wb-stack wb-gap-4">
            <div class="wb-grid wb-grid-2 wb-gap-4">
                <div class="wb-field wb-stack wb-gap-2">
                    <label class="wb-label" for="backup-count">{{ $text('backups') }}</label>
                    <input class="wb-input" id="backup-count" name="backup_count" type="number" min="1" max="1000" required value="{{ old('backup_count', $backupCount) }}" aria-describedby="backup-count-help" @error('backup_count') aria-invalid="true" @enderror>
                    <p class="wb-text-sm wb-text-muted" id="backup-count-help">{{ $text('backups_help') }}</p>
                    @error('backup_count')<p class="wb-text-sm wb-text-danger" role="alert">{{ $message }}</p>@enderror
                </div>
                <div class="wb-field wb-stack wb-gap-2">
                    <label class="wb-label" for="revision-count">{{ $text('revisions') }}</label>
                    <input class="wb-input" id="revision-count" name="revision_count" type="number" min="1" max="1000" required value="{{ old('revision_count', $revisionCount) }}" aria-describedby="revision-count-help" @error('revision_count') aria-invalid="true" @enderror>
                    <p class="wb-text-sm wb-text-muted" id="revision-count-help">{{ $text('revisions_help') }}</p>
                    @error('revision_count')<p class="wb-text-sm wb-text-danger" role="alert">{{ $message }}</p>@enderror
                </div>
            </div>
            <p class="wb-text-sm wb-text-muted">{{ $text('help') }}</p>
        </div>
        <div class="wb-card-footer">
            <button type="submit" class="wb-btn wb-btn--solid wb-btn--primary" data-wb-action-label="{{ __('webblocks-cms::modal-submit.saving') }}">{{ $translator->admin('common.save', $adminLocale) }}</button>
        </div>
    </form>
@endsection
