@php($renderedDate = \WebBlocks\Cms\Support\Admin\AdminDate::value($dateValue, $dateSourceTimezone ?? null))
@if ($renderedDate)
    <time class="wb-nowrap" datetime="{{ $renderedDate->toIso8601String() }}"><bdi dir="ltr">{{ $renderedDate->format(($dateSeconds ?? false) ? 'Y-m-d H:i:s' : 'Y-m-d H:i') }}</bdi></time>
@else
    <span class="wb-text-muted">{{ __('webblocks-cms::dates.'.($dateMissing ?? 'not_recorded')) }}</span>
@endif
