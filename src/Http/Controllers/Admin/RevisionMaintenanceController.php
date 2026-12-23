<?php

namespace WebBlocks\Cms\Http\Controllers\Admin;

use Illuminate\Support\Facades\DB;
use WebBlocks\Cms\Actions\Jobs\TransitionJobRun;
use WebBlocks\Cms\Http\Requests\Admin\RevisionMaintenanceRequest;
use WebBlocks\Cms\Http\Requests\Admin\RevisionMaintenanceRunRequest;
use WebBlocks\Cms\Models\JobRun;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\SharedSlot;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Policies\RevisionMaintenancePolicy;
use WebBlocks\Cms\Support\Jobs\JobProgress;
use WebBlocks\Cms\Support\Jobs\JobRunner;
use WebBlocks\Cms\Support\Revisions\RevisionMaintenance;

final class RevisionMaintenanceController
{
  public function index(RevisionMaintenanceRequest $request, RevisionMaintenance $maintenance)
  {
    if (! $request->routeIs('internal-content-api.*') && $request->validated('action') === 'activate') {
      return redirect()->route('admin.system.cleanup.index');
    }

    $scope = $request->scopePayload();
    $preview = $maintenance->preview($scope);
    if ($request->routeIs('internal-content-api.*')) {
      unset($preview['owners'], $preview['page_watermark'], $preview['shared_watermark']);

      return response()->json(['ok' => true, 'scope' => $scope, 'preview' => $preview])->header('Cache-Control', 'private, no-store');
    }
    $sites = Site::query()->get()->filter(fn ($site) => app(RevisionMaintenancePolicy::class)->scope($request, 'site', (int) $site->id));
    $owner = $scope['scope_type'] === 'owner'
      ? ($scope['owner_kind'] === 'page' ? Page::findOrFail($scope['owner_id']) : SharedSlot::findOrFail($scope['owner_id'])) : null;
    $scopeLabel = $owner ? ($owner instanceof Page ? $owner->title : $owner->name)
      : ($scope['scope_type'] === 'installation' ? __('webblocks-cms::revision-storage.installation') : $sites->firstWhere('id', $scope['site_id'])?->name);
    $formLimits = ['page' => (int) $request->validated('page_keep'), 'shared' => (int) $request->validated('shared_keep')];
    $isSystem = app(RevisionMaintenancePolicy::class)->scope($request, 'installation', null);

    return response()->view('webblocks-cms::admin.system.revision-maintenance', compact('scope', 'preview', 'sites', 'owner', 'isSystem', 'formLimits', 'scopeLabel'))->header('Cache-Control', 'private, no-store');
  }

  public function store(RevisionMaintenanceRequest $request, RevisionMaintenance $maintenance)
  {
    $actor = $request->attributes->get('cms_api_token')?->creator ?? $request->user();
    $run = $maintenance->start($request->scopePayload(), $request->validated('preview_hash'), (int) $actor->id,
      $request->routeIs('internal-content-api.*') ? 'api' : 'panel');
    if ($request->routeIs('internal-content-api.*')) {
      return response()->json(['ok' => true, 'run' => $this->payload($run, true)], 202)->header('Cache-Control', 'private, no-store');
    }

    return redirect()->route('admin.revision-maintenance.show', $run)->with('job_manual_run', $run->id);
  }

  public function show(RevisionMaintenanceRunRequest $request, JobRun $jobRun)
  {
    $scope = DB::table('wbcms_revision_maintenance')->where('run_id', $jobRun->id)->first();

    return response()->view('webblocks-cms::admin.system.revision-maintenance-run', ['run' => $jobRun, 'scope' => $scope])->header('Cache-Control', 'private, no-store');
  }

  public function progress(RevisionMaintenanceRunRequest $request, JobRun $jobRun)
  {
    return response()->json($this->payload($jobRun, true))->header('Cache-Control', 'private, no-store');
  }

  public function step(RevisionMaintenanceRunRequest $request, JobRun $jobRun, JobRunner $runner)
  {
    $run = $runner->advance($jobRun);

    return response()->json($this->payload($run, true))->header('Cache-Control', 'private, no-store');
  }

  public function transition(RevisionMaintenanceRunRequest $request, JobRun $jobRun)
  {
    app(TransitionJobRun::class)->execute($jobRun, $request->validated('action', 'pause'));

    return response()->json($this->payload($jobRun->refresh(), true))->header('Cache-Control', 'private, no-store');
  }

  private function payload(JobRun $run, bool $api): array
  {
    $prefix = $api ? 'internal-content-api.revision-maintenance.' : 'admin.revision-maintenance.';

    return [...JobProgress::payload($run), 'step_url' => route($prefix.'step', $run),
      'pause_url' => route($prefix.'transition', $run), 'progress_url' => route($prefix.'progress', $run)];
  }
}
