<?php

namespace WebBlocks\Cms\Support\System;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use WebBlocks\Cms\Support\Relational\PersistentDocuments;
use WebBlocks\Cms\Support\Relational\RelationalDocuments;
use WebBlocks\Cms\Support\Relational\StructuredSettings;
use WebBlocks\Cms\Support\Relational\TokenRelations;

class DatabaseRestoreRunner
{
  public function __construct(
    private readonly DatabaseExecutionStrategyResolver $strategyResolver,
    private readonly SqlDumpContentValidator $sqlDumpContentValidator,
  ) {}

  public function restoreFrom(string $sqlPath, array &$output = []): array
  {
    $this->sqlDumpContentValidator->assertValidFile($sqlPath, __('webblocks-cms::admin-feedback.backup_archive.sql_restore_file'));

    $connection = DB::connection();
    $driver = $connection->getDriverName();

    $output[] = 'Preparing database restore for driver '.$driver.'.';

    try {
      return match ($driver) {
        'sqlite' => $this->restoreSqlite($connection, $sqlPath, $output),
        'mysql', 'mariadb' => $this->restoreMysqlFamily($connection, $sqlPath, $output),
        default => throw new RuntimeException('Database restore currently supports sqlite, mysql, and mariadb drivers. Active driver: '.$driver.'.'),
      };
    } finally {
      // A restored backup can replace both the schema and its persistence authority.
      app(PersistentDocuments::class)->clear();
      app(StructuredSettings::class)->clearAvailability();
      app(RelationalDocuments::class)->clearAvailability();
      app(TokenRelations::class)->clearAvailability();
    }
  }

  private function restoreSqlite(Connection $connection, string $sqlPath, array &$output): array
  {
    $sql = $this->normalizeSqliteRestoreSql(File::get($sqlPath));

    if (trim($sql) === '') {
      throw new RuntimeException('Backup SQL file is empty.');
    }

    // SQLite dumps disable foreign keys while replacing tables. In-memory
    // connections are reused after import, including by count retention, so
    // restore their enforcement state before deleting any old backup rows.
    $foreignKeys = (bool) $connection->selectOne('PRAGMA foreign_keys')->foreign_keys;
    try {
      $connection->unprepared($sql);
    } finally {
      $connection->statement('PRAGMA foreign_keys='.($foreignKeys ? 'ON' : 'OFF'));
    }

    if (! $this->usesInMemorySqliteDatabase($connection)) {
      DB::purge($connection->getName());
      DB::reconnect($connection->getName());
    }

    $output[] = 'SQLite database restored from '.basename($sqlPath).'.';

    return [
      'driver' => 'sqlite',
      'strategy' => 'pdo_unprepared',
      'connection' => $connection->getName(),
    ];
  }

  private function normalizeSqliteRestoreSql(string $sql): string
  {
    return preg_replace(
      '/^\s*(?:BEGIN(?:\s+[A-Z]+)?\s+TRANSACTION|COMMIT)\s*;\s*$/mi',
      '',
      $sql,
    ) ?? $sql;
  }

  private function usesInMemorySqliteDatabase(Connection $connection): bool
  {
    return $connection->getDriverName() === 'sqlite'
      && $connection->getDatabaseName() === ':memory:';
  }

  private function restoreMysqlFamily(Connection $connection, string $sqlPath, array &$output): array
  {
    $strategy = $this->resolveMysqlRestoreStrategy();
    $config = $connection->getConfig();

    try {
      $this->runDirectMysqlRestore($connection->getDriverName(), $sqlPath, $config);
    } catch (RuntimeException $exception) {
      throw new RuntimeException($this->maskSensitiveValues($exception->getMessage(), $config).' Connection: '.$this->describeMysqlConnection($config), previous: $exception);
    }

    DB::purge($connection->getName());
    DB::reconnect($connection->getName());

    $output[] = 'Using '.$this->describeMysqlRestoreCommand($strategy, $connection->getDriverName()).' for database restore.';
    $output[] = 'MySQL-compatible database restored from '.basename($sqlPath).'.';

    return [
      'driver' => $connection->getDriverName(),
      'strategy' => $strategy,
      'connection' => $connection->getName(),
    ];
  }

  public function resolveMysqlRestoreStrategy(): string
  {
    return $this->strategyResolver->resolveMysqlStrategy();
  }

