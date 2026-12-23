<?php

namespace WebBlocks\Cms\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Throwable;
use WebBlocks\Cms\Actions\Jobs\RunMaintenanceCleanup;
use WebBlocks\Cms\Actions\SystemBackups\RestoreVerifiedBackup;
use WebBlocks\Cms\Actions\SystemBackups\StartAdminBackup;
use WebBlocks\Cms\Actions\SystemBackups\UpdateBackupRetention;
use WebBlocks\Cms\Http\Requests\Admin\BulkDeleteSystemBackupsRequest;
use WebBlocks\Cms\Http\Requests\Admin\CreateSystemBackupRequest;
use WebBlocks\Cms\Http\Requests\Admin\RunSystemBackupRestoreRequest;
use WebBlocks\Cms\Http\Requests\Admin\SystemBackupRetentionRequest;
use WebBlocks\Cms\Http\Requests\Admin\SystemBackupUploadRequest;
use WebBlocks\Cms\Models\SystemBackup;
use WebBlocks\Cms\Models\SystemBackupRestore;
use WebBlocks\Cms\Queries\AdminTableSort;
use WebBlocks\Cms\Support\Admin\AdminPagination;
use WebBlocks\Cms\Support\InternalContentApi\NativeManagementPresenter;
use WebBlocks\Cms\Support\InternalContentApi\NativeManagementResponse as Native;
use WebBlocks\Cms\Support\System\BackupOperationException;
use WebBlocks\Cms\Support\System\BackupRestoreArchiveInspector;
use WebBlocks\Cms\Support\System\BackupRetentionSchema;
use WebBlocks\Cms\Support\System\SystemBackupBulkDeleter;
use WebBlocks\Cms\Support\System\SystemBackupCleanup;
use WebBlocks\Cms\Support\System\SystemBackupManager;
use WebBlocks\Cms\Support\System\SystemBackupRestoreManager;
use WebBlocks\Cms\Support\System\SystemMaintenanceReports;
use WebBlocks\Cms\Support\System\SystemSettings;
use WebBlocks\Cms\Support\System\UploadedSystemBackupManager;

class SystemBackupController extends Controller
{
  private const FALLBACK_PER_PAGE = 15;

  public function __construct(
    private readonly SystemBackupManager $systemBackupManager,
    private readonly SystemBackupRestoreManager $systemBackupRestoreManager,
    private readonly UploadedSystemBackupManager $uploadedSystemBackupManager,
    private readonly BackupRestoreArchiveInspector $archiveInspector,
    private readonly SystemBackupBulkDeleter $systemBackupBulkDeleter,
    private readonly SystemBackupCleanup $backupCleanup,
    private readonly SystemSettings $systemSettings,
  ) {}

