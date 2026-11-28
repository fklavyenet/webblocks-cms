<?php

namespace WebBlocks\Cms\Http\Controllers\Admin;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\View\View;
use WebBlocks\Cms\Http\Requests\Admin\BulkDeletePagesRequest;
use WebBlocks\Cms\Http\Requests\Admin\PagePreviewRequest;
use WebBlocks\Cms\Http\Requests\Admin\PageRequest;
use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Models\BlockType;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Media;
use WebBlocks\Cms\Models\MediaFolder;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\PageRevisionCandidate;
use WebBlocks\Cms\Models\PageSlot;
use WebBlocks\Cms\Models\SharedSlot;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Models\SlotType;
use WebBlocks\Cms\Models\SystemPage;
use WebBlocks\Cms\Policies\SiteSeoPolicy;
use WebBlocks\Cms\Queries\AdminTableSort;
use WebBlocks\Cms\Support\Access\CmsAuthorization;
use WebBlocks\Cms\Support\Admin\AdminPagination;
use WebBlocks\Cms\Support\Audit\CurrentActorResolver;
use WebBlocks\Cms\Support\Blocks\BlockDeletionManager;
use WebBlocks\Cms\Support\Blocks\BlockPayloadWriter;
use WebBlocks\Cms\Support\Blocks\BlockTranslationResolver;
use WebBlocks\Cms\Support\Blocks\PageBlockStructure;
use WebBlocks\Cms\Support\Blocks\ParentBlockOptionPresenter;
use WebBlocks\Cms\Support\EditorRecovery\EditorFormRecovery;
use WebBlocks\Cms\Support\EditorRecovery\EditorRecovery;
use WebBlocks\Cms\Support\ListingViews\ListingViewState;
use WebBlocks\Cms\Support\Pages\PageBulkDeleter;
use WebBlocks\Cms\Support\Pages\PageDeleter;
use WebBlocks\Cms\Support\Pages\PageDraftInitializer;
use WebBlocks\Cms\Support\Pages\PageIndexState;
use WebBlocks\Cms\Support\Pages\PageLayoutManager;
use WebBlocks\Cms\Support\Pages\PageLayoutSlotComparison;
use WebBlocks\Cms\Support\Pages\PageLayoutSlotSyncer;
use WebBlocks\Cms\Support\Pages\PageOwnedBlockPublisher;
use WebBlocks\Cms\Support\Pages\PageRevisionManager;
use WebBlocks\Cms\Support\Pages\PageWorkflowManager;
use WebBlocks\Cms\Support\Pages\PublicPagePresenter;
use WebBlocks\Cms\Support\Plugins\PluginBlockCatalog;
use WebBlocks\Cms\Support\SystemPages\SystemPageRegistry;
use WebBlocks\Cms\Support\SystemPages\SystemPageRenderer;
use WebBlocks\Cms\Support\Translations\AdminLocaleResolver;
use WebBlocks\Cms\Support\Users\AdminAuthorization;
use WebBlocks\Cms\WebBlocksCmsServiceProvider;

class PageController extends Controller
{
  private const SITE_CONTEXT_SESSION_KEY = 'admin.pages.site';

  public function __construct(
    private readonly BlockPayloadWriter $blockPayloadWriter,
    private readonly BlockDeletionManager $blockDeletionManager,
    private readonly BlockTranslationResolver $blockTranslationResolver,
    private readonly CurrentActorResolver $currentActorResolver,
    private readonly PageRevisionManager $revisionManager,
    private readonly PageBlockStructure $blockStructure,
    private readonly PageIndexState $pageIndexState,
    private readonly PageLayoutManager $pageLayouts,
    private readonly PageLayoutSlotComparison $pageLayoutSlotComparison,
    private readonly PageDraftInitializer $drafts,
    private readonly PageOwnedBlockPublisher $pageOwnedBlockPublisher,
    private readonly PageWorkflowManager $workflowManager,
    private readonly AdminAuthorization $authorization,
    private readonly PageDeleter $pageDeleter,
    private readonly PageBulkDeleter $pageBulkDeleter,
  ) {}

