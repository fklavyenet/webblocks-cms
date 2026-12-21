<?php

namespace WebBlocks\Cms\Support\Sites\ExportImport;

use RuntimeException;

class ImportOrderValidator
{
  // All imported ordering columns are UNSIGNED INT in both schema paths.
  private const FIELDS = [
    'page_slots' => 'sort_order',
    'page_assets' => 'sort_order',
    'blocks' => 'sort_order',
    'site_variables' => 'sort_order',
    'block_media' => 'position',
    'block_assets' => 'position',
    'navigation_items' => 'position',
  ];

  public function validatePayload(array $payload): void
  {
    foreach (self::FIELDS as $key => $field) {
      $this->validateRows($payload[$key] ?? [], 'data/'.$key.'.json', $field);
    }
  }

  public function validateEntry(string $path, iterable $rows): void
  {
    $field = self::FIELDS[pathinfo($path, PATHINFO_FILENAME)] ?? null;

    if ($field !== null) {
      $this->validateRows($rows, $path, $field);
    }
  }

  public function validateRows(iterable $rows, string $path, string $field = 'sort_order'): void
  {
    foreach ($rows as $index => $row) {
      // Missing and null values keep the importer's existing default.
      if (! is_array($row) || ! isset($row[$field])) {
        continue;
      }

      $value = $row[$field];
      $digits = is_int($value) || is_string($value) ? (string) $value : '';
      $unsigned = ltrim($digits, '0');

      if (preg_match('/^[0-9]+$/D', $digits) === 1
        && (strlen($unsigned) < 10 || (strlen($unsigned) === 10 && strcmp($unsigned, '4294967295') <= 0))) {
        continue;
      }

      $id = $row['id'] ?? $row['key'] ?? null;
      $record = is_int($id) || is_string($id) ? (string) $id : '-';

      throw new RuntimeException(__('webblocks-cms::admin-feedback.panel_validation.import_order_invalid', [
        'path' => $path,
        'index' => $index,
        'field' => $field,
        'record' => $record,
      ]));
    }
  }
}