  public function index(): View
  {
    $tableExists = Schema::hasTable('wbcms_system_backups');
    $perPage = AdminPagination::perPage();
    $search = trim((string) request()->string('search'));
    $type = request()->string('type')->toString();
    $status = request()->string('status')->toString();

    if (! in_array($type, [
      SystemBackup::TYPE_MANUAL,
      SystemBackup::TYPE_UPLOADED,
      SystemBackup::TYPE_RESTORE_SAFETY,
      SystemBackup::TYPE_PRE_UPDATE,
      SystemBackup::TYPE_CONTENT_APPLY,
    ], true)) {
      $type = '';
    }

    if (! in_array($status, [
      SystemBackup::STATUS_RUNNING,
      SystemBackup::STATUS_COMPLETED,
      SystemBackup::STATUS_FAILED,
    ], true)) {
      $status = '';
    }

    $report = app(SystemMaintenanceReports::class)->read();

    $totalCount = $tableExists
      ? SystemBackup::query()->count()
      : 0;

    $backups = $tableExists
      ? SystemBackup::query()
        ->with('triggeredBy')
        ->when($search !== '', function ($query) use ($search): void {
          $query->where(function ($inner) use ($search): void {
            $inner->where('archive_filename', 'like', "%{$search}%")
              ->orWhere('label', 'like', "%{$search}%")
              ->orWhere('summary', 'like', "%{$search}%")
              ->orWhere('error_message', 'like', "%{$search}%")
              ->orWhere('type', 'like', "%{$search}%")
              ->orWhere('status', 'like', "%{$search}%");
          });
        })
        ->when($type !== '', fn ($query) => $query->where('type', $type))
        ->when($status !== '', fn ($query) => $query->where('status', $status))
        ->latest()
        ->tap(fn ($query) => AdminTableSort::for('backups')->apply($query))
        ->paginate($perPage)
        ->withQueryString()
      : new LengthAwarePaginator([], 0, self::FALLBACK_PER_PAGE, 1, [
        'path' => request()->url(),
        'query' => request()->query(),
      ]);

    AdminPagination::redirectOutOfRange($backups);

    $backupArchiveStatuses = collect($backups->items())
      ->mapWithKeys(fn (SystemBackup $backup): array => [
        $backup->id => $this->systemBackupManager->archiveResolution($backup),
      ])
      ->all();

    return view('webblocks-cms::admin.system.backups.index', [
      'backups' => $backups,
      'latestBackup' => $this->systemBackupManager->latest(),
      'freshness' => $this->systemBackupManager->freshnessSummary(),
      'backupTableExists' => $tableExists,
      'filters' => [
        'search' => $search,
        'type' => $type,
        'status' => $status,
      ],
      'totalCount' => $totalCount,
      'filteredCount' => $backups->total(),
      'backupArchiveStatuses' => $backupArchiveStatuses,
      'backupCleanupSettings' => $this->systemSettings->backupCleanupSettings(),
      'backupCleanupPreview' => $report['backup'],
      'maintenanceReport' => $report,
      'backupRetentionReady' => BackupRetentionSchema::ready(),
    ]);
  }

  public function store(CreateSystemBackupRequest $request): RedirectResponse|JsonResponse
  {
    try {
      $backup = app(StartAdminBackup::class)->execute($request->validated(), (int) $request->user()->id);
      if (Native::active()) {
      return Native::ok(['backup' => NativeManagementPresenter::backup($backup)], 202);
      }

      return redirect()->route('admin.system.backups.show', $backup, 303);
    } catch (BackupOperationException $exception) {
      if (Native::active()) {
      return Native::error('backup_operation_refused');
      }

      return redirect()
        ->route('admin.system.backups.index')
        ->withErrors(['system_backup' => $exception->getMessage()]);
    } catch (Throwable $exception) {
      if (Native::active()) {
      return Native::error('backup_worker_unavailable', 422);
      }
      Log::warning('Panel backup could not be admitted.', ['exception' => $exception::class]);

      return redirect()->route('admin.system.backups.index')
        ->withErrors(['system_backup' => __('webblocks-cms::backup-retention.worker_unavailable')]);
    }
  }

  public function progress(SystemBackup $backup): JsonResponse
  {
    $state = $backup->status;
    if ($backup->isStaleRunning()) {
      // The worker can finish between route binding and the lease probe.
      $state = $backup->refresh()->isRunning() ? 'interrupted' : $backup->status;
    }

    return response()->json([
      'state' => $state,
    ])->header('Cache-Control', 'no-store');
  }

  public function retention(SystemBackupRetentionRequest $request, SystemBackup $backup, UpdateBackupRetention $action): RedirectResponse
  {
    try {
      $action->execute($backup, $request->validated());

      return redirect()->route('admin.system.backups.show', $backup)->with('status', __('webblocks-cms::backup-retention.saved'));
    } catch (BackupOperationException $exception) {
      return redirect()->route('admin.system.backups.show', $backup)->withErrors(['retention' => $exception->getMessage()]);
    }
  }

