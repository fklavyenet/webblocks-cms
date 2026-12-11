<?php

namespace WebBlocks\Cms\Http\Controllers\Admin;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use WebBlocks\Cms\Actions\Sites\ApplyApiSitePromotion;
use WebBlocks\Cms\Http\Requests\Admin\SitePromotionApplyRequest;
use WebBlocks\Cms\Http\Requests\Admin\SitePromotionDryRunRequest;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Support\InternalContentApi\NativeManagementPresenter;
use WebBlocks\Cms\Support\InternalContentApi\NativeManagementResponse as Native;
use WebBlocks\Cms\Support\SitePromotion\SitePromotionApplier;
use WebBlocks\Cms\Support\SitePromotion\SitePromotionOptions;
use WebBlocks\Cms\Support\SitePromotion\SitePromotionPackageInspector;
use WebBlocks\Cms\Support\SitePromotion\SitePromotionPlanner;
use WebBlocks\Cms\Support\SitePromotion\SitePromotionPlanStore;
use WebBlocks\Cms\Support\Users\AdminAuthorization;

class SitePromotionController extends Controller
{
  public function __construct(
    private readonly SitePromotionPackageInspector $packageInspector,
    private readonly SitePromotionPlanner $planner,
    private readonly SitePromotionPlanStore $planStore,
    private readonly SitePromotionApplier $applier,
    private readonly AdminAuthorization $authorization,
  ) {}

  public function index(): View
  {
    $this->authorization->abortUnlessSystem(request()->user());
    abort_unless(request()->user()?->isSuperAdmin(), 403);

    $plan = $this->planStore->load((string) request()->query('plan'));
    $preselectedTargetSiteId = $this->resolvePreselectedTargetSiteId();

    return view('webblocks-cms::admin.sites.promote', [
      'sites' => Site::query()->primaryFirst()->orderBy('name')->get(),
      'plan' => $plan,
      'preselectedTargetSiteId' => $preselectedTargetSiteId,
      'storedPackages' => collect(Storage::disk(SitePromotionPackageInspector::DISK)->allFiles('uploads'))
        ->filter(fn (string $path) => str_ends_with(strtolower($path), '.zip'))
        ->sort()
        ->values(),
    ]);
  }

  public function dryRun(SitePromotionDryRunRequest $request): RedirectResponse|JsonResponse
  {
    try {
      $archivePath = $request->hasFile('archive')
        ? $this->packageInspector->inspectUpload($request->file('archive'))->archivePath
        : (string) $request->string('archive_path');

      $plan = $this->planner->plan($archivePath, SitePromotionOptions::fromArray($request->validated()));
      if (Native::active()) {
      return Native::ok(['plan' => NativeManagementPresenter::promotion($plan)]);
      }

      return redirect()
        ->route('admin.sites.promote', ['plan' => $plan->token])
        ->with('status', __('webblocks-cms::admin-feedback.promotion.previewed'));
    } catch (RuntimeException $exception) {
      if (Native::active() && ($exception instanceof HttpExceptionInterface || $exception instanceof ModelNotFoundException)) {
      throw $exception;
      }
      if (Native::active()) {
      return Native::error('site_promotion_refused', 422);
      }

      return back()->withInput()->withErrors(['site_promotion' => $exception->getMessage()]);
    }
  }

  public function apply(SitePromotionApplyRequest $request): RedirectResponse|JsonResponse
  {
    try {
      $result = Native::active()
        ? app(ApplyApiSitePromotion::class)->execute((string) $request->string('plan_token'), $request->user()?->id)
        : $this->applier->apply((string) $request->string('plan_token'), $request->user()?->id);
      if (Native::active()) {
      return Native::ok(['plan_token' => $result->plan->token, 'site_id' => $result->targetSite->id, 'safety_backup_id' => $result->safetyBackup?->id]);
      }

      return redirect()
        ->route('admin.sites.promote', ['plan' => $result->plan->token])
        ->with('status', __('webblocks-cms::admin-feedback.promotion.applied', ['backup' => $result->safetyBackup?->id ?? '-', 'site' => $result->targetSite->handle]));
    } catch (RuntimeException $exception) {
      if (Native::active() && ($exception instanceof HttpExceptionInterface || $exception instanceof ModelNotFoundException)) {
      throw $exception;
      }
      if (Native::active()) {
      return Native::error('site_promotion_requires_attention', 409, ['state' => 'requires_attention', 'effects_may_have_committed' => true, 'inspect_url' => '/webadmin/api/sites']);
      }

      return back()->withErrors(['site_promotion' => $exception->getMessage()]);
    }
  }

  private function resolvePreselectedTargetSiteId(): ?int
  {
    $targetSiteId = (int) request()->integer('target_site_id');

    if ($targetSiteId < 1) {
      return null;
    }

    $allowedSite = $this->authorization
      ->scopeSitesForUser(Site::query(), request()->user())
      ->whereKey($targetSiteId)
      ->value('id');

    return $allowedSite ? (int) $allowedSite : null;
  }
}
