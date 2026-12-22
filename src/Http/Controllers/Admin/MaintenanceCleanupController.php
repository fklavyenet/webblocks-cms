<?php

namespace WebBlocks\Cms\Http\Controllers\Admin;

use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;
use Illuminate\View\View;
use WebBlocks\Cms\Actions\Jobs\RunMaintenanceCleanup;
use WebBlocks\Cms\Actions\Jobs\UpdateRevisionRetentionSettings;
use WebBlocks\Cms\Http\Requests\Admin\MaintenanceCleanupSettingsRequest;
use WebBlocks\Cms\Support\Jobs\JobAutomation;
use WebBlocks\Cms\Support\Jobs\JobRegistry;
use WebBlocks\Cms\Support\SiteNotifications\SchedulerHealth;
use WebBlocks\Cms\Support\System\MaintenanceCleanup;
use WebBlocks\Cms\Support\System\MaintenanceCleanupState;
use WebBlocks\Cms\Support\System\SystemBackupCleanup;
use WebBlocks\Cms\Support\System\SystemBackupCleanupResult;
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
    $preview = app(UpdateRevisionRetentionSettings::class)->execute($request->settingsPayload());
    if ($preview !== null) {
      return redirect()->route('admin.revision-maintenance.index', $preview);
    }

    return redirect()->route('admin.system.cleanup.index', ['tab' => 'settings'])->with('status', __('webblocks-cms::storage.settings_saved'));
  }

  public function run(string $category): RedirectResponse
  {
    abort_unless(in_array($category, ['all', 'backups', ...MaintenanceCleanup::RUNNABLE], true), 404);

    $action = app(RunMaintenanceCleanup::class);
    $result = $category === 'all' ? $action->all(auth()->id()) : $action->execute($category, auth()->id());
    $count = $result instanceof SystemBackupCleanupResult ? $result->deletedCount() : $result->deletedCount;
    $bytes = $result->deletedBytes;

    // Operation failures are not form validation errors. Only expose known
    // categories and safe codes, never filesystem paths or exception messages.
    $failures = array_map(static function (array $failure) use ($category): array {
      $failedCategory = $failure['category'] ?? $category;
      $code = $failure['code'] ?? 'failed';

      return [
        'category' => in_array($failedCategory, ['backups', ...MaintenanceCleanup::RUNNABLE], true) ? $failedCategory : 'all',
        'code' => in_array($code, ['busy', 'schema_missing', 'delete_failed'], true) ? $code : 'failed',
      ];
    }, $result->failures);

    return redirect()->route('admin.system.cleanup.index', ['tab' => 'actions'])->with('cleanup_result', [
      'count' => $count, 'bytes' => $bytes, 'failures' => $failures,
    ]);
  }
}
