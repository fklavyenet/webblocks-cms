@php
    use WebBlocks\Cms\Support\Translations\AdminLocaleResolver;
    use WebBlocks\Cms\Support\Translations\CmsTranslator;

    $method = strtoupper($method ?? 'GET');
    $search = $search ?? null;
    $extraSearches = $extraSearches ?? [];
    $selects = $selects ?? [];
    $dates = $dates ?? [];
    $checkboxes = $checkboxes ?? [];
    $hidden = $hidden ?? [];
    if (isset($tableSort)) {
        $visibleFields = array_column($selects, 'name');
        foreach ($tableSort->filterFields() as $sortField => $sortValue) {
            if (! in_array($sortField, $visibleFields, true)) {
                $hidden[$sortField] = $sortValue;
            }
        }
    }
    $showActions = $showActions ?? true;
    $liveSearch = $liveSearch ?? false;
    $showReset = $showReset ?? false;
    $resetUrl = $resetUrl ?? null;
    $listingFiltersLocale = app(AdminLocaleResolver::class)->locale();
    $listingFiltersTranslator = app(CmsTranslator::class);
    $applyLabel = $applyLabel ?? $listingFiltersTranslator->admin('common.filter', $listingFiltersLocale);
    $resetLabel = $resetLabel ?? $listingFiltersTranslator->admin('common.reset', $listingFiltersLocale);
    $resetFirst = $resetFirst ?? false;
@endphp