  public function index(Request $request): View
  {
    if ($request->boolean('reset')) {
      $this->pageIndexState->forget($request);

      return redirect()->route('admin.pages.index')->throwResponse();
    }

    $listingState = app(ListingViewState::class);
    $listingColumns = $listingState->columns($request, 'pages');
    $sites = $this->authorization->scopeSitesForUser(Site::query()->primaryFirst()->orderBy('name'), $request->user())->get();
    $storedQuery = $this->pageIndexState->storedQuery($request);

    if (! $this->hasMeaningfulPageIndexQuery($request) && $storedQuery !== []) {
      $request->session()->keep(['errors', 'status', 'bulk_status']);

      return redirect()->route('admin.pages.index', array_filter([
        ...$storedQuery,
        'details' => $request->integer('details') ?: null,
      ], fn (mixed $value) => $value !== null && $value !== ''))->throwResponse();
    }

    $search = trim((string) $request->string('search'));
    $searchPageId = preg_match('/^#?(\d+)$/', $search, $matches) === 1 ? (int) $matches[1] : null;
    $status = $request->string('status')->toString();
    $type = in_array($request->query('type'), ['content', 'system'], true) ? $request->query('type') : '';
    $detailsPageId = $request->integer('details');
    $tableSort = AdminTableSort::for('pages');
    $sort = $tableSort->key;
    $direction = $tableSort->direction;
    $allowedStatuses = $this->workflowManager->allowedStatuses();
    $allowedSorts = array_keys($tableSort->columns());
    $defaultLocaleId = Page::defaultLocaleId();
    [$activeSite, $siteFilterValue] = $this->resolveSiteContext($request, $sites);

    if (! in_array($status, $allowedStatuses, true)) {
      $status = '';
    }

    if (! in_array($sort, $allowedSorts, true)) {
      $sort = 'created_at';
    }

    $listingView = $listingState->context($request, 'pages', ['site' => $siteFilterValue, 'search' => $search, 'status' => $status, 'type' => $type, 'sort' => $sort, 'direction' => $direction], $listingColumns);

    $siteLocaleCounts = $this->authorization->scopeSitesForUser(Site::query(), $request->user())
      ->withCount(['enabledLocales as locales_count'])
      ->pluck('locales_count', 'id');

    $totalCount = $this->authorization->scopePagesForUser(Page::query(), $request->user())
      ->whereRuntimeSettingNull('revision_restore_candidate')
      ->when($activeSite, fn ($query) => $query->where('site_id', $activeSite->id))
      ->count();

    $pages = $this->authorization->scopePagesForUser(Page::query(), $request->user())
      ->whereRuntimeSettingNull('revision_restore_candidate')
      ->when($listingView['blocked'], fn ($query) => $query->whereRaw('1 = 0'))
      ->with([
        'site.siteDomains',
        'translations.locale',
        'createdByUser',
        'updatedByUser',
        'publishedByUser',
        'archivedByUser',
        'reviewRequestedByUser',
      ])
      ->with('slots.slotType')
      ->withCount(['slots', 'blocks'])
      ->when($search !== '', function ($query) use ($search, $searchPageId, $defaultLocaleId) {
        $query->where(function ($inner) use ($search, $searchPageId, $defaultLocaleId) {
          $inner->where('page_type', 'like', "%{$search}%")
            ->when($searchPageId !== null, fn ($idQuery) => $idQuery->orWhere('id', $searchPageId))
            ->orWhereHas('blocks.textTranslations', fn ($translations) => $translations
              ->where('title', 'like', "%{$search}%")
              ->orWhere('subtitle', 'like', "%{$search}%")
              ->orWhere('content', 'like', "%{$search}%"))
            ->orWhereHas('blocks.buttonTranslations', fn ($translations) => $translations
              ->where('title', 'like', "%{$search}%"))
            ->orWhereHas('blocks.imageTranslations', fn ($translations) => $translations
              ->where('caption', 'like', "%{$search}%")
              ->orWhere('alt_text', 'like', "%{$search}%"))
            ->orWhereHas('blocks.contactFormTranslations', fn ($translations) => $translations
              ->where('title', 'like', "%{$search}%")
              ->orWhere('content', 'like', "%{$search}%")
              ->orWhere('submit_label', 'like', "%{$search}%")
              ->orWhere('success_message', 'like', "%{$search}%"))
            ->orWhereHas('translations', fn ($translations) => $translations
              ->when($defaultLocaleId, fn ($defaultTranslations) => $defaultTranslations->where('locale_id', $defaultLocaleId))
              ->where(function ($translationQuery) use ($search) {
                $translationQuery->where('name', 'like', "%{$search}%")
                  ->orWhere('slug', 'like', "%{$search}%");
              }));
        });
      })
      ->when($type === 'system', fn ($query) => $query->where('page_type', Page::TYPE_SYSTEM))
      ->when($type === 'content', fn ($query) => $query->where('page_type', '!=', Page::TYPE_SYSTEM))
      ->when($status !== '', fn ($query) => $query->where('status', $status))
      ->when($activeSite, fn ($query) => $query->where('site_id', $activeSite->id))
      ->when($sort === 'title', fn ($query) => $query->orderByDefaultTranslation('name', $direction))
      ->when($sort === 'slug', fn ($query) => $query->orderByDefaultTranslation('slug', $direction))
      ->when(! in_array($sort, ['title', 'slug'], true), fn ($query) => $query->orderBy($sort, $direction))
      ->when($sort !== 'created_at', fn ($query) => $query->orderByDesc('created_at'))
      ->orderByDesc('id')
      ->paginate(AdminPagination::perPage())
      ->withQueryString();

    $indexQuery = static fn (?int $pageNumber) => array_filter([
      ...$listingState->presentationQuery($request),
      'site' => $siteFilterValue,
      'search' => $search,
      'status' => $status,
      'type' => $type,
      'sort' => $sort !== 'created_at' ? $sort : null,
      'direction' => $direction !== 'desc' ? $direction : null,
      'page' => $pageNumber !== null && $pageNumber > 1 ? (string) $pageNumber : null,
    ], fn (mixed $value) => $value !== null && $value !== '');

    $outOfRangePage = AdminPagination::outOfRangePage($pages);

    if ($outOfRangePage !== null) {
      $lastPageQuery = $indexQuery($outOfRangePage);
      $this->pageIndexState->remember($request, $lastPageQuery);
      $request->session()->keep(['errors', 'status', 'bulk_status']);

      redirect()->route('admin.pages.index', array_filter([
        ...$lastPageQuery,
        'details' => $detailsPageId ?: null,
      ], fn (mixed $value) => $value !== null && $value !== ''))->throwResponse();
    }

    $this->pageIndexState->remember($request, $indexQuery($pages->currentPage()));
    $acl = app(CmsAuthorization::class);
    $deletablePageIds = $pages->getCollection()->filter(fn (Page $page) => $acl->allows($request->user(), 'cms.pages.delete', $page->site_id)
      && ($page->status !== Page::STATUS_PUBLISHED || $acl->allows($request->user(), 'cms.pages.delete-published', $page->site_id)))->modelKeys();
    $systemPageBindings = $activeSite && Schema::hasTable('wbcms_system_pages')
      ? SystemPage::query()->with('page')->where('site_id', $activeSite->id)->get()->keyBy('key')
      : collect();

    return view('webblocks-cms::admin.pages.index', [
      'systemPageDefinitions' => app(SystemPageRegistry::class)->all(),
      'systemPageBindings' => $systemPageBindings,
      'editableSystemPageKeys' => $systemPageBindings->filter(fn (SystemPage $binding) => $binding->page
        && $this->workflowManager->canEditContent($request->user(), $binding->page))->keys()->all(),
      'listingView' => $listingView,
      'listingColumns' => $listingColumns,
      'canCreatePage' => $acl->allows($request->user(), 'cms.pages.create', $activeSite?->id),
      'deletablePageIds' => $deletablePageIds,
      'pages' => $pages,
      'sites' => $sites,
      'importSites' => $sites,
      'activeSite' => $activeSite,
      'showAllSites' => $siteFilterValue === 'all',
      'filters' => [
        'search' => $search,
        'status' => $status,
        'type' => $type,
        'site' => $siteFilterValue,
        'site_id' => $activeSite?->id ?? 0,
        'sort' => $sort,
        'direction' => $direction,
      ],
      'detailsPage' => $detailsPageId > 0 ? $pages->getCollection()->firstWhere('id', $detailsPageId) : null,
      'siteLocaleCounts' => $siteLocaleCounts,
      'pagesIndexUrl' => $this->pageIndexState->storedUrl($request),
      'pageReturnUrl' => $this->pageIndexState->storedUrl($request),
      'totalCount' => $totalCount,
      'filteredCount' => $pages->total(),
      'pageImportOpen' => old('_page_import_modal') === 'page-import-modal' || $request->string('modal')->toString() === 'page-import',
      'pageImportSelectedSiteId' => (int) old('site_id', $activeSite?->id ?? $sites->first()?->id),
    ]);
  }

  public function show(Page $page): RedirectResponse
  {
    return redirect()->route('admin.pages.edit', $page);
  }

  public function create(Request $request): View
  {
    $sites = $this->authorization->scopeSitesForUser(Site::query(), $request->user())
      ->whereIn('id', app(CmsAuthorization::class)->siteIds($request->user(), 'cms.pages.create'))
      ->with(['locales' => fn ($query) => $query->wherePivot('is_enabled', true)->orderByDesc('is_default')->orderBy('name')])
      ->orderByDesc('is_primary')
      ->orderBy('name')
      ->get();
    [$activeSite] = $this->resolveSiteContext($request, $sites, persist: false);
    $selectedSiteId = $activeSite?->id ?? ($sites->firstWhere('is_primary', true)?->id ?? $sites->first()?->id);

    return view('webblocks-cms::admin.pages.create', [
      'page' => new Page,
      'sites' => $sites,
      'selectedSiteId' => $selectedSiteId,
      'slotTypes' => SlotType::query()->where('status', 'published')->orderBy('sort_order')->get(),
      'pageLayoutOptions' => $this->pageLayouts->pageSelectionOptions('default'),
      'canEditContent' => true,
    ]);
  }

