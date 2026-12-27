<?php

declare(strict_types=1);

namespace WebBlocks\Cms\Support\Database;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Schema;
use WebBlocks\Cms\Support\PublicRendering\RequestMemo;

/** Native schema answers shared only within the current request/job. */
final class RequestSchema
{
  public function hasTable(string $table, ?Connection $connection = null): bool
  {
    $connection ??= Schema::getConnection();
    $identity = $this->identity($connection);

    return app(RequestMemo::class)->remember('schema.table', [...$identity, $table], function () use ($table, $connection, $identity): bool {
      $driver = $connection->getDriverName();
      $schema = $driver === 'sqlite' ? 'main' : $connection->getDatabaseName();
      if (in_array($driver, ['mysql', 'mariadb', 'sqlite'], true) && is_string($schema) && $schema !== ''
        && preg_match('/^[a-zA-Z0-9_]+$/D', $table)) {
        $tables = app(RequestMemo::class)->remember('schema.tables', $identity,
          fn () => array_fill_keys($connection->getSchemaBuilder()->getTableListing($schema, false), true));
        if (isset($tables[$connection->getTablePrefix().$table])) {
          return true;
        }
      }

      // Preserve native handling of misses, qualified names and other engines.
      return $connection->getSchemaBuilder()->hasTable($table);
    });
  }

  public function clear(): void
  {
    app(RequestMemo::class)->forgetGroup('schema.table');
    app(RequestMemo::class)->forgetGroup('schema.tables');
  }

  private function identity(Connection $connection): array
  {
    return [
      app(RequestMemo::class)->connectionIdentity($connection), $connection->getName(), $connection->getConfig('driver'),
      $connection->getConfig('host'), $connection->getConfig('port'),
      $connection->getDatabaseName(), $connection->getTablePrefix(),
    ];
  }
}
