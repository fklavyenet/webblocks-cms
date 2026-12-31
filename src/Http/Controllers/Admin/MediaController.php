<?php

namespace WebBlocks\Cms\Http\Controllers\Admin;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use WebBlocks\Cms\Actions\Media\CreateMediaFolder;
use WebBlocks\Cms\Http\Requests\Admin\BulkDeleteMediaRequest;
use WebBlocks\Cms\Http\Requests\Admin\MediaFolderRequest;
use WebBlocks\Cms\Http\Requests\Admin\MediaRemoteFetchRequest;
use WebBlocks\Cms\Http\Requests\Admin\MediaUpdateRequest;
use WebBlocks\Cms\Http\Requests\Admin\MediaUploadRequest;
use WebBlocks\Cms\Http\Requests\Admin\PrepareBrandMediaRequest;
use WebBlocks\Cms\Models\Media;
use WebBlocks\Cms\Models\MediaFolder;
use WebBlocks\Cms\Queries\AdminTableSort;
use WebBlocks\Cms\Support\Admin\AdminPagination;
use WebBlocks\Cms\Support\ListingViews\ListingViewState;
use WebBlocks\Cms\Support\Media\BrandMedia;
use WebBlocks\Cms\Support\Media\MediaBulkDeleter;
use WebBlocks\Cms\Support\Media\MediaDeleter;
use WebBlocks\Cms\Support\Media\MediaIndexState;
use WebBlocks\Cms\Support\Media\MediaInUseException;
use WebBlocks\Cms\Support\Media\MediaSearchMode;
use WebBlocks\Cms\Support\Media\MediaTransformService;
use WebBlocks\Cms\Support\Media\MediaUploader;
use WebBlocks\Cms\Support\Media\MediaUsageFilter;
use WebBlocks\Cms\Support\Media\MediaUsageResolver;
use WebBlocks\Cms\Support\Media\RemoteMediaFetcher;
use WebBlocks\Cms\Support\Users\AdminAuthorization;
use WebBlocks\Cms\WebBlocksCmsServiceProvider;

class MediaController extends Controller
{
  /**
     * @var array<int, string>
     */
  private const ALLOWED_SORTS = [
    'created_at',
    'updated_at',
    'title',
    'filename',
    'kind',
    'folder',
    'usage',
  ];

  public function __construct(
    private readonly MediaUsageFilter $mediaUsageFilter,
    private readonly MediaUsageResolver $mediaUsageResolver,
    private readonly MediaIndexState $mediaIndexState,
    private readonly AdminAuthorization $authorization,
    private readonly MediaDeleter $mediaDeleter,
    private readonly MediaBulkDeleter $mediaBulkDeleter,
    private readonly MediaUploader $mediaUploader,
    private readonly RemoteMediaFetcher $remoteMediaFetcher,
    private readonly MediaTransformService $mediaTransformService,
  ) {}

