<?php

namespace WebBlocks\Cms\Support\Jobs;

use Closure;

/** Existing CLI entry points share the same run admission as scheduler adapters. */
final class JobCommandBridge
{
  public static function run(string $key, Closure $work): int
  {
    if (str_contains($key, ':') && ! JobSchema::ready()) {
      return 0;
    }
    if (JobRunner::executing($key) || ! JobSchema::ready()) {
      $result = $work();

      return is_array($result) ? ($result['state'] === 'failed' ? 1 : 0) : $result;
    }
    if (! app(JobRegistry::class)->get($key)) {
      return 0; // Disabled plugin commands must not create or dispatch work.
    }
    $runner = app(JobRunner::class);
    $run = $runner->request($key, source: 'cli');
    $run = $runner->advance($run, 'cli', step: function () use ($work): array {
      $result = $work();

      return is_array($result) ? $result : ['state' => $result === 0 ? 'complete' : 'failed'];
    });

    return $run->state === 'complete' ? 0 : 1;
  }
}
