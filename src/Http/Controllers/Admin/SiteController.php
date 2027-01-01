<?php

namespace WebBlocks\Cms\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;
use WebBlocks\Cms\Actions\Sites\SaveSite;
use WebBlocks\Cms\Http\Requests\Admin\SiteCloneRequest;
use WebBlocks\Cms\Http\Requests\Admin\SiteDeleteRequest;
use WebBlocks\Cms\Http\Requests\Admin\SiteRequest;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Media;
use WebBlocks\Cms\Models\MediaFolder;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Policies\SiteBackupPolicy;
use WebBlocks\Cms\Policies\SiteSeoPolicy;
use WebBlocks\Cms\Queries\AdminTableSort;
use WebBlocks\Cms\Queries\SiteDeletionAvailabilityQuery;
use WebBlocks\Cms\Support\Access\CmsAuthorization;
use WebBlocks\Cms\Support\Admin\AdminPagination;
use WebBlocks\Cms\Support\InternalContentApi\InternalContentApiPresenter;
use WebBlocks\Cms\Support\InternalContentApi\NativeManagementResponse as Native;
use WebBlocks\Cms\Support\Locales\SiteLocaleSelection;
use WebBlocks\Cms\Support\Relational\PersistentDocuments;
use WebBlocks\Cms\Support\Sites\ExportImport\ExportablePages;
use WebBlocks\Cms\Support\Sites\SiteCloneOptions;
use WebBlocks\Cms\Support\Sites\SiteCloneService;
use WebBlocks\Cms\Support\Sites\SiteDeleteService;
use WebBlocks\Cms\Support\Sites\SitePublicDirectoryManager;
use WebBlocks\Cms\Support\Sites\SiteSettingsFields;
use WebBlocks\Cms\Support\System\SystemSettings;
use WebBlocks\Cms\Support\Users\AdminAuthorization;

class SiteController extends Controller
{
  public function __construct(
    private readonly SiteCloneService $siteCloneService,
    private readonly SiteDeleteService $siteDeleteService,
    private readonly AdminAuthorization $authorization,
    private readonly SitePublicDirectoryManager $sitePublicDirectories,
    private readonly SystemSettings $systemSettings,
  ) {}

  public function index(): View
  {
    $user = request()->user();
    $sitesQuery = fn () => $this->authorization->scopeSitesForUser(Site::query(), $user);
    $siteCount = $sitesQuery()->count();
    $requestedModal = trim((string) request()->query('modal', old('_site_export_modal', '')));
    $selectedExportSiteId = (int) request()->integer('export_site', old('site_id'));
    $selectedExportSite = $selectedExportSiteId > 0
          ? $sitesQuery()->find($selectedExportSiteId)
          : null;
    $selectedDetailSiteId = (int) request()->integer('details_site');
    $selectedDetailSite = $selectedDetailSiteId > 0
          ? $sitesQuery()
              ->with(['locales' => fn ($query) => $query->orderBy('name')])
              ->withCount(['pages' => fn ($query) => $query->visibleInAdmin()])
              ->find($selectedDetailSiteId)
          : null;

    $sites = $sitesQuery()
      ->with(['siteDomains', 'locales' => fn ($query) => $query->orderBy('name')])
      ->withCount(['pages' => fn ($query) => $query->visibleInAdmin(), 'siteDomains as alias_domains_count' => fn ($query) => $query->where('is_primary', false)])
      ->primaryFirst()
      ->orderBy('name')
      ->tap(fn ($query) => AdminTableSort::for('sites')->apply($query))
      ->paginate(AdminPagination::perPage())->withQueryString();

    AdminPagination::redirectOutOfRange($sites);
    $canManageSites = (bool) $user?->isSuperAdmin();

    return view('webblocks-cms::admin.sites.index', [
      'exportablePages' => $canManageSites && $requestedModal === 'export-site' && $selectedExportSite
        ? app(ExportablePages::class)->grouped((int) $selectedExportSite->id) : [],
      'sites' => $sites,
      'editableSiteIds' => $sites->getCollection()->filter(fn (Site $site) => $this->authorization->canViewSiteSettings($user, $site)
        && $this->authorization->canMutateSiteSettings($user, $site))->modelKeys(),
      'deletableSiteIds' => $canManageSites ? app(SiteDeletionAvailabilityQuery::class)->deletableIds($sites->getCollection(), $siteCount) : [],
      'siteCount' => $siteCount,
      'canManageSites' => $canManageSites,
      'canExportSites' => $canManageSites,
      'backupSiteIds' => $sites->getCollection()->filter(fn (Site $site) => app(SiteBackupPolicy::class)->allows($user, $site))->modelKeys(),
      'siteExportUi' => [
        'requestedModal' => $requestedModal,
        'selectedSite' => $selectedExportSite,
        'closeUrl' => route('admin.sites.index'),
      ],
      'siteDetailsUi' => [
        'requestedModal' => $requestedModal,
        'selectedSite' => $selectedDetailSite,
        'closeUrl' => route('admin.sites.index'),
      ],
      'totalCount' => $siteCount,
    ]);
  }

