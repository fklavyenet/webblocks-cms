<tr data-appearance-row="{{ $rowKey }}" data-saved="{{ $savedValue }}">
  <th scope="row" class="wb-table-wrap-text">{{ $rowLabel }}</th>
  <td class="wb-table-wrap-text">{{ $savedValue === null || $savedValue === '' ? $text('inherit') : $savedValue }}</td>
  <td class="wb-table-wrap-text" data-side="current">{{ $text('unmeasured') }}</td>
  <td class="wb-table-wrap-text" data-side="candidate">{{ $text('unmeasured') }}</td>
  <td data-appearance-change-status>{{ $text('unchanged') }}</td>
</tr>