  public function store(PageRequest $request): RedirectResponse|JsonResponse
  {
    $this->authorization->abortUnlessSiteAccess($request->user(), (int) $request->validated('site_id'));

    $page = DB::transaction(function () use ($request): Page {
      $locale = Locale::query()->where('is_default', true)->firstOrFail();
      $recovery = app(EditorFormRecovery::class);
      $context = $recovery->guardSave($request, 'new-page', ['site_id' => $request->integer('site_id'), 'locale' => $locale->code]);
      $data = $request->validatedData();
      $blocks = $data['blocks'] ?? [];
      $translation = $data['translation'];
      $selectedLayoutHandle = Page::normalizePublicShellHandle(data_get($data, 'settings.public_shell', 'default'));
      $actor = $this->currentActorResolver->resolve($request->user());
      unset($data['title'], $data['slug'], $data['blocks'], $data['translation']);

      $data['created_by_user_id'] = $actor['user_id'];
      $data['updated_by_user_id'] = $actor['user_id'];

      $sidebars = $selectedLayoutHandle === 'columns' ? $request->validated('column_sidebars', []) : [];
      $page = $this->drafts->create($data, ['locale_id' => $locale->id] + $translation, $selectedLayoutHandle, $sidebars);
      $this->syncBlocks($page, $blocks);

      $this->revisionManager->capture(
        $page->fresh(),
        $request->user(),
        'Page created',
        'Initial page state was captured when the page was created.',
        event: 'page_created',
      );

      $recovery->completeSave($request, $context, $page);

      return $page;
    });

    return app(EditorRecovery::class)->savedResponse($request, redirect()
      ->route('admin.pages.edit', $page)
      ->with('status', __('webblocks-cms::admin-feedback.pages.saved_draft')));
  }

  public function edit(Page $page): View
  {
    $this->authorization->abortUnlessSiteAccess(request()->user(), $page);
    abort_if($page->isRevisionRestoreCandidate(), 404);

    $relations = [
      'site',
      'translations.locale',
      'slots.slotType',
      'pageAssets',
      'blocks' => fn ($query) => $query
        ->with('children')
        ->whereNull('parent_id')
        ->orderBy('sort_order'),
    ];

    if ($this->sharedSlotsSchemaAvailable()) {
      $relations[] = 'slots.sharedSlot';
    }

    $page->loadMissing($relations);
    $page->loadCount('blocks');

    $canEditContent = $this->workflowManager->canEditContent(request()->user(), $page);
    $canViewRevisions = $this->revisionManager->canView(request()->user(), $page);
    $canDuplicatePage = ! $page->isSystemPage() && app(CmsAuthorization::class)->allows(request()->user(), 'cms.pages.create')
      && Site::query()
        ->tap(fn ($query) => $this->authorization->scopeSitesForUser($query, request()->user()))
        ->exists();
    $canMoveToAnotherSite = ! $page->isSystemPage() && (request()->user()?->isSuperAdmin()
      || (request()->user()?->isSiteAdmin() && Site::query()
        ->tap(fn ($query) => $this->authorization->scopeSitesForUser($query, request()->user()))
        ->whereKeyNot($page->site_id)
        ->exists()));

    $slotBlockPreviews = $page->slots
      ->mapWithKeys(fn (PageSlot $slot) => [
        $slot->id => $this->slotBlockPreviewFor($page, $slot),
      ]);
    $layoutSlotComparison = $this->pageLayoutSlotComparison->compare($page);
    $pageOwnedBlockPublishingSummary = $this->pageOwnedBlockPublisher->summary($page);
    $systemPageKey = app(SystemPageRenderer::class)->identity($page);

    return view('webblocks-cms::admin.pages.edit', [
      'page' => $page,
      'systemPageKey' => $systemPageKey,
      'systemPageLabel' => $systemPageKey
        ? (app(SystemPageRegistry::class)->find($systemPageKey)?->label(app(AdminLocaleResolver::class)->locale()) ?? $page->title)
        : null,
      'sites' => Site::query()
        ->tap(fn ($query) => $this->authorization->scopeSitesForUser($query, request()->user()))
        ->with(['locales' => fn ($query) => $query->wherePivot('is_enabled', true)->orderByDesc('is_default')->orderBy('name')])
        ->primaryFirst()
        ->orderBy('name')
        ->get(),
      'slotTypes' => SlotType::query()->where('status', 'published')->orderBy('sort_order')->get(),
      'pageLayoutOptions' => $this->pageLayouts->pageSelectionOptions($page->publicShellPreset()),
      'slotBlockPreviews' => $slotBlockPreviews,
      'slotSharedSlotOptions' => $this->slotSharedSlotOptions($page),
      'sharedSlotSourcesAvailable' => $this->sharedSlotsSchemaAvailable(),
      'translationStatuses' => $page->translationStatusForSite(),
      'canEditContent' => $canEditContent,
      'canEditTranslationTitles' => $canEditContent && app(CmsAuthorization::class)->allows(request()->user(), 'cms.translations.update', $page->site_id),
      'canViewRevisions' => $canViewRevisions,
      'canDuplicatePage' => $canDuplicatePage,
      'canMoveToAnotherSite' => $canMoveToAnotherSite,
      'workflowActions' => $this->workflowManager->workflowActionsFor(request()->user(), $page),
      'pageOwnedBlockPublishingSummary' => $pageOwnedBlockPublishingSummary,
      'canPublishPageOwnedBlocks' => app(CmsAuthorization::class)->allows(request()->user(), 'cms.pages.publish', $page->site_id),
      'canCreateSharedSlots' => app(CmsAuthorization::class)->allows(request()->user(), 'cms.shared-slots.manage', $page->site_id),
      'canManagePageAssets' => request()->user()->isSuperAdmin(),
      'pageAssetsTab' => $this->pageAssetsTabState($page),
      'seoReport' => request()->attributes->get('cms_page_seo_report'),
      'canInspectSiteSeo' => $page->site && app(SiteSeoPolicy::class)->access(request(), $page->site),
      'layoutSlotComparison' => $layoutSlotComparison,
      'pagesIndexUrl' => $this->pageIndexState->returnUrl(request(), $page->site_id),
      'pageReturnUrl' => $this->pageIndexState->returnUrl(request(), $page->site_id),
    ]);
  }

  public function preview(Page $page, PublicPagePresenter $presenter): Response
  {
    if (! (bool) request()->attributes->get('cms_internal_preview', false)) {
      $this->authorization->abortUnlessSiteAccess(request()->user(), $page);
    }

    abort_if($page->isSharedSlotSourcePage(), 404);

    $request = app(PagePreviewRequest::class);

    $presenter->loadPreviewRelations($page);

    $translation = $request->filled('locale')
      ? $page->translationForLocale($request->validated('locale'))
      : $page->defaultTranslation();

    if ($translation) {
      $page->setRelation('currentTranslation', $translation);
    }

    $restoreCandidate = $page->isRevisionRestoreCandidate()
      ? PageRevisionCandidate::query()->with(['page', 'revision'])->where('candidate_page_id', $page->id)->where('status', PageRevisionCandidate::STATUS_READY)->first()
      : null;

    return response()
      ->view(WebBlocksCmsServiceProvider::VIEW_NAMESPACE.'::public.pages.show', [
        ...$presenter->present($page, preview: true, locale: $translation?->locale),
        'previewMode' => true,
        'localeRestoreCandidate' => $restoreCandidate && $restoreCandidate->restore_scope !== 'full_page' ? $restoreCandidate : null,
        'revisionTranslationRemovals' => $restoreCandidate && $restoreCandidate->restore_scope === 'full_page' ? $this->revisionManager->translationRemovals($restoreCandidate->page, $restoreCandidate->revision) : [],
      ])
      ->header('X-Robots-Tag', 'noindex, nofollow');
  }

