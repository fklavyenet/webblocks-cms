<?php

namespace WebBlocks\Cms\Support\PublicRendering;

use Illuminate\Database\Connection;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use WeakMap;

/** Shared by helpers, discarded with the request/job and after database writes. */
class RequestMemo
{
  private ?Request $request = null;

  private array $values = [];

  private ?WeakMap $connections = null;

  private int $connectionSequence = 0;

  /** Object IDs may be reused after a purged connection is collected. */
  public function connectionIdentity(Connection $connection): int
  {
    $this->connections ??= new WeakMap;

    return $this->connections[$connection] ??= ++$this->connectionSequence;
  }

  public function remember(string $group, array $identity, callable $load): mixed
  {
    $this->syncRequest();
    $key = $group.':'.serialize([config('database.default'), $identity]);
    if (! array_key_exists($key, $this->values)) {
      $this->values[$key] = $load();
    }

    return $this->values[$key];
  }

  public function clear(): void
  {
    $this->values = [];
  }

  public function forgetGroup(string $group): void
  {
    $this->syncRequest();
    foreach (array_keys($this->values) as $key) {
      if (str_starts_with($key, $group.':')) {
        unset($this->values[$key]);
      }
    }
  }

  public function onQuery(QueryExecuted $event): void
  {
    if (preg_match('/^\s*(select|pragma|explain|show|describe)\b/i', $event->sql)) {
      return;
    }
    // A database cache backend must not discard domain lookups merely because
    // a limiter increments a counter or a read fills the disposable cache.
    // Unknown statements and all domain/DDL writes remain conservative clears.
    if (! str_contains($event->sql, ';')) {
      foreach ((array) config('cache.stores', []) as $store) {
        $table = $store['table'] ?? null;
        if (($store['driver'] ?? null) !== 'database' || ! is_string($table)
          || ! preg_match('/^[a-zA-Z0-9_]+$/D', $table) || str_contains(strtolower($table), 'wbcms_')
          || ($store['connection'] ?? config('database.default')) !== $event->connection->getName()) {
          continue;
        }
        $target = preg_quote($event->connection->getQueryGrammar()->wrapTable($table), '/');
        if (preg_match('/^\s*(?:insert(?:\s+or\s+ignore|\s+ignore)?\s+into\s+'.$target.'\s*\(|update\s+'.$target.'\s+set\s|delete\s+from\s+'.$target.'(?:\s+where\s|\s*$))/i', $event->sql)) {
          return;
        }
      }
    }
    if (! str_contains($event->sql, ';') && preg_match('/^\s*(insert|update|delete|replace)\b/i', $event->sql)
      && ! preg_match('/\b(sqlite_master|sqlite_schema|information_schema|pg_catalog)\b/i', $event->sql)) {
      // DML invalidates data, not the native table listing. DDL, unknown SQL and
      // transaction rollback still discard schema answers with everything else.
      foreach (array_keys($this->values) as $key) {
        if (! str_starts_with($key, 'schema.table:') && ! str_starts_with($key, 'schema.tables:')) {
          unset($this->values[$key]);
        }
      }
    } else {
      $this->clear();
    }
  }

  public function has(string $group, array $identity): bool
  {
    $this->syncRequest();

    return array_key_exists($group.':'.serialize([config('database.default'), $identity]), $this->values);
  }

  public function put(string $group, array $identity, mixed $value): void
  {
    $this->syncRequest();
    $this->values[$group.':'.serialize([config('database.default'), $identity])] = $value;
  }

  private function syncRequest(): void
  {
    $request = app()->bound('request') ? request() : null;
    if ($request !== $this->request) {
      $this->clear();
      $this->request = $request;
    }
  }
}
