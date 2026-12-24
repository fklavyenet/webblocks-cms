<?php

namespace WebBlocks\Cms\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\MessageBag;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;
use Illuminate\View\View;
use WebBlocks\Cms\Actions\System\DismissResolvedSystemUpdate;
use WebBlocks\Cms\Actions\System\ReconcileStoppedSystemUpdate;
use WebBlocks\Cms\Actions\System\RepairUpdateChainSchema;
use WebBlocks\Cms\Actions\System\ResolvePreApplySystemUpdate;
use WebBlocks\Cms\Actions\System\StartAdminSystemUpdate;
use WebBlocks\Cms\Actions\System\StartDependencySecurityUpdate;
use WebBlocks\Cms\Http\Requests\Admin\DismissSystemUpdateRequest;
use WebBlocks\Cms\Http\Requests\Admin\ReconcileSystemUpdateRequest;
use WebBlocks\Cms\Http\Requests\Admin\RecoverDependencySecurityRequest;
use WebBlocks\Cms\Http\Requests\Admin\RunSystemUpdateRequest;
use WebBlocks\Cms\Models\AdminUpdateOperation;
use WebBlocks\Cms\Policies\SystemUpdateRecoveryPolicy;
use WebBlocks\Cms\Support\Database\CmsTableCompatibilityViews;
use WebBlocks\Cms\Support\System\SystemUpdateInspector;
use WebBlocks\Cms\Support\System\Updates\AdminUpdateIndicator;
use WebBlocks\Cms\Support\System\Updates\CmsPublisherClientConfigurator;
use WebBlocks\Cms\Support\System\Updates\CmsUpdateProgress;
use WebBlocks\Cms\Support\System\Updates\DependencyAuditStore;
use WebBlocks\Cms\Support\System\Updates\DependencySecurityReport;
use WebBlocks\Cms\Support\System\Updates\RecoverDependencySecurityUpdate;
use WebBlocks\Cms\Support\System\Updates\SystemUpdateAttention;
use WebBlocks\Cms\Support\System\Updates\SystemUpdateRunReconciler;
use WebBlocks\Cms\Support\System\Updates\SystemUpdateRunRetention;
use WebBlocks\Cms\Support\System\Updates\UpdateException;

class SystemUpdateController extends Controller
{
  public function __construct(private readonly CmsPublisherClientConfigurator $publisherClient) {}

  public function index(Request $request): View
  {
    $this->publisherClient->configure();
    app(CmsTableCompatibilityViews::class)->dropLegacyUpdateBridgeViews();
    $this->reconcileVerifiedPostApplyFailure();

    $report = app(SystemUpdateInspector::class)->report();
    $checkedAt = session('system_updates_checked_at');

    return view('webblocks-cms::admin.system.updates', [
      'report' => $report,
      'checkResult' => session()->pull('system_updates_check_result'),
      'runs' => $this->displayRuns(),
      'updateProgress' => app(CmsUpdateProgress::class)->activePayload(),
      'completedVersion' => $this->completedVersion($request->query('completed_operation'), $report),
      'unfinishedUpdates' => app(SystemUpdateAttention::class)->rows(),
      'canReconcileUpdates' => app(SystemUpdateRecoveryPolicy::class)->reconcile($request->user()),
      'preflight' => $report['checks'] ?? [],
      'dependencySecurity' => app(DependencySecurityReport::class)->summary(),
      'canRepairChainSchema' => ($report['chain_schema'] ?? null) === 'missing' && app(RepairUpdateChainSchema::class)->available(),
      'checkedAt' => is_string($checkedAt)
        ? now()->parse($checkedAt)
        : ($report['checked_at'] ?? now()),
    ]);
  }

  public function dependencies(RunSystemUpdateRequest $request): RedirectResponse|JsonResponse
  {
    abort_unless($request->user()->can('access-system'), 403);
    try {
      $operation = app(StartDependencySecurityUpdate::class)->execute((int) $request->user()->getKey());

      return $request->expectsJson()
        ? response()->json(['operation_id' => $operation->id], 202)->header('Cache-Control', 'no-store')
        : redirect()->route('admin.system.updates.index')->with('status', __('webblocks-cms::dependency_security.running'));
    } catch (UpdateException $failure) {
      return $request->expectsJson()
        ? response()->json(['message' => $failure->userMessage(), 'error' => $failure->userMessage()], 409)
        : redirect()->route('admin.system.updates.index')->withErrors(['dependency_security' => $failure->userMessage()]);
    }
  }

