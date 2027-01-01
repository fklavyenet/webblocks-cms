<?php

namespace WebBlocks\Cms\Support\Extensions\Ownership;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** Small, bounded maintenance windows only. The encrypted backup is separate from the operation log. */
final class PilotSnapshot
{
  public static function rows(string $name): array
  {
    $rows = [];
    $size = 0;
    foreach (DB::table($name)->orderBy('id')->limit(1001)->cursor() as $row) {
      $size += strlen(serialize($row));
      PilotPolicy::check($size <= 2097152 && count($rows) < 1000, 'capacity');
      $rows[] = (array) $row;
    }

    return $rows;
  }

  public static function controls(): string
  {
    $samples = [];
    foreach (['sites', 'media', 'contact_messages', 'shared_slots', 'pages', 'blocks'] as $name) {
      $samples[$name] = DB::table('wbcms_'.$name)->orderBy('id')->limit(16)->get()->all();
    }

    return PilotPolicy::digest($samples);
  }

  public static function capture(object $item): array
  {
    PilotPolicy::database();
    PilotFiles::vault();
    [$schemas, $expected] = PilotPolicy::guard($item);
    [$names] = PilotPolicy::release($item);
    $history = PilotPolicy::history($item);
    PilotPolicy::check($expected === PilotPolicy::digest($history), 'history');
    $tables = $sites = [];
    foreach ($names as $table => $_) {
      PilotPolicy::check(Schema::hasTable($table) && PilotPolicy::structure($table) === ($schemas[$table] ?? null), 'schema');
      $rows = self::rows($table);
      $tables[$table] = ['ddl' => PilotPolicy::schema($table), 'rows' => $rows];
      foreach (array_column($rows, 'site_id') as $site) {
        $sites[$site] = (int) $site;
      }
      PilotPolicy::check(strlen(serialize($tables)) <= 4194304, 'capacity');
    }
    sort($sites);
    $files = PilotFiles::scan($tables, false);

    return compact('tables', 'history', 'sites', 'files') + ['generation' => $item->generation,
      'release' => $item->zip_sha256, 'controls' => self::controls()];
  }

  public static function save(string $key, array $snapshot): void
  {
    $path = PilotFiles::vault(true).'/'.$key.'.backup';
    PilotFiles::write($path, Crypt::encryptString(serialize([$key, $snapshot])));
    try {
      $backup = self::load($key);
      PilotPolicy::check($snapshot === $backup, 'backup');
      self::drill($backup);
    } catch (\Throwable $error) {
      // Preparation failed before any mutation or admission.
      unlink($path);
      throw $error;
    }
  }

  public static function load(string $key): array
  {
    PilotPolicy::check(Str::isUuid($key), 'backup');
    $bytes = PilotFiles::read(PilotFiles::vault().'/'.$key.'.backup');
    [$id, $snapshot] = unserialize(Crypt::decryptString($bytes), ['allowed_classes' => false]);
    PilotPolicy::check($key === $id && is_array($snapshot), 'backup');

    return $snapshot;
  }

  /** Replay the saved DDL and data on this connection. MySQL temporary tables cannot carry FKs. */
  private static function drill(array $snapshot): void
  {
    foreach ($snapshot['tables'] as $name => $table) {
      $probe = 'wb_restore_'.bin2hex(random_bytes(10));
      $ddl = str_replace("CREATE TABLE `{$name}`", "CREATE TEMPORARY TABLE `{$probe}`", $table['ddl']);
      $ddl = preg_replace('/,\n  CONSTRAINT [^,\n]+/', '', $ddl);
      PilotPolicy::check(str_starts_with($ddl, "CREATE TEMPORARY TABLE `{$probe}`"), 'backup');
      DB::unprepared($ddl);
      try {
        self::populate($probe, $table['rows']);
      } finally {
        DB::unprepared("DROP TEMPORARY TABLE `{$probe}`");
      }
    }
    foreach ($snapshot['files'] as $bytes) {
      $probe = fopen('php://memory', 'w+b');
      PilotPolicy::check($probe && fwrite($probe, $bytes) === strlen($bytes) && rewind($probe)
        && stream_get_contents($probe) === $bytes && fclose($probe), 'backup');
    }
  }

  public static function populate(string $name, array $rows): void
  {
    DB::transaction(function () use ($name, $rows): void {
      foreach (array_chunk($rows, 50) as $chunk) {
        DB::table($name)->insert($chunk);
      }
      PilotPolicy::check(self::rows($name) === $rows, 'backup');
    });
  }
}