  public function index(): View
  {
    $listingState = app(ListingViewState::class);
    $listingColumns = $listingState->columns(request(), 'media');
    $user = request()->user();
    $selectedFolderId = request()->integer('folder_id') ?: null;
    $search = trim((string) request('search'));
    $searchMode = MediaSearchMode::fromInput(request()->query('search_mode')) ?? MediaSearchMode::Literal;
    $kind = request()->string('kind')->toString();
    $usage = request()->string('usage')->toString();
    $tableSort = AdminTableSort::for('media');
    $sort = $tableSort->key;
    $direction = $tableSort->direction;
    $view = request()->string('view')->toString() === 'grid' ? 'grid' : 'list';
    $openModal = old('_media_modal', request()->string('modal')->toString() ?: null);
    $previewMediaId = request()->integer('preview') ?: null;
    $usageMediaId = request()->integer('usage_media') ?: request()->integer('usage_asset') ?: null;

    if (! in_array($kind, [Media::KIND_IMAGE, Media::KIND_VIDEO, Media::KIND_DOCUMENT, Media::KIND_OTHER], true)) {
      $kind = '';
    }

    if (! in_array($usage, ['used', 'unused'], true)) {
      $usage = '';
    }

    if (! in_array($sort, self::ALLOWED_SORTS, true)) {
      $sort = 'updated_at';
    }

    $listingView = $listingState->context(request(), 'media', ['folder_id' => $selectedFolderId ? (string) $selectedFolderId : '', 'search' => $search, 'search_mode' => $searchMode->value, 'kind' => $kind, 'usage' => $usage, 'sort' => $sort, 'direction' => $direction, 'view' => $view], $listingColumns);

    $totalMediaCount = $this->authorization->scopeMediaForUser(Media::query(), $user)->count();

    $mediaPaginator = $this->mediaListingQuery($user, $selectedFolderId, $search, $searchMode, $kind, $usage, $sort, $direction)
      ->when($listingView['blocked'], fn ($query) => $query->whereRaw('1 = 0'))
      ->paginate(AdminPagination::perPage())
      ->withQueryString();

    AdminPagination::redirectOutOfRange($mediaPaginator);

    $resolvedUsages = $this->mediaUsageResolver->resolveMany($mediaPaginator->getCollection(), $user);
    $mediaPaginator->getCollection()->transform(function (Media $media) use ($resolvedUsages) {
      $usages = $resolvedUsages->get($media->id, collect());
      $media->setRelation('resolvedUsages', $usages);
      $media->setAttribute('resolved_usage_count', $usages->count());

      return $media;
    });

    $media = $mediaPaginator;
    $previewMedia = $previewMediaId
      ? ($media->getCollection()->firstWhere('id', $previewMediaId) ?: $this->authorization->scopeMediaForUser(Media::query(), request()->user())->with(['folder', 'uploader'])->find($previewMediaId))
      : null;
    $usageMedia = $usageMediaId
      ? ($media->getCollection()->firstWhere('id', $usageMediaId) ?: $this->authorization->scopeMediaForUser(Media::query(), request()->user())->with(['folder', 'uploader'])->find($usageMediaId))
      : null;

    if ($previewMedia instanceof Media && ! $previewMedia->relationLoaded('resolvedUsages')) {
      $previewMedia->setRelation('resolvedUsages', $this->mediaUsageResolver->resolve($previewMedia, $user));
    }

    if ($usageMedia instanceof Media && ! $usageMedia->relationLoaded('resolvedUsages')) {
      $usageMedia->setRelation('resolvedUsages', $this->mediaUsageResolver->resolve($usageMedia, request()->user()));
    }

    return view(WebBlocksCmsServiceProvider::VIEW_NAMESPACE.'::admin.media.index', [
      'listingView' => $listingView,
      'listingColumns' => $listingColumns,
      'folders' => $this->folderOptions(),
      'assets' => $media,
      'media' => $media,
      'selectedFolderId' => $selectedFolderId,
      'search' => $search,
      'searchMode' => $searchMode,
      'kind' => $kind,
      'usage' => $usage,
      'sort' => $sort,
      'direction' => $direction,
      'viewMode' => $view,
      'totalMediaCount' => $totalMediaCount,
      'filteredMediaCount' => $media->total(),
      'previewAsset' => $previewMedia,
      'previewMedia' => $previewMedia,
      'usageAsset' => $usageMedia,
      'usageMedia' => $usageMedia,
      'openModal' => in_array($openModal, ['upload-asset', 'fetch-media', 'new-folder'], true) ? $openModal : null,
    ]);
  }

  public function show(Media $media): RedirectResponse
  {
    $this->authorization->abortUnlessMediaAccess(request()->user(), $media);

    return redirect()->route('admin.media.edit', array_filter([
      'media' => $media,
      'return_url' => $this->mediaIndexState->safeReturnUrlFromRequest(request()),
    ]));
  }

  public function edit(Media $media): View
  {
    $this->authorization->abortUnlessMediaAccess(request()->user(), $media);

    $usages = $this->mediaUsageResolver->resolve($media, request()->user());

    return view(WebBlocksCmsServiceProvider::VIEW_NAMESPACE.'::admin.media.edit', [
      'asset' => $media->load('folder'),
      'media' => $media->load('folder'),
      'folders' => $this->folderOptions(),
      'usages' => $usages,
      'mediaReturnUrl' => $this->mediaIndexState->returnUrl(request()),
      'showDeleteModal' => request()->string('modal')->toString() === 'delete-media',
      'showFileDetailsModal' => request()->string('modal')->toString() === 'file-details',
      'transformVariants' => $media->isImage() ? $this->mediaTransformService->variants($media) : [],
      'focalPointReady' => Schema::hasColumns($media->getTable(), ['focal_point_x', 'focal_point_y']),
    ]);
  }

