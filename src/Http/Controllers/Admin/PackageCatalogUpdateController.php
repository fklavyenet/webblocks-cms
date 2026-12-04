<?php

namespace WebBlocks\Cms\Http\Controllers\Admin;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use WebBlocks\Cms\Actions\Extensions\UpdateInstalledCatalogPackage;
use WebBlocks\Cms\Http\Requests\Admin\UpdateCatalogPackageRequest;
use WebBlocks\Cms\Queries\ExtensionListSearch;
use WebBlocks\Cms\Support\Extensions\PackageCatalogUpdates;

final class PackageCatalogUpdateController
{
  public function check(Request $request, string $packageType, PackageCatalogUpdates $updates): RedirectResponse
  {
    return $this->back($request, $packageType)->with('package_catalog_check_result', $updates->checkNow($packageType));
  }

  public function update(UpdateCatalogPackageRequest $request, string $packageType, UpdateInstalledCatalogPackage $action): RedirectResponse
  {
    try {
      $action->execute($packageType, $request->validated('identifier'), $request->validated('version'), $request->validated('checksum'));
    } catch (ValidationException $exception) {
      return $this->back($request, $packageType)->withErrors($exception->errors());
    }

    return $this->back($request, $packageType)->with('package_catalog_updated', true);
  }

  private function back(Request $request, string $type): RedirectResponse
  {
    $search = ExtensionListSearch::term($request->input('search', $request->query('search')));

    return redirect()->route($type === 'theme' ? 'admin.system.themes.index' : 'admin.system.panel-languages.index', $search === '' ? [] : ['search' => $search]);
  }
}
