<?php

namespace WebBlocks\Cms\Queries;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Models\SystemPage;
use WebBlocks\Cms\Support\Access\CmsAuthorization;
use WebBlocks\Cms\Support\Pages\PageWorkflowManager;
use WebBlocks\Cms\Support\SystemPages\SystemPageRegistry;

final class SystemPageIndexQuery
{
  public function forRequest(Request $request): array
  {
    $acl = app(CmsAuthorization::class);
    $sites = Site::query()->whereIn('id', $acl->siteIds($request->user(), 'cms.pages.read'))
      ->primaryFirst()->orderBy('name')->get();
    $selected = $request->query('site', $request->session()->get('admin.system-pages.site', $request->session()->get('admin.pages.site')));
    $activeSite = $sites->firstWhere('id', $selected) ?? $sites->first();
    $bindings = $activeSite && Schema::hasTable('wbcms_system_pages')
      ? SystemPage::query()->with('page')->where('site_id', $activeSite->id)->get()->keyBy('key')
      : collect();

    return [
      'sites' => $sites,
      'activeSite' => $activeSite,
      'canCreatePage' => $activeSite && $acl->allows($request->user(), 'cms.pages.create', $activeSite->id),
      'systemPageDefinitions' => app(SystemPageRegistry::class)->all(),
      'systemPageBindings' => $bindings,
      'editableSystemPageKeys' => $bindings->filter(fn (SystemPage $binding) => $binding->page
        && app(PageWorkflowManager::class)->canEditContent($request->user(), $binding->page))->keys()->all(),
    ];
  }
}
