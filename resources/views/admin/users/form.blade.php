@php
    $adminLocale = app(\WebBlocks\Cms\Support\Translations\AdminLocaleResolver::class)->locale(request()->user());
    $adminTranslator = app(\WebBlocks\Cms\Support\Translations\CmsTranslator::class);
    $adminText = fn (string $key, array $replace = []) => $adminTranslator->get('admin.users.'.$key, $adminLocale, $replace);
    $builtInRoleLabels = [
        \App\Models\User::ROLE_SUPER_ADMIN => $adminTranslator->get('acl.event_values.super_admin', $adminLocale),
        \App\Models\User::ROLE_SITE_ADMIN => $adminTranslator->get('admin-feedback.panel_copy.role_site_admin', $adminLocale),
        \App\Models\User::ROLE_EDITOR => $adminTranslator->get('admin-feedback.panel_copy.role_editor', $adminLocale),
    ];
@endphp

@extends('webblocks-cms::layouts.admin', ['title' => $pageTitle, 'heading' => $pageTitle])

@section('content')
    @include('webblocks-cms::admin.partials.page-header', [
        'title' => $pageTitle,
        'description' => $adminText('form_description'),
    ])

    @include('webblocks-cms::admin.partials.flash')

    <div class="wb-card">
        <form method="POST" action="{{ $formAction }}" class="wb-stack wb-gap-0">
            @csrf
            @if ($formMethod !== 'POST')
                @method($formMethod)
            @endif

            <div class="wb-card-body">
                <div class="wb-stack wb-gap-4">
                    <div class="wb-grid wb-grid-2">
                        <div class="wb-stack wb-gap-3">
                            <div class="wb-stack-2 wb-field">
                                <label for="user_name">{{ $adminText('name') }}</label>
                                <input id="user_name" name="name" class="wb-input" type="text" value="{{ old('name', $managedUser->name) }}" required>
                            </div>

                            <div class="wb-stack-2 wb-field">
                                <label for="user_email">{{ $adminText('email') }}</label>
                                <input dir="ltr" id="user_email" name="email" class="wb-input" type="email" value="{{ old('email', $managedUser->email) }}" required>
                            </div>

                            <div class="wb-stack-2 wb-field">
                                <label for="password">{{ $managedUser->exists ? $adminText('new_password') : $adminText('password') }}</label>
                                <div class="wb-action-feedback">
                                    <div class="wb-input-group">
                                        <input
                                            id="password"
                                            name="password"
                                            class="wb-input @if ($errors->has('password')) wb-border-danger @endif"
                                            type="password"
                                            autocomplete="new-password"
                                            placeholder="{{ $managedUser->exists ? $adminText('password_keep_placeholder') : $adminText('password') }}"
                                            @required(! $managedUser->exists)
                                        >
                                        <button
                                            class="wb-btn wb-btn--outline wb-btn--neutral wb-input-addon-btn wb-btn-icon"
                                            type="button"
                                            data-wb-password-generate data-wb-action-feedback="adjacent"
                                            data-wb-target="#password"
                                            data-wb-password-confirm="#password_confirmation"
                                            data-wb-password-status="#managed_user_password_status"
                                            data-wb-password-generated="{{ $adminText('password_generated') }}"
                                            data-wb-password-generate-error="{{ $adminText('password_generate_failed') }}"
                                            aria-label="{{ $adminText('generate_password') }}"
                                            data-wb-tooltip="{{ $adminText('generate_password') }}"
                                        >
                                            <i class="wb-icon wb-icon-key-round" aria-hidden="true"></i>
                                        </button>
                                        <button
                                            class="wb-btn wb-btn--outline wb-btn--neutral wb-input-addon-btn wb-btn-icon"
                                            type="button"
                                            data-wb-copy data-wb-action-feedback="adjacent"
                                            data-wb-target="#password"
                                            data-wb-copy-status="#managed_user_password_status"
                                            data-wb-copy-success="{{ $adminText('password_copied') }}"
                                            data-wb-copy-error="{{ $adminText('password_copy_failed') }}"
                                            aria-label="{{ $adminText('copy_password') }}"
                                            data-wb-tooltip="{{ $adminText('copy_password') }}"
                                        >
                                            <i class="wb-icon wb-icon-copy" aria-hidden="true"></i>
                                        </button>
                                        <button
                                            class="wb-btn wb-btn--outline wb-btn--neutral wb-input-addon-btn wb-btn-icon"
                                            type="button"
                                            data-wb-password-toggle
                                            data-wb-target="#password"
                                            data-wb-password-label-show="{{ $adminText('show_password') }}"
                                            data-wb-password-label-hide="{{ $adminTranslator->admin('auth.hide_password', $adminLocale) }}"
                                            data-wb-tooltip="{{ $adminText('show_password') }}" aria-label="{{ $adminText('show_password') }}"
                                            aria-pressed="false"
                                        >
                                            <i class="wb-icon wb-icon-eye" aria-hidden="true"></i>
                                        </button>
                                    </div>
                                    <span id="managed_user_password_status" class="wb-action-result" role="status" aria-live="polite" aria-atomic="true"></span>
                                </div>

                                @error('password')
                                    <div class="wb-text-sm wb-text-danger">{{ $message }}</div>
                                @enderror
                            </div>

                            @if ($managedUser->exists)
                                <div class="wb-text-sm wb-text-muted">{{ $adminText('password_keep_help') }}</div>
                            @endif

                            <div class="wb-stack-2 wb-field">
                                <label for="password_confirmation">{{ $managedUser->exists ? $adminText('confirm_new_password') : $adminText('confirm_password') }}</label>
                                <div class="wb-input-group">
                                    <input
                                        id="password_confirmation"
                                        name="password_confirmation"
                                        class="wb-input @if ($errors->has('password_confirmation')) wb-border-danger @endif"
                                        type="password"
                                        autocomplete="new-password"
                                        placeholder="{{ $managedUser->exists ? $adminText('confirm_new_password_placeholder') : $adminText('confirm_password_placeholder') }}"
                                        @required(! $managedUser->exists)
                                    >
                                    <button
                                        class="wb-btn wb-btn--outline wb-btn--neutral wb-input-addon-btn wb-btn-icon"
                                        type="button"
                                        data-wb-password-toggle
                                        data-wb-target="#password_confirmation"
                                        data-wb-password-label-show="{{ $adminText('show_password') }}"
                                        data-wb-password-label-hide="{{ $adminTranslator->admin('auth.hide_password', $adminLocale) }}"
                                        data-wb-tooltip="{{ $adminText('show_password') }}" aria-label="{{ $adminText('show_password') }}"
                                        aria-pressed="false"
                                    >
                                        <i class="wb-icon wb-icon-eye" aria-hidden="true"></i>
                                    </button>
                                </div>

                                @error('password_confirmation')
                                    <div class="wb-text-sm wb-text-danger">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>

                        <div class="wb-card wb-card-muted">
                            <div class="wb-card-body wb-stack wb-gap-2">
                                <div class="wb-stack wb-gap-1">
                                    <label for="user_role">{{ $adminText('role') }}</label>
                                    <select id="user_role" name="role" class="wb-select" data-wb-user-role data-wb-super-admin-role="{{ \App\Models\User::ROLE_SUPER_ADMIN }}">
                                        @foreach (\App\Models\User::roles() as $role)
                                            <option value="{{ $role }}" @selected(old('role', $managedUser->normalizedRole()) === $role)>{{ $builtInRoleLabels[$role] ?? str($role)->replace('_', ' ')->title() }}</option>
                                        @endforeach
                                    </select>
                                    <div class="wb-text-sm wb-text-muted">{{ $adminText('role_help') }}</div>
                                </div>

                                @php($selectedRole = old('role', $managedUser->normalizedRole()))
                                @php($selectedSiteIds = array_map('intval', (array) old('site_ids', $assignedSiteIds)))

                                <div class="wb-stack wb-gap-1">
                                    <div>{{ $adminText('assigned_sites') }}</div>
                                    <div class="wb-stack wb-gap-1">
                                        @foreach ($sites as $site)
                                            <label class="wb-nowrap">
                                                <input type="checkbox" data-wb-user-site @disabled($selectedRole === \App\Models\User::ROLE_SUPER_ADMIN) name="site_ids[]" value="{{ $site->id }}" @checked(in_array($site->id, $selectedSiteIds, true))>
                                                <span>{{ $site->name }}</span>
                                            </label>
                                            @if (($cmsRoles ?? collect())->isNotEmpty())
                                                <label for="site_role_{{ $site->id }}">{{ __('webblocks-cms::acl.site_role') }} {{ $site->name }}</label>
                                                <select class="wb-select" id="site_role_{{ $site->id }}" name="site_roles[{{ $site->id }}]">
                                                    <option value="">{{ __('webblocks-cms::acl.default_role') }}</option>
                                                    @foreach ($cmsRoles as $cmsRole)
                                                        <option value="{{ $cmsRole->id }}" @selected((string) old('site_roles.'.$site->id, $siteRoles[$site->id] ?? '') === (string) $cmsRole->id)>{{ $cmsRole->displayName() }}</option>
                                                    @endforeach
                                                </select>
                                            @endif
                                        @endforeach
                                    </div>
                                    <div class="wb-text-sm wb-text-muted" data-wb-user-sites-help data-wb-super-admin-help="{{ $adminText('super_admin_sites_help') }}" data-wb-assigned-sites-help="{{ $adminText('assigned_sites_help') }}" aria-live="polite">{{ $selectedRole === \App\Models\User::ROLE_SUPER_ADMIN ? $adminText('super_admin_sites_help') : $adminText('assigned_sites_help') }}</div>
                                </div>

                                <label class="wb-nowrap">
                                    <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $managedUser->exists ? $managedUser->is_active : true))>
                                    <span>{{ $adminText('active_account') }}</span>
                                </label>

                                <div class="wb-text-sm wb-text-muted">{{ $adminText('inactive_help') }}</div>

                                @if ($managedUser->exists)
                                    <div class="wb-text-sm wb-text-muted">{{ $adminText('last_login_label') }} <strong><bdi dir="ltr">{{ $managedUser->last_login_at?->format('Y-m-d H:i') ?? $adminText('never') }}</bdi></strong></div>
                                    <div class="wb-text-sm wb-text-muted">{{ $adminText('created_label') }} <strong><bdi dir="ltr">{{ $managedUser->created_at?->format('Y-m-d H:i') }}</bdi></strong></div>
                                @endif

                                @if (! empty($deleteBlockedMessage))
                                    <div class="wb-text-sm wb-text-muted">{{ $adminText('delete_protection') }} {{ $deleteBlockedMessage }}</div>
                                @endif

                                @if (! empty($updateBlockedMessage))
                                    <div class="wb-alert wb-alert--soft wb-alert-warning">
                                        <div>
                                            <div class="wb-alert-title">{{ $adminText('protected_super_admin') }}</div>
                                            <div>{{ $updateBlockedMessage }} {{ $adminText('protected_super_admin_help') }}</div>
                                        </div>
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="wb-card-footer">
                <x-webblocks-cms::admin.form-actions :cancel-url="route('admin.users.index')" />
            </div>
        </form>
    </div>
    @include('webblocks-cms::admin.users.partials.two-factor-reset')
@endsection

@push('admin-scripts')
@endpush
