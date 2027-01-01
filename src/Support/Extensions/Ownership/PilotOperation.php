<?php

namespace WebBlocks\Cms\Support\Extensions\Ownership;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schema;
use WebBlocks\Cms\Support\Updates\Client\Updates\UpdateCommandRunner;

/** No cross-DDL transaction. Reconcile intent with physical state on every attempt. */
final class PilotOperation
{
  private readonly array $snapshot;

  private readonly object $item;

  public function __construct(private readonly object $operation)
  {
    PilotPolicy::database();
    $this->item = DB::table('wbcms_ext_installs')->find($operation->install_id);
    $this->snapshot = PilotSnapshot::load($operation->operation_key);
    [$tables] = PilotPolicy::release($this->item);
    PilotPolicy::check(array_keys($tables) === array_keys($this->snapshot['tables'])
      && $this->snapshot['generation'] === $this->item->generation && $this->snapshot['release'] === $this->item->zip_sha256
      && $this->steps('backup', 'verified')->value('observed_hash') === PilotPolicy::digest($this->snapshot), 'backup');
  }

  private function steps(string $stage, string $status)
  {
    return DB::table('wbcms_ext_steps')->where(['operation_id' => $this->operation->id, 'stage' => $stage, 'status' => $status]);
  }

  private function logged(string $stage, string $target, string $status = 'intent'): bool
  {
    return $this->steps($stage, $status)->where('target', $target)->exists();
  }

  private function log(string $stage, string $target, string $status = 'intent'): void
  {
    OwnershipLedger::step($this->operation->id, $stage, $target, $status);
  }

  private function quarantine(string $target): string
  {
    return PilotFiles::vault().'/'.$this->operation->operation_key.'.'.$target;
  }

  private function files(bool $restore): void
  {
    $backup = $this->snapshot;
    $live = PilotFiles::scan($backup['tables'], true);
    foreach ($backup['files'] as $relative => $bytes) {
      PilotPolicy::guard($this->item);
      $target = hash('sha256', $relative);
      $source = PilotFiles::path($relative);
      $saved = $this->quarantine($target);
      $present = file_exists($source);
      $held = file_exists($saved);
      PilotPolicy::check(! is_link($saved) && ! ($held && $present)
        && (! $held || PilotFiles::read($saved) === $bytes)
        && (! $present || (PilotFiles::read($source) === $bytes && ($live[$relative] ?? null) === $bytes)), 'storage');
      if (! $present) {
        PilotPolicy::check($this->logged('hold', $target) && ($held || $this->logged('purge', $target)), 'storage');
      }
      if ($restore) {
        if (! $present) {
          $this->log('return', $target);
          if ($held) {
            PilotPolicy::check(rename($saved, $source), 'storage');
          } else {
            PilotFiles::write($source, $bytes);
          }
          PilotPolicy::check(PilotFiles::read($source) === $bytes, 'storage');
          $this->log('return', $target, 'verified');
        }
      } else {
        if ($present) {
          foreach (['webblocks_forms_files', 'webblocks_forms_submissions'] as $name) {
            PilotPolicy::check(PilotSnapshot::rows($name) === $backup['tables'][$name]['rows'], 'storage');
          }
          PilotPolicy::check(! $this->logged('hold', $target, 'verified'), 'storage');
          $this->log('hold', $target);
          PilotPolicy::check(rename($source, $saved) && PilotFiles::read($saved) === $bytes && ! file_exists($source), 'storage');
        }
        $this->log('hold', $target, 'verified');
      }
    }
  }

  private function removeTable(string $name, array $table): void
  {
    PilotPolicy::guard($this->item);
    PilotPolicy::check(PilotFiles::scan($this->snapshot['tables'], true) === [], 'storage');
    if (Schema::hasTable($name)) {
      foreach ($this->snapshot['files'] as $relative => $bytes) {
        PilotPolicy::check(PilotFiles::read($this->quarantine(hash('sha256', $relative))) === $bytes, 'storage');
      }
      PilotPolicy::check(! $this->logged('drop', $name, 'verified'));
      $this->log('drop', $name);
      // Serialize even direct writers during the final comparison and DROP.
      $pdo = DB::connection()->getPdo();
      $pdo->exec("LOCK TABLES `{$name}` WRITE");
      try {
        PilotPolicy::check(PilotPolicy::schema($name) === $table['ddl'] && PilotSnapshot::rows($name) === $table['rows']);
        $pdo->exec("DROP TABLE `{$name}`");
      } finally {
        $pdo->exec('UNLOCK TABLES');
      }
    }
    PilotPolicy::check($this->logged('drop', $name) && ! Schema::hasTable($name));
    $this->log('drop', $name, 'verified');
  }

  private function restoreTable(string $name, array $table): void
  {
    PilotPolicy::guard($this->item);
    if (! Schema::hasTable($name)) {
      PilotPolicy::check($this->logged('drop', $name));
      $this->log('restore', $name);
      DB::unprepared($table['ddl']);
    }
    PilotPolicy::check(PilotPolicy::schema($name) === $table['ddl']);
    if (PilotSnapshot::rows($name) !== $table['rows']) {
      PilotPolicy::check($this->logged('restore', $name) && ! $this->logged('restore', $name, 'verified')
        && ! DB::table($name)->exists());
      PilotSnapshot::populate($name, $table['rows']);
    }
    $this->log('restore', $name, 'verified');
  }

