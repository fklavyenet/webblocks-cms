<?php

namespace WebBlocks\Cms\Tests\Feature;

use ReflectionMethod;
use RuntimeException;
use WebBlocks\Cms\Support\System\SqlDumpContentValidator;
use WebBlocks\Cms\Tests\TestCase;

class SqlDumpPreflightTest extends TestCase
{
  private function inspect(string $sql): void
  {
    $stream = fopen('php://temp', 'w+b');
    try {
      fwrite($stream, $sql);
      rewind($stream);
      (new ReflectionMethod(SqlDumpContentValidator::class, 'assertValidStream'))->invoke(app(SqlDumpContentValidator::class), $stream, 'Synthetic SQL');
    } finally {
    fclose($stream);
    }
  }

  public function test_native_headers_and_legacy_identity_statements_are_accepted(): void
  {
    foreach (["-- SQLite\nPRAGMA foreign_keys=OFF;", "/* header */\n/*!40101 SET NAMES utf8mb4 */;",
      "/*M!999999\- enable sandbox */\nSET NAMES utf8mb4;", 'DROP TABLE IF EXISTS wbcms_identity_recovery;',
      "\xEF\xBB\xBF-- header\nINSERT INTO content VALUES ('İ😀');"] as $sql) {
      $this->inspect($sql);
      $this->addToAssertionCount(1);
    }
  }

  public function test_empty_and_command_output_files_are_rejected(): void
  {
    foreach (['', " \n", '-- comments only', 'You executed mysqldump instead of SQL', 'mysqldump --database=example', '<html>Not SQL</html>'] as $sql) {
      try {
      $this->inspect($sql);
      $this->fail('Invalid SQL preflight accepted.');
      } catch (RuntimeException) {
      $this->addToAssertionCount(1);
      }
    }
  }

  public function test_preflight_reads_a_fixed_prefix_of_a_stream_without_eof(): void
  {
    stream_wrapper_register('sql-prefix-fixture', SqlPrefixFixtureStream::class);
    SqlPrefixFixtureStream::$bytes = 0;
    $stream = fopen('sql-prefix-fixture://dump', 'rb');
    try {
      (new ReflectionMethod(SqlDumpContentValidator::class, 'assertValidStream'))->invoke(app(SqlDumpContentValidator::class), $stream, 'Synthetic large SQL');
      $this->assertGreaterThan(0, SqlPrefixFixtureStream::$bytes);
      $this->assertLessThanOrEqual(SqlDumpContentValidator::PREFIX_BYTES, SqlPrefixFixtureStream::$bytes);
      $this->assertFalse(feof($stream));
    } finally {
    fclose($stream);
    stream_wrapper_unregister('sql-prefix-fixture');
    }
  }
}

class SqlPrefixFixtureStream
{
  public $context;

  public static int $bytes = 0;

  public function stream_open($path, $mode, $options, &$openedPath): bool
  {
  return true;
  }

  public function stream_read(int $count): string
  {
    $prefix = self::$bytes === 0 ? "INSERT INTO content VALUES ('" : '';
    self::$bytes += $count;

    return $prefix.str_repeat('x', $count - strlen($prefix));
  }

  public function stream_eof(): bool
  {
  return false;
  }

  public function stream_stat(): array
  {
  return [];
  }
}