  public function update(MediaUpdateRequest $request, Media $media): RedirectResponse
  {
    $this->authorization->abortUnlessMediaAccess($request->user(), $media);
    $data = $request->validated();

    if (! Schema::hasColumns($media->getTable(), ['focal_point_x', 'focal_point_y'])) {
      unset($data['focal_point_x'], $data['focal_point_y']);
    }

    $focalPointChanged = collect(['focal_point_x', 'focal_point_y'])
      ->contains(fn (string $field) => array_key_exists($field, $data) && (string) $media->{$field} !== (string) $data[$field]);

    if ($focalPointChanged) {
      $this->mediaTransformService->clear($media);
    }

    $media->update($data);

    return redirect()
      ->to($request->safeReturnUrl() ?: route('admin.media.index'))
      ->with('status', __('webblocks-cms::admin-feedback.media.updated'));
  }

  public function regenerateTransforms(Media $media): RedirectResponse
  {
    $this->authorization->abortUnlessMediaAccess(request()->user(), $media);

    if (! $media->isImage()) {
      return redirect()->route('admin.media.edit', $media)->withErrors(['asset' => __('webblocks-cms::admin-feedback.media.variants_images_only')]);
    }

    $counts = $this->mediaTransformService->regenerate($media);
    $successful = $counts['generated'] + $counts['reused'] + $counts['skipped'];

    if ($successful === 0) {
      return redirect()
        ->route('admin.media.edit', ['media' => $media, 'return_url' => $this->mediaIndexState->safeReturnUrlFromRequest(request())])
        ->withErrors(['asset' => __('webblocks-cms::admin-feedback.media.variants_failed')]);
    }

    return redirect()
      ->route('admin.media.edit', ['media' => $media, 'return_url' => $this->mediaIndexState->safeReturnUrlFromRequest(request())])
      ->with('status', __('webblocks-cms::admin-feedback.media.variants_created'));
  }

  public function destroy(Media $media): RedirectResponse
  {
    $this->authorization->abortUnlessMediaAccess(request()->user(), $media);
    $returnUrl = $this->mediaIndexState->safeReturnUrlFromRequest(request());

    try {
      $this->mediaDeleter->delete($media);
    } catch (MediaInUseException $exception) {
      return redirect()
        ->route('admin.media.edit', array_filter([
          'media' => $media,
          'return_url' => $returnUrl,
        ]))
        ->withErrors(['asset' => __('webblocks-cms::admin-feedback.media.in_use', ['usage' => $exception->summary()])]);
    }

    return redirect()
      ->to($returnUrl ?: route('admin.media.index'))
      ->with('status', __('webblocks-cms::admin-feedback.media.deleted'));
  }

  public function bulkDestroy(BulkDeleteMediaRequest $request): RedirectResponse
  {
    $result = $this->mediaBulkDeleter->deleteSelected($request->user(), $request->validated('media_ids'));
    $returnUrl = $this->mediaIndexState->safeReturnUrlFromRequest($request);

    $redirect = redirect()
      ->to($returnUrl ?: route('admin.media.index'))
      ->with($result->deletedCount() > 0 ? 'status' : 'bulk_status', $result->message());

    if ($result->hasFailures()) {
      $redirect->withErrors(['media' => implode(' ', $result->failureMessages())]);
    }

    return $redirect;
  }

  public function prepareBranding(PrepareBrandMediaRequest $request, Media $media): JsonResponse
  {
    $this->authorization->abortUnlessMediaAccess($request->user(), $media);
    $data = $request->validated();
    try {
      return response()->json(['preparation' => app(BrandMedia::class)->prepare($media, $data['purpose'])]);
    } catch (\Throwable) {
      return response()->json(['code' => 'brand_media_unavailable', 'message' => __('webblocks-cms::brand-media.failed')], 422);
    }
  }

  public function store(MediaUploadRequest $request): RedirectResponse|JsonResponse
  {
    $media = $this->mediaUploader->upload($request->file('file'), $request->validated(), $request->user()?->id);

    if ($request->expectsJson()) {
      if ($request->input('_media_modal') === 'upload-asset') {
        $request->session()->flash('status', __('webblocks-cms::admin-feedback.media.uploaded'));
      }

      return response()->json(['uploaded' => true, 'media' => $media->pickerPayload()], 201);
    }

    return redirect()
      ->route('admin.media.index', array_filter(['folder_id' => $request->validated('folder_id')]))
      ->with('status', __('webblocks-cms::admin-feedback.media.uploaded'));
  }

  public function fetchRemote(MediaRemoteFetchRequest $request): RedirectResponse
  {
    try {
      $this->remoteMediaFetcher->fetch((string) $request->validated('source_url'), $request->validated(), $request->user()?->id);
    } catch (ConnectionException|\RuntimeException $exception) {
      return redirect()
        ->route('admin.media.index', array_filter([
          'folder_id' => $request->validated('folder_id'),
          'modal' => 'fetch-media',
        ]))
        ->withInput()
        ->withErrors(['source_url' => $exception instanceof ConnectionException
          ? __('webblocks-cms::admin-feedback.panel_validation.remote_connection_failed')
          : $exception->getMessage()]);
    }

    return redirect()
      ->route('admin.media.index', array_filter(['folder_id' => $request->validated('folder_id')]))
      ->with('status', __('webblocks-cms::admin-feedback.media.fetched'));
  }

