<?php

namespace WebBlocks\Cms\Http\Controllers\Admin;

use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;
use Illuminate\View\View;
use WebBlocks\Cms\Actions\Jobs\RunMaintenanceCleanup;
use WebBlocks\Cms\Actions\Jobs\UpdateAutomationSettings;
use WebBlocks\Cms\Http\Requests\Admin\MaintenanceCleanupSettingsRequest;
use WebBlocks\Cms\Support\Jobs\JobAutomation;
use WebBlocks\Cms\Support\Jobs\JobRegistry;
use WebBlocks\Cms\Support\SiteNotifications\SchedulerHealth;
use WebBlocks\Cms\Support\System\MaintenanceCleanup;
use WebBlocks\Cms\Support\System\MaintenanceCleanupState;
use WebBlocks\Cms\Support\System\SystemBackupCleanup;
use WebBlocks\Cms\Support\System\SystemMaintenanceReports;
use WebBlocks\Cms\Support\System\SystemSettings;

class MaintenanceCleanupController extends Controller
{
  public function __construct(
    private readonly SystemSettings $settings,
    private readonly SystemBackupCleanup $backupCleanup,
    private readonly MaintenanceCleanup $cleanup,
  ) {}

  public function index(): View
  {
    $report = app(SystemMaintenanceReports::class)->read();
    $registry = app(JobRegistry::class);
    $effective = [];
    foreach (array_keys(SystemSettings::CLEANUP_AUTOMATIC_KEYS) as $category) {
      $effective[$category] = $registry->automatic($registry->get('cleanup-'.$category));
    }
    $automation = [
      'enabled' => $effective,
      'status' => app(JobAutomation::class)->status(),
      'scheduler' => app(SchedulerHealth::class)->snapshot(),
      ...app(MaintenanceCleanupState::class)->overview(),
    ];

    return view('webblocks-cms::admin.system.cleanup', [
      'settings' => [...$this->settings->backupCleanupSettings(), ...$this->settings->maintenanceCleanupSettings(), 'enabled' => $registry->automatic($registry->get('backups-cleanup'))],
      'backupPreview' => $report['backup'],
      'overview' => $report['cleanup'],
      'maintenanceReport' => $report,
      'automation' => $automation,
    ]);
  }

  public function update(MaintenanceCleanupSettingsRequest $request): RedirectResponse
  {
    app(UpdateAutomationSettings::class)->maintenance($request->settingsPayload());

    return redirect()->route('admin.system.cleanup.index', ['tab' => 'settings'])->with('status', __('webblocks-cms::storage.settings_saved'));
  }

  public function run(string $category): RedirectResponse
  {
    abort_unless($category === 'backups' || in_array($category, MaintenanceCleanup::RUNNABLE, true), 404);

    if ($category === 'backups') {
      $result = app(RunMaintenanceCleanup::class)->execute($category, auth()->id());
      $count = $result->deletedCount();
      $bytes = $result->deletedBytes;
    } else {
      $result = app(RunMaintenanceCleanup::class)->execute($category, auth()->id());
      $count = $result->deletedCount;
      $bytes = $result->deletedBytes;
    }

    $message = __('webblocks-cms::storage.execution_result', ['count' => $count, 'bytes' => number_format($bytes), 'failures' => count($result->failures)]);

    return $result->failures === []
      ? redirect()->route('admin.system.cleanup.index', ['tab' => 'actions'])->with('status', $message)
      : redirect()->route('admin.system.cleanup.index', ['tab' => 'actions'])->withErrors(['cleanup' => $message]);
  }
}