  public function update(PageRequest $request, Page $page): RedirectResponse|JsonResponse
  {
    $this->authorization->abortUnlessSiteAccess($request->user(), $page);
    abort_if($page->isRevisionRestoreCandidate(), 404);
    $this->authorization->abortUnlessSiteAccess($request->user(), (int) $request->validated('site_id'));

    abort_unless($this->workflowManager->canEditContent($request->user(), $page), 403);

    DB::transaction(function () use ($request, $page): void {
      $page = Page::query()->lockForUpdate()->findOrFail($page->id);
      app(EditorRecovery::class)->guardSave($request, $page);
      app(EditorRecovery::class)->completeSave($request, $page);
      $data = $request->validatedData();
      $translation = $data['translation'];
      unset($data['title'], $data['slug'], $data['blocks'], $data['translation']);

      $data['updated_by_user_id'] = $this->currentActorResolver->resolve($request->user())['user_id'];

      $layout = Page::normalizePublicShellHandle(data_get($data, 'settings.public_shell', $page->publicShellPreset()));
      $slots = app(PageLayoutSlotSyncer::class);
      $slots->changeLayout($page, $layout);
      if ($layout === 'columns' && $request->boolean('column_sidebars_submitted')) {
        $slots->applyColumnSidebars($page, $request->validated('column_sidebars', []));
      }

      $page->update($data);
      $this->syncDefaultTranslation($page, $translation);

      $this->revisionManager->capture(
        $page->fresh(),
        $request->user(),
        'Page updated',
        'Page fields and the default translation were updated.',
        event: 'page_updated',
      );
    });

    $redirect = redirect()
      ->route('admin.pages.edit', array_filter([
        'page' => $page,
        'tab' => match ($request->input('_page_settings_tab')) {
          'assets' => 'page-assets',
          'overview' => 'overview',
          'layout-slots' => 'layout-slots',
          default => null,
        },
        'return_url' => $this->pageIndexState->safeReturnUrlFromRequest($request),
      ], fn (mixed $value) => $value !== null && $value !== ''))
      ->with('status', __('webblocks-cms::admin-feedback.pages.updated'));

    if ($page->isPublished() && $page->publicUrl()) {
      $redirect->with('status_action', [
        'label' => __('webblocks-cms::admin.flash.view_page'),
        'url' => $page->publicUrl(),
      ]);
    }

    return app(EditorRecovery::class)->savedResponse($request, $redirect);
  }

  private function pageAssetsTabState(Page $page): array
  {
    $requestedModal = old('_page_asset_modal', request()->string('modal')->toString());
    $requestedAssetId = (int) old('_page_asset_id', request()->integer('page_asset'));
    $requestedType = old('_page_asset_type', request()->string('asset_type')->toString());
    $closeUrl = route('admin.pages.edit', array_filter([
      'page' => $page,
      'tab' => 'page-assets',
      'return_url' => $this->pageIndexState->safeReturnUrlFromRequest(request()),
    ], fn (mixed $value) => $value !== null && $value !== ''));
    $selectedAsset = $requestedAssetId > 0
      ? ($page->pageAssets->firstWhere('id', $requestedAssetId) ?? $page->pageAssets()->find($requestedAssetId))
      : null;

    return [
      'requestedModal' => $requestedModal,
      'requestedType' => in_array($requestedType, ['css', 'js'], true) ? $requestedType : '',
      'selectedAsset' => $selectedAsset,
      'closeUrl' => $closeUrl,
    ];
  }

  public function editSlotBlocks(Page $page, PageSlot $slot): View
  {
    $this->authorization->abortUnlessSiteAccess(request()->user(), $page);
    abort_unless($this->workflowManager->canEditContent(request()->user(), $page), 403);
    abort_unless($slot->page_id === $page->id, 404);

    $page->loadMissing(['slots.slotType', 'site.locales', 'translations.locale']);
    $slot->loadMissing('slotType');

    $activeLocale = $this->slotEditorLocale($page);

    if (request()->header('X-WebBlocks-Modal-Fragment') === 'slot-block-editor' && request()->integer('edit') > 0) {
      return $this->slotBlockEditorFragment($page, $slot, $activeLocale);
    }

    $blocks = Block::query()
      ->with([
        ...$this->slotBlockRelations(),
      ])
      ->where('page_id', $page->id)
      ->where('slot_type_id', $slot->slot_type_id)
      ->orderBy('sort_order')
      ->get();
    $this->hydrateSlotBlockTree($blocks);

    $blockTypes = app(PluginBlockCatalog::class)->filterDiscoverableBlockTypes(
      BlockType::query()->where('status', 'published')->orderBy('sort_order')->orderBy('name')->get()
    );
    $pickerParentId = request()->integer('parent_id') ?: null;
    $resolvedBlocks = $this->blockTranslationResolver->resolveCollection($blocks, $activeLocale)->values();
    $pickerBlockTypes = $this->pickerBlockTypes($resolvedBlocks, $blockTypes, $pickerParentId);
    $pickerCategory = $this->pickerCategory($pickerBlockTypes);
    $modalState = $this->slotBlockModalState($page, $slot, $blocks, $blockTypes, $pickerBlockTypes, $pickerParentId);
    $needsAssetPicker = $modalState['selectedBlockType']
      && $this->blockTypeNeedsAssetPicker($modalState['selectedBlockType']);
    $deleteModalState = $this->slotBlockDeleteModalState($resolvedBlocks);
    $rootBlocks = $this->blockTranslationResolver
      ->resolveCollection($blocks->whereNull('parent_id')->values(), $activeLocale)
      ->values();
    $expandedBlockIds = $this->slotExpandedBlockIds($resolvedBlocks, $modalState['block']);

    $viewData = [
      'page' => $page,
      'slot' => $slot,
      'blocks' => $rootBlocks,
      'blockTypes' => $blockTypes,
      'pickerBlockTypes' => $pickerBlockTypes,
      'pickerParentBlock' => $pickerParentId ? $resolvedBlocks->firstWhere('id', $pickerParentId) : null,
      'activeLocale' => $activeLocale,
      'availableLocales' => $page->translationStatusForSite(),
      'assetPickerAssets' => $needsAssetPicker ? $this->assetPickerAssets() : collect(),
      'assetPickerFolders' => $needsAssetPicker ? $this->assetPickerFolders() : collect(),
      'pickerSearch' => trim((string) request('block_type_search')),
      'pickerCategory' => $pickerCategory,
      'isPickerOpen' => request()->boolean('picker') || $modalState['mode'] === 'create',
      'slotModalMode' => $modalState['mode'],
      'slotModalBlock' => $modalState['block'],
      'slotModalSelectedBlockType' => $modalState['selectedBlockType'],
      'columnItemBlockType' => $blockTypes->firstWhere('slug', 'column_item'),
      'featureItemBlockType' => $blockTypes->firstWhere('slug', 'feature-item'),
      'linkListItemBlockType' => $blockTypes->firstWhere('slug', 'link-list-item'),
      'slotModalSelectedAsset' => $modalState['selectedAsset'],
      'slotModalSelectedMobileAsset' => $modalState['selectedMobileAsset'],
      'slotModalSelectedGalleryAssets' => $modalState['selectedGalleryAssets'],
      'slotModalSelectedAttachmentAsset' => $modalState['selectedAttachmentAsset'],
      'expandedBlockIds' => $expandedBlockIds,
      'slotParentBlocks' => $this->slotParentBlocks($resolvedBlocks, $modalState['block']),
      'slotSplitReplacementOptions' => app(ParentBlockOptionPresenter::class)->splitReplacements($resolvedBlocks, $modalState['block']),
      'slotDeleteModalBlock' => $deleteModalState['block'],
      'slotDeleteModalMeta' => $deleteModalState['meta'],
      'slotDeleteAllModalMeta' => $this->blockDeletionManager->slotMetadata($page->id, $slot->slot_type_id),
      'pagesIndexUrl' => $this->pageIndexState->returnUrl(request(), $page->site_id),
      'pageReturnUrl' => $this->pageIndexState->returnUrl(request(), $page->site_id),
    ];

    if (request()->header('X-WebBlocks-Modal-Fragment') === 'slot-block-editor') {
      abort_unless($modalState['block'] && $modalState['selectedBlockType'], 404);

      return view('webblocks-cms::admin.pages.partials.slot-block-modal-fragment', $viewData);
    }

    return view('webblocks-cms::admin.pages.slot-blocks', $viewData);
  }