  public function cleanup(): RedirectResponse
  {
    $result = app(RunMaintenanceCleanup::class)->execute('backups', auth()->id());

    $message = __('webblocks-cms::storage.execution_result', ['count' => $result->deletedCount(), 'bytes' => number_format($result->deletedBytes), 'failures' => count($result->failures)]);

    return $result->failures === []
      ? redirect()->route('admin.system.backups.index')->with('status', $message)
      : redirect()->route('admin.system.backups.index')->withErrors(['cleanup' => $message]);
  }

  public function createUpload(): View
  {
    return view('webblocks-cms::admin.system.backups.upload');
  }

  public function upload(SystemBackupUploadRequest $request): RedirectResponse|JsonResponse
  {
    try {
      $backup = $this->uploadedSystemBackupManager->import(
        $request->file('archive'),
        $request->user()?->id,
      );
      if (Native::active()) {
      return Native::ok(['backup' => NativeManagementPresenter::backup($backup)], 201);
      }

      return redirect()
        ->route('admin.system.backups.show', $backup)
        ->with('status', __('webblocks-cms::admin-feedback.backups.uploaded'));
    } catch (Throwable $throwable) {
      if (Native::active()) {
      return Native::error('backup_operation_failed', 422);
      }

      return redirect()
        ->route('admin.system.backups.upload')
        ->withInput()
        ->withErrors(['system_backup' => $throwable->getMessage()]);
    }
  }

  public function show(SystemBackup $backup): View
  {
    $inspection = null;
    $archiveResolution = $this->systemBackupManager->archiveResolution($backup);

    if ($archiveResolution->isAvailable()) {
      try {
        $inspection = $this->archiveInspector->inspect($archiveResolution->absolutePath);
      } catch (Throwable) {
        $inspection = null;
      }
    }

    return view('webblocks-cms::admin.system.backups.show', [
      'retentionReady' => BackupRetentionSchema::ready(),
      'backup' => $backup->load('triggeredBy'),
      'restoreRuns' => $this->resolveCompatibilityRestoreManager()->latestRestoresForBackup($backup),
      'inspection' => $inspection,
      'archiveResolution' => $archiveResolution,
    ]);
  }

  public function restore(SystemBackup $backup, RunSystemBackupRestoreRequest $request): RedirectResponse|JsonResponse
  {
    try {
      $compatibilityBackup = $this->resolveCompatibilityBackup($backup);

      if (Native::active()) {
        $result = app(RestoreVerifiedBackup::class)->execute($compatibilityBackup,
          $request->validated('expected_checksum'), $request->user()?->id, $this->resolveCompatibilityRestoreManager(), $request->validated('identity_mode', 'recover'));

        return Native::ok(['restored' => true, 'restore_id' => $result->restoreRecord?->id, 'safety_backup_id' => $result->safetyBackup?->id]);
      }
      $this->resolveCompatibilityRestoreManager()->restoreFromBackup($compatibilityBackup, $request->user()?->id, $request->validated('identity_mode', 'recover'));

      return redirect()
        ->route('admin.system.backups.index')
        ->with('status', __('webblocks-cms::admin-feedback.backups.restored'));
    } catch (BackupOperationException $exception) {
      if (Native::active()) {
      return Native::error('backup_restore_refused', 409);
      }

      return $this->restoreFailure($backup, $exception->getMessage());
    } catch (Throwable $throwable) {
      if (Native::active()) {
      return Native::error('backup_restore_requires_attention', 409, ['state' => 'requires_attention', 'effects_may_have_committed' => true, 'inspect_url' => '/webadmin/api/system/backups']);
      }

      return $this->restoreFailure($backup, $throwable->getMessage());
    }
  }

  private function restoreFailure(SystemBackup $backup, string $message): RedirectResponse
  {
    // At n=1, the new safety archive can retire the source after a failed restore.
    $redirect = Schema::hasTable($backup->getTable()) && SystemBackup::query()->whereKey($backup->id)->exists()
      ? redirect()->route('admin.system.backups.show', $backup)
      : redirect()->route('admin.system.backups.index');

    return $redirect->withErrors(['system_restore' => $message]);
  }

