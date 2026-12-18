@if (! empty($adminQuickSettings))
    <div class="wb-dropdown wb-dropdown-end" data-wb-navbar-secondary>
        <button class="wb-btn wb-btn--ghost wb-btn--neutral wb-user-menu-trigger wb-gap-1" type="button" data-wb-toggle="dropdown" data-wb-target="#admin-quick-settings" aria-controls="admin-quick-settings" aria-expanded="false" aria-label="{{ $adminText('topbar.quick_settings') }}" data-wb-tooltip="{{ $adminText('topbar.quick_settings') }}">
            <i class="wb-icon wb-icon-settings" aria-hidden="true"></i>
            <i class="wb-icon wb-icon-chevron-down" aria-hidden="true"></i>
        </button>
        <div class="wb-dropdown-menu" id="admin-quick-settings" popover="manual">
            <div class="wb-dropdown-label">{{ $adminText('topbar.quick_settings') }}</div>
            @foreach ($adminQuickSettings as $quickSetting)
                <div class="wb-cms-quick-setting" data-plugin-quick-setting="{{ $quickSetting->key() }}">
                    @if ($quickSetting->viewName() !== null)
                        @include($quickSetting->viewName(), $quickSetting->viewData())
                    @endif
                </div>
            @endforeach
        </div>
    </div>
@endif
