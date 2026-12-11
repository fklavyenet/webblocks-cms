<?php

namespace WebBlocks\Cms\Http\Controllers\Admin;

use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use WebBlocks\Cms\Actions\Extensions\InstallCatalogExtension;
use WebBlocks\Cms\Http\Requests\Admin\InstallCatalogLanguageRequest;
use WebBlocks\Cms\Support\Extensions\CatalogPackageSelection;
use WebBlocks\Cms\Support\Extensions\ExtensionOperation;
use WebBlocks\Cms\Support\Translations\LanguagePackCatalog;
use WebBlocks\Cms\Support\Translations\NativeLanguagePacks;
use WebBlocks\Cms\Support\WebBlocks;

final class LanguagePackCatalogController
{
  public function __construct(
    private readonly LanguagePackCatalog $catalog,
    private readonly NativeLanguagePacks $native,
  ) {}

  public function index(): View
  {
    abort_unless($this->catalog->enabled(), 404);

    $catalogError = null;
    try {
      $releases = $this->catalog->browse();
    } catch (ValidationException $exception) {
      $releases = [];
      $catalogError = $exception->getMessage();
    }

    $installed = $this->native->installed();
    $rows = [];
    foreach ($releases as $code => $release) {
      $current = $installed->get($code);
      $state = match (true) {
        $release['compatibility']['status'] !== 'compatible' => 'translation_update_required',
        $current === null => 'install',
        $current->release_version !== '' && version_compare($release['version'], $current->release_version, '>') => 'update',
        hash_equals($current->checksum, $release['sha256']) => 'installed',
        $current->release_version === '' => 'update',
        default => 'installed',
      };
      $rows[] = ['state' => $state, 'installed' => $current !== null] + $release;
    }

    return view('webblocks-cms::admin.system.panel-languages.extensions', [
      'releases' => $rows,
      'catalogError' => $catalogError,
      'cmsVersion' => WebBlocks::VERSION,
    ]);
  }

  public function store(InstallCatalogLanguageRequest $request, InstallCatalogExtension $installer): RedirectResponse
  {
    abort_unless($this->catalog->enabled(), 404);

    $data = $request->validated();
    $operation = new ExtensionOperation('language_pack', 'install', 'download');
    $operation->identify($data['code'], $data['version']);
    $operation->targetCms(WebBlocks::VERSION);
    try {
      $operation->validate(fn () => $installer->execute('language_pack', $data['code'], $data['version'], $data['checksum'], $operation, CatalogPackageSelection::Catalog));
    } catch (ValidationException $exception) {
      return redirect()->route('admin.system.panel-languages.extensions.index')->withErrors(['catalog' => $exception->getMessage()]);
    }

    return redirect()->route('admin.system.panel-languages.index')->with('panel_language_status', 'extensions_native_installed');
  }
}
