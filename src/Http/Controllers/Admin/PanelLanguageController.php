<?php

namespace WebBlocks\Cms\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use WebBlocks\Cms\Http\Requests\Admin\LanguagePackUploadRequest;
use WebBlocks\Cms\Http\Requests\Admin\PanelLanguageDefaultRequest;
use WebBlocks\Cms\Http\Requests\Admin\RemoveLanguagePackRequest;
use WebBlocks\Cms\Queries\ExtensionListSearch;
use WebBlocks\Cms\Support\Extensions\ExtensionOperation;
use WebBlocks\Cms\Support\Extensions\PackageCatalogUpdates;
use WebBlocks\Cms\Support\System\SystemSettings;
use WebBlocks\Cms\Support\Translations\AdminLocaleResolver;
use WebBlocks\Cms\Support\Translations\LanguagePackCatalog;
use WebBlocks\Cms\Support\Translations\NativeLanguagePacks;

final class PanelLanguageController
{
  public function __construct(private readonly NativeLanguagePacks $packs) {}

  public function index(Request $request, AdminLocaleResolver $resolver): JsonResponse|View
  {
    $packages = $this->packs->installed()->values()->map(fn (object $pack): array => [
      'code' => $pack->code, 'name' => $pack->name, 'source_version' => $pack->source_version,
      'release_version' => $pack->release_version === '' ? null : $pack->release_version,
      'source_compatible' => $this->packs->sourceMatches($pack->code),
      'installed_at' => isset($pack->installed_at) ? Carbon::parse($pack->installed_at, 'UTC')->toIso8601String() : null,
      'checksum' => $pack->checksum,
      'removal_blocked' => $this->packs->removalBlocked($pack->code),
    ]);

    if ($this->api($request)) {
      return response()->json([
        'packages' => $packages->map(fn (array $pack) => Arr::except($pack, ['checksum', 'removal_blocked'])),
        'options' => $resolver->options(),
        'defaultLocale' => $resolver->defaultLocale(),
      ]);
    }

    $search = ExtensionListSearch::term($request->query('search'));

    return view('webblocks-cms::admin.system.panel-languages.index', [
      'packages' => $packages->filter(fn (array $pack): bool => ExtensionListSearch::matches(
        $search, $pack['name'], $pack['code'], $pack['source_version'], $pack['release_version'] ?? '',
      )),
      'search' => $search,
      'catalogUpdateStatus' => app(PackageCatalogUpdates::class)->refreshIfDue('language_pack'),
      'extensionsAvailable' => app(LanguagePackCatalog::class)->enabled(),
      'manualInstallAvailable' => $this->packs->ready(),
    ]);
  }

  public function store(LanguagePackUploadRequest $request): JsonResponse|RedirectResponse
  {
    abort_unless($this->packs->ready(), 503);
    $operation = new ExtensionOperation('language_pack', 'install', 'package');
    $package = $operation->validate(fn () => $this->packs->installArchive($request->file('package')->getPathname(), $operation));
    $package['release_version'] = $package['release_version'] ?: null;

    return $this->api($request)
      ? response()->json(['package' => $package], 201)
      : redirect()->route('admin.system.panel-languages.index')->with('panel_language_status', 'extensions_native_installed');
  }

  public function destroy(RemoveLanguagePackRequest $request): RedirectResponse
  {
    abort_unless($this->packs->ready(), 503);
    $search = ExtensionListSearch::term($request->input('search'));
    $back = redirect()->route('admin.system.panel-languages.index', $search === '' ? [] : ['search' => $search]);
    try {
      $this->packs->remove($request->route('code'), $request->validated('checksum'), (string) $request->validated('release_version'));
    } catch (ValidationException $exception) {
      return $back->withErrors($exception->errors());
    }

    return $back->with('package_catalog_removed', true);
  }

  public function updateDefault(PanelLanguageDefaultRequest $request, AdminLocaleResolver $resolver, SystemSettings $settings): JsonResponse
  {
    $code = $request->validated('code');
    if (! isset($resolver->options()[$code])) {
      throw ValidationException::withMessages(['code' => __('webblocks-cms::panel-languages.unavailable')])->errorBag('panelLanguageDefault');
    }
    $settings->save([SystemSettings::ADMIN_LOCALE => $code]);

    return response()->json(['ok' => true]);
  }

  private function api(Request $request): bool
  {
    return $request->routeIs('internal-content-api.*');
  }
}
