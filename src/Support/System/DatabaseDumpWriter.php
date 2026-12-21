<?php

namespace WebBlocks\Cms\Support\System;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use WebBlocks\Cms\Support\Installation\InstallationSchema;

class DatabaseDumpWriter
{
  public function __construct(
    private readonly DatabaseExecutionStrategyResolver $strategyResolver,
    private readonly SqlDumpContentValidator $sqlDumpContentValidator,
  ) {}

  public function dumpTo(string $destinationPath, array &$output = []): array
  {
    File::ensureDirectoryExists(dirname($destinationPath));

    $connection = DB::connection();
    $driver = $connection->getDriverName();

    $output[] = __('webblocks-cms::admin-feedback.backup_log.prepare_dump', ['driver' => $driver], 'en');

    return match ($driver) {
      'sqlite' => $this->dumpSqlite($connection, $destinationPath, $output),
      'mysql', 'mariadb' => $this->dumpMysqlFamily($connection, $destinationPath, $output),
      default => throw new RuntimeException('Database backups currently support sqlite, mysql, and mariadb drivers. Active driver: '.$driver.'.'),
    };
  }

  private function dumpSqlite(Connection $connection, string $destinationPath, array &$output): array
  {
    $startedAt = hrtime(true);
    $pdo = $connection->getPdo();
    $tables = $connection->select("select name, sql from sqlite_master where type = 'table' and name not like 'sqlite_%' and sql is not null order by name");
    $secondaryObjects = $connection->select("select type, name, tbl_name, sql from sqlite_master where type in ('index', 'trigger', 'view') and name not like 'sqlite_%' and sql is not null order by case type when 'view' then 0 when 'index' then 1 else 2 end, name");

    $lines = [
      '-- WebBlocks CMS SQLite backup',
      '-- Generated at '.now()->toIso8601String(),
      'PRAGMA foreign_keys=OFF;',
      'BEGIN TRANSACTION;',
      '',
    ];

    foreach ($tables as $table) {
      $tableName = $table->name;
      if (in_array($tableName, InstallationSchema::protectedTables(), true)) {
      continue;
      }
      $quotedTable = $this->quoteIdentifier($tableName);
      $lines[] = 'DROP TABLE IF EXISTS '.$quotedTable.';';
      $lines[] = rtrim((string) $table->sql, ';').';';

      $rows = $connection->table($tableName)->get();
      foreach ($rows as $row) {
        $values = [];
        $columns = [];

        foreach ((array) $row as $column => $value) {
          $columns[] = $this->quoteIdentifier((string) $column);
          $values[] = $this->quoteSqliteValue($pdo, $value);
        }

        $lines[] = 'INSERT INTO '.$quotedTable.' ('.implode(', ', $columns).') VALUES ('.implode(', ', $values).');';
      }

      $lines[] = '';
    }

    foreach ($secondaryObjects as $object) {
      if (in_array($object->tbl_name, InstallationSchema::protectedTables(), true)) {
      continue;
      }
      $dropStatement = match ($object->type) {
        'view' => 'DROP VIEW IF EXISTS '.$this->quoteIdentifier($object->name).';',
        'index' => 'DROP INDEX IF EXISTS '.$this->quoteIdentifier($object->name).';',
        'trigger' => 'DROP TRIGGER IF EXISTS '.$this->quoteIdentifier($object->name).';',
        default => null,
      };

      if ($dropStatement !== null) {
        $lines[] = $dropStatement;
      }

      $lines[] = rtrim((string) $object->sql, ';').';';
      $lines[] = '';
    }

    $lines[] = 'COMMIT;';

    File::put($destinationPath, implode(PHP_EOL, $lines));

    BackupTiming::record($output, 'sqlite_export_timing', $startedAt);
    $output[] = __('webblocks-cms::admin-feedback.backup_log.sqlite_written', ['file' => basename($destinationPath)], 'en');

    return [
      'driver' => 'sqlite',
      'strategy' => 'php_sql_export',
      'connection' => $connection->getName(),
    ];
  }

  private function dumpMysqlFamily(Connection $connection, string $destinationPath, array &$output): array
  {
    $config = $connection->getConfig();
    $strategy = $this->resolveMysqlDumpStrategy();
    $this->runDirectMysqlDump($destinationPath, $config, $output);

    $output[] = __('webblocks-cms::admin-feedback.backup_log.mysql_command', ['command' => $this->describeMysqlDumpCommand($strategy, $connection->getDriverName())], 'en');
    $output[] = __('webblocks-cms::admin-feedback.backup_log.mysql_written', ['file' => basename($destinationPath)], 'en');

    return [
      'driver' => $connection->getDriverName(),
      'strategy' => $strategy,
      'connection' => $connection->getName(),
    ];
  }

