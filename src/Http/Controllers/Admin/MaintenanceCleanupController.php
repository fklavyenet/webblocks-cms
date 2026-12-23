<?php

namespace WebBlocks\Cms\Http\Controllers\Admin;

use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;
use Illuminate\View\View;
use WebBlocks\Cms\Actions\Jobs\RunMaintenanceCleanup;
use WebBlocks\Cms\Actions\Jobs\UpdateCountRetentionSettings;
use WebBlocks\Cms\Http\Requests\Admin\MaintenanceCleanupSettingsRequest;
use WebBlocks\Cms\Support\System\CountRetentionSettings;
use WebBlocks\Cms\Support\System\MaintenanceCleanup;
use WebBlocks\Cms\Support\System\SystemBackupCleanupResult;

class MaintenanceCleanupController extends Controller
{
  public function index(): View
  {
    $counts = app(CountRetentionSettings::class);

    return view('webblocks-cms::admin.system.cleanup', [
      'backupCount' => $counts->backups(),
      'revisionCount' => $counts->revisions(),
    ]);
  }

  public function update(MaintenanceCleanupSettingsRequest $request): RedirectResponse
  {
    $data = $request->validated();
    app(UpdateCountRetentionSettings::class)->execute((int) $data['backup_count'], (int) $data['revision_count']);

    return redirect()->route('admin.system.cleanup.index')->with('status', __('webblocks-cms::storage.settings_saved'));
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

    $message = __('webblocks-cms::storage.execution_result', ['count' => $count, 'bytes' => number_format($bytes), 'failures' => count($failures)]);

    return redirect()->route('admin.system.cleanup.index', ['tab' => 'actions'])->with($failures === [] ? 'status' : 'warning', $message)->with('cleanup_result', [
      'count' => $count, 'bytes' => $bytes, 'failures' => $failures,
    ]);
  }
}
