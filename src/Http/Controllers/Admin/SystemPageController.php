<?php

namespace WebBlocks\Cms\Http\Controllers\Admin;

use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use WebBlocks\Cms\Actions\SystemPages\PrepareSystemPage;
use WebBlocks\Cms\Http\Requests\Admin\SystemPageIndexRequest;
use WebBlocks\Cms\Http\Requests\Admin\SystemPageRequest;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Queries\SystemPageIndexQuery;
use WebBlocks\Cms\Support\SystemPages\SystemPageRegistry;

final class SystemPageController
{
  public function index(SystemPageIndexRequest $request, SystemPageIndexQuery $query): View
  {
    $context = $query->forRequest($request);
    $request->session()->put('admin.system-pages.site', $context['activeSite']?->id);

    return view('webblocks-cms::admin.system-pages.index', $context);
  }

  public function store(SystemPageRequest $request, PrepareSystemPage $prepare, SystemPageRegistry $registry): RedirectResponse
  {
    $page = $prepare->execute(Site::findOrFail($request->validated('site_id')), $registry->find($request->validated('key')), $request->user());

    return redirect()->route('admin.pages.edit', ['page' => $page, 'return_url' => route('admin.system-pages.index', ['site' => $page->site_id])])->with('status', __('webblocks-cms::system_pages.prepared'));
  }
}
