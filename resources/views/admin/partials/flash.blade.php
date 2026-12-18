@php
    $flashErrors = $errors ?? new \Illuminate\Support\ViewErrorBag;
    $genericError = collect($flashErrors->getBag('default')->getMessages())->except($flashInlineErrors ?? [])->flatten()->first();
    $adminLocale = app(\WebBlocks\Cms\Support\Translations\AdminLocaleResolver::class)->locale();
    $adminTranslator = app(\WebBlocks\Cms\Support\Translations\CmsTranslator::class);
    $adminText = static fn (string $key, array $replace = []) => $adminTranslator->admin('flash.'.$key, $adminLocale, $replace);
    $statusKey = session('status_key');
    $statusMessage = is_string($statusKey) && $statusKey !== ''
        ? $adminTranslator->admin($statusKey, $adminLocale, session('status_replace', []))
        : session('status');
@endphp

@if (session('warning'))
    <div class="wb-alert wb-alert--soft wb-alert-warning wb-alert--structured" role="alert">
        <i class="wb-icon wb-icon-triangle-alert wb-alert-icon" aria-hidden="true"></i>
        <div class="wb-alert-content">{{ session('warning') }}</div>
    </div>
@endif

@if ($statusMessage)
    <div class="wb-alert wb-alert--soft wb-alert-success wb-alert--structured" role="status">
        <i class="wb-icon wb-icon-check wb-alert-icon" aria-hidden="true"></i>
        <div class="wb-alert-content">
            <div class="wb-alert-title">{{ $adminText('success') }}</div>
            <div>
                {{ $statusMessage }}

                @if (session('status_action'))
                    @php($statusAction = session('status_action'))
                    <a href="{{ $statusAction['url'] ?? '#' }}" target="_blank" rel="noopener noreferrer" class="wb-link">{{ $statusAction['label'] ?? $adminText('view_page') }}</a>
                @endif
            </div>
        </div>
    </div>
@endif

@if ($flashErrors->has('system_update'))
    <div class="wb-alert wb-alert--soft wb-alert-danger wb-alert--structured" role="alert">
        <i class="wb-icon wb-icon-octagon-alert wb-alert-icon" aria-hidden="true"></i>
        <div class="wb-alert-content">
            <div class="wb-alert-title">{{ $adminText('update_failed') }}</div>
            <div>{{ $flashErrors->first('system_update') }}</div>
        </div>
    </div>
@endif

@if ($flashErrors->has('system_backup'))
    <div class="wb-alert wb-alert--soft wb-alert-danger wb-alert--structured" role="alert">
        <i class="wb-icon wb-icon-octagon-alert wb-alert-icon" aria-hidden="true"></i>
        <div class="wb-alert-content">
            <div class="wb-alert-title">{{ $adminText('backup_failed') }}</div>
            <div>{{ $flashErrors->first('system_backup') }}</div>
        </div>
    </div>
@endif

@if ($flashErrors->has('site_delete'))
    <div class="wb-alert wb-alert--soft wb-alert-danger wb-alert--structured" role="alert">
        <i class="wb-icon wb-icon-octagon-alert wb-alert-icon" aria-hidden="true"></i>
        <div class="wb-alert-content">
            <div class="wb-alert-title">{{ $adminText('delete_failed') }}</div>
            <div>{{ $flashErrors->first('site_delete') }}</div>
        </div>
    </div>
@endif

@if ($flashErrors->has('locale_lifecycle'))
    <div class="wb-alert wb-alert--soft wb-alert-danger wb-alert--structured" role="alert">
        <i class="wb-icon wb-icon-octagon-alert wb-alert-icon" aria-hidden="true"></i>
        <div class="wb-alert-content">
            <div class="wb-alert-title">{{ $adminText('locale_action_blocked') }}</div>
            <div>{{ $flashErrors->first('locale_lifecycle') }}</div>
        </div>
    </div>
@endif

@if ($flashErrors->has('user_lifecycle'))
    <div class="wb-alert wb-alert--soft wb-alert-danger wb-alert--structured" role="alert">
        <i class="wb-icon wb-icon-octagon-alert wb-alert-icon" aria-hidden="true"></i>
        <div class="wb-alert-content">
            <div class="wb-alert-title">{{ $adminText('user_action_blocked') }}</div>
            <div>{{ $flashErrors->first('user_lifecycle') }}</div>
        </div>
    </div>
@endif

@if ($flashErrors->has('system_restore'))
    <div class="wb-alert wb-alert--soft wb-alert-danger wb-alert--structured" role="alert">
        <i class="wb-icon wb-icon-octagon-alert wb-alert-icon" aria-hidden="true"></i>
        <div class="wb-alert-content">
            <div class="wb-alert-title">{{ $adminText('restore_failed') }}</div>
            <div>{{ $flashErrors->first('system_restore') }}</div>
        </div>
    </div>
@endif

@if ($genericError && ! $flashErrors->has('system_update') && ! $flashErrors->has('system_backup') && ! $flashErrors->has('site_delete') && ! $flashErrors->has('locale_lifecycle') && ! $flashErrors->has('user_lifecycle') && ! $flashErrors->has('system_restore'))
    <div class="wb-alert wb-alert--soft wb-alert-danger wb-alert--structured" role="alert">
        <i class="wb-icon wb-icon-octagon-alert wb-alert-icon" aria-hidden="true"></i>
        <div class="wb-alert-content">
            <div class="wb-alert-title">{{ $adminText('validation_error') }}</div>
            <div>{{ $genericError }}</div>
        </div>
    </div>
@endif

@foreach($pluginRuntimeFailures ?? [] as $failureMessage)
    <div class="wb-alert wb-alert--soft wb-alert-danger wb-alert--structured" role="alert">
        <i class="wb-icon wb-icon-octagon-alert wb-alert-icon" aria-hidden="true"></i>
        <div class="wb-alert-content">
            <div>{{ $failureMessage }}</div>
            <a class="wb-link" href="{{ route('admin.plugins.recovery.index') }}">{{ $adminTranslator->admin('plugin_recovery.title', $adminLocale) }}</a>
        </div>
    </div>
@endforeach
