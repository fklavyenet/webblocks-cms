<?php

namespace WebBlocks\Cms\Http\Controllers\InternalContentApi;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use WebBlocks\Cms\Actions\Jobs\RunMaintenanceCleanup;
use WebBlocks\Cms\Actions\Jobs\UpdateRevisionRetentionSettings;
use WebBlocks\Cms\Http\Requests\InternalContentApi\MaintenanceCleanupSettingsRequest;
use WebBlocks\Cms\Support\Jobs\JobRegistry;
use WebBlocks\Cms\Support\System\CleanupSettingsFields;
use WebBlocks\Cms\Support\System\MaintenanceCleanup;
use WebBlocks\Cms\Support\System\MaintenanceCleanupResult;
use WebBlocks\Cms\Support\System\SystemSettings;

class InternalMaintenanceCleanupController extends Controller
{
  public function __construct(private readonly MaintenanceCleanup $cleanup, private readonly SystemSettings $settings) {}

  public function show(): JsonResponse
  {
    $overview = $this->cleanup->overview();
    foreach ($overview as $key => $value) {
      if ($value instanceof MaintenanceCleanupResult) {
        $overview[$key] = $this->present($value);
      }
    }

    $registry = app(JobRegistry::class);
    $effective = [];
    foreach (array_keys(SystemSettings::CLEANUP_AUTOMATIC_KEYS) as $category) {
      $effective[$category] = $registry->automatic($registry->get('cleanup-'.$category));
    }

    return response()->json(['ok' => true, 'effective_automatic' => $effective, 'policy' => [...$this->settings->maintenanceCleanupSettings(), 'automatic' => $this->settings->automaticMaintenanceSettings()], 'overview' => $overview]);
  }

  public function run(string $category): JsonResponse
  {
    abort_unless(in_array($category, MaintenanceCleanup::RUNNABLE, true), 404);

    $result = app(RunMaintenanceCleanup::class)->execute($category, request()->attributes->get('cms_api_token')?->creator?->id, 'api');

    return response()->json(['ok' => $result->failures === [], 'category' => $category, 'result' => $this->present($result)]);
  }

  public function update(MaintenanceCleanupSettingsRequest $request): JsonResponse
  {
    $preview = app(UpdateRevisionRetentionSettings::class)->execute(CleanupSettingsFields::maintenancePayload($request->validated()));
    if ($preview !== null) {
      return response()->json(['ok' => false, 'code' => 'revision_policy_preview_required',
        'message' => __('webblocks-cms::revision-storage.policy_preview_required'),
        'preview_url' => route('internal-content-api.revision-maintenance.index', $preview),
        'start_url' => route('internal-content-api.revision-maintenance.store')], 409);
    }

    return $this->show();
  }

  private function present(MaintenanceCleanupResult $result): array
  {
    return ['candidate_count' => $result->candidateCount, 'candidate_bytes' => $result->candidateBytes, 'deleted_count' => $result->deletedCount, 'deleted_bytes' => $result->deletedBytes, 'failure_count' => count($result->failures)];
  }
}