  public function dependencyCheck(string $check): View
  {
    app(DependencyAuditStore::class)->assertReady();
    abort_unless(ctype_digit($check), 404);
    $record = DB::table('wbcms_dependency_checks')->find((int) $check);
    abort_if($record === null, 404);

    $changeCheck = $record->stage === 'candidate' || $record->system_update_run_id === null ? $record->id
      : (DB::table('wbcms_dependency_checks')->where('system_update_run_id', $record->system_update_run_id)->where('stage', 'candidate')->latest('id')->value('id') ?? $record->id);

    return view('webblocks-cms::admin.system.dependency-check', [
      'check' => $record,
      'findings' => DB::table('wbcms_dependency_findings')->where('check_id', $record->id)->orderBy('package_name')->orderBy('id')->paginate(20, ['*'], 'finding_page')->withQueryString(),
      'changes' => DB::table('wbcms_dependency_changes')->where('check_id', $changeCheck)->orderBy('package_name')->paginate(20, ['*'], 'change_page')->withQueryString(),
    ]);
  }

  public function recoverDependencies(RecoverDependencySecurityRequest $request, AdminUpdateOperation $operation): RedirectResponse
  {
    abort_unless($request->user()->can('access-system'), 403);
    abort_unless($operation->operation_kind === 'dependencies', 404);
    $input = $request->validated();
    try {
      $outcome = app(RecoverDependencySecurityUpdate::class)->execute($operation->id, (int) $request->user()->getKey(), $input['reason']);

      return redirect()->route('admin.system.updates.index')->with('status', __('webblocks-cms::dependency_security.'.$outcome));
    } catch (UpdateException $failure) {
      return redirect()->route('admin.system.updates.index')->withErrors(['dependency_security' => $failure->userMessage()]);
    }
  }

  public function repairSchema(RunSystemUpdateRequest $request, RepairUpdateChainSchema $repair): RedirectResponse
  {
    $redirect = redirect()->route('admin.system.updates.index');
    try {
      $backup = $repair->execute((int) $request->user()->getKey());

      return $redirect->with('status', $backup
        ? __('webblocks-cms::update_schema.repaired', ['backup' => $backup->id])
        : __('webblocks-cms::update_schema.ready'));
    } catch (UpdateException $exception) {
      return $redirect->withErrors(['update_schema' => $exception->userMessage()]);
    }
  }

  public function check(): RedirectResponse
  {
    $this->publisherClient->configure();
    $report = app(SystemUpdateInspector::class)->refreshReport();
    app(AdminUpdateIndicator::class)->storeVersionStatus($report['version'] ?? []);
    app(SystemUpdateRunRetention::class)->prune();

    $state = (string) ($report['version']['state'] ?? 'unknown');
    // Only rendering this screen consumes the explicit check's receipt. Indicator
    // and operation polling must not age it away like a global flash message.
    session()->put('system_updates_check_result', [
      'message' => $this->statusMessage($report),
      'tone' => match ($state) {
        'update_available' => 'info',
        'up_to_date' => 'success',
        'incompatible', 'no_releases' => 'warning',
        default => 'danger',
      },
    ]);
    session()->put('system_updates_checked_at', ($report['checked_at'] ?? now())->toIso8601String());

    return redirect()->route('admin.system.updates.index');
  }

  public function store(RunSystemUpdateRequest $request): RedirectResponse|JsonResponse
  {
    $this->publisherClient->configure();
    try {
      $operation = app(StartAdminSystemUpdate::class)->execute((int) $request->user()->getKey());
      if ($request->expectsJson()) {
        return response()->json(['operation_id' => $operation->id], 202)->header('Cache-Control', 'no-store');
      }

      return redirect()->route('admin.system.updates.index')->with('status', __('webblocks-cms::admin.updates.waiting_body'));
    } catch (UpdateException $exception) {
      if ($request->expectsJson()) {
        return response()->json([
          'message' => $exception->userMessage(),
          'error' => $exception->userMessage(),
        ], 409);
      }

      return redirect()
        ->route('admin.system.updates.index')
        ->withErrors(['system_update' => $exception->userMessage()])
        ->withInput();
    }
  }

  public function indicator(Request $request): JsonResponse
  {
    $this->publisherClient->configure();
    $request->validate(['operation' => ['nullable', 'uuid'], 'active' => ['sometimes', 'boolean']]);
    $progress = app(CmsUpdateProgress::class);
    $activeOnly = ! $request->filled('operation') && $request->boolean('active');
    $payload = $activeOnly || $request->has('operation') ? [] : app(AdminUpdateIndicator::class)->payload();
    $payload['url'] = route('admin.system.updates.index');
    $payload['progress'] = $activeOnly ? $progress->activePayload() : $progress->payload($request->query('operation'));

    return response()->json($payload)->header('Cache-Control', 'no-store');
  }