  public function create(): View
  {
    return view('webblocks-cms::admin.sites.form', [
      'site' => new Site,
      'locales' => Locale::query()->orderByDesc('is_default')->orderBy('name')->get(),
      'pageTitle' => 'Add Site',
      'formAction' => route('admin.sites.store'),
      'formMethod' => 'POST',
      'assetPickerAssets' => $this->assetPickerAssets(),
      'assetPickerFolders' => $this->assetPickerFolders(),
      'canManageSiteSettings' => true,
      'canManageDomains' => false,
      'canInspectSeo' => false,
      'siteTab' => Site::normalizeAdminFormTab(request()->query('tab', old('_site_tab', 'site'))),
      'timezoneOptions' => $this->systemSettings->timezoneOptions(),
      'systemTimezone' => $this->systemSettings->timezone(),
      'siteVariablesUi' => [
        'requestedModal' => '',
        'selectedVariable' => null,
        'closeUrl' => route('admin.sites.create', ['tab' => 'variables']),
      ],
    ]);
  }

  public function store(SiteRequest $request): RedirectResponse|JsonResponse
  {
    $data = $request->validated();
    $localeIds = $data['locale_ids'];
    unset($data['locale_ids']);
    try {
      $site = app(SaveSite::class)->execute($this->runtimeSafeSiteData($data), localeIds: $localeIds, selection: SiteLocaleSelection::Interactive);
    } catch (ValidationException $exception) {
      throw $exception->redirectTo(route('admin.sites.create'));
    }

    $warnings = $this->sitePublicDirectories->ensureAssetDirectories($site);
    if (Native::active()) {
    return Native::ok(['site' => app(InternalContentApiPresenter::class)->site($site), 'asset_directories_ready' => $warnings === []], 201);
    }

    return redirect()
      ->route('admin.sites.edit', $site)
      ->with('status', __('webblocks-cms::admin-feedback.sites.created').($warnings ? ' '.implode(' ', $warnings) : ''));
  }

