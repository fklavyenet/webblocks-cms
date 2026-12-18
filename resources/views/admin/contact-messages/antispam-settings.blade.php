@php
    $text = static fn ($key, $replace = []) => __('webblocks-cms::antispam.'.$key, $replace);
    $originValue = old('origin', $settings?->origin);
    $originValue = is_scalar($originValue) ? $originValue : $settings?->origin;
    $enabledValue = old('enabled', (int) ($settings?->enabled ?? false));
    $enabledValue = is_scalar($enabledValue) ? (string) $enabledValue : (string) (int) ($settings?->enabled ?? false);
    $pageTitle = $text('settings_title', ['site' => $site->name]);
@endphp
@extends('webblocks-cms::layouts.admin', ['title' => $pageTitle, 'heading' => $pageTitle])
@section('content')
    @include('webblocks-cms::admin.partials.page-header', ['title' => $pageTitle])
    @include('webblocks-cms::admin.partials.flash')
    <form method="POST" action="{{ route('admin.system.settings.antispam.sites.update', $site) }}">
        @csrf @method('PUT')
        <section class="wb-card">
            <header class="wb-card-header"><h2 class="wb-card-title">WebBlocks Antispam</h2></header>
            <div class="wb-card-body wb-stack wb-stack-4">
                <p>{{ $text('site_connection_help') }}</p>
                <div class="wb-field">
                    <label class="wb-label" for="antispam_enabled">{{ $text('site_connection') }}</label>
                    <select class="wb-select" id="antispam_enabled" name="enabled">
                        <option value="0" @selected($enabledValue === '0')>{{ $text('disabled') }}</option>
                        <option value="1" @selected($enabledValue === '1')>{{ $text('enabled') }}</option>
                    </select>
                    @error('enabled')<div class="wb-field-error">{{ $message }}</div>@enderror
                </div>
                <div class="wb-field">
                    <label class="wb-label" for="antispam_origin">{{ $text('origin') }}</label>
                    <input class="wb-input" id="antispam_origin" name="origin" type="url" maxlength="255" value="{{ $originValue }}" aria-describedby="antispam-origin-help">
                    <div class="wb-field-hint" id="antispam-origin-help">{{ $text('origin_help') }}</div>
                    @error('origin')<div class="wb-field-error">{{ $message }}</div>@enderror
                </div>
                <div class="wb-field">
                    <label class="wb-label" for="antispam_key">{{ $text('key') }}</label>
                    <input class="wb-input" id="antispam_key" name="password" type="password" autocomplete="new-password" maxlength="256" aria-describedby="antispam-key-help">
                    <div class="wb-field-hint" id="antispam-key-help">{{ $text($settings ? 'key_keep' : 'key_required') }}</div>
                    @error('password')<div class="wb-field-error">{{ $message }}</div>@enderror
                </div>
            </div>
            <footer class="wb-card-footer wb-cluster wb-gap-2">
                <button class="wb-btn wb-btn--solid wb-btn--primary" type="submit">{{ $text('save') }}</button>
                <a class="wb-btn wb-btn--outline wb-btn--neutral" href="{{ route('admin.system.settings.edit', ['tab' => 'antispam']) }}">{{ $text('cancel') }}</a>
            </footer>
        </section>
    </form>
@endsection
