<section class="wb-card wb-mb-4" aria-labelledby="installed-package-title">
    <div class="wb-card-header"><h2 class="wb-card-title" id="installed-package-title">{{ $text('installed_package') }}</h2></div>
    <div class="wb-card-body wb-stack wb-gap-3">
        @if($package)
            @if($packages->count() > 1)
                <form method="GET" action="{{ route('admin.embedded-applications.assets.index', $application) }}" class="wb-stack wb-gap-2">
                    <input type="hidden" name="site" value="{{ $site->id }}">
                    <label for="installed_package_version">{{ $text('installed_version') }}</label>
                    <div class="wb-cluster">
                        <select class="wb-select" id="installed_package_version" name="package_version">
                            @foreach($packages as $release)
                                <option value="{{ $release['version'] }}" @selected($release['version'] === $package['version'])>{{ $release['version'] }}{{ $release['active'] ? ' · '.$text('package_active') : '' }}</option>
                            @endforeach
                        </select>
                        <button class="wb-btn wb-btn--outline wb-btn--neutral" type="submit" data-wb-action-label="{{ __('webblocks-cms::modal-submit.loading') }}">{{ $text('select_version') }}</button>
                    </div>
                </form>
            @endif
            <div class="wb-table-wrap">
                <table class="wb-table" aria-label="{{ $text('installed_package') }}">
                    <tbody>
                        <tr><th scope="row" class="wb-table-key">{{ $text('installed_version') }}</th><td><bdi dir="ltr">{{ $package['version'] }}</bdi></td></tr>
                        <tr><th scope="row" class="wb-table-key">{{ $text('status') }}</th><td>{{ $text($package['active'] ? 'package_active' : 'package_retained') }}</td></tr>
                        <tr><th scope="row" class="wb-table-key">{{ $text('file_count') }}</th><td>{{ number_format($packageFiles->total()) }}</td></tr>
                        <tr><th scope="row" class="wb-table-key">{{ $text('size') }}</th><td>{{ number_format($packageSize) }} B</td></tr>
                        <tr><th scope="row" class="wb-table-key">{{ $text('entry_url') }}</th><td><code dir="ltr">{{ $package['entry_url'] }}</code></td></tr>
                    </tbody>
                </table>
            </div>
            <h3>{{ $text('package_files') }}</h3>
            <p class="wb-text-muted">{{ $text('package_files_description') }}</p>
            <div class="wb-table-wrap">
                <table class="wb-table wb-table-striped wb-table-hover" aria-label="{{ $text('package_files') }}">
                    <thead><tr><th scope="col">{{ $text('filename') }}</th><th scope="col">{{ $text('size') }}</th></tr></thead>
                    <tbody>
                        @foreach($packageFiles as $member)
                            <tr><td><code dir="ltr">{{ $member['path'] }}</code></td><td>{{ number_format($member['size']) }} B</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <p class="wb-text-muted">{{ $text('packages_empty') }}</p>
        @endif
    </div>
    @if($package)
        @include('webblocks-cms::admin.partials.pagination', ['paginator' => $packageFiles])
    @endif
</section>
