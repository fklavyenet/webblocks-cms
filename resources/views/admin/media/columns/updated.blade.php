@if ($columnHeading)
    @include('webblocks-cms::admin.partials.table-sort-heading', ['key' => 'updated_at', 'label' => $adminText('updated')])
@else
    <td>
        @include('webblocks-cms::admin.partials.date-time', ['dateValue' => $asset->updated_at])
    </td>
@endif
