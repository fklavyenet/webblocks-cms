@if ($columnHeading)
    @include('webblocks-cms::admin.partials.table-sort-heading', ['key' => 'created_at', 'label' => __('webblocks-cms::dates.created')])
@else
    <td class="wb-table-nowrap">@include('webblocks-cms::admin.partials.date-time', ['dateValue' => $asset->created_at])</td>
@endif