  private function slotBlockEditorFragment(Page $page, PageSlot $slot, Locale $activeLocale): View
  {
    $blocks = Block::query()
      ->with($this->slotBlockRelations())
      ->where('page_id', $page->id)
      ->where('slot_type_id', $slot->slot_type_id)
      ->orderBy('sort_order')
      ->get();
    $this->hydrateSlotBlockTree($blocks);

    $blockTypes = app(PluginBlockCatalog::class)->filterDiscoverableBlockTypes(
      BlockType::query()->where('status', 'published')->orderBy('sort_order')->orderBy('name')->get()
    );
    $resolvedBlocks = $this->blockTranslationResolver->resolveCollection($blocks, $activeLocale)->values();
    $modalState = $this->slotBlockModalState($page, $slot, $blocks, $blockTypes, $blockTypes);

    abort_unless($modalState['block'] && $modalState['selectedBlockType'], 404);

    $needsAssetPicker = $this->blockTypeNeedsAssetPicker($modalState['selectedBlockType']);

    return view('webblocks-cms::admin.pages.partials.slot-block-modal-fragment', [
      'page' => $page,
      'slot' => $slot,
      'blockTypes' => $blockTypes,
      'activeLocale' => $activeLocale,
      'slotModalMode' => $modalState['mode'],
      'slotModalBlock' => $modalState['block'],
      'slotModalSelectedBlockType' => $modalState['selectedBlockType'],
      'columnItemBlockType' => $blockTypes->firstWhere('slug', 'column_item'),
      'featureItemBlockType' => $blockTypes->firstWhere('slug', 'feature-item'),
      'linkListItemBlockType' => $blockTypes->firstWhere('slug', 'link-list-item'),
      'assetPickerAssets' => $needsAssetPicker ? $this->assetPickerAssets() : collect(),
      'assetPickerFolders' => $needsAssetPicker ? $this->assetPickerFolders() : collect(),
      'slotModalSelectedAsset' => $modalState['selectedAsset'],
      'slotModalSelectedMobileAsset' => $modalState['selectedMobileAsset'],
      'slotModalSelectedGalleryAssets' => $modalState['selectedGalleryAssets'],
      'slotModalSelectedAttachmentAsset' => $modalState['selectedAttachmentAsset'],
      'slotParentBlocks' => $this->slotParentBlocks($resolvedBlocks, $modalState['block']),
      'slotSplitReplacementOptions' => app(ParentBlockOptionPresenter::class)->splitReplacements($resolvedBlocks, $modalState['block']),
    ]);
  }

  public function destroySlotBlocks(Request $request, Page $page, PageSlot $slot): RedirectResponse
  {
    $this->authorization->abortUnlessSiteAccess($request->user(), $page);
    abort_unless($this->workflowManager->canEditContent($request->user(), $page), 403);
    abort_unless($slot->page_id === $page->id, 404);

    $validated = $request->validate([
      'confirm_delete_all_blocks' => ['accepted'],
      'locale' => ['nullable', 'string'],
    ], [
      'confirm_delete_all_blocks.accepted' => 'Confirm that all blocks in this slot should be deleted.',
    ]);

    DB::transaction(function () use ($page, $slot, $request): void {
      $this->blockDeletionManager
        ->scopedBlocksForSlot($page->id, $slot->slot_type_id)
        ->whereNull('parent_id')
        ->values()
        ->flatMap(fn (Block $block) => $this->blockDeletionManager->recursiveDeleteOrder($block))
        ->unique('id')
        ->each(fn (Block $block) => $block->delete());

      $page->forceFill(['updated_by_user_id' => $request->user()?->id])->save();
      $this->revisionManager->capture(
        $page->fresh(),
        $request->user(),
        'All slot blocks deleted',
        'Page block structure or content was updated by removing every block from the slot.',
        event: 'block_deleted',
      );
    });

    return redirect()
      ->route('admin.pages.slots.blocks', [
        'page' => $page,
        'slot' => $slot,
        'locale' => $validated['locale'] ?? null,
        'return_url' => $this->pageIndexState->safeReturnUrlFromRequest($request),
      ])
      ->with('status', __('webblocks-cms::admin-feedback.blocks.cleared_slot', ['slot' => $slot->slotType?->name ?? __('webblocks-cms::admin.page_slots_card.fallback_slot')]));
  }

  public function updateWorkflow(Request $request, Page $page): RedirectResponse
  {
    $action = $request->string('action')->toString();
    $includePageOwnedBlocks = $action === PageWorkflowManager::ACTION_PUBLISH
      && $request->boolean('include_page_owned_blocks');
    $message = DB::transaction(function () use ($page, $request, $action, $includePageOwnedBlocks): string {
      $page = Page::query()->lockForUpdate()->findOrFail($page->id);
      $this->authorization->abortUnlessSiteAccess($request->user(), $page);
      abort_if($page->isRevisionRestoreCandidate(), 404);

      $fromStatus = $page->status;
      $message = $this->workflowManager->apply($page, $request->user(), $action, $includePageOwnedBlocks);
      $updatedPage = $page->fresh();
      $blockPublishResult = null;

      if ($includePageOwnedBlocks) {
        $blockPublishResult = $this->pageOwnedBlockPublisher->publish($updatedPage, $request->user(), captureRevision: false);
        $updatedPage = $page->fresh();
      }

      $this->revisionManager->capture(
        $updatedPage,
        $request->user(),
        'Workflow updated',
        'Page workflow changed from '.$fromStatus.' to '.$updatedPage->status.'.'
          .($blockPublishResult && $blockPublishResult['published_count'] > 0
            ? ' '.$blockPublishResult['published_count'].' page-owned blocks were also published.'
            : ''),
        event: 'workflow_changed',
      );

      if ($blockPublishResult && $blockPublishResult['published_count'] > 0) {
        return $message.' '.$blockPublishResult['published_count'].' page-owned blocks were also published.';
      }

      return $message;
    });
    $page = $page->fresh();

    $redirect = redirect()
      ->route('admin.pages.edit', array_filter([
        'page' => $page,
        'return_url' => $this->pageIndexState->safeReturnUrlFromRequest($request),
      ], fn (mixed $value) => $value !== null && $value !== ''))
      ->with('status', $message);

    if ($page->isPublished() && $page->publicUrl()) {
      $redirect->with('status_action', [
        'label' => __('webblocks-cms::admin.flash.view_page'),
        'url' => $page->publicUrl(),
      ]);
    }

    return $redirect;
  }

  public function publishPageOwnedBlocks(Request $request, Page $page): RedirectResponse
  {
    $this->authorization->abortUnlessSiteAccess($request->user(), $page);
    abort_unless(app(CmsAuthorization::class)->allows($request->user(), 'cms.pages.publish', $page->site_id), 403);

    $result = $this->pageOwnedBlockPublisher->publish($page, $request->user());

    return redirect()
      ->route('admin.pages.edit', array_filter([
        'page' => $page,
        'tab' => 'overview',
        'return_url' => $this->pageIndexState->safeReturnUrlFromRequest($request),
      ], fn (mixed $value) => $value !== null && $value !== ''))
      ->with('status', $result['published_count'] > 0
        ? __('webblocks-cms::admin-feedback.pages.blocks_published', ['count' => $result['published_count']])
        : __('webblocks-cms::admin-feedback.pages.no_blocks_to_publish'));
  }

