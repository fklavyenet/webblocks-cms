<?php

namespace WebBlocks\Cms\Support\Sites\ExportImport;

use Closure;
use Countable;
use IteratorAggregate;
use RuntimeException;
use Traversable;

/** Request-local spool and on-disk offsets preserve cursors without payload arrays. */
final class TransferRows implements Countable, IteratorAggregate
{
  private ?int $count = null;

  private $data = null;

  private $offsets = null;

  public function __construct(private readonly Closure $iterate) {}

  public function __destruct()
  {
    foreach ([$this->data, $this->offsets] as $stream) {
      if (is_resource($stream)) {
        fclose($stream);
      }
    }
  }

  private function prepare(): void
  {
    if (is_resource($this->data)) {
      return;
    }
    $data = tmpfile();
    $offsets = tmpfile();
    if (! is_resource($data) || ! is_resource($offsets)) {
      foreach ([$data, $offsets] as $stream) {
        if (is_resource($stream)) {
          fclose($stream);
        }
      }
      throw new RuntimeException(__('webblocks-cms::admin-feedback.panel_validation.transfer_io_failed'));
    }
    $count = 0;
    try {
      foreach (($this->iterate)() as $row) {
        $json = json_encode($row, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        TransferMemory::record(strlen($json));
        TransferJson::put($offsets, pack('J', ftell($data)));
        TransferJson::put($data, $json."\n");
        $count++;
      }
      $this->data = $data;
      $this->offsets = $offsets;
      $this->count = $count;
    } catch (\Throwable $error) {
      fclose($data);
      fclose($offsets);
      throw $error;
    }
  }

  public function getIterator(): Traversable
  {
    $this->prepare();
    $stream = fopen(stream_get_meta_data($this->data)['uri'], 'rb');
    if (! is_resource($stream)) {
      throw new RuntimeException(__('webblocks-cms::admin-feedback.panel_validation.transfer_io_failed'));
    }
    try {
      while (($line = fgets($stream)) !== false) {
        TransferMemory::record(strlen($line) - 1);
        yield json_decode($line, true, 512, JSON_THROW_ON_ERROR);
      }
    } finally {
      fclose($stream);
    }
  }

  public function count(): int
  {
    if ($this->count === null) {
      $this->prepare();
    }

    return $this->count;
  }

  public function map(Closure $map): self
  {
    $mapped = new self(function () use ($map) {
      foreach ($this as $row) {
        yield $map($row);
      }
    });
    $mapped->count = $this->count;

    return $mapped;
  }

  public function slice(int $offset, int $length): array
  {
    $this->prepare();
    if ($offset >= $this->count) {
      return [];
    }
    if (fseek($this->offsets, $offset * 8) !== 0) {
      throw new RuntimeException(__('webblocks-cms::admin-feedback.panel_validation.transfer_io_failed'));
    }
    $position = fread($this->offsets, 8);
    if (strlen($position) !== 8 || fseek($this->data, unpack('J', $position)[1]) !== 0) {
      throw new RuntimeException(__('webblocks-cms::admin-feedback.panel_validation.transfer_io_failed'));
    }
    $slice = [];
    $bytes = 0;
    while (count($slice) < $length && ($line = fgets($this->data)) !== false) {
      $size = strlen($line) * 64 + 2048;
      if ($slice !== [] && $bytes + $size > 8388608) {
        break;
      }
      TransferMemory::record(strlen($line) - 1);
      $slice[] = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
      $bytes += $size;
    }

    return $slice;
  }

  public function all(): array
  {
    $rows = [];
    foreach ($this as $row) {
      TransferMemory::requireBytes(strlen(json_encode($row, JSON_THROW_ON_ERROR)) * 64 + 1048576);
      $rows[] = $row;
    }

    return $rows;
  }
}
