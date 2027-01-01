<?php

namespace WebBlocks\Cms\Support\Jobs;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use WebBlocks\Cms\Support\Database\RequestSchema;
use WebBlocks\Cms\Support\Extensions\Ownership\PilotRemoval;

/** Admission, claims and retirement acquire the same lock, then run/outbox locks, in that order. */
final class PluginJobs
{
  private const TABLE = 'wbcms_plugin_generations';

  private const OUTBOX = 'webblocks_commerce_outbox';

  public static function ready(): bool
  {
    return app(RequestSchema::class)->hasTable(self::TABLE);
  }

  public static function lock(): void
  {
    DB::table('wbcms_job_automation')->where('id', 1)->lockForUpdate()->firstOrFail();
  }

  public static function current(string $handle): ?string
  {
    if (! self::ready()) {
      return null;
    }
    $row = DB::table(self::TABLE)->where('handle', $handle)
      ->when(DB::transactionLevel() > 0, fn ($query) => $query->lockForUpdate())->first();

    // A null generation represents existing, pre-upgrade installations only.
    return $row === null ? null : ($row->enabled ? $row->generation : '');
  }

  public static function accepts(string $handle, ?string $generation): bool
  {
    $current = self::current($handle);

    return $current !== '' && $generation === $current;
  }

  public static function enable(string $handle): void
  {
    if (! self::ready()) {
      return;
    }
    DB::transaction(function () use ($handle): void {
      self::lock();
      PilotRemoval::fence($handle);
      if (self::current($handle) === '') {
        DB::table(self::TABLE)->where('handle', $handle)->update(['enabled' => true, 'generation' => (string) Str::uuid()]);
      }
    });
  }

  public static function retire(string $handle): void
  {
    if (! self::ready()) {
      return;
    }
    DB::transaction(function () use ($handle): void {
      self::lock();
      $generation = self::current($handle);
      $jobs = DB::table('wbcms_job_runs')->where('job_key', 'like', $handle.':%');
      $pending = (clone $jobs)->where(fn ($q) => $q->whereNull('plugin_generation')->orWhere('plugin_generation', $generation))
        ->whereIn('state', ['queued', 'running', 'paused'])->lockForUpdate()->get();
      if ($pending->contains(fn ($run) => $run->lease_until && now()->lt($run->lease_until))) {
        throw new \RuntimeException(__('webblocks-cms::plugin-removal.busy'));
      }
      if ($handle === 'webblocks-commerce' && app(RequestSchema::class)->hasTable(self::OUTBOX)) {
        $messages = DB::table(self::OUTBOX)->whereIn('state', ['pending', 'sending']);
        if ((clone $messages)->where('lease_until', '>', now())->lockForUpdate()->first()) {
          throw new \RuntimeException(__('webblocks-cms::plugin-removal.busy'));
        }
        $messages->update(['state' => 'review', 'claim' => null, 'lease_until' => null, 'result_code' => 'plugin_disabled']);
      }
      if ($generation === '') {
        return;
      }
      $generation ??= (string) Str::uuid();
      DB::table(self::TABLE)->updateOrInsert(['handle' => $handle], compact('generation') + ['enabled' => false]);
      $settings = DB::table('wbcms_job_settings')->where('job_key', 'like', $handle.':%');
      foreach ($settings->get() as $setting) {
        DB::table('wbcms_plugin_job_history')->insert(['job_key' => $setting->job_key, 'automatic' => $setting->automatic,
          'generation' => $generation, 'paused_at' => now()]);
      }
      $settings->update(['automatic' => false]);
      DB::table('wbcms_job_attempts')->whereIn('run_id', $pending->pluck('id'))->whereNull('completed_at')
        ->update(['state' => 'interrupted', 'reason' => 'plugin_disabled', 'completed_at' => now()]);
      (clone $jobs)->whereIn('id', $pending->pluck('id'))->update(['state' => 'paused', 'reason' => 'plugin_disabled',
        'lease_token' => null, 'lease_until' => null, 'requested_state' => null, 'updated_at' => now()]);
      $jobs->where(fn ($q) => $q->whereNull('plugin_generation')->orWhere('plugin_generation', $generation))
        ->update(['active_key' => null, 'slot_key' => null, 'plugin_generation' => $generation]);
    });
  }
}
