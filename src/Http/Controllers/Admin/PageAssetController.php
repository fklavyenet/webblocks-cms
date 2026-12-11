<?php

namespace WebBlocks\Cms\Http\Controllers\Admin;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use WebBlocks\Cms\Actions\Pages\WritePageAsset;
use WebBlocks\Cms\Http\Requests\Admin\PageAssetRequest;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\PageAsset;
use WebBlocks\Cms\Support\Pages\PageWorkflowManager;
use WebBlocks\Cms\Support\Users\AdminAuthorization;

class PageAssetController extends Controller
{
  public function __construct(
    private readonly AdminAuthorization $authorization,
    private readonly PageWorkflowManager $workflowManager,
  ) {}

  public function store(PageAssetRequest $request, Page $page, string $type): RedirectResponse
  {
    $this->guardMutation($request, $page);

    app(WritePageAsset::class)->save($page, $request->assetType(), $request->input(), null, $request->user());

    return redirect()
      ->to($request->input('_page_asset_close_url', route('admin.pages.edit', ['page' => $page, 'tab' => 'page-assets'])))
      ->with('status', __('webblocks-cms::admin-feedback.page_assets.added', ['type' => strtoupper($request->assetType())]));
  }

  public function update(PageAssetRequest $request, Page $page, PageAsset $pageAsset): RedirectResponse
  {
    $this->guardMutation($request, $page, $pageAsset);

    app(WritePageAsset::class)->save($page, $request->assetType(), $request->input(), $pageAsset, $request->user());

    return redirect()
      ->to($request->input('_page_asset_close_url', route('admin.pages.edit', ['page' => $page, 'tab' => 'page-assets'])))
      ->with('status', __('webblocks-cms::admin-feedback.page_assets.updated', ['type' => strtoupper($pageAsset->type)]));
  }

  public function destroy(Request $request, Page $page, PageAsset $pageAsset): RedirectResponse
  {
    $this->guardMutation($request, $page, $pageAsset);

    app(WritePageAsset::class)->delete($page, $pageAsset, $request->user());

    return redirect()
      ->to((string) ($request->input('_page_asset_close_url') ?: route('admin.pages.edit', ['page' => $page, 'tab' => 'page-assets'])))
      ->with('status', __('webblocks-cms::admin-feedback.page_assets.deleted', ['type' => strtoupper($pageAsset->type)]));
  }

  private function guardMutation(Request $request, Page $page, ?PageAsset $pageAsset = null): void
  {
    $this->authorization->abortUnlessSiteAccess($request->user(), $page);
    abort_unless($request->user()?->isSuperAdmin(), 403);
    abort_unless($this->workflowManager->canEditContent($request->user(), $page), 403);

    if ($pageAsset !== null) {
      abort_unless($pageAsset->page_id === $page->id, 404);
    }
  }
}
