@php
    $locale = app(\WebBlocks\Cms\Support\Translations\AdminLocaleResolver::class)->locale();
    $text = fn ($key, $values = []) => app(\WebBlocks\Cms\Support\Translations\CmsTranslator::class)->get('application-catalog.'.$key, $locale, $values);
    $label = fn ($key) => app(\WebBlocks\Cms\Support\Translations\CmsTranslator::class)->admin('embedded_applications.'.$key, $locale);
@endphp
@extends('webblocks-cms::layouts.admin', ['title' => $text('title'), 'heading' => $text('title')])

@section('content')
    @include('webblocks-cms::admin.partials.page-header', ['title' => $text('title'), 'description' => $text('intro')])
    @include('webblocks-cms::admin.partials.flash')
    <div class="wb-stack wb-stack-3">
        <div class="wb-cluster wb-flex-wrap">
            <a class="wb-link" href="{{ route('admin.embedded-applications.index') }}">{{ $label('title') }}</a>
            <a class="wb-link" href="{{ route('admin.plugins.connection.show') }}">{{ $text('connection') }}</a>
            @if ($site)
                <strong>{{ $site->name }}</strong>
                <bdi dir="ltr">CMS {{ $data['cms_version'] }}</bdi>
                <bdi dir="ltr">{{ implode(', ', $data['host']) }}</bdi>
            @endif
        </div>
        @if (! $data['single_site'])
            <div class="wb-alert wb-alert--soft wb-alert-warning" role="alert">{{ $text('single_site') }}</div>
        @endif
        @if ($site && $data['catalog_error'])
            <div class="wb-alert wb-alert--soft wb-alert-warning" role="alert">{{ $text($data['catalog_error']) }}</div>
        @endif
        <section class="wb-card">
            <div class="wb-card-header"><h2 class="wb-card-title">{{ $label('title') }} ({{ $paginator->total() }})</h2></div>
            <div class="wb-card-body">
                @include('webblocks-cms::admin.partials.date-timezone')
                <div class="wb-table-wrap">
                    <table class="wb-table">
                        <thead><tr><th>{{ $label('name') }}</th><th>{{ $text('releases') }}</th><th>{{ $label('status') }}</th><th>{{ $label('actions') }}</th></tr></thead>
                        <tbody>
                        @forelse ($paginator as $app)
                            @foreach ($app['releases'] + $app['installed'] as $version => $release)
                                @php
                                    $installed = $app['installed'][$version] ?? null;
                                    $active = $installed['active'] ?? false;
                                    $conflict = $app['inline'] || in_array($version, $app['direct_versions'], true)
                                        || ($installed && $installed['sha256'] !== $release['sha256']);
                                    $activate = $installed && $installed['compatible'];
                                    $available = $activate || isset($app['releases'][$version]) && $release['compatible'];
                                    $update = $app['entry'] && version_compare($version, $app['current_version'], '>');
                                @endphp
                                <tr>
                                    <th scope="row">
                                        {{ $app['name'] }}<br><bdi dir="ltr">{{ $app['handle'] }}</bdi>
                                        @if ($app['application_id'])
                                            <div><a class="wb-link" href="{{ route('admin.embedded-applications.edit', $app['application_id']) }}">#{{ $app['application_id'] }} · {{ $app['current_version'] }}</a></div>
                                        @endif
                                        <div>{{ $text('usage', ['count' => $app['site_count']]) }}</div>
                                    </th>
                                    <td>
                                        <strong><bdi dir="ltr">{{ $version }}</bdi></strong>
                                        <div>{{ $release['releaseNotes'] }}</div>
                                        @if (isset($release['testedCms']))
                                            <div>CMS {{ implode(', ', $release['testedCms']) }} · {{ $release['license'] }}</div>
                                            @foreach (['required', 'optional'] as $kind)
                                                @if ($release['host'][$kind])
                                                    <div>{{ $text($kind) }} · <bdi dir="ltr">{{ implode(', ', $release['host'][$kind]) }}</bdi></div>
                                                @endif
                                            @endforeach
                                        @endif
                                        <details class="wb-collapse-panel">
                                            <summary class="wb-collapse-trigger">SHA-256</summary>
                                            <div class="wb-collapse-body"><code dir="ltr">{{ $release['sha256'] }}</code></div>
                                        </details>
                                    </td>
                                    <td>
                                        {{ $text($conflict ? 'conflict' : ($active ? 'active' : (! $available ? 'incompatible' : ($installed ? 'installed' : ($update ? 'update' : 'compatible'))))) }}
                                        @if ($installed)
                                            <div>{{ __('webblocks-cms::admin.extensions_ui.installed_at') }} · @include('webblocks-cms::admin.partials.extension-installed-at', ['installedAt' => $installed['installed_at']])</div>
                                        @endif
                                        @if ($app['application_id'] && ! $app['enabled'])<div>{{ $label('disabled') }}</div>@endif
                                        @if (! empty($release['missing']))<div>{{ $text('missing') }} · {{ implode(', ', $release['missing']) }}</div>@endif
                                    </td>
                                    <td class="wb-table-actions">
                                        @if ($data['single_site'] && ! $conflict && $available && (! $active || ! $app['enabled']))
                                            <form method="post" action="{{ route('admin.embedded-applications.catalog.store', $site) }}" class="wb-stack wb-stack-2">
                                                @csrf
                                                <input type="hidden" name="handle" value="{{ $app['handle'] }}">
                                                <input type="hidden" name="version" value="{{ $version }}">
                                                <input type="hidden" name="sha256" value="{{ $release['sha256'] }}">
                                                <input type="hidden" name="operation" value="{{ $activate ? 'activate' : 'install' }}">
                                                @if ($activate)
                                                    <input type="hidden" name="application_id" value="{{ $app['application_id'] }}">
                                                    @if (! $app['enabled'])
                                                        <label><input type="checkbox" name="enable" value="1"> {{ $text('enable') }}</label>
                                                    @endif
                                                @elseif ($app['adoption_required'])
                                                    <label><input type="checkbox" name="adopt_application_id" value="{{ $app['application_id'] }}" required> {{ $text('adopt', ['id' => $app['application_id']]) }}</label>
                                                @endif
                                                <div class="wb-action-group">
                                                    <button type="submit" class="wb-btn wb-btn--outline wb-btn--primary">{{ $text($activate ? ($app['entry'] && version_compare($version, $app['current_version'], '<') ? 'rollback' : 'activate') : 'install') }} {{ $version }}</button>
                                                </div>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        @empty
                            <tr><td colspan="4">{{ $text('empty') }}</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            @include('webblocks-cms::admin.partials.pagination', ['paginator' => $paginator])
        </section>
    </div>
@endsection
