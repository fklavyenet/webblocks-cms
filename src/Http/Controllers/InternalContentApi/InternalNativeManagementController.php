<?php

namespace WebBlocks\Cms\Http\Controllers\InternalContentApi;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use WebBlocks\Cms\Models\AutomaticPageRule;
use WebBlocks\Cms\Models\BlockType;
use WebBlocks\Cms\Models\PageLayout;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Models\SiteExport;
use WebBlocks\Cms\Models\SiteImport;
use WebBlocks\Cms\Models\SystemBackup;
use WebBlocks\Cms\Queries\JobQuery;
use WebBlocks\Cms\Support\InternalContentApi\NativeManagementPresenter as Present;
use WebBlocks\Cms\Support\InternalContentApi\NativeManagementResponse as Native;
use WebBlocks\Cms\Support\Jobs\JobProgress;
use WebBlocks\Cms\Support\Logging\LogFormatSettings;
use WebBlocks\Cms\Support\Mail\CmsMailSettingsResolver;
use WebBlocks\Cms\Support\Mail\VerificationEmailTemplates;
use WebBlocks\Cms\Support\Mcp\McpConfiguration;
use WebBlocks\Cms\Support\SitePromotion\SitePromotionPlanStore;
use WebBlocks\Cms\Support\Sites\SiteDeleteService;
use WebBlocks\Cms\Support\System\RequestSecuritySettings;
use WebBlocks\Cms\Support\System\SystemBackupManager;
use WebBlocks\Cms\Support\System\SystemBackupRestoreManager;
use WebBlocks\Cms\Support\System\SystemSettings;
use WebBlocks\Cms\Support\Translations\AdminLocaleResolver;

final class InternalNativeManagementController
{
  public function settings(SystemSettings $settings, McpConfiguration $mcp): JsonResponse
  {
    return Native::ok(['settings' => [
      'log_format' => app(LogFormatSettings::class)->mode(),
      'project_name' => $settings->projectName(), 'project_tagline' => $settings->projectTagline(),
      'default_locale' => $settings->defaultLocaleCode(), 'timezone' => $settings->timezone(),
      'admin_listing_per_page' => $settings->adminListingPerPage(),
      'visitor_consent_banner_enabled' => $settings->visitorConsentBannerEnabled(),
    ], 'mcp' => ['enabled' => $mcp->enabled(), 'ready' => $mcp->ready(), 'available_scopes' => $mcp->availableScopes()],
      'request_security' => ['values' => app(RequestSecuritySettings::class)->values(),
        'definitions' => RequestSecuritySettings::DEFINITIONS, 'has_overrides' => app(RequestSecuritySettings::class)->hasOverrides()]]);
  }

  public function mail(CmsMailSettingsResolver $mail, SystemSettings $settings): JsonResponse
  {
    $custom = $settings->cmsMailSettings();

    return Native::ok(['mail' => $mail->diagnostics(), 'custom' => $mail->customSummary($custom),
      'environment' => $mail->environmentSummary(), 'supported_mailers' => CmsMailSettingsResolver::SUPPORTED_MAILERS]);
  }

  public function verification(Request $request, VerificationEmailTemplates $templates, AdminLocaleResolver $locales): JsonResponse
  {
    $input = $request->validate(['locale' => ['required', Rule::in(array_keys($locales->nativeOptions()))]]);
    Gate::authorize('access-system');

    return Native::ok(['locale' => $input['locale'], 'templates' => $templates->templates($input['locale'])]);
  }

  public function layout(PageLayout $pageLayout): JsonResponse
  {
    return Native::ok(['page_layout' => $pageLayout->load('layoutSlots.slotType')]);
  }

  public function blockType(BlockType $blockType): JsonResponse
  {
    return Native::ok(['block_type' => $blockType]);
  }

  public function automaticPage(AutomaticPageRule $automaticPage): JsonResponse
  {
    Gate::authorize('view', $automaticPage);

    return Native::ok(['rule' => $automaticPage]);
  }

  public function siteDeletion(Site $site, SiteDeleteService $delete): JsonResponse
  {
    $result = $delete->inspect($site);

    return Native::ok(['can_delete' => $result->canDelete, 'counts' => $result->counts,
      'blockers' => $result->blockers, 'warnings' => $result->warnings]);
  }

  public function promotion(string $plan, SitePromotionPlanStore $plans): JsonResponse
  {
    $stored = $plans->load($plan);
    abort_unless($stored, 404);

    return Native::ok(['plan' => Present::promotion($stored)]);
  }

  public function exports(): JsonResponse
  {
    return Native::ok(['exports' => SiteExport::query()->latest('id')->paginate(30)->through(Present::transfer(...))]);
  }

  public function export(SiteExport $siteExport): JsonResponse
  {
    return Native::ok(['export' => Present::transfer($siteExport)]);
  }

  public function imports(): JsonResponse
  {
    return Native::ok(['imports' => SiteImport::query()->latest('id')->paginate(30)->through(Present::transfer(...))]);
  }

  public function import(SiteImport $siteImport): JsonResponse
  {
    return Native::ok(['import' => Present::transfer($siteImport)]);
  }

  public function jobs(Request $request, JobQuery $query): JsonResponse
  {
    $data = $query->read($request);
    $definitions = collect($data['definitions'])->map(fn ($job) => [
      'key' => $job->key, 'label' => $job->label, 'web' => $job->web, 'effects' => $job->effects,
      'automatic' => $job->automatic, 'cron' => $job->cron])->values();

    return Native::ok(['ready' => $data['ready'], 'definitions' => $definitions,
      'runs' => $data['runs']?->through(JobProgress::payload(...))]);
  }

  public function backups(): JsonResponse
  {
    return Native::ok(['backups' => SystemBackup::query()->latest('id')->paginate(30)->through(Present::backup(...))]);
  }

  public function backup(SystemBackup $backup, SystemBackupManager $backups, SystemBackupRestoreManager $restores): JsonResponse
  {
    $resolution = $backups->archiveResolution($backup);

    return Native::ok(['backup' => Present::backup($backup), 'archive_available' => $resolution->isAvailable(),
      'checksum_sha256' => $resolution->isAvailable() ? hash_file('sha256', $resolution->absolutePath) : null,
      'restores' => $restores->latestRestoresForBackup($backup)->map(fn ($restore) => $restore->only([
        'id', 'status', 'source_backup_id', 'safety_backup_id', 'started_at', 'finished_at', 'created_at']))]);
  }
}
