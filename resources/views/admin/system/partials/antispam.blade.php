@php
    $centralValue = old('central_enabled', (int) $antispamInstallation['central_enabled']);
    $centralValue = is_scalar($centralValue) ? (string) $centralValue : (string) (int) $antispamInstallation['central_enabled'];
    $antispamText = static fn ($key, $replace = []) => __('webblocks-cms::antispam.'.$key, $replace);
@endphp
<div class="wb-stack wb-stack-4">
    <form method="POST" action="{{ route('admin.system.settings.antispam.update') }}" class="wb-card wb-card-muted" data-wb-action-label="{{ __('webblocks-cms::modal-submit.saving') }}">
        @csrf @method('PUT')
        <input type="hidden" name="section" value="antispam">
        <header class="wb-card-header"><h2 class="wb-card-title">{{ $antispamText('title') }}</h2></header>
        <div class="wb-card-body wb-stack wb-stack-4">
            <p>{{ $antispamText('installation_help') }}</p>
            <p class="wb-text-sm wb-text-muted">{{ $antispamText('current_method', ['method' => $antispamText($antispamInstallation['central_enabled'] ? 'local_central' : 'local_protection')]) }}</p>
            <section role="group" aria-labelledby="antispam-method-title" aria-describedby="antispam-local-help" class="wb-stack wb-stack-2">
                <h3 class="wb-text-base wb-m-0" id="antispam-method-title">{{ $antispamText('protection_method') }}</h3>
                <div class="wb-radio-group wb-radio-group--grid">
                    @foreach ([0 => 'local_protection', 1 => 'local_central'] as $value => $label)
                        <label class="wb-radio-card wb-radio-card--outline">
                            <input type="radio" name="central_enabled" value="{{ $value }}" required @checked($centralValue === (string) $value)>
                            <span class="wb-radio-card-body">
                                <span class="wb-radio-card-title">{{ $antispamText($label) }}</span>
                                <i class="wb-icon wb-icon-check wb-radio-card-indicator" aria-hidden="true"></i>
                                <span class="wb-text-sm wb-text-muted">{{ $antispamText($label.'_help') }}</span>
                            </span>
                        </label>
                    @endforeach
                </div>
                @error('central_enabled')<p class="wb-field-error">{{ $message }}</p>@enderror
            </section>
            <p class="wb-field-hint" id="antispam-local-help">{{ $antispamText('local_help') }}</p>
            <div class="wb-field wb-stack wb-stack-2">
                <input type="hidden" name="feedback_enabled" value="0">
                <label class="wb-switch">
                    <input type="checkbox" name="feedback_enabled" value="1" @checked(old('feedback_enabled', $antispamInstallation['feedback_enabled'])) aria-describedby="antispam-feedback-help">
                    <span class="wb-switch-track"></span>
                    <span>{{ $antispamText('share_feedback') }}</span>
                </label>
                <p class="wb-field-hint" id="antispam-feedback-help">{{ $antispamText('feedback_help') }}</p>
                @error('feedback_enabled')<p class="wb-field-error">{{ $message }}</p>@enderror
            </div>
            <p class="wb-text-sm wb-text-muted">{{ $antispamText('privacy_help') }}</p>
        </div>
        <footer class="wb-card-footer">
            <x-webblocks-cms::admin.form-actions :cancel-url="route('admin.system.settings.edit', ['tab' => 'antispam'])" :submit-label="$antispamText('save')" />
        </footer>
    </form>
    <section class="wb-card wb-card-muted">
        <header class="wb-card-header"><h2 class="wb-card-title">{{ $antispamText('site_connections') }}</h2></header>
        <div class="wb-card-body wb-stack wb-stack-3">
            <p>{{ $antispamText('site_connections_help') }}</p>
            <div class="wb-table-wrap">
                <table class="wb-table" aria-label="{{ $antispamText('site_connections') }}">
                    <thead><tr>
                        <th scope="col">{{ $antispamText('site') }}</th>
                        <th scope="col">{{ $antispamText('origin') }}</th>
                        <th scope="col">{{ $antispamText('connection') }}</th>
                        <th scope="col">{{ $antispamText('actions') }}</th>
                    </tr></thead>
                    <tbody>
                        @forelse ($antispamSites as $antispamSite)
                            <tr>
                                <th scope="row">{{ $antispamSite->name }}</th>
                                <td class="wb-table-wrap-text">{{ $antispamSite->antispam_origin ?: '—' }}</td>
                                <td>{{ $antispamText(! $antispamInstallation['central_enabled'] ? 'local_protection' : ($antispamSite->antispam_connected ? 'connection_ready' : 'connection_missing')) }}</td>
                                <td class="wb-table-actions"><div class="wb-action-group">
                                    <a class="wb-btn wb-btn--outline wb-btn--neutral wb-btn-sm" href="{{ route('admin.system.settings.antispam.sites.edit', $antispamSite) }}">{{ $antispamText('configure_site', ['site' => $antispamSite->name]) }}</a>
                                </div></td>
                            </tr>
                        @empty
                            <tr><td colspan="4">{{ $antispamText('no_sites') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @include('webblocks-cms::admin.partials.pagination', ['paginator' => $antispamSites])
    </section>
</div>
