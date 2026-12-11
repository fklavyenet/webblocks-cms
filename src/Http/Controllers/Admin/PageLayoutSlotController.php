<?php

namespace WebBlocks\Cms\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use WebBlocks\Cms\Http\Requests\Admin\PageLayoutSlotRequest;
use WebBlocks\Cms\Models\PageLayout;
use WebBlocks\Cms\Models\PageLayoutSlot;
use WebBlocks\Cms\Models\SlotType;
use WebBlocks\Cms\Support\InternalContentApi\NativeManagementResponse as Native;
use WebBlocks\Cms\Support\Pages\PageLayoutCatalog;

class PageLayoutSlotController extends Controller
{
  public function create(Request $request, PageLayout $pageLayout): View
  {
    abort_unless($request->user()?->isSuperAdmin(), 403);

    return view('webblocks-cms::admin.page-layout-slots.create', [
      'pageLayout' => $pageLayout,
      'pageLayoutSlot' => new PageLayoutSlot([
        'is_active' => true,
        'html_element' => 'div',
        'sort_order' => (int) $pageLayout->layoutSlots()->max('sort_order') + 10,
      ]),
      'slotTypes' => SlotType::query()->where('status', 'published')->whereNotIn('slug', PageLayoutCatalog::unavailableSlots($pageLayout->handle))->orderBy('sort_order')->orderBy('name')->get(),
    ]);
  }

  public function store(PageLayoutSlotRequest $request, PageLayout $pageLayout): RedirectResponse|JsonResponse
  {
    $slot = DB::transaction(fn () => $pageLayout->layoutSlots()->create($request->validatedData()));
    if (Native::active()) {
    return Native::ok(['slot' => $slot], 201);
    }

    return redirect()
      ->route('admin.page-layouts.edit', $pageLayout)
      ->with('status', __('webblocks-cms::admin-feedback.layout_slots.created'));
  }

  public function edit(Request $request, PageLayout $pageLayout, PageLayoutSlot $pageLayoutSlot): View
  {
    abort_unless($request->user()?->isSuperAdmin(), 403);
    abort_unless($pageLayoutSlot->page_layout_id === $pageLayout->id, 404);

    return view('webblocks-cms::admin.page-layout-slots.edit', [
      'pageLayout' => $pageLayout,
      'pageLayoutSlot' => $pageLayoutSlot,
      'slotTypes' => SlotType::query()->where('status', 'published')->whereNotIn('slug', PageLayoutCatalog::unavailableSlots($pageLayout->handle))->orderBy('sort_order')->orderBy('name')->get(),
    ]);
  }

  public function update(PageLayoutSlotRequest $request, PageLayout $pageLayout, PageLayoutSlot $pageLayoutSlot): RedirectResponse|JsonResponse
  {
    abort_unless($pageLayoutSlot->page_layout_id === $pageLayout->id, 404);

    DB::transaction(function () use ($request, $pageLayoutSlot): void {
      $pageLayoutSlot->update($request->validatedData());
    });
    if (Native::active()) {
    return Native::ok(['slot' => $pageLayoutSlot->fresh()]);
    }

    return redirect()
      ->route('admin.page-layouts.edit', $pageLayout)
      ->with('status', __('webblocks-cms::admin-feedback.layout_slots.updated'));
  }

  public function destroy(Request $request, PageLayout $pageLayout, PageLayoutSlot $pageLayoutSlot): RedirectResponse|JsonResponse
  {
    abort_unless($request->user()?->isSuperAdmin(), 403);
    abort_unless($pageLayoutSlot->page_layout_id === $pageLayout->id, 404);

    if ($pageLayoutSlot->is_system || $pageLayoutSlot->is_required) {
      if (Native::active()) {
      return Native::error('layout_slot_delete_blocked');
      }

      return redirect()
        ->route('admin.page-layouts.edit', $pageLayout)
        ->withErrors(['page_layout_slot' => __('webblocks-cms::admin-feedback.layout_slots.delete_blocked')]);
    }

    $pageLayoutSlot->delete();
    if (Native::active()) {
    return Native::ok(['deleted' => true]);
    }

    return redirect()
      ->route('admin.page-layouts.edit', $pageLayout)
      ->with('status', __('webblocks-cms::admin-feedback.layout_slots.deleted'));
  }
}
