<?php

namespace WebBlocks\Cms\Http\Controllers\Admin;

use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;
use WebBlocks\Cms\Actions\Sites\CreateSiteBackup;
use WebBlocks\Cms\Http\Requests\Admin\SiteBackupRequest;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Models\SiteExport;
use WebBlocks\Cms\Policies\SiteBackupPolicy;
use WebBlocks\Cms\Queries\SiteBackupQuery;
use WebBlocks\Cms\Support\Admin\AdminPagination;
use WebBlocks\Cms\Support\Sites\ExportImport\SiteExportManager;

class SiteBackupController extends Controller
{
  public function index(Site $site): View
  {
    $backups = app(SiteBackupQuery::class)->forSite($site);
    AdminPagination::redirectOutOfRange($backups);

    return view('webblocks-cms::admin.sites.backups', [
      'site' => $site, 'backups' => $backups,
      'canCreate' => app(SiteBackupPolicy::class)->allows(request()->user(), $site, 'create'),
    ]);
  }

  public function store(SiteBackupRequest $request, Site $site): RedirectResponse
  {
    try {
      app(CreateSiteBackup::class)->execute($site, (int) $request->user()->id);
    } catch (Throwable) {
      // Full failure details stay in the system-owned export record.
      return back()->withErrors(['site_backup' => __('webblocks-cms::site-backups.failed')]);
    }

    return redirect()->route('admin.sites.backups.index', $site)->with('status', __('webblocks-cms::site-backups.created'));
  }

  public function download(Site $site, SiteExport $siteExport): BinaryFileResponse
  {
    abort_unless((int) $siteExport->site_id === (int) $site->id, 404);

    return app(SiteExportManager::class)->downloadResponse($siteExport);
  }
}