  public function reorderSlotBlocks(Request $request, Page $page, PageSlot $slot): JsonResponse
  {
    $this->authorization->abortUnlessSiteAccess($request->user(), $page);
    abort_unless($this->workflowManager->canEditContent($request->user(), $page), 403);
    abort_unless($slot->page_id === $page->id, 404);

    $validated = $request->validate([
      'blocks' => ['required', 'array', 'min:1'],
      'blocks.*' => ['required', 'integer', 'distinct'],
    ]);

    $blockIds = collect($validated['blocks'])
      ->map(fn (mixed $id) => (int) $id)
      ->values();

    $blocks = $this->authorization->scopeBlocksForUser(Block::query(), $request->user())
      ->whereIn('id', $blockIds)
      ->where('page_id', $page->id)
      ->where('slot_type_id', $slot->slot_type_id)
      ->get(['id', 'page_id', 'slot_type_id', 'parent_id', 'sort_order']);

    if ($blocks->count() !== $blockIds->count()) {
      return response()->json([
        'message' => 'Submitted blocks must belong to the current page and slot.',
        'errors' => ['blocks' => ['Submitted blocks must belong to the current page and slot.']],
      ], 422);
    }

    if (! $this->blockStructure->hasSingleParentGroup($blocks)) {
      return response()->json([
        'message' => 'Submitted blocks must belong to the same parent group.',
        'errors' => ['blocks' => ['Submitted blocks must belong to the same parent group.']],
      ], 422);
    }

    $parentId = $blocks->first()->parent_id;

    return DB::transaction(function () use ($page, $slot, $blockIds, $parentId, $request): JsonResponse {
      $siblings = $this->authorization->scopeBlocksForUser(Block::query(), $request->user())
        ->where('page_id', $page->id)
        ->where('slot_type_id', $slot->slot_type_id)
        ->where('parent_id', $parentId)
        ->orderBy('id')
        ->lockForUpdate()
        ->get(['id', 'sort_order']);

      $orderedIds = $blockIds->all();
      if (! $this->blockStructure->containsExactly($siblings, $orderedIds)) {
        return response()->json([
          'message' => 'Submitted blocks must contain the full sibling group for one parent.',
          'errors' => ['blocks' => ['Submitted blocks must contain the full sibling group for one parent.']],
        ], 422);
      }

      $this->blockStructure->saveOrder($siblings, $orderedIds);

      $this->revisionManager->capture(
        $page->fresh(),
        $request->user(),
        'Block order updated',
        'Page block order was changed.',
        event: 'block_reordered',
      );

      return response()->json([
        'ok' => true,
        'message' => 'Saved',
      ]);
    });
  }

  private function resolveSiteContext(Request $request, Collection $sites, bool $persist = true): array
  {
    $requestedSite = null;
    $hasRequestedSite = false;

    if ($request->query->has('site')) {
      $requestedSite = $request->query('site');
      $hasRequestedSite = true;
    } elseif ($request->query->has('site_id')) {
      $requestedSite = $request->query('site_id');
      $hasRequestedSite = true;
    } elseif ($request->hasSession()) {
      $requestedSite = $request->session()->get(self::SITE_CONTEXT_SESSION_KEY);
      $hasRequestedSite = $requestedSite !== null;
    }

    if ($hasRequestedSite) {
      $normalizedSite = is_string($requestedSite) ? trim($requestedSite) : (string) $requestedSite;

      if (Str::lower($normalizedSite) === 'all') {
        if ($persist && $request->hasSession()) {
          $request->session()->put(self::SITE_CONTEXT_SESSION_KEY, 'all');
        }

        return [null, 'all'];
      }

      if (ctype_digit($normalizedSite)) {
        $site = $sites->firstWhere('id', (int) $normalizedSite);

        if ($site) {
          if ($persist && $request->hasSession()) {
            $request->session()->put(self::SITE_CONTEXT_SESSION_KEY, (string) $site->id);
          }

          return [$site, (string) $site->id];
        }
      }
    }

    $defaultSite = $sites->firstWhere('is_primary', true) ?? $sites->first();

    if ($persist && $request->hasSession()) {
      if ($defaultSite) {
        $request->session()->put(self::SITE_CONTEXT_SESSION_KEY, (string) $defaultSite->id);
      } else {
        $request->session()->forget(self::SITE_CONTEXT_SESSION_KEY);
      }
    }

    return [$defaultSite, $defaultSite ? (string) $defaultSite->id : 'all'];
  }

  public function destroy(Page $page): RedirectResponse
  {
    $this->authorization->abortUnlessSiteAccess(request()->user(), $page);
    abort_if($page->isRevisionRestoreCandidate(), 404);
    $request = request();
    $siteId = $page->site_id;

    $this->pageDeleter->delete($page);

    return redirect()
      ->to($this->pageIndexState->storedUrl($request, $siteId))
      ->with('status', __('webblocks-cms::admin-feedback.pages.deleted'));
  }

  public function bulkDestroy(BulkDeletePagesRequest $request): RedirectResponse
  {
    $result = $this->pageBulkDeleter->deleteSelected($request->user(), $request->validated('page_ids'));

    $redirect = redirect()
      ->to($this->pageIndexState->storedUrl($request))
      ->with($result->deletedCount() > 0 ? 'status' : 'bulk_status', $result->message());

    if ($result->hasFailures()) {
      $redirect->withErrors(['pages' => implode(' ', $result->failureMessages())]);
    }

    return $redirect;
  }

  private function hasMeaningfulPageIndexQuery(Request $request): bool
  {
    if ($request->has('type')) {
      return true;
    }

    return collect(['site', 'site_id', 'search', 'status', 'sort', 'direction', 'page', 'saved_view', 'columns'])
      ->contains(fn (string $key) => $request->query($key) !== null && trim((string) $request->query($key)) !== '');
  }

  private function syncBlocks(Page $page, array $submittedBlocks): void
  {
    $existingBlocks = $page->blocks()->with('blockAssets')->get()->keyBy('id');
    $keptBlockIds = [];
    $localeCode = Locale::normalizeCode(request('locale'));

    foreach (array_values($submittedBlocks) as $index => $blockData) {
      $blockId = $blockData['id'] ?? null;
      $delete = (bool) ($blockData['_delete'] ?? false);

      unset($blockData['id'], $blockData['_delete']);

      $blockType = ! empty($blockData['block_type_id'])
        ? BlockType::query()->find($blockData['block_type_id'])
        : null;
      $slotType = ! empty($blockData['slot_type_id'])
        ? SlotType::query()->find($blockData['slot_type_id'])
        : null;

      $blockData['page_id'] = $page->id;
      $blockData['parent_id'] = null;
      $blockData['sort_order'] = $index;
      $blockData['type'] = $blockType?->slug ?? $blockData['type'] ?? null;
      $blockData['source_type'] = $blockType?->source_type ?? ($blockData['source_type'] ?? 'static');
      $blockData['slot'] = $slotType?->slug ?? ($blockData['slot'] ?? 'main');
      $blockData['slot_type_id'] = $slotType?->id;

      if ($delete) {
        if ($blockId && $existingBlocks->has($blockId)) {
          $existingBlocks[$blockId]->delete();
        }

        continue;
      }

      $block = $blockId && $existingBlocks->has($blockId)
        ? $existingBlocks[$blockId]
        : new Block;

      $block = $this->blockPayloadWriter->save($block, $page, $blockData, $localeCode);
      $keptBlockIds[] = $block->id;
    }

    $page->blocks()
      ->whereNotIn('id', $keptBlockIds)
      ->delete();
  }