  public function resolveMysqlDumpStrategy(): string
  {
    return $this->strategyResolver->resolveMysqlStrategy();
  }

  private function runDirectMysqlDump(string $destinationPath, array $config, array &$output): void
  {
    $defaultsFile = $this->createMysqlDefaultsFile($destinationPath, $config);

    try {
      $command = $this->buildDirectMysqlDumpCommand($destinationPath, $defaultsFile, $config);
      $process = $this->makeDumpProcess($command);
      $process->setTimeout((int) config('cms.backup.dump_timeout_seconds', 600));
      BackupTiming::measure($output, 'mysql_dump_timing', function () use ($process): void {
        $process->run();

        if (! $process->isSuccessful()) {
          throw new RuntimeException(trim($process->getErrorOutput()) ?: 'Database dump command failed.');
        }
      });

      BackupTiming::measure($output, 'sql_validation_timing', fn () => $this->assertValidDumpFile($destinationPath));
    } finally {
      File::delete($defaultsFile);
    }
  }

  private function buildDirectMysqlDumpCommand(string $destinationPath, string $defaultsFile, array $config): array
  {
    $command = [
      $this->findMysqlDumpBinary(),
      '--defaults-extra-file='.$defaultsFile,
      '--single-transaction',
      '--quick',
      '--skip-comments',
      '--skip-dump-date',
      '--no-tablespaces',
      '--result-file='.$destinationPath,
      (string) $config['database'],
    ];

    foreach (InstallationSchema::protectedTables() as $table) {
      $command[] = '--ignore-table='.$config['database'].'.'.$table;
    }

    if (! empty($config['unix_socket'])) {
      $command[] = '--socket='.$config['unix_socket'];
    } else {
      $command[] = '--host='.$config['host'];
      $command[] = '--port='.(string) $config['port'];
    }

    return $command;
  }

  private function createMysqlDefaultsFile(string $destinationPath, array $config): string
  {
    $defaultsFile = $destinationPath.'.cnf';
    $lines = [
      '[client]',
      'user='.$this->mysqlDefaultsFileValue((string) ($config['username'] ?? '')),
    ];

    if (($config['password'] ?? null) !== null && $config['password'] !== '') {
      $lines[] = 'password='.$this->mysqlDefaultsFileValue((string) $config['password']);
    }

    File::put($defaultsFile, implode(PHP_EOL, $lines).PHP_EOL, true);
    @chmod($defaultsFile, 0600);

    return $defaultsFile;
  }

  private function mysqlDefaultsFileValue(string $value): string
  {
    return '"'.str_replace(
      ['\\', '"', "\n", "\r"],
      ['\\\\', '\\"', '\\n', '\\r'],
      $value
    ).'"';
  }

  private function findMysqlDumpBinary(): string
  {
    $finder = new ExecutableFinder;
    $binary = $finder->find('mysqldump') ?: $finder->find('mariadb-dump');

    if ($binary === null) {
      throw new RuntimeException('Database backup requires mysqldump or mariadb-dump for the current MySQL/MariaDB environment, but neither command is available.');
    }

    return $binary;
  }

  private function describeMysqlDumpCommand(string $strategy, string $driver): string
  {
    return basename($this->findMysqlDumpBinary());
  }

  protected function makeDumpProcess(array $command): Process
  {
    return new Process($command);
  }

  private function assertValidDumpFile(string $destinationPath): void
  {
    try {
      $this->sqlDumpContentValidator->assertValidFile($destinationPath, __('webblocks-cms::admin-feedback.backup_archive.sql_generated_file'));
    } catch (RuntimeException $exception) {
      File::delete($destinationPath);

      throw new RuntimeException($exception->getMessage(), previous: $exception);
    }
  }

  private function quoteIdentifier(string $value): string
  {
    return '"'.str_replace('"', '""', $value).'"';
  }

  private function quoteSqliteValue(\PDO $pdo, mixed $value): string
  {
    if ($value === null) {
      return 'NULL';
    }

    if (is_bool($value)) {
      return $value ? '1' : '0';
    }

    if (is_int($value) || is_float($value)) {
      return (string) $value;
    }

    // Keep values on one SQL line: update logs can contain lines ending in a
    // semicolon, which must never look like the end of their enclosing INSERT.
    return str_replace(["\r", "\n"], ["'||char(13)||'", "'||char(10)||'"], $pdo->quote((string) $value));
  }
}
