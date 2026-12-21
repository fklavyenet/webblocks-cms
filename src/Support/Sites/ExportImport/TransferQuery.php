<?php

namespace WebBlocks\Cms\Support\Sites\ExportImport;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\LazyCollection;

/** Size discovery happens in SQL, before PHP hydrates even a single large row. */
final class TransferQuery
{
  public static function rows(Builder $query): LazyCollection
  {
    $connection = $query->getModel()->getConnection();
    $table = $query->getModel()->getTable();
    $grammar = $connection->getQueryGrammar();
    $columns = $connection->getSchemaBuilder()->getColumnListing($table);
    $mysql = in_array($connection->getDriverName(), ['mysql', 'mariadb'], true);
    $lengths = array_map(function ($column) use ($grammar, $table, $mysql): string {
      $name = $grammar->wrap($table.'.'.$column);

      return $mysql ? 'coalesce(octet_length('.$name.'), 0)' : 'coalesce(length(cast('.$name.' as blob)), 0)';
    }, $columns);
    $maximum = (clone $query)->withoutEagerLoads()->reorder()->toBase()
      ->selectRaw('max('.implode(' + ', $lengths).') as transfer_row_bytes')->first();
    $bytes = (int) ($maximum->transfer_row_bytes ?? 0);
    TransferMemory::record($bytes);

    // Block settings are hydrated from typed relational documents, not columns
    // of the block row. Include their shape/bytes in admission and chunk sizing.
    if ($table === 'wbcms_blocks' && $connection->getSchemaBuilder()->hasTable('wbcms_setting_documents')) {
      $documents = $connection->table('wbcms_setting_documents')
        ->whereIn('block_id', (clone $query)->withoutEagerLoads()->reorder()->select($table.'.id'))
        ->selectRaw('max(payload_bytes + node_count * 128) as transfer_setting_bytes')->first();
      $bytes += (int) ($documents->transfer_setting_bytes ?? 0);
      TransferMemory::requireBytes($bytes * 16 + 1048576);
    }
    $batch = max(1, min(16, (int) floor(min(8388608, TransferMemory::available() / 4) / max(4096, $bytes * 16))));

    return $query->lazy($batch);
  }
}
