<?php

namespace WebBlocks\Cms\Http\Controllers\InternalContentApi;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use WebBlocks\Cms\Actions\Pages\WritePageAsset;
use WebBlocks\Cms\Http\Requests\InternalContentApi\PageAssetWriteRequest;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\PageAsset;
use WebBlocks\Cms\Support\Pages\PageAssetPathValidator;

class InternalPageAssetController extends Controller
{
  public function __construct(
    private readonly PageAssetPathValidator $pathValidator,
  ) {}

  public function index(Page $page): JsonResponse
  {
    $assets = $page->pageAssets()
      ->orderBy('type')
      ->orderBy('sort_order')
      ->orderBy('id')
      ->get()
      ->map(fn (PageAsset $asset): array => $this->present($asset))
      ->values();

    return $this->ok(['page_assets' => $assets]);
  }

  public function store(PageAssetWriteRequest $request, Page $page, string $type): JsonResponse
  {
    $normalizedType = $this->pathValidator->normalizeType($type);

    if (! in_array($normalizedType, PageAsset::allowedTypes(), true)) {
      return $this->validationError([
        ['path' => 'type', 'message' => 'Asset type must be css or js.'],
      ]);
    }

    $path = $request->input('path');
    $message = $this->pathValidator->validate($normalizedType, $path);

    if ($message !== null) {
      return $this->validationError([['path' => 'path', 'message' => $message]]);
    }

    $asset = app(WritePageAsset::class)->save($page, $normalizedType, $request->validated(), null, source: 'internal-content-api');

    return response()->json([
      'ok' => true,
      'page_asset' => $this->present($asset),
      'writes' => [['type' => 'page_asset', 'id' => $asset->id]],
      'warnings' => [],
      'errors' => [],
    ], 201);
  }

  public function update(PageAssetWriteRequest $request, Page $page, PageAsset $pageAsset): JsonResponse
  {
    if ($pageAsset->page_id !== $page->id) {
      return $this->validationError([
        ['path' => 'page_asset', 'message' => 'The page asset does not belong to this page.'],
      ]);
    }

    // The stored type is immutable here: changing css <-> js would also change
    // the required extension and load position, so callers delete and re-add.
    $type = $pageAsset->type;
    $path = $request->has('path') ? $request->input('path') : $pageAsset->path;
    $message = $this->pathValidator->validate($type, $path);

    if ($message !== null) {
      return $this->validationError([['path' => 'path', 'message' => $message]]);
    }

    app(WritePageAsset::class)->save($page, $type, $request->validated(), $pageAsset, source: 'internal-content-api', partial: true);

    return $this->ok(['page_asset' => $this->present($pageAsset->fresh())]);
  }

  public function destroy(Page $page, PageAsset $pageAsset): JsonResponse
  {
    if ($pageAsset->page_id !== $page->id) {
      return $this->validationError([
        ['path' => 'page_asset', 'message' => 'The page asset does not belong to this page.'],
      ]);
    }

    app(WritePageAsset::class)->delete($page, $pageAsset, source: 'internal-content-api');

    return $this->ok(['message' => 'Deleted']);
  }

  private function present(PageAsset $asset): array
  {
    return [
      'id' => $asset->id,
      'type' => $asset->type,
      'path' => $asset->path,
      'load_position' => $asset->load_position,
      'is_defer' => (bool) $asset->is_defer,
      'is_async' => (bool) $asset->is_async,
      'is_module' => (bool) $asset->is_module,
      'is_enabled' => (bool) $asset->is_enabled,
      'sort_order' => (int) $asset->sort_order,
    ];
  }

  private function ok(array $data): JsonResponse
  {
    return response()->json([
      'ok' => true,
      ...$data,
      'warnings' => [],
      'errors' => [],
    ]);
  }

  private function validationError(array $errors): JsonResponse
  {
    return response()->json([
      'ok' => false,
      'code' => 'invalid_page_asset',
      'message' => 'The page asset request could not be validated.',
      'warnings' => [],
      'errors' => $errors,
    ], 422);
  }
}
