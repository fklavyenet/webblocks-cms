<?php

namespace WebBlocks\Cms\Support\Extensions\Ownership;

use Illuminate\Database\Events\MigrationEnded;
use Illuminate\Database\Events\MigrationEvent;
use Illuminate\Database\Events\MigrationStarted;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use WebBlocks\Cms\Support\Plugins\PluginDefinition;

/** Runs in the normal migration worker. The observer never loads package PHP on its own. */
final class MigrationTrace
{
  private array $before = [];

  private bool $active = true;

  private function __construct(private int $operation, private string $root, private string $prefix) {}

  public static function watch(PluginDefinition $plugin): ?self
  {
    $install = PluginObservation::pending($plugin);
    $root = realpath((string) $plugin->installPathValue());
    if (! $install || ! $root) {
      return null;
    }
    $operation = $install->operation;
    $trace = new self($operation, $root, $plugin->databasePrefixValue());
    $weak = \WeakReference::create($trace);
    Event::listen([MigrationStarted::class, MigrationEnded::class],
      static fn (MigrationEvent $event) => $weak->get()?->record($event));

    return $trace;
  }

  public function close(): void
  {
    $this->active = false;
  }

  private function record(MigrationEvent $event): void
  {
    if (! $this->active || $event->method !== 'up') {
      return;
    }
    $file = (new \ReflectionClass($event->migration))->getFileName();
    if (! $file || ! str_starts_with($file, $this->root.DIRECTORY_SEPARATOR)) {
      return;
    }
    $name = pathinfo($file, PATHINFO_FILENAME);
    if (! preg_match('/\A[0-9][a-zA-Z0-9_]{1,188}\z/', $name)) {
      return;
    }
    $tables = Schema::getTableListing(null, false);
    if ($event instanceof MigrationStarted) {
      $this->before[$name] = $tables;

      return;
    }
    if (! isset($this->before[$name])) {
      return;
    }
    OwnershipLedger::step($this->operation, 'migration', $name, 'ran', observed: hash_file('sha256', $file));
    foreach (array_diff($tables, $this->before[$name]) as $table) {
      if (preg_match('/\A[a-z][a-z0-9_]{0,63}\z/', $table) && ! str_starts_with($table, 'wbcms_')) {
        OwnershipLedger::step($this->operation, 'table_origin', $table,
          str_starts_with($table, $this->prefix) ? 'matching_prefix' : 'different_prefix',
          expected: hash('sha256', $name), observed: hash_file('sha256', $file));
      }
    }
    unset($this->before[$name]);
  }
}
