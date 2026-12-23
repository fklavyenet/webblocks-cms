<?php

namespace WebBlocks\Cms\Http\Controllers\Admin;

use WebBlocks\Cms\Actions\Jobs\TransitionJobRun;
use WebBlocks\Cms\Actions\Jobs\UpdateAutomationSettings;
use WebBlocks\Cms\Http\Requests\Admin\JobRequest;
use WebBlocks\Cms\Models\JobRun;
use WebBlocks\Cms\Queries\JobQuery;
use WebBlocks\Cms\Support\InternalContentApi\NativeManagementResponse as Native;
use WebBlocks\Cms\Support\Jobs\JobAutomation;
use WebBlocks\Cms\Support\Jobs\JobProgress;
use WebBlocks\Cms\Support\Jobs\JobRegistry;
use WebBlocks\Cms\Support\Jobs\JobRunner;
use WebBlocks\Cms\Support\Jobs\JobSchema;
use WebBlocks\Cms\Support\Revisions\RevisionMaintenance;

final class JobController
{
  public function seo(JobRequest $request, JobQuery $query)
  {
    return response()->view('webblocks-cms::admin.sites.seo-index', $query->read($request))->header('Cache-Control', 'private, no-store');
  }

  public function index(JobRequest $request, JobQuery $query, JobAutomation $automation)
  {
    $data = $query->read($request, workspace: true);

    return response()->view('webblocks-cms::admin.system.jobs', [...$data, 'automation' => $data['system'] ? $automation->status() : null])->header('Cache-Control', 'private, no-store');
  }

  public function store(JobRequest $request, JobRegistry $registry, JobRunner $runner)
  {
    abort_unless(JobSchema::ready(), 409);
    $definition = $registry->get((string) $request->validated('job_key'));
    abort_unless($definition && ! $definition->system && $definition->key !== 'seo', 422);
    abort_if($definition->key === RevisionMaintenance::JOB, 409, __('webblocks-cms::revision-storage.resume_preview'));
    abort_if($definition->effects && ! $request->boolean('confirmed'), 422);
    if (! $definition->web) {
      if (Native::active()) {
      return Native::error('job_web_unavailable');
      }

      return redirect()->route('admin.jobs.index')->withErrors(['job_key' => __('webblocks-cms::jobs.web_unavailable')]);
    }
    $run = $runner->request($definition->key, actor: $request->user()->id);
    if (Native::active()) {
    return Native::ok(['run' => JobProgress::payload($run)], 202);
    }

    return redirect()->route('admin.jobs.index')->with('status', __('webblocks-cms::jobs.queued', ['id' => $run->id]))->with('job_manual_run', $run->id);
  }

  public function step(JobRequest $request, JobRun $jobRun, JobRunner $runner)
  {
    abort_unless(app(JobRegistry::class)->get($jobRun->job_key)?->web, 409);
    $run = $runner->advance($jobRun);

    return response()->json(JobProgress::payload($run))->header('Cache-Control', 'private, no-store');
  }

  public function progress(JobRequest $request, JobRun $jobRun)
  {
    return response()->json(JobProgress::payload($jobRun))->header('Cache-Control', 'private, no-store');
  }

  public function transition(JobRequest $request, JobRun $jobRun)
  {
    app(TransitionJobRun::class)->execute($jobRun, (string) $request->validated('action'));
    if ($request->expectsJson()) {
      return response()->json(JobProgress::payload($jobRun->refresh()))->header('Cache-Control', 'private, no-store');
    }

    return redirect()->route('admin.jobs.index')->with('job_manual_run', $request->validated('action') === 'resume' ? $jobRun->id : null);
  }

  public function automation(JobRequest $request, string $operation, JobAutomation $automation)
  {
    abort_unless(JobSchema::ready() && $request->boolean('confirmed'), 422);
    if ($operation === 'rotate') {
      // One response only: never persist the plaintext token in session flash data.
      return response()->view('webblocks-cms::admin.system.job-token', ['token' => $automation->rotate()])->header('Cache-Control', 'private, no-store');
    }
    if ($operation === 'schedule') {
      $definition = app(JobRegistry::class)->get((string) $request->validated('job_key'));
      abort_unless($definition && ! $definition->system && $definition->cron !== null && $definition->key !== 'probe' && $request->has('automatic'), 422);
      app(UpdateAutomationSettings::class)->job($definition->key, $request->boolean('automatic'));
      if (Native::active()) {
      return Native::ok();
      }

      return redirect()->route('admin.jobs.index', ['tab' => 'jobs']);
    }
    if ($operation === 'disable') {
      $automation->disable();
      if (Native::active()) {
      return Native::ok();
      }
      $message = __('webblocks-cms::jobs.disabled');
    } else {
      abort(404);
    }

    return redirect()->route('admin.jobs.index', ['tab' => 'automation'])->with('status', $message);
  }
}
