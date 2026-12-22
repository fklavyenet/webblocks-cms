<?php

namespace WebBlocks\Cms\Support\System;

use Illuminate\Support\Facades\File;
use RuntimeException;
use ZipArchive;

/** Fixed-size format preflight. Trusted SQL is executed by the database client, not parsed here. */
class SqlDumpContentValidator
{
  public const PREFIX_BYTES = 65536;

  public function assertValidFile(string $path, ?string $label = null): void
  {
    $label ??= __('webblocks-cms::admin-feedback.backup_archive.sql_file');
    if (! File::isFile($path)) {
      throw new RuntimeException(__('webblocks-cms::admin-feedback.backup_archive.sql_missing', ['label' => $label]));
    }
    $stream = fopen($path, 'rb');
    if ($stream === false) {
      throw new RuntimeException(__('webblocks-cms::admin-feedback.backup_archive.sql_open', ['label' => $label]));
    }
    try {
      $this->assertValidStream($stream, $label);
    } finally {
      fclose($stream);
    }
  }

  public function assertValidArchiveEntry(ZipArchive $archive, string $entryPath): void
  {
    $stream = $archive->getStream($entryPath);
    if ($stream === false) {
      throw new RuntimeException(__('webblocks-cms::admin-feedback.backup_archive.entry_missing', ['entry' => $entryPath]));
    }
    try {
      $this->assertValidStream($stream, __('webblocks-cms::admin-feedback.backup_archive.sql_archive_entry', ['entry' => $entryPath]));
    } finally {
      fclose($stream);
    }
  }

  private function assertValidStream($stream, string $label): void
  {
    $prefix = stream_get_contents($stream, self::PREFIX_BYTES);
    if ($prefix === false) {
      throw new RuntimeException(__('webblocks-cms::admin-feedback.backup_archive.sql_open', ['label' => $label]));
    }
    $prefix = preg_replace('/^\xEF\xBB\xBF/', '', $prefix) ?? $prefix;
    if (trim($prefix) === '') {
      throw new RuntimeException(__('webblocks-cms::admin-feedback.backup_archive.sql_empty', ['label' => $label]));
    }
    $prefix = preg_replace('~\A(?:\s+|--[^\r\n]*(?:\r?\n|$)|\#[^\r\n]*(?:\r?\n|$)|/\*(?!!|M!)[\s\S]*?\*/)*~', '', $prefix) ?? $prefix;
    if (preg_match('/\A(?:You executed\b|(?:[$>]\s*)?(?:mysqldump|mariadb-dump)\b|(?:mysql|mariadb)>)/i', $prefix)) {
      throw new RuntimeException(__('webblocks-cms::admin-feedback.backup_archive.sql_command_output', ['label' => $label]));
    }
    if (! preg_match('~\A(?:/\*![0-9]*|/\*M![0-9]*|CREATE\b|INSERT\b|DROP\b|SET\b|LOCK\s+TABLES\b|UNLOCK\s+TABLES\b|PRAGMA\b|BEGIN\b|COMMIT\b|ROLLBACK\b|START\s+TRANSACTION\b|ALTER\b|USE\b|REPLACE\b|DELETE\b|TRUNCATE\b|ANALYZE\b|VACUUM\b|ATTACH\b|DETACH\b|DELIMITER\b|SELECT\b)~i', $prefix)) {
      throw new RuntimeException(__('webblocks-cms::admin-feedback.backup_archive.sql_invalid', ['label' => $label]));
    }
  }
}
