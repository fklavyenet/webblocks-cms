<?php

namespace WebBlocks\Cms\Support\Sites\ExportImport;

use RuntimeException;

final class TransferFile
{
  /** Copy with bounded text replacement, including a match across read boundaries. */
  public static function copy($source, string $target, string $needle = '', string $replacement = ''): void
  {
    $temporary = tempnam(dirname($target), '.cms-transfer-');
    $output = $temporary === false ? false : fopen($temporary, 'wb');
    if (! is_resource($output)) {
      throw new RuntimeException(__('webblocks-cms::admin-feedback.panel_validation.transfer_io_failed'));
    }
    try {
      if ($needle === '') {
        if (stream_copy_to_stream($source, $output) === false) {
          throw new RuntimeException(__('webblocks-cms::admin-feedback.panel_validation.transfer_io_failed'));
        }
      } else {
        $buffer = '';
        while (! feof($source)) {
          $chunk = fread($source, 65536);
          if ($chunk === false) {
            throw new RuntimeException(__('webblocks-cms::admin-feedback.panel_validation.transfer_io_failed'));
          }
          $buffer .= $chunk;
          $offset = 0;
          while (($position = strpos($buffer, $needle, $offset)) !== false) {
            TransferJson::put($output, substr($buffer, $offset, $position - $offset));
            TransferJson::put($output, $replacement);
            $offset = $position + strlen($needle);
          }
          $tail = substr($buffer, $offset);
          $keep = feof($source) ? 0 : min(strlen($tail), strlen($needle) - 1);
          TransferJson::put($output, substr($tail, 0, strlen($tail) - $keep));
          $buffer = $keep > 0 ? substr($tail, -$keep) : '';
        }
      }
      if (! fflush($output) || ! rename($temporary, $target)) {
        throw new RuntimeException(__('webblocks-cms::admin-feedback.panel_validation.transfer_io_failed'));
      }
    } finally {
      fclose($output);
      if (is_file($temporary)) {
        unlink($temporary);
      }
    }
  }
}
