<?php

namespace WebBlocks\Cms\Support\Installation;

use RuntimeException;

/** Incremental lexical guard. No rewind, SQL rewriting, or whole-dump buffering. */
final class ProtectedIdentitySqlGuard
{
  private string $state = 'normal';

  private string $word = '';

  private bool $escaped = false;

  private string $previous = '';

  public function __construct(private readonly bool $mysql = false) {}

  public function inspect(string $chunk): void
  {
    for ($i = 0, $length = strlen($chunk); $i < $length; $i++) {
      $c = $chunk[$i];
      if ($this->state === 'string') {
        if ($this->escaped) {
        $this->escaped = false;
        } elseif ($this->mysql && $c === '\\') {
        $this->escaped = true;
        } elseif ($c === "'") {
        $this->state = 'normal';
        }

        continue;
      }
      if ($this->state === 'line') {
        if ($c === "\n") {
        $this->state = 'normal';
        }

        continue;
      }
      if ($this->state === 'block-start') {
        $this->state = $c === '!' ? 'normal' : ($c === 'M' ? 'maria-start' : 'block');
        $this->previous = $c;

        continue;
      }
      if ($this->state === 'maria-start') {
        $this->state = $c === '!' ? 'normal' : 'block';
        $this->previous = $c;

        continue;
      }
      if ($this->state === 'block') {
        if ($this->previous === '*' && $c === '/') {
        $this->state = 'normal';
        }
        $this->previous = $c;

        continue;
      }
      if (in_array($this->state, ['`', '"', ']'], true)) {
        if ($c === $this->state) {
          $this->identifier($this->word);
          $this->word = '';
          $this->state = 'normal';
        } else {
        $this->word .= $c;
        }

        continue;
      }
      if (ctype_alnum($c) || $c === '_') {
        $this->word = substr($this->word.$c, -1024);
        $this->previous = $c;

        continue;
      }
      $this->flush();
      if ($c === "'") {
      $this->state = 'string';
      } elseif ($c === '`' || $c === '"') {
      $this->state = $c;
      } elseif ($c === '[') {
      $this->state = ']';
      } elseif ($c === '#' || ($c === '-' && $this->previous === '-')) {
      $this->state = 'line';
      } elseif ($c === '*' && $this->previous === '/') {
      $this->state = 'block-start';
      }
      $this->previous = $c;
    }
  }

  public function finish(): void
  {
    if ($this->state === 'normal') {
    $this->flush();
    }
  }

  private function flush(): void
  {
    $this->identifier($this->word);
    if (in_array(strtoupper($this->word), ['USE', 'ATTACH', 'DETACH', 'PREPARE', 'EXECUTE', 'DELIMITER', 'CALL', 'DATABASE', 'SCHEMA'], true)) {
      $this->reject();
    }
    $this->word = '';
  }

  private function identifier(string $word): void
  {
    if (in_array(strtolower($word), InstallationSchema::protectedTables(), true)) {
    $this->reject();
    }
  }

  private function reject(): never
  {
    throw new RuntimeException(__('webblocks-cms::installation.protected_restore'));
  }
}