  public function destroy(Request $request, SystemBackup $backup): RedirectResponse|JsonResponse
  {
    $forceRunning = $request->boolean('force_running');

    if ($backup->isRunning() && ! $backup->isStaleRunning() && ! $forceRunning) {
      if (Native::active()) {
      return Native::error('backup_running');
      }

      return back()->withErrors([
        'system_backup' => __('webblocks-cms::admin-feedback.backups.running_delete_blocked'),
      ]);
    }

    try {
      $this->systemBackupManager->deleteBackupRecord($backup, $forceRunning);
      if (Native::active()) {
      return Native::ok(['deleted' => true]);
      }

      return redirect()
        ->route('admin.system.backups.index')
        ->with('status', $backup->isRunning() && ! $backup->isStaleRunning() && $forceRunning
          ? __('webblocks-cms::admin-feedback.backups.stuck_deleted')
          : __('webblocks-cms::admin-feedback.backups.deleted'));
    } catch (Throwable $throwable) {
      if (Native::active()) {
      return Native::error('backup_operation_failed', 422);
      }

      return redirect()
        ->route('admin.system.backups.index')
        ->withErrors(['system_backup' => $throwable->getMessage()]);
    }
  }

  public function bulkDestroy(BulkDeleteSystemBackupsRequest $request): RedirectResponse
  {
    $result = $this->systemBackupBulkDeleter->deleteSelected($request->validated('backup_ids'));

    $redirect = redirect()
      ->route('admin.system.backups.index')
      ->with($result->deletedCount() > 0 ? 'status' : 'bulk_status', $result->message());

    if ($result->hasFailures()) {
      $redirect->withErrors(['system_backup' => implode(' ', $result->failureMessages())]);
    }

    return $redirect;
  }

  public function download(SystemBackup $backup): BinaryFileResponse|RedirectResponse|Response|JsonResponse
  {
    $resolution = $this->systemBackupManager->archiveResolution($backup);

    if ($resolution->isUnsafe()) {
      abort(403, $resolution->feedbackMessage());
    }

    if (! $resolution->isAvailable()) {
      if (Native::active()) {
      return Native::error('backup_archive_unavailable');
      }

      return redirect()
        ->route('admin.system.backups.index')
        ->withErrors(['system_backup' => $resolution->feedbackMessage()]);
    }

    return $this->systemBackupManager->downloadResponse($backup);
  }

  public function destroyRestore(SystemBackup $backup, SystemBackupRestore $restore): RedirectResponse
  {
    if ((int) $restore->source_backup_id !== (int) $backup->id) {
      abort(404);
    }

    $restore->delete();

    return redirect()
      ->route('admin.system.backups.show', $backup)
      ->with('status', __('webblocks-cms::admin-feedback.backups.history_deleted'));
  }

  private function resolveCompatibilityBackup(SystemBackup $backup): SystemBackup
  {
    $rootBackupModel = 'App\\Models\\SystemBackup';

    if (! class_exists($rootBackupModel) || ! is_subclass_of($rootBackupModel, SystemBackup::class)) {
      return $backup;
    }

    $compatibilityBackup = $rootBackupModel::query()->find($backup->getKey());

    return $compatibilityBackup instanceof SystemBackup ? $compatibilityBackup : $backup;
  }

  private function resolveCompatibilityRestoreManager(): SystemBackupRestoreManager
  {
    $rootRestoreManager = 'App\\Support\\System\\SystemBackupRestoreManager';

    if (! class_exists($rootRestoreManager) || ! is_subclass_of($rootRestoreManager, SystemBackupRestoreManager::class)) {
      return $this->systemBackupRestoreManager;
    }

    $compatibilityManager = app($rootRestoreManager);

    return $compatibilityManager instanceof SystemBackupRestoreManager
      ? $compatibilityManager
      : $this->systemBackupRestoreManager;
  }
}
