<?php

namespace WebBlocks\Cms\Support\Jobs;

use Illuminate\Support\Facades\DB;
use WebBlocks\Cms\Models\JobRun;
use WebBlocks\Cms\Support\SiteNotifications\SchedulerHealth;
use WebBlocks\Cms\Support\System\SchedulerSetup;

class JobAutomation
{
  public function jobStatus(string $key): string
  {
    return $this->status()['jobs'][$key]['status'] ?? 'unverified';
  }

  public function status(?bool $notificationRequired = null): array
  {
    $ready = JobSchema::ready();
    $enabled = $ready && (bool) DB::table('wbcms_job_automation')->where('id', 1)->value('http_enabled');
    $sources = [];
    foreach (['cli', 'http'] as $source) {
      $ticks = $ready ? DB::table('wbcms_job_ticks')->where('source', $source)->where('probe_completed', true)
        ->whereNotNull('completed_at')->where('minute', '<=', now())->orderByDesc('minute')->limit(2)->get() : collect();
      $fresh = $ticks->filter(fn ($tick) => now()->parse($tick->minute)->gte(now()->subMinutes(5)) && now()->parse($tick->completed_at)->lte(now()));
      $sources[$source] = ['verified' => $fresh->count() === 2 && ($source !== 'http' || $enabled), 'last' => $ticks->first()?->completed_at];
    }
    $registry = app(JobRegistry::class);
    $definitions = $registry->all();
    $saved = $ready ? DB::table('wbcms_job_settings')->pluck('automatic', 'job_key')->all() : [];
    $last = $ready ? JobRun::query()->whereIn('id', JobRun::query()->selectRaw('MAX(id)')->groupBy('job_key'))->get()->keyBy('job_key') : collect();
    $jobs = [];
    foreach ($definitions as $key => $job) {
      if ($job->system || $key === 'probe' || ($key === 'notifications' && $notificationRequired === false)) {
        continue;
      }
      $automatic = $registry->automatic($job);
      $requested = array_key_exists($key, $saved) ? (bool) $saved[$key] : $job->automatic;
      $required = $key === 'notifications' && app(SchedulerHealth::class)->requiredForInstallation();
      $previousActivity = $sources['cli']['last'] || ($job->web && $sources['http']['last'] && $enabled);
      $connected = $sources['cli']['verified'] || ($job->web && $sources['http']['verified']);
      $state = match (true) {
        ! $ready => 'unverified',
        ! $automatic && ($requested || $required) => 'policy_disabled',
        ! $automatic => 'not_enabled',
        $last->get($key)?->state === 'failed' && $last->get($key)?->reason !== 'busy' => 'failed',
        ! $connected => $previousActivity ? 'delayed' : 'unverified',
        default => 'verified',
      };
      $jobs[$key] = ['automatic' => $automatic, 'requested' => $requested, 'required' => $required,
        'status' => $state, 'web' => $job->web, 'label' => $job->label, 'destination' => $job->destination,
        'last_state' => $last->get($key)?->state, 'last_reason' => $last->get($key)?->reason];
    }
    $automatic = array_filter($jobs, fn ($job) => $job['automatic']);
    $states = array_column($jobs, 'status');
    $status = match (true) {
      ! $ready => 'unverified',
      in_array('failed', $states, true) => 'failed',
      in_array('policy_disabled', $states, true) => 'policy_disabled',
      in_array('unverified', $states, true) => 'unverified',
      in_array('delayed', $states, true) => 'delayed',
      $automatic !== [] => 'verified',
      default => 'not_enabled',
    };

    return ['sources' => $sources, 'http_enabled' => $enabled, 'has_automatic' => $automatic !== [],
      'required' => $automatic !== [] || collect($jobs)->contains('required', true), 'status' => $status, 'jobs' => $jobs,
      'server_required' => collect($automatic)->contains(fn ($job) => ! $job['web']),
      'instructions' => app(SchedulerSetup::class)->instructions()];
  }

  public function rotate(): string
  {
    $token = bin2hex(random_bytes(32));
    DB::transaction(function () use ($token): void {
      DB::table('wbcms_job_automation')->where('id', 1)->lockForUpdate()->first();
      DB::table('wbcms_job_automation')->where('id', 1)->update(['http_enabled' => true, 'token_hash' => hash('sha256', $token)]);
      DB::table('wbcms_job_ticks')->where('source', 'http')->delete();
    });

    return $token;
  }

  public function disable(): void
  {
    DB::table('wbcms_job_automation')->where('id', 1)->update(['http_enabled' => false, 'token_hash' => null]);
  }
}
