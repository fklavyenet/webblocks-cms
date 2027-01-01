<?php

namespace WebBlocks\Cms\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;
use Throwable;
use WebBlocks\Cms\Actions\Applications\ManageApplicationRelease;
use WebBlocks\Cms\Http\Requests\Admin\ApplicationCatalogRequest;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Queries\ApplicationReleases;
use WebBlocks\Cms\Support\Plugins\Catalog\PrivateCatalogException;
use WebBlocks\Cms\Support\Translations\AdminLocaleResolver;
use WebBlocks\Cms\Support\Translations\CmsTranslator;

final class ApplicationCatalogController
{
  public function index(ApplicationCatalogRequest $request, ApplicationReleases $releases, ?Site $site = null): View|JsonResponse
  {
    $site ??= Site::orderBy('id')->first();
    $data = $site ? $releases->listing($site) : ['applications' => [], 'catalog_error' => 'single_site', 'single_site' => false];
    if ($request->routeIs('internal-content-api.*')) {
      return response()->json(['ok' => true, ...$data, 'warnings' => [], 'errors' => []]);
    }

    $page = LengthAwarePaginator::resolveCurrentPage();
    $items = collect($data['applications']);
    $paginator = new LengthAwarePaginator($items->forPage($page, 20), $items->count(), 20, $page, ['path' => $request->url()]);

    return view('webblocks-cms::admin.embedded-applications.catalog', compact('site', 'data', 'paginator'));
  }

  public function store(ApplicationCatalogRequest $request, Site $site, ManageApplicationRelease $action): JsonResponse|RedirectResponse
  {
    $api = $request->routeIs('internal-content-api.*');
    $text = fn ($key) => app(CmsTranslator::class)->get('application-catalog.'.$key, app(AdminLocaleResolver::class)->locale());
    try {
      $result = $action->execute($site, $request->validated(), $api ? $request->attributes->get('cms_api_token')->created_by_user_id : $request->user()->getKey());
    } catch (Throwable $e) {
      $code = $e instanceof PrivateCatalogException ? $e->reason : 'unavailable';
      $message = $text($code);

      return $api ? response()->json(['ok' => false, 'code' => $code, 'errors' => [['path' => 'application_catalog', 'message' => $message]], 'warnings' => []], 422)
        : back()->withErrors(['application_catalog' => $message]);
    }

    return $api ? response()->json(['ok' => true, 'release' => $result, 'warnings' => [], 'errors' => []])
      : back()->with('status', $text($result['operation'].'_success'));
  }
}
