<?php

namespace WebBlocks\Cms\Queries;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use WebBlocks\Cms\Models\JobRun;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Policies\JobPolicy;
use WebBlocks\Cms\Support\Jobs\JobRegistry;
use WebBlocks\Cms\Support\Jobs\JobSchema;

final class JobQuery
{
  public function read(Request $request, bool $workspace = false): array
  {
    $system = app(JobPolicy::class)->system($request->user());
    $sites = app(JobPolicy::class)->sites($request);
    $ready = JobSchema::ready();
    $jobs = array_filter(app(JobRegistry::class)->all(), fn ($job) => ! $job->system && ($system || $job->key === 'seo'));
    $runs = JobRun::query()->where(fn ($query) => $query->where('job_key', '!=', 'probe')->orWhere('source', 'panel'))->when(! $system, fn ($q) => $q->where('job_key', 'seo')->whereIn('site_id', $sites));

    $filters = $workspace ? $request->only(['job', 'state', 'from', 'to']) : [];
    $history = clone $runs;
    foreach (['job' => 'job_key', 'state' => 'state'] as $filter => $column) {
      if ($workspace && $request->filled($filter)) {
        $history->where($column, $request->string($filter)->toString());
      }
    }
    if ($workspace && $request->filled('from')) {
      $history->where('created_at', '>=', $request->string('from')->toString().' 00:00:00');
    }
    if ($workspace && $request->filled('to')) {
      $history->where('created_at', '<', CarbonImmutable::parse($request->string('to')->toString(), config('app.timezone'))->addDay()->startOfDay());
    }
    $latestIds = (clone $runs)->selectRaw('MAX(id)')->groupBy('job_key');

    return ['system' => $system, 'ready' => $ready, 'definitions' => $jobs,
      'jobSites' => Site::query()->whereIn('id', $sites)->get(),
      'historyFilters' => $filters,
      'historyJobs' => $ready ? array_unique([...array_keys($jobs), ...(clone $runs)->distinct()->pluck('job_key')->all()]) : array_keys($jobs),
      'latestRuns' => $ready ? JobRun::query()->whereIn('id', $latestIds)->get()->keyBy('job_key') : collect(),
      'runs' => $ready ? $history->latest('id')->paginate($workspace ? 20 : 30)->appends($workspace ? ['tab' => 'history', ...$filters] : []) : null,
      'activeRuns' => $ready ? $runs->whereIn('job_key', array_keys($jobs))->whereIn('state', ['queued', 'running', 'paused'])->latest('id')->limit(50)->get() : collect()];
  }
}