<form method="{{ $method }}" action="{{ $action }}" class="wb-filter-bar wb-filter-bar--fields" data-admin-listing-filters @if ($liveSearch) data-wb-slot-block-search-form @endif>
    @foreach ($hidden as $name => $value)
        @if ($value !== null && $value !== '')
            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
        @endif
    @endforeach

    <div class="wb-filter-bar-fields" data-admin-listing-filters-fields>
        @if ($search)
            <div @class(['wb-field wb-filter-bar-search', 'is-filtered' => (string) $search['value'] !== (string) ($search['default'] ?? '')]) data-admin-listing-filters-search>
                <label for="{{ $search['id'] }}" class="wb-label">{{ $search['label'] }}</label>
                <input
                    id="{{ $search['id'] }}"
                    @if (! $liveSearch) name="{{ $search['name'] }}" @endif
                    type="{{ $liveSearch ? 'search' : 'text' }}"
                    class="wb-input"
                    value="{{ $search['value'] }}"
                    data-wb-filter-default="{{ $search['default'] ?? '' }}"
                    placeholder="{{ $search['placeholder'] ?? '' }}"
                    @if ($liveSearch) data-wb-slot-block-search autocomplete="off" @endif
                >
            </div>
        @endif

        @foreach ($extraSearches as $extraSearch)
            @php($hintId = $extraSearch['id'].'_hint')
            <div @class(['wb-field wb-filter-bar-extra-search', 'is-filtered' => (string) $extraSearch['value'] !== (string) ($extraSearch['default'] ?? '')])>
                @if (! empty($extraSearch['hintLabel']) && ! empty($extraSearch['hint']))
                    <div class="wb-cluster wb-gap-1">
                        <label for="{{ $extraSearch['id'] }}" class="wb-label">{{ $extraSearch['label'] }}</label>
                        <div class="wb-popover" data-wb-popover>
                            <button type="button" class="wb-action-btn" data-wb-toggle="popover" aria-controls="{{ $hintId }}" aria-expanded="false" data-wb-tooltip="{{ $extraSearch['hintLabel'] }}" aria-label="{{ $extraSearch['hintLabel'] }}">
                                <i class="wb-icon wb-icon-info" aria-hidden="true"></i>
                            </button>
                            <div id="{{ $hintId }}" class="wb-popover-panel" popover="manual">
                                <div class="wb-popover-body">{{ $extraSearch['hint'] }}</div>
                            </div>
                        </div>
                    </div>
                @else
                    <label for="{{ $extraSearch['id'] }}" class="wb-label">{{ $extraSearch['label'] }}</label>
                @endif
                <input dir="auto" id="{{ $extraSearch['id'] }}" name="{{ $extraSearch['name'] }}" type="search" class="wb-input" value="{{ $extraSearch['value'] }}" data-wb-filter-default="{{ $extraSearch['default'] ?? '' }}" @if (! empty($extraSearch['hint'])) aria-describedby="{{ $hintId }}" @endif>
                @if (! empty($extraSearch['hint']) && empty($extraSearch['hintLabel']))
                    <div id="{{ $hintId }}" class="wb-field-hint">{{ $extraSearch['hint'] }}</div>
                @endif
            </div>
        @endforeach

        @if ($selects !== [] || $dates !== [])
            @foreach ($selects as $select)
                @php($selectedValue = (string) ($select['selected'] ?? $select['value'] ?? ''))
                @php($includePlaceholder = ! array_key_exists('placeholder', $select) || $select['placeholder'] !== null)
                @php($filterDefault = (string) (array_key_exists('default', $select) ? $select['default'] : ($includePlaceholder ? '' : $selectedValue)))
                <div @class(['wb-field', 'is-filtered' => $selectedValue !== $filterDefault])>
                    <label for="{{ $select['id'] }}" class="wb-label">{{ $select['label'] }}</label>
                    <select id="{{ $select['id'] }}" name="{{ $select['name'] }}" class="wb-filter-select" data-wb-filter-default="{{ $filterDefault }}" @if (! empty($select['submitOnChange'])) data-wb-submit-on-change @endif>
                        @if ($includePlaceholder)
                            <option value="">{{ $select['placeholder'] ?? 'All' }}</option>
                        @endif
                        @foreach ($select['options'] as $value => $label)
                            <option value="{{ $value }}" @selected($selectedValue === (string) $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            @endforeach

            @foreach ($dates as $date)
                <div @class(['wb-field', 'is-filtered' => (string) ($date['value'] ?? '') !== (string) ($date['default'] ?? '')])>
                    <label for="{{ $date['id'] }}" class="wb-label">{{ $date['label'] }}</label>
                    <input
                        id="{{ $date['id'] }}"
                        name="{{ $date['name'] }}"
                        type="date"
                        class="wb-input"
                        value="{{ $date['value'] ?? '' }}"
                        data-wb-filter-default="{{ $date['default'] ?? '' }}"
                        @if (! empty($date['submitOnChange'])) data-wb-submit-on-change @endif
                    >
                </div>
            @endforeach
        @endif

        @foreach ($checkboxes as $checkbox)
            <label class="wb-field wb-check">
                <input type="checkbox" name="{{ $checkbox['name'] }}" value="{{ $checkbox['value'] }}" @checked($checkbox['checked'])>
                <span>{{ $checkbox['label'] }}</span>
            </label>
        @endforeach

        @if ($showActions && ! $liveSearch)
            <div class="wb-filter-bar-actions" data-admin-listing-filters-actions>
                <div class="wb-action-group">
                    @if ($showReset && $resetUrl && $resetFirst)
                        <a href="{{ $resetUrl }}" class="wb-btn wb-btn--outline wb-btn--neutral">{{ $resetLabel }}</a>
                    @endif

                    <button type="submit" class="wb-btn wb-btn--solid wb-btn--primary">{{ $applyLabel }}</button>

                    @if ($showReset && $resetUrl && ! $resetFirst)
                        <a href="{{ $resetUrl }}" class="wb-btn wb-btn--outline wb-btn--neutral">{{ $resetLabel }}</a>
                    @endif
                </div>
            </div>
        @endif
    </div>

    @if ($liveSearch)
        <span class="wb-text-sm wb-text-muted" data-wb-slot-block-search-empty aria-live="polite" hidden>{{ $liveSearch['emptyLabel'] }}</span>
    @endif
</form>