  private function syncDefaultTranslation(Page $page, array $translation): void
  {
    $defaultLocaleId = Page::defaultLocaleId();

    if (! $defaultLocaleId) {
      return;
    }

    $page->translations()->updateOrCreate(
      ['locale_id' => $defaultLocaleId],
      [
        'site_id' => $page->site_id,
        'name' => $translation['name'],
        'slug' => $translation['slug'],
        'path' => $translation['path'],
      ],
    );

    $page->unsetRelation('translations');
    $page->load('translations');
    $page->setRelation('currentTranslation', $page->defaultTranslation());
  }

  private function slotBlockModalState(Page $page, PageSlot $slot, $blocks, $blockTypes, $pickerBlockTypes, ?int $pickerParentId = null): array
  {
    $activeLocale = $this->slotEditorLocale($page);
    $editingBlockId = old('_slot_block_mode') === 'edit'
      ? (int) old('_slot_block_id')
      : request()->integer('edit');

    $editingBlock = $editingBlockId > 0
      ? $blocks->firstWhere('id', $editingBlockId)
      : null;

    if ($editingBlock) {
      $editingBlock = $this->blockTranslationResolver->resolve($editingBlock, $activeLocale);
      $selectedBlockType = $this->resolvedEditorBlockType($blockTypes, $editingBlock, old('block_type_id'));

      if ($selectedBlockType) {
        $editingBlock->block_type_id = $selectedBlockType->id;
        $editingBlock->type = $selectedBlockType->slug;
        $editingBlock->source_type = $selectedBlockType->source_type ?: $editingBlock->source_type;
        $editingBlock->setRelation('blockType', $selectedBlockType);
      }

      return [
        'mode' => 'edit',
        'block' => $editingBlock,
        'selectedBlockType' => $selectedBlockType,
        'selectedAsset' => $this->resolveSelectedAsset(old('media_id', old('asset_id', $editingBlock->media_id))),
        'selectedMobileAsset' => $this->resolveSelectedAsset(old('mobile_media_id', $editingBlock->mobileMedia()?->id)),
        'selectedGalleryAssets' => $this->resolveGalleryAssets(old('gallery_media_ids', old('gallery_asset_ids', $editingBlock->galleryMediaIds()))),
        'selectedAttachmentAsset' => $this->resolveSelectedAsset(old('attachment_media_id', old('attachment_asset_id', $editingBlock->attachmentMedia()?->id))),
      ];
    }

    $selectedBlockTypeId = (int) old('block_type_id', request()->integer('block_type_id'));
    $selectedBlockType = $selectedBlockTypeId > 0 ? $pickerBlockTypes->firstWhere('id', $selectedBlockTypeId) : null;

    if (! $selectedBlockType) {
      return [
        'mode' => null,
        'block' => null,
        'selectedBlockType' => null,
        'selectedAsset' => null,
        'selectedMobileAsset' => null,
        'selectedGalleryAssets' => collect(),
        'selectedAttachmentAsset' => null,
      ];
    }

    $block = new Block;
    $block->page_id = $page->id;
    $block->parent_id = $pickerParentId;
    $block->slot_type_id = $slot->slot_type_id;
    $block->sort_order = $blocks->where('parent_id', $pickerParentId)->count();
    $block->status = 'published';
    $block->is_system = $selectedBlockType->is_system;
    $block->block_type_id = $selectedBlockType->id;
    $block->type = $selectedBlockType->slug;
    $block->slot = $slot->slotType?->slug;
    $block->source_type = $selectedBlockType->source_type ?: 'static';
    $block->setRelation('blockType', $selectedBlockType);
    $block->setRelation('slotType', $slot->slotType);
    $block->setAttribute('translation_state', in_array($selectedBlockType->slug, ['navigation-auto', 'menu', 'page-list', 'application'], true) ? 'shared' : 'missing');
    $block->setAttribute('resolved_locale_code', $activeLocale->code);

    return [
      'mode' => 'create',
      'block' => $block,
      'selectedBlockType' => $selectedBlockType,
      'selectedAsset' => $this->resolveSelectedAsset(old('media_id', old('asset_id'))),
      'selectedMobileAsset' => $this->resolveSelectedAsset(old('mobile_media_id')),
      'selectedGalleryAssets' => $this->resolveGalleryAssets(old('gallery_media_ids', old('gallery_asset_ids', []))),
      'selectedAttachmentAsset' => $this->resolveSelectedAsset(old('attachment_media_id', old('attachment_asset_id'))),
    ];
  }

  private function resolveSelectedAsset(mixed $assetId): ?Media
  {
    $resolvedId = (int) $assetId;

    if ($resolvedId <= 0) {
      return null;
    }

    return $this->authorization->scopeMediaForUser(Media::query(), request()->user())
      ->find($resolvedId);
  }

  private function resolveGalleryAssets(mixed $assetIds)
  {
    $resolvedIds = collect(is_array($assetIds) ? $assetIds : [])
      ->map(fn ($id) => (int) $id)
      ->filter(fn ($id) => $id > 0)
      ->values();

    if ($resolvedIds->isEmpty()) {
      return collect();
    }

    return $this->authorization->scopeMediaForUser(Media::query(), request()->user())
      ->whereIn('id', $resolvedIds)
      ->get()
      ->sortBy(fn (Media $asset) => $resolvedIds->search($asset->id))
      ->values();
  }

  private function slotParentBlocks($blocks, ?Block $editedBlock = null)
  {
    $ignoredIds = collect();

    if ($editedBlock?->id) {
      $ignoredIds = $this->descendantIdsFor($blocks, $editedBlock->id)->prepend($editedBlock->id);
    }

    $exchangeParents = app(PageBlockStructure::class)->splitReplacementCandidates($blocks, $editedBlock)->pluck('parent_id');
    $candidates = $blocks
      ->reject(fn (Block $block) => $block->isColumnItem())
      ->reject(fn (Block $block) => $ignoredIds->contains($block->id))
      ->filter(fn (Block $block) => $block->canAcceptChildren())
      // A block's own parent always stays selectable, even where today's
      // placement rules would not offer it as a new home. Dropping it left the
      // select on "no parent", and saving an untouched content field then
      // failed as if the editor had asked to detach the block.
      ->filter(fn (Block $block) => $editedBlock
        ? (int) $editedBlock->parent_id === (int) $block->id
          || (($block->canAcceptMoreChildren() || $exchangeParents->containsStrict($block->id))
            && $block->canAcceptChildType($editedBlock->typeSlug()))
        : $block->canAcceptMoreChildren());

    return app(ParentBlockOptionPresenter::class)->present($blocks, $candidates);
  }

  private function slotBlockDeleteModalState($blocks): array
  {
    $deleteBlockId = request()->integer('delete');
    $deleteBlock = $deleteBlockId > 0 ? $blocks->firstWhere('id', $deleteBlockId) : null;

    if (! $deleteBlock) {
      return ['block' => null, 'meta' => null];
    }

    return [
      'block' => $deleteBlock,
      'meta' => $this->blockDeletionManager->metadata($deleteBlock),
    ];
  }

