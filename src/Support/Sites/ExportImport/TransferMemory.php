<?php

namespace WebBlocks\Cms\Support\Sites\ExportImport;

use RuntimeException;

/** Admission for transient transfer buffers, never an increase to PHP's limit. */
final class TransferMemory
{
  public static function available(): int
  {
    $limit = ini_parse_quantity((string) ini_get('memory_limit'));

    return $limit < 0 ? 134217728 : max(0, $limit - memory_get_usage(true) - 33554432);
  }

  public static function requireBytes(int|float $bytes): void
  {
    if ($bytes > self::available()) {
      throw new RuntimeException(__('webblocks-cms::admin-feedback.panel_validation.transfer_memory_budget'));
    }
  }

  public static function record(int $bytes): void
  {
    // Dense JSON arrays cost much more to decode than strings. Reserve space
    // for the value, normalization, transaction bindings and saved progress.
    self::requireBytes($bytes * 64 + 1048576);
    if ($bytes > 8388608) {
      throw new RuntimeException(__('webblocks-cms::admin-feedback.panel_validation.transfer_memory_budget'));
    }
  }
}
