<?php

namespace WebBlocks\Cms\Support\Sites\ExportImport;

use Generator;
use JsonException;
use RuntimeException;
use Traversable;

/** The existing package JSON format, read/written without whole-list strings. */
final class TransferJson
{
  private string $buffer = '';

  private int $position = 0;

  public function __construct(private $stream) {}

  private function character(): ?string
  {
    if ($this->position >= strlen($this->buffer)) {
      $buffer = fread($this->stream, 65536);
      $this->position = 0;
      if ($buffer === false) {
        throw new RuntimeException(__('webblocks-cms::admin-feedback.panel_validation.transfer_io_failed'));
      }
      $this->buffer = $buffer;
      if ($this->buffer === '') {
        return null;
      }
    }

    return $this->buffer[$this->position++];
  }

  private function nonWhitespace(): ?string
  {
    do {
      $character = $this->character();
    } while ($character !== null && str_contains(" \t\r\n", $character));

    return $character;
  }

  /** @return Generator<int, mixed> */
  public function rows(): Generator
  {
    if ($this->nonWhitespace() !== '[') {
      throw new JsonException('Expected a JSON array.');
    }
    $first = $this->nonWhitespace();
    if ($first !== ']') {
      do {
        [$value, $separator] = $this->value($first);
        yield $value;
        if ($separator === ']') {
          break;
        }
        if ($separator !== ',') {
          throw new JsonException('Expected an array separator.');
        }
        $first = $this->nonWhitespace();
      } while (true);
    }
    if ($this->nonWhitespace() !== null) {
      throw new JsonException('Trailing JSON content.');
    }
  }

  private function value(?string $first): array
  {
    if ($first === null || $first === ']' || $first === ',') {
      throw new JsonException('Missing JSON value.');
    }
    $json = '';
    $depth = 0;
    $string = false;
    $escape = false;
    $character = $first;
    do {
      if (! $string && $depth === 0 && ($character === ',' || $character === ']')) {
        TransferMemory::record(strlen($json));

        return [json_decode($json, true, 512, JSON_THROW_ON_ERROR), $character];
      }
      $json .= $character;
      if ((strlen($json) % 65536) === 0) {
        TransferMemory::record(strlen($json));
      }
      if ($string) {
        if ($escape) {
          $escape = false;
        } elseif ($character === '\\') {
          $escape = true;
        } elseif ($character === '"') {
          $string = false;
        }
      } elseif ($character === '"') {
        $string = true;
      } elseif ($character === '{' || $character === '[') {
        if (++$depth > 512) {
          throw new JsonException('JSON nesting is too deep.');
        }
      } elseif ($character === '}' || $character === ']') {
        $depth--;
      }
      $character = $this->character();
    } while ($character !== null);

    throw new JsonException('Incomplete JSON array.');
  }

  public static function document($stream): array
  {
    $json = '';
    while (! feof($stream)) {
      $chunk = fread($stream, 65536);
      if ($chunk === false) {
        throw new RuntimeException(__('webblocks-cms::admin-feedback.panel_validation.transfer_io_failed'));
      }
      TransferMemory::record(strlen($json) + strlen($chunk));
      $json .= $chunk;
    }
    $result = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    if (! is_array($result)) {
      throw new JsonException('Expected a JSON document.');
    }

    return $result;
  }

  public static function write($stream, mixed $value): void
  {
    if (is_array($value) || $value instanceof Traversable) {
      $list = $value instanceof Traversable || array_is_list($value);
      self::put($stream, $list ? '[' : '{');
      $separator = '';
      foreach ($value as $key => $item) {
        self::put($stream, $separator);
        if (! $list) {
          self::write($stream, (string) $key);
          self::put($stream, ':');
        }
        if ($value instanceof Traversable) {
          $json = json_encode($item, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
          TransferMemory::record(strlen($json));
          self::put($stream, $json);
        } else {
          self::write($stream, $item);
        }
        $separator = ',';
      }
      self::put($stream, $list ? ']' : '}');
    } else {
      if (is_string($value)) {
        TransferMemory::requireBytes(strlen($value) * 8 + 1048576);
      }
      self::put($stream, json_encode($value, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }
  }

  public static function put($stream, string $bytes): void
  {
    $length = strlen($bytes);
    $offset = 0;
    while ($offset < $length) {
      $written = fwrite($stream, substr($bytes, $offset));
      if ($written === false || $written === 0) {
        throw new RuntimeException(__('webblocks-cms::admin-feedback.panel_validation.transfer_io_failed'));
      }
      $offset += $written;
    }
  }
}
