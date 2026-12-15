<?php

namespace WebBlocks\Cms\Support\Jobs;

use Closure;
use Throwable;

/** Release only this process's report leases when a request terminates early. */
final class ReportRefreshRecovery
{
  private static bool $registered = false;

  private static int $sequence = 0;

  private static array $pending = [];

  public static function watch(Closure $cleanup): int
  {
    if (! self::$registered) {
      register_shutdown_function([self::class, 'interrupt']);
      self::$registered = true;
    }
    $id = ++self::$sequence;
    self::$pending[$id] = $cleanup;

    return $id;
  }

  public static function forget(int $id): void
  {
    unset(self::$pending[$id]);
  }

  public static function interrupt(): void
  {
    $pending = self::$pending;
    self::$pending = [];
    foreach ($pending as $cleanup) {
      try {
        $cleanup();
      } catch (Throwable) {
        // A hard termination or unavailable backend still uses the existing TTL.
      }
    }
  }
}