  private function pickerBlockTypes($blocks, $blockTypes, ?int $parentId = null)
  {
    $blockTypes = $this->visiblePickerBlockTypesFor(request()->user(), $blockTypes);

    if (! $parentId) {
      return $blockTypes
        ->reject(fn (BlockType $blockType) => in_array($blockType->slug, ['sidebar-nav-item', 'sidebar-nav-group', 'card_header', 'card_body', 'card_footer', 'slide'], true))
        ->values();
    }

    $parentBlock = $blocks->firstWhere('id', $parentId);

    if (! $parentBlock || ! $parentBlock->canAcceptMoreChildren()) {
      return collect();
    }

    return $blockTypes
      ->filter(fn (BlockType $blockType) => $parentBlock->canAcceptChildType($blockType->slug))
      ->values();
  }

  private function visiblePickerBlockTypesFor(?User $user, $blockTypes)
  {
    if ($user?->isSuperAdmin()) {
      return $blockTypes;
    }

    return $blockTypes
      ->reject(fn (BlockType $blockType) => $blockType->slug === 'html')
      ->values();
  }

  private function pickerCategory($pickerBlockTypes): ?string
  {
    $requestedCategory = trim((string) request('block_type_category'));

    if ($requestedCategory === '') {
      return null;
    }

    $validCategories = $pickerBlockTypes
      ->map(fn (BlockType $blockType) => trim((string) ($blockType->category ?? '')))
      ->filter()
      ->unique()
      ->values();

    return $validCategories->contains($requestedCategory) ? $requestedCategory : null;
  }

  private function resolvedEditorBlockType($publishedBlockTypes, Block $block, mixed $requestedBlockTypeId = null): ?BlockType
  {
    $requestedId = (int) $requestedBlockTypeId;

    if ($requestedId > 0) {
      $requestedBlockType = $publishedBlockTypes->firstWhere('id', $requestedId)
        ?? BlockType::query()->find($requestedId);

      if ($requestedBlockType) {
        return $requestedBlockType;
      }
    }

    $blockTypeId = (int) ($block->block_type_id ?? 0);

    if ($blockTypeId > 0) {
      $resolvedById = $publishedBlockTypes->firstWhere('id', $blockTypeId)
        ?? $block->blockType
        ?? BlockType::query()->find($blockTypeId);

      if ($resolvedById) {
        return $resolvedById;
      }
    }

    $typeSlug = trim((string) $block->typeSlug());

    if ($typeSlug === '') {
      return null;
    }

    return $publishedBlockTypes->firstWhere('slug', $typeSlug)
      ?? BlockType::query()->where('slug', $typeSlug)->first();
  }

  private function descendantIdsFor($blocks, int $blockId)
  {
    $childrenByParent = $blocks->groupBy('parent_id');
    $ids = collect();
    $stack = collect([$blockId]);

    while ($stack->isNotEmpty()) {
      $currentId = $stack->pop();
      $children = $childrenByParent->get($currentId, collect());

      foreach ($children as $child) {
        if ($ids->contains($child->id)) {
          continue;
        }

        $ids->push($child->id);
        $stack->push($child->id);
      }
    }

    return $ids->values();
  }

  private function blockDepth(Block $block): int
  {
    $depth = 0;
    $cursor = $block->parent;

    while ($cursor) {
      $depth++;
      $cursor = $cursor->parent;
    }

    return $depth;
  }

  private function slotBlockRelations(): array
  {
    return [
      'blockType',
      'slotType',
      'media',
      'blockAssets.asset',
      'textTranslations',
      'buttonTranslations',
      'imageTranslations',
      'contactFormTranslations',
    ];
  }

  private function hydrateSlotBlockTree($blocks): void
  {
    $childrenByParent = $blocks
      ->groupBy(fn (Block $block) => (int) ($block->parent_id ?? 0));

    foreach ($blocks as $block) {
      $children = $childrenByParent->get((int) $block->id, collect())
        ->sortBy([['sort_order', 'asc'], ['id', 'asc']])
        ->values();

      $block->setRelation('children', $children);

      foreach ($children as $child) {
        $child->setRelation('parent', $block);
      }
    }
  }

  private function blockTypeNeedsAssetPicker(BlockType $blockType): bool
  {
    return in_array($blockType->slug, [
      'image',
      'card_media',
      'gallery',
      'download',
      'file',
      'video',
      'audio',
      'navbar-brand',
      'sidebar-brand',
      'hero',
      'section',
      'card',
      'cta',
      'content_header',
      'slide',
      'link-list-item',
    ], true);
  }

  private function slotExpandedBlockIds($blocks, ?Block $modalBlock = null)
  {
    $toggleableIds = $blocks->pluck('id');

    $expandedIds = collect(session('slot_block_expanded', []))
      ->map(fn (mixed $value) => (int) $value)
      ->filter(fn (int $value) => $value > 0);

    if ($modalBlock) {
      $ancestorId = $modalBlock->parent_id;

      while ($ancestorId) {
        $expandedIds->push($ancestorId);
        $ancestorId = $blocks->firstWhere('id', $ancestorId)?->parent_id;
      }

      if ($modalBlock->id && $toggleableIds->contains($modalBlock->id)) {
        $expandedIds->push($modalBlock->id);
      }
    }

    return $expandedIds
      ->unique()
      ->values()
      ->intersect($toggleableIds)
      ->values();
  }

  private function pageSlotRouteId(?int $pageId, ?int $slotTypeId): ?int
  {
    if (! $pageId || ! $slotTypeId) {
      return null;
    }

    return PageSlot::query()
      ->where('page_id', $pageId)
      ->where('slot_type_id', $slotTypeId)
      ->value('id');
  }

  private function slotEditorLocale(Page $page): Locale
  {
    $requestedCode = Locale::normalizeCode(request('locale'));
    $siteLocales = $page->availableSiteLocales();

    if ($requestedCode !== null) {
      $requestedLocale = $siteLocales->firstWhere('code', $requestedCode);

      if ($requestedLocale) {
        return $requestedLocale;
      }

      abort(404);
    }

    return $siteLocales->firstWhere('is_default', true)
      ?? Locale::query()->where('is_default', true)->firstOrFail();
  }

  private function slotBlockPreviewFor(Page $page, PageSlot $slot): array
  {
    $blocks = $page->blocks
      ->where('slot_type_id', $slot->slot_type_id)
      ->sortBy('sort_order')
      ->values();

    if ($blocks->isEmpty()) {
      return [
        'items' => collect(),
        'remaining' => 0,
        'is_empty' => true,
      ];
    }

    $visibleItems = $blocks
      ->take(5)
      ->map(fn (Block $block) => $block->slotPreviewLabel())
      ->values();

    return [
      'items' => $visibleItems,
      'remaining' => max($blocks->count() - $visibleItems->count(), 0),
      'is_empty' => false,
    ];
  }

  private function slotSharedSlotOptions(Page $page): Collection
  {
    if (! $this->sharedSlotsSchemaAvailable()) {
      return collect();
    }

    $sharedSlots = $this->authorization->scopeSharedSlotsForUser(SharedSlot::query(), request()->user())
      ->where('site_id', $page->site_id)
      ->where('is_active', true)
      ->orderBy('name')
      ->orderBy('handle')
      ->get();

    return $page->slots
      ->mapWithKeys(fn (PageSlot $slot) => [
        $slot->id => $sharedSlots
          ->filter(fn (SharedSlot $sharedSlot) => $sharedSlot->isCompatibleWithPageSlot($page, $slot->slotSlug()))
          ->values(),
      ]);
  }

  private function sharedSlotsSchemaAvailable(): bool
  {
    return Schema::hasTable('wbcms_shared_slots')
      && Schema::hasTable('wbcms_shared_slot_blocks')
      && Schema::hasColumn('wbcms_page_slots', 'source_type')
      && Schema::hasColumn('wbcms_page_slots', 'shared_slot_id');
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
