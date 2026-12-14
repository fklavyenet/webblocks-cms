@if ($totalRecords !== $matchingRecords)
    <p class="wb-text-sm wb-text-muted">{{ __('webblocks-cms::admin_lists.matching_records', ['matching' => $matchingRecords, 'total' => $totalRecords]) }}</p>
@endif