  private function runDirectMysqlRestore(string $driver, string $sqlPath, array $config): void
  {
    $defaultsFile = $this->createMysqlDefaultsFile($sqlPath, $config);
    $restoreInputFile = null;

    try {
      $restoreInputFile = $this->createMysqlRestoreInputFile($sqlPath);
      $command = $this->buildDirectMysqlRestoreCommand($driver, $defaultsFile, $config);
      $process = $this->makeRestoreProcess($command);
      $process->setTimeout((int) config('cms.backup.restore_timeout_seconds', 300));

      $handle = fopen($restoreInputFile, 'rb');

      if ($handle === false) {
        throw new RuntimeException('Backup SQL file could not be opened for restore.');
      }

      try {
        $process->setInput($handle);
        $process->run();
      } finally {
        fclose($handle);
      }

      if (! $process->isSuccessful()) {
        throw new RuntimeException(trim($process->getErrorOutput()) ?: 'Database restore command failed.');
      }
    } finally {
      File::delete($defaultsFile);

      if ($restoreInputFile !== null) {
        File::delete($restoreInputFile);
      }
    }
  }

  private function buildDirectMysqlRestoreCommand(string $driver, string $defaultsFile, array $config): array
  {
    $command = [
      $this->findMysqlClientBinary($driver),
      '--defaults-extra-file='.$defaultsFile,
      '--binary-mode',
      (string) $config['database'],
    ];

    if (! empty($config['unix_socket'])) {
      $command[] = '--socket='.$config['unix_socket'];
    } else {
      $command[] = '--host='.(string) $config['host'];
      $command[] = '--port='.(string) $config['port'];
    }

    return $command;
  }

  private function createMysqlDefaultsFile(string $sqlPath, array $config): string
  {
    $defaultsFile = $sqlPath.'.restore.cnf';
    $lines = [
      '[client]',
      'user='.(string) ($config['username'] ?? ''),
    ];

    if (($config['password'] ?? null) !== null && $config['password'] !== '') {
      $lines[] = 'password='.(string) $config['password'];
    }

    File::put($defaultsFile, implode(PHP_EOL, $lines).PHP_EOL, true);
    @chmod($defaultsFile, 0600);

    return $defaultsFile;
  }

  protected function createMysqlRestoreInputFile(string $sqlPath): string
  {
    $restoreInputFile = $sqlPath.'.restore-input.sql';
    $source = fopen($sqlPath, 'rb');
    $target = fopen($restoreInputFile, 'wb');

    if ($source === false || $target === false) {
      if (is_resource($source)) {
        fclose($source);
      }

      if (is_resource($target)) {
        fclose($target);
      }

      File::delete($restoreInputFile);

      throw new RuntimeException('Backup SQL file could not be prepared for restore.');
    }

    try {
      fwrite($target, "SET FOREIGN_KEY_CHECKS=0;\n");
      fwrite($target, "SET UNIQUE_CHECKS=0;\n");
      stream_copy_to_stream($source, $target);
      fwrite($target, "\nSET UNIQUE_CHECKS=1;\n");
      fwrite($target, "SET FOREIGN_KEY_CHECKS=1;\n");
    } finally {
      fclose($source);
      fclose($target);
    }

    return $restoreInputFile;
  }

  protected function findMysqlClientBinary(string $driver): string
  {
    $finder = new ExecutableFinder;
    $preferredBinary = $driver === 'mariadb' ? 'mariadb' : 'mysql';
    $fallbackBinary = $driver === 'mariadb' ? 'mysql' : 'mariadb';
    $binary = $finder->find($preferredBinary) ?: $finder->find($fallbackBinary);

    if ($binary === null) {
      throw new RuntimeException('Database restore requires mysql or mariadb for the current MySQL/MariaDB environment, but neither command is available.');
    }

    return $binary;
  }

  private function describeMysqlRestoreCommand(string $strategy, string $driver): string
  {
    return basename($this->findMysqlClientBinary($driver));
  }

  protected function makeRestoreProcess(array $command): Process
  {
    return new Process($command);
  }

  private function describeMysqlConnection(array $config): string
  {
    if (! empty($config['unix_socket'])) {
      return 'database='.(string) ($config['database'] ?? '').', username='.(string) ($config['username'] ?? '').', socket='.(string) $config['unix_socket'].'.';
    }

    return 'database='.(string) ($config['database'] ?? '')
      .', username='.(string) ($config['username'] ?? '')
      .', host='.(string) ($config['host'] ?? '')
      .', port='.(string) ($config['port'] ?? '')
      .'.';
  }

  private function maskSensitiveValues(string $message, array $config): string
  {
    $password = (string) ($config['password'] ?? '');

    if ($password === '') {
      return $message;
    }

    return str_replace($password, '[masked]', $message);
  }
}
