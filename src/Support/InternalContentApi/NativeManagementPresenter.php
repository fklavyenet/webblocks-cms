<?php

namespace WebBlocks\Cms\Support\InternalContentApi;

use Illuminate\Support\Arr;
use WebBlocks\Cms\Models\SiteExport;
use WebBlocks\Cms\Models\SiteImport;
use WebBlocks\Cms\Models\SystemBackup;
use WebBlocks\Cms\Support\SitePromotion\SitePromotionPlan;
use WebBlocks\Cms\Support\Sites\ExportImport\SiteImportStepResult;

/** Allowlisted metadata: archives, credentials, raw manifests and logs stay private. */
final class NativeManagementPresenter
{
  public static function backup(SystemBackup $backup): array
  {
    return $backup->only(['id', 'type', 'status', 'label', 'includes_database', 'includes_uploads',
      'archive_filename', 'archive_size_bytes', 'is_protected', 'retention_mode', 'expires_at',
      'started_at', 'finished_at', 'created_at']);
  }

  public static function transfer(SiteExport|SiteImport $transfer): array
  {
    return $transfer->only(['id', 'site_id', 'status', 'includes_media', 'archive_name', 'source_archive_name',
      'archive_size_bytes', 'target_site_id', 'imported_site_handle', 'progress_done', 'progress_total',
      'resume_phase', 'created_at', 'updated_at']);
  }

  public static function importStep(SiteImportStepResult $step): array
  {
    return Arr::only($step->toArray(), ['status', 'phase', 'done', 'total', 'percent', 'finished', 'failed']);
  }

  public static function promotion(SitePromotionPlan $plan): array
  {
    return ['plan_token' => $plan->token, 'can_apply' => $plan->canApply(),
      'target_site' => $plan->targetSite, 'strategy' => $plan->strategy(), 'apply_assets' => $plan->applyAssets(),
      'summary' => $plan->summary, 'operations' => $plan->operations,
      'warnings' => $plan->warnings, 'errors' => $plan->errors, 'preserved_areas' => $plan->preservedAreas];
  }
}
