<?php

namespace WebBlocks\Cms\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\View\View;
use WebBlocks\Cms\Http\Requests\Admin\PageLayoutRequest;
use WebBlocks\Cms\Models\PageLayout;
use WebBlocks\Cms\Models\SlotType;
use WebBlocks\Cms\Queries\AdminTableSort;
use WebBlocks\Cms\Support\Admin\AdminPagination;
use WebBlocks\Cms\Support\InternalContentApi\NativeManagementResponse as Native;

class PageLayoutController extends Controller
{
  public function index(Request $request): View
  {
    abort_unless($request->user()?->isSuperAdmin(), 403);

    $totalCount = PageLayout::query()->count();
    $pageLayouts = PageLayout::query()
      ->orderBy('sort_order')
      ->orderBy('name')
      ->tap(fn ($query) => AdminTableSort::for('page-layouts')->apply($query))
      ->paginate(AdminPagination::perPage())->withQueryString();

    AdminPagination::redirectOutOfRange($pageLayouts);

    return view('webblocks-cms::admin.page-layouts.index', [
      'pageLayouts' => $pageLayouts,
      'totalCount' => $totalCount,
      'filteredCount' => $pageLayouts->total(),
    ]);
  }

  public function create(Request $request): View
  {
    abort_unless($request->user()?->isSuperAdmin(), 403);

    return view('webblocks-cms::admin.page-layouts.create', [
      'pageLayout' => new PageLayout([
        'is_active' => true,
        'sort_order' => (int) PageLayout::query()->max('sort_order') + 10,
        'body_class' => null,
      ]),
      'slotTypes' => SlotType::query()->where('status', 'published')->orderBy('sort_order')->orderBy('name')->get(),
    ]);
  }

  public function store(PageLayoutRequest $request): RedirectResponse|JsonResponse
  {
    $pageLayout = PageLayout::query()->create($request->validatedData());
    if (Native::active()) {
    return Native::ok(['page_layout' => $pageLayout], 201);
    }

    return redirect()
      ->route('admin.page-layouts.edit', $pageLayout)
      ->with('status', __('webblocks-cms::admin-feedback.layouts.created'));
  }

  public function edit(Request $request, PageLayout $pageLayout): View
  {
    abort_unless($request->user()?->isSuperAdmin(), 403);

    return view('webblocks-cms::admin.page-layouts.edit', [
      'pageLayout' => $pageLayout->load(['layoutSlots.slotType']),
      'slotTypes' => SlotType::query()->where('status', 'published')->orderBy('sort_order')->orderBy('name')->get(),
    ]);
  }

  public function update(PageLayoutRequest $request, PageLayout $pageLayout): RedirectResponse|JsonResponse
  {
    $pageLayout->update($request->validatedData());
    if (Native::active()) {
    return Native::ok(['page_layout' => $pageLayout->fresh()->load('layoutSlots.slotType')]);
    }

    return redirect()
      ->route('admin.page-layouts.edit', $pageLayout)
      ->with('status', __('webblocks-cms::admin-feedback.layouts.updated'));
  }
}
