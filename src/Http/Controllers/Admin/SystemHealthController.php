<?php

namespace WebBlocks\Cms\Http\Controllers\Admin;

use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;
use Illuminate\View\View;
use WebBlocks\Cms\Actions\Jobs\RefreshMaintenanceReports;
use WebBlocks\Cms\Http\Requests\Admin\SystemHealthRequest;
use WebBlocks\Cms\Queries\SystemHealthQuery;

class SystemHealthController extends Controller
{
  public function index(SystemHealthRequest $request, SystemHealthQuery $health): View
  {
    return view('webblocks-cms::admin.system.health', ['health' => $health->report($request->siteId()), 'schedulerSetupUrl' => route('admin.system.scheduler.index')]);
  }

  public function scheduler(SystemHealthRequest $request): RedirectResponse
  {
    return redirect()->route('admin.jobs.index', ['tab' => 'automation']);
  }

  public function checkDashboard(SystemHealthRequest $request, SystemHealthQuery $health): RedirectResponse
  {
    $redirect = redirect()->route('admin.dashboard', [], 303);

    try {
      if ($health->dashboardSummary()['status'] === 'missing') {
        $health->refreshSnapshot();
      }
      if ($health->dashboardSummary()['status'] !== 'missing') {
        return $redirect->with('dashboard_health_open', true);
      }
    } catch (\Throwable $exception) {
      report($exception);
    }

    return $redirect->with('dashboard_health_failed', true);
  }

  public function refresh(SystemHealthRequest $request): RedirectResponse
  {
    $redirect = $request->filled('cleanup_tab')
      ? redirect()->route('admin.system.cleanup.index', ['tab' => $request->validated('cleanup_tab')])
      : redirect()->route('admin.system.health.index', array_filter(['site_id' => $request->siteId()]));

    try {
      if ($request->validated('scope') === 'checks') {
        app(SystemHealthQuery::class)->refreshSnapshot();

        return $redirect->with('status', __('webblocks-cms::maintenance_workspace.checks_completed'));
      }
      $refreshed = app(RefreshMaintenanceReports::class)->execute(auth()->id());
    } catch (\Throwable) {
      return $redirect->withErrors(['health' => __('webblocks-cms::maintenance_reports.refresh_failed')]);
    }

    return $refreshed
      ? $redirect->with('status', __('webblocks-cms::maintenance_reports.refresh_completed'))
      : $redirect->with('maintenance_refresh_pending', true);
  }
}