  public function edit(Site $site): View|RedirectResponse
  {
    $this->authorization->abortUnlessSiteSettingsView(request()->user(), $site);

    if (in_array(request()->query('tab'), ['theme', 'appearance'], true)) {
      return redirect()->route('admin.appearance.index', ['site' => $site->id]);
    }

    $site->loadMissing(['locales', 'faviconAsset', 'darkFaviconMedia', 'socialImageAsset', 'siteDomains', 'siteVariables']);

    $deleteReport = $this->siteDeleteService->inspect($site);
    $canManageSiteSettings = $this->authorization->canMutateSiteSettings(request()->user(), $site);
    $canManageDomains = request()->user()?->isSuperAdmin() ?? false;

    $siteTab = Site::normalizeAdminFormTab(request()->query('tab', old('_site_tab', 'site')));
    $requestedModal = trim((string) request()->query('modal', old('_site_variable_modal', '')));
    $selectedVariable = null;

    if (request()->filled('site_variable')) {
      $selectedVariable = $site->siteVariables->firstWhere('id', (int) request()->integer('site_variable'));
    }

    if (! $selectedVariable && old('_site_variable_id')) {
      $selectedVariable = $site->siteVariables->firstWhere('id', (int) old('_site_variable_id'));
    }

    return view('webblocks-cms::admin.sites.form', [
      'site' => $site,
      'locales' => Locale::query()->orderByDesc('is_default')->orderBy('name')->get(),
      'pageTitle' => 'Edit Site: '.$site->name,
      'formAction' => route('admin.sites.update', $site),
      'formMethod' => 'PUT',
      'siteDeleteReport' => $deleteReport,
      'assetPickerAssets' => $this->assetPickerAssets(),
      'assetPickerFolders' => $this->assetPickerFolders(),
      'canEditSiteSeo' => app(CmsAuthorization::class)->allows(request()->user(), 'cms.seo.update', $site->id),
      'canEditCustomHead' => app(CmsAuthorization::class)->allows(request()->user(), 'cms.legacy.site-assets.write', $site->id),
      'canManageSiteSettings' => $canManageSiteSettings,
      'canManageDomains' => $canManageDomains,
      'canInspectSeo' => app(SiteSeoPolicy::class)->access(request(), $site),
      'siteTab' => $siteTab,
      'timezoneOptions' => $this->systemSettings->timezoneOptions(),
      'systemTimezone' => $this->systemSettings->timezone(),
      'siteVariablesUi' => [
        'requestedModal' => $requestedModal,
        'selectedVariable' => $selectedVariable,
        'closeUrl' => route('admin.sites.edit', ['site' => $site, 'tab' => 'variables']),
      ],
    ]);
  }

  public function deleteConfirm(Site $site): View
  {
    return view('webblocks-cms::admin.sites.delete', [
      'site' => $site->loadMissing('locales'),
      'report' => $this->siteDeleteService->inspect($site),
    ]);
  }

  public function destroy(SiteDeleteRequest $request, Site $site): RedirectResponse|JsonResponse
  {
    $report = $this->siteDeleteService->delete($site);

    if (! $report->deleted) {
      if (Native::active()) {
      return Native::error('site_delete_blocked', 409, ['blockers' => $report->blockers, 'warnings' => $report->warnings]);
      }

      return redirect()
        ->route('admin.sites.delete', $site)
        ->withErrors(['site_delete' => $report->firstBlocker() ?? __('webblocks-cms::admin-feedback.sites.delete_failed')]);
    }

    if (Native::active()) {
    return Native::ok(['deleted' => true]);
    }
    $summary = __('webblocks-cms::admin-feedback.sites.deleted', [
      'pages' => $report->count('pages'),
      'blocks' => $report->count('blocks'),
      'navigation' => $report->count('navigation_items'),
      'locales' => $report->count('site_locales'),
    ]);

    return redirect()->route('admin.sites.index')->with('status', $summary);
  }

  public function cloneForm(?Site $site = null): View
  {
    return view('webblocks-cms::admin.sites.clone', [
      'sourceSite' => $site,
      'sites' => Site::query()->withCount(['pages' => fn ($query) => $query->visibleInAdmin()])->primaryFirst()->orderBy('name')->get(),
    ]);
  }

  public function cloneStore(SiteCloneRequest $request): RedirectResponse|JsonResponse
  {
    try {
      $result = $this->siteCloneService->clone(
        source: $request->integer('source_site_id'),
        target: (string) $request->string('target_identifier'),
        options: SiteCloneOptions::fromArray($request->validated()),
      );
    } catch (RuntimeException $exception) {
      if (Native::active()) {
      return Native::error('site_clone_refused', 422);
      }

      return back()->withInput()->withErrors(['clone' => $exception->getMessage()]);
    }

    if (Native::active()) {
      if (! $result->dryRun && $result->targetSite) {
      $this->sitePublicDirectories->ensureAssetDirectories($result->targetSite);
      }

      return Native::ok(['dry_run' => $result->dryRun, 'source_site_id' => $result->sourceSite->id, 'target_site_id' => $result->targetSite?->id, 'counts' => $result->counts, 'warnings' => $result->messages]);
    }
    $summary = __($result->dryRun ? 'webblocks-cms::admin-feedback.sites.clone_validated' : 'webblocks-cms::admin-feedback.sites.clone_completed', [
      'pages' => $result->count('pages_cloned'),
      'translations' => $result->count('page_translations_cloned') + $result->count('block_translation_rows_cloned'),
      'blocks' => $result->count('blocks_cloned'),
      'navigation' => $result->count('navigation_items_cloned'),
    ]);

    if ($result->dryRun) {
      return back()->with('status', $summary);
    }

    $warnings = array_merge($result->messages, $this->sitePublicDirectories->ensureAssetDirectories($result->targetSite));

    return redirect()
      ->route('admin.sites.edit', $result->targetSite)
      ->with('status', $summary.($warnings ? ' '.implode(' ', $warnings) : ''));
  }