  public function reconcile(ReconcileSystemUpdateRequest $request): RedirectResponse|JsonResponse
  {
    try {
      $input = $request->validated();
      $count = app(ReconcileStoppedSystemUpdate::class)->execute($input['record_type'], $input['record_id'], (int) $request->user()->getKey(), $input['reason']);
      $message = __('webblocks-cms::update_recovery.reconciled', ['count' => $count]);

      return $request->expectsJson()
        ? response()->json(['message' => $message, 'count' => $count])->header('Cache-Control', 'no-store')
        : redirect()->route('admin.system.updates.index')->with('status', $message);
    } catch (UpdateException $exception) {
      return $request->expectsJson()
        ? response()->json(['message' => $exception->userMessage(), 'error' => $exception->userMessage()], 409)->header('Cache-Control', 'no-store')
        : redirect()->route('admin.system.updates.index')->withErrors(['system_update' => $exception->userMessage()])->withInput();
    }
  }

  public function resolvePreApply(ReconcileSystemUpdateRequest $request): RedirectResponse
  {
    $input = $request->validated();
    try {
      app(ResolvePreApplySystemUpdate::class)->execute($input['record_type'], $input['record_id'], (int) $request->user()->getKey(), $input['reason']);

      return redirect()->route('admin.system.updates.index')->with('status', __('webblocks-cms::update_recovery.resolved'));
    } catch (\Throwable $exception) {
      report($exception);

      return redirect()->route('admin.system.updates.index')->withErrors(['system_update' => __('webblocks-cms::update_recovery.resolve_refused')]);
    }
  }

  public function dismiss(DismissSystemUpdateRequest $request, DismissResolvedSystemUpdate $dismiss): RedirectResponse
  {
    $redirect = redirect()->route('admin.system.updates.index');
    $input = $request->validated();

    try {
      $dismiss->execute($input['record_type'], $input['record_id'], (int) $request->user()->getKey());

      return $redirect->with('status', __('webblocks-cms::update_recovery.dismissed'));
    } catch (UpdateException $exception) {
      return $redirect->withErrors(['system_update' => $exception->userMessage()]);
    }
  }

  private function displayRuns(): Collection
  {
    return app(SystemUpdateRunRetention::class)->retainedRuns();
  }

  private function completedVersion(mixed $operation, array $report): ?string
  {
    if (! is_string($operation) || ! Str::isUuid($operation)) {
      return null;
    }

    $progress = app(CmsUpdateProgress::class)->payload($operation);
    if (($progress['operation_kind'] ?? null) === 'dependencies') {
      return null;
    }
    $target = $progress['target_version'] ?? null;

    return ($progress['operation_id'] ?? null) === $operation
      && ($progress['terminal'] ?? false) === true
      && ($progress['state'] ?? null) === 'success'
      && is_string($target) && $target !== ''
      && $target === ($progress['installed_version'] ?? null)
      && $target === ($report['installed_version'] ?? null)
        ? $target : null;
  }

  private function reconcileVerifiedPostApplyFailure(): void
  {
    $run = app(SystemUpdateRunReconciler::class)->reconcile();

    if ($run !== null) {
      $this->forgetSystemUpdateErrorFlash();

      if (! session()->has('status')) {
        session()->flash('status', $run->summary);
      }
    }
  }

  private function forgetSystemUpdateErrorFlash(): void
  {
    $errors = session('errors');

    if (! $errors instanceof ViewErrorBag || ! $errors->hasBag('default')) {
      return;
    }

    $messages = $errors->getBag('default')->getMessages();
    unset($messages['system_update']);

    if ($messages === []) {
      session()->forget('errors');

      return;
    }

    $replacement = new ViewErrorBag;

    foreach ($errors->getBags() as $name => $bag) {
      $replacement->put(
        $name,
        $name === 'default' ? new MessageBag($messages) : $bag
      );
    }

    session()->put('errors', $replacement);
  }

  private function statusMessage(array $report): string
  {
    $state = (string) ($report['version']['state'] ?? 'unknown');
    $latestVersion = $report['version']['latest_version'] ?? null;

    return match ($state) {
      'update_available' => is_string($latestVersion) && $latestVersion !== ''
        ? __('webblocks-cms::admin-feedback.updates.available_version', ['version' => $latestVersion])
        : __('webblocks-cms::admin-feedback.updates.available'),
      'up_to_date' => is_string($latestVersion) && $latestVersion !== '' && version_compare((string) ($report['installed_version'] ?? ''), $latestVersion, '>')
        ? __('webblocks-cms::admin.updates.messages.local_newer')
        : __('webblocks-cms::admin-feedback.updates.current'),
      'incompatible' => is_string($latestVersion) && $latestVersion !== ''
        ? __('webblocks-cms::admin-feedback.updates.incompatible_version', ['version' => $latestVersion])
        : __('webblocks-cms::admin-feedback.updates.incompatible'),
      'no_releases' => __('webblocks-cms::admin-feedback.updates.no_releases'),
      default => __('webblocks-cms::admin-feedback.updates.check_failed'),
    };
  }
}