  public function storeFolder(MediaFolderRequest $request): RedirectResponse
  {
    $data = $request->validated();
    $folder = app(CreateMediaFolder::class)->execute($data['name'], $data['slug'] ?? null, $data['parent_id'] ?? null);
    if (! $folder->wasRecentlyCreated) {
      return back()
        ->withInput()
        ->withErrors(['name' => __('webblocks-cms::admin.media_index.folder_name_exists')]);
    }

    return redirect()
      ->route('admin.media.index', ['folder_id' => $folder->id])
      ->with('status', __('webblocks-cms::admin-feedback.media.folder_created'));
  }

  private function folderOptions()
  {
    return MediaFolder::query()
      ->withCount('assets')
      ->with('parent')
      ->orderBy('name')
      ->get();
  }

  private function mediaListingQuery($user, ?int $folderId, string $search, MediaSearchMode $searchMode, string $kind, string $usage, string $sort, string $direction)
  {
    $query = $this->authorization->scopeMediaForUser(Media::query(), $user)
      ->with(['folder', 'uploader'])
      ->when($folderId, fn ($query) => $query->where('folder_id', $folderId))
      ->when($kind, fn ($query) => $query->where('kind', $kind))
      ->tap(fn ($query) => $this->mediaUsageFilter->apply($query, $usage))
      ->when($search, fn ($query) => $query->matchingText(
        $search, ['filename', 'original_name', 'title', 'alt_text', 'caption'], literal: $searchMode === MediaSearchMode::Literal,
      ));

    return $this->applySorting($query, $sort, $direction);
  }

  private function applySorting(Builder $query, string $sort, string $direction): Builder
  {
    $mediaTable = (new Media)->getTable();
    $folderTable = (new MediaFolder)->getTable();

    return match ($sort) {
      'created_at', 'updated_at', 'filename', 'kind' => $query
        ->orderBy($mediaTable.'.'.$sort, $direction)
        ->orderByDesc($mediaTable.'.updated_at')
        ->orderByDesc($mediaTable.'.id'),
      'title' => $query
        ->orderByRaw('case when '.$mediaTable.'.title is null or trim('.$mediaTable.'.title) = ? then 1 else 0 end asc', [''])
        ->orderBy($mediaTable.'.title', $direction)
        ->orderBy($mediaTable.'.filename', $direction)
        ->orderByDesc($mediaTable.'.id'),
      'folder' => $query
        ->leftJoin($folderTable, $folderTable.'.id', '=', $mediaTable.'.folder_id')
        ->select($mediaTable.'.*')
        ->orderByRaw('case when '.$folderTable.'.name is null or trim('.$folderTable.'.name) = ? then 1 else 0 end asc', [''])
        ->orderBy($folderTable.'.name', $direction)
        ->orderByRaw('case when '.$mediaTable.'.title is null or trim('.$mediaTable.'.title) = ? then 1 else 0 end asc', [''])
        ->orderBy($mediaTable.'.title', $direction)
        ->orderBy($mediaTable.'.filename', $direction)
        ->orderByDesc($mediaTable.'.id'),
      'usage' => $query
        ->withCount([
          'blocks as direct_usage_count',
          'blockMedia as related_media_usage_count',
          'sitesUsingAsFavicon as favicon_usage_count',
          'sitesUsingAsDarkFavicon as dark_favicon_usage_count',
          'sitesUsingAsSocialImage as social_image_usage_count',
          'pageTranslationsUsingAsOgImage as seo_usage_count',
        ])
        ->orderByRaw('(direct_usage_count + related_media_usage_count + favicon_usage_count + dark_favicon_usage_count + social_image_usage_count + seo_usage_count) '.$direction)
        ->orderByRaw('case when '.$mediaTable.'.title is null or trim('.$mediaTable.'.title) = ? then 1 else 0 end asc', [''])
        ->orderBy($mediaTable.'.title', $direction)
        ->orderBy($mediaTable.'.filename', $direction)
        ->orderByDesc($mediaTable.'.id'),
      default => $query
        ->orderBy($mediaTable.'.updated_at', 'desc')
        ->orderByDesc($mediaTable.'.id'),
    };
  }
}