  public function update(SiteRequest $request, Site $site): RedirectResponse|JsonResponse
  {
    $this->authorization->abortUnlessSiteSettingsMutation($request->user(), $site);

    $previousHandle = $site->handle;

    $data = $request->validated();
    $localeIds = $data['locale_ids'];
    unset($data['locale_ids']);
    try {
      app(SaveSite::class)->execute($this->runtimeSafeSiteData($data), $site, $localeIds, SiteLocaleSelection::Interactive);
    } catch (ValidationException $exception) {
      throw $exception->redirectTo(route('admin.sites.edit', ['site' => $site, 'tab' => $request->input('_site_tab', 'site')]));
    }

    $freshSite = $site->fresh();
    $warnings = $this->sitePublicDirectories->relocateAssetDirectory($previousHandle, $freshSite);
    $warnings = array_merge($warnings, $this->sitePublicDirectories->ensureAssetDirectories($freshSite));
    if (Native::active()) {
    return Native::ok(['site' => app(InternalContentApiPresenter::class)->site($freshSite), 'asset_directories_ready' => $warnings === []]);
    }

    return redirect()
      ->route('admin.sites.edit', ['site' => $site, 'tab' => $request->input('_site_tab', 'site')])
      ->with('status', __('webblocks-cms::admin-feedback.sites.updated').($warnings ? ' '.implode(' ', $warnings) : ''));
  }

  private function runtimeSafeSiteData(array $data): array
  {
    $acl = app(CmsAuthorization::class);
    $site = request()->route('site');
    if ($acl->ready() && $site instanceof Site && ! $acl->allows(request()->user(), 'cms.seo.update', $site->id)) {
      unset($data['seo_title'], $data['seo_description'], $data['seo_keywords']);
    }

    if (! (Schema::hasColumn('wbcms_sites', 'notification_settings') || app(PersistentDocuments::class)->retired(new Site, 'notification_settings'))) {
      unset($data['notification_settings']);
    }

    if (! Schema::hasColumn('wbcms_sites', 'public_theme_preset')) {
      unset($data['public_theme_preset']);
    }

    if (! Schema::hasColumn('wbcms_sites', 'timezone')) {
      unset($data['timezone']);
    } elseif (array_key_exists('timezone', $data)) {
      // Blank stores null, which reads as "follow the system timezone".
      $data['timezone'] = SiteSettingsFields::blankToNull($data['timezone']);
    }

    if (! Schema::hasColumn('wbcms_sites', 'custom_head_html')) {
      unset($data['custom_head_html']);
    } elseif (array_key_exists('custom_head_html', $data)) {
      // Blank clears it, matching the API endpoint rather than storing an empty string.
      $data['custom_head_html'] = SiteSettingsFields::blankToNull($data['custom_head_html']);
    }

    foreach ([
      'brand_accent',
      'brand_accent_secondary',
      'brand_surface',
      'brand_text',
      'brand_font_heading',
      'brand_font_body',
    ] as $brandColumn) {
      if (! Schema::hasColumn('wbcms_sites', $brandColumn)) {
        unset($data[$brandColumn]);
      }
    }

    return $data;
  }

  private function assetPickerAssets()
  {
    return $this->authorization->scopeMediaForUser(Media::query(), request()->user())
      ->with('folder')
      ->latest()
      ->get();
  }

  private function assetPickerFolders()
  {
    return MediaFolder::query()
      ->withCount('assets')
      ->with('parent')
      ->orderBy('name')
      ->get();
  }
}
