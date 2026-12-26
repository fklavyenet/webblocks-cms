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

    return app(RequestMemo::class)->remember('schema.table', [
      $connection->getName(), $connection->getConfig('driver'),
      $connection->getConfig('host'), $connection->getConfig('port'),
      $connection->getDatabaseName(), $connection->getTablePrefix(), $table,
    ], fn () => $connection->getSchemaBuilder()->hasTable($table));
  }
}