  private function reconcile(bool $restore): void
  {
    PilotPolicy::guard($this->item);
    foreach ($this->snapshot['tables'] as $name => $_) {
      PilotPolicy::check(Schema::hasTable($name) === $restore);
    }
    $stage = $restore ? 'history_restore' : 'history';
    $rows = $this->snapshot['history'];
    $current = PilotPolicy::history($this->item, true);
    PilotPolicy::check($current === $rows || (! $current && $this->logged('history', 'migrations')), 'history');
    $this->log($stage, 'migrations');
    DB::transaction(function () use ($rows, $restore, $stage): void {
      DB::table('migrations')->whereIn('migration', array_column($rows, 'migration'))->lockForUpdate()->get();
      $current = PilotPolicy::history($this->item, true);
      if ($restore && ! $current) {
        DB::table('migrations')->insert($rows);
      } elseif (! $restore && $current) {
        PilotPolicy::check($current === $rows && DB::table('migrations')->whereIn('id', array_column($rows, 'id'))->delete() === count($rows), 'history');
      }
      PilotPolicy::check(PilotPolicy::history($this->item, true) === ($restore ? $rows : []), 'history');
      $this->log($stage, 'migrations', 'verified');
    });
  }

  private static function verifier(string $action, string $id): string
  {
    $proof = Crypt::encryptString($action.'/'.$id.'/'.now()->timestamp);
    $process = Process::path(base_path())->input($proof)->timeout(60)->run((new UpdateCommandRunner)->artisanCommand([
      'cms:extension-removal', $action, $id, '--no-interaction',
    ]));
    PilotPolicy::check($process->successful(), 'verification');

    return trim($process->output());
  }

  /** Detect a missing or misconfigured verifier before changing any source data. */
  public static function preflight(object $item, string $digest): void
  {
    PilotPolicy::check(hash_equals($digest, self::verifier('preflight', (string) $item->id)), 'verification');
  }

  public function run(bool $restore): void
  {
    $controls = PilotSnapshot::controls();
    if (! $restore && ! $this->steps('drop', 'intent')->exists()) {
      PilotPolicy::check($controls === $this->snapshot['controls']);
    }
    [$schemas, $expected] = PilotPolicy::guard($this->item);
    PilotPolicy::check($expected === PilotPolicy::digest($this->snapshot['history']), 'history');
    foreach ($this->snapshot['tables'] as $name => $table) {
      PilotPolicy::check(str_starts_with($table['ddl'], "CREATE TABLE `{$name}` (")
        && hash('sha256', preg_replace('/ AUTO_INCREMENT=\d+/', '', $table['ddl'])) === ($schemas[$name] ?? null), 'schema');
    }
    $history = PilotPolicy::history($this->item, true);
    PilotPolicy::check($history === $this->snapshot['history'] || (! $history && $this->logged('history', 'migrations')), 'history');
    if ($restore) {
      $this->log('rollback', 'installation');
      foreach ($this->snapshot['tables'] as $name => $table) {
        $this->restoreTable($name, $table);
      }
      $this->files(true);
    } else {
      PilotPolicy::check(! $this->logged('rollback', 'installation'));
      foreach ($this->snapshot['tables'] as $name => $table) {
        PilotPolicy::check(Schema::hasTable($name)
          ? PilotPolicy::schema($name) === $table['ddl'] && PilotSnapshot::rows($name) === $table['rows']
          : $this->logged('drop', $name));
      }
      $this->files(false);
      foreach (array_reverse($this->snapshot['tables']) as $name => $table) {
        $this->removeTable($name, $table);
      }
    }
    $this->reconcile($restore);
    if (! $restore) {
      foreach ($this->snapshot['files'] as $relative => $bytes) {
        PilotPolicy::guard($this->item);
        $target = hash('sha256', $relative);
        $path = $this->quarantine($target);
        PilotPolicy::check(! is_link($path) && (file_exists($path) || $this->logged('purge', $target)), 'storage');
        if (file_exists($path)) {
          $this->log('purge', $target);
          PilotPolicy::check(PilotFiles::read($path) === $bytes && unlink($path), 'storage');
        }
        $this->log('purge', $target, 'verified');
      }
    }
    $this->log('verify', 'installation');
    PilotPolicy::check(self::verifier('verify', $this->operation->operation_key) === $controls, 'verification');
    $this->log('verify', 'installation', 'verified');
  }

  public function verify(): string
  {
    PilotPolicy::guard($this->item);
    $restore = $this->logged('rollback', 'installation');
    foreach ($this->snapshot['tables'] as $name => $table) {
      PilotPolicy::check(Schema::hasTable($name) === $restore);
      if ($restore) {
        PilotPolicy::check(PilotPolicy::schema($name) === $table['ddl'] && PilotSnapshot::rows($name) === $table['rows']);
      }
    }
    PilotPolicy::check(PilotPolicy::history($this->item, true) === ($restore ? $this->snapshot['history'] : [])
      && PilotFiles::scan($this->snapshot['tables'], true) === ($restore ? $this->snapshot['files'] : [])
      && glob(PilotFiles::vault().'/'.$this->operation->operation_key.'.*') === [PilotFiles::vault().'/'.$this->operation->operation_key.'.backup']);

    return PilotSnapshot::controls();
  }
}
