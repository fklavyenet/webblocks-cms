@if ($installedAt)
    @php($installationDate = \Illuminate\Support\Carbon::parse($installedAt, 'UTC')->setTimezone(config('app.timezone')))
    <time datetime="{{ $installationDate->toIso8601String() }}"><bdi dir="ltr">{{ $installationDate->format('Y-m-d H:i T') }}</bdi></time>
@else
    <span class="wb-text-muted">{{ __('webblocks-cms::admin.extensions_ui.installation_date_unknown') }}</span>
@endif
