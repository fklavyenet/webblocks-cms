<?php

namespace WebBlocks\Cms\Http\Controllers\Admin;

use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use WebBlocks\Cms\Actions\Sites\DeleteSiteAssetHistory;
use WebBlocks\Cms\Actions\Sites\DeleteSiteFont;
use WebBlocks\Cms\Http\Requests\Admin\SiteAssetHistoryDeleteRequest;
use WebBlocks\Cms\Http\Requests\Admin\SiteAssetRequest;
use WebBlocks\Cms\Http\Requests\Admin\SiteAssetRestoreRequest;
use WebBlocks\Cms\Http\Requests\Admin\SiteFontDeleteRequest;
use WebBlocks\Cms\Http\Requests\Admin\SiteFontRequest;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Policies\SiteAssetPolicy;
use WebBlocks\Cms\Support\Admin\AdminPagination;
use WebBlocks\Cms\Support\Sites\SiteAssetStore;
use WebBlocks\Cms\Support\Sites\SiteAssetWriteException;
use WebBlocks\Cms\Support\Sites\SiteFontStore;
use WebBlocks\Cms\Support\System\SystemSettings;
use WebBlocks\Cms\Support\Users\AdminAuthorization;

class SiteAssetController extends Controller
{
  private const SITE_CONTEXT_SESSION_KEY = 'admin.assets.site';

  public function __construct(
    private readonly AdminAuthorization $authorization,
    private readonly SiteAssetStore $assets,
  ) {}

  public function index(Request $request): View
  {
    $sites = $this->authorization
      ->scopeSitesForUser(Site::query()->primaryFirst()->orderBy('name'), $request->user())
      ->get();
    $requestedSiteId = (int) $request->integer('site');
    $sessionSiteId = $request->hasSession() ? (int) $request->session()->get(self::SITE_CONTEXT_SESSION_KEY) : 0;
    $site = $sites->firstWhere('id', $requestedSiteId)
      ?? $sites->firstWhere('id', $sessionSiteId)
      ?? $sites->firstWhere('is_primary', true)
      ?? $sites->first();

    if ($site && $request->hasSession()) {
      $request->session()->put(self::SITE_CONTEXT_SESSION_KEY, (string) $site->id);
    }

    $fonts = collect($site ? app(SiteFontStore::class)->all($site) : []);
    $fontPage = max(1, $request->integer('fonts_page', 1));
    $siteFonts = new LengthAwarePaginator($fonts->forPage($fontPage, 20)->values(), $fonts->count(), 20, $fontPage, ['path' => $request->url(), 'pageName' => 'fonts_page', 'query' => ['site' => $site?->id, 'tab' => 'fonts']]);
    AdminPagination::redirectOutOfRange($siteFonts, $request, 'fonts_page');

    return view('webblocks-cms::admin.sites.assets', [
      'sites' => $sites,
      'site' => $site,
      'canManageSiteSettings' => $site ? $this->authorization->canMutateSiteSettings($request->user(), $site) : false,
      'siteAssets' => $site
        ? collect(SiteAssetStore::TYPES)->map(fn (string $type) => $this->assets->read($site, $type))->values()
        : collect(),
      'siteFonts' => $siteFonts,
    ]);
  }

  public function update(SiteAssetRequest $request, Site $site, string $type): RedirectResponse
  {
    $this->authorization->abortUnlessSiteSettingsMutation($request->user(), $site);

    try {
      $asset = $this->assets->write(
        $site,
        $type,
        $request->contents(),
        $request->expectedChecksum(),
      );
    } catch (SiteAssetWriteException $exception) {
      throw ValidationException::withMessages([
        'contents' => $exception->getMessage(),
      ]);
    } catch (RuntimeException $exception) {
      throw ValidationException::withMessages([
        'contents' => $exception->getMessage(),
      ]);
    }

    $response = redirect()
      ->route('admin.site-assets.index', ['site' => $site, 'tab' => $type])
      ->with('status', __('webblocks-cms::admin-feedback.site_assets.saved', ['type' => $asset['label']]));

    return ($asset['history_cleanup_failed'] ?? false) ? $response->withErrors(['history' => __('webblocks-cms::site-assets.history_delete_failed')]) : $response;
  }

  public function uploadFont(SiteFontRequest $request, Site $site): RedirectResponse
  {
    $this->authorization->abortUnlessSiteSettingsMutation($request->user(), $site);
    try {
      app(SiteFontStore::class)->upload($site, $request->file('file'));
    } catch (RuntimeException $exception) {
      throw ValidationException::withMessages(['file' => $exception->getMessage()]);
    }

    return redirect()->route('admin.site-assets.index', ['site' => $site, 'tab' => 'fonts'])->with('status', __('webblocks-cms::site-assets.font_saved'));
  }

  public function deleteFont(SiteFontDeleteRequest $request, Site $site, string $font): RedirectResponse
  {
    $this->authorization->abortUnlessSiteSettingsMutation($request->user(), $site);
    try {
      app(DeleteSiteFont::class)->execute($site, $font, $request->validated('expected_checksum'));
    } catch (HttpException $exception) {
      throw $exception;
    } catch (RuntimeException $exception) {
      return redirect()->route('admin.site-assets.index', ['site' => $site, 'tab' => 'fonts'])->withErrors(['font_delete' => $exception->getMessage()]);
    }

    return redirect()->route('admin.site-assets.index', ['site' => $site, 'tab' => 'fonts'])->with('status', __('webblocks-cms::site-assets.font_deleted'));
  }

  public function history(Request $request, Site $site, string $type): View
  {
    $all = collect($this->assets->revisions($site, $type));
    $page = max(1, $request->integer('page', 1));
    $revisions = new LengthAwarePaginator($all->forPage($page, 20)->values(), $all->count(), 20, $page, ['path' => $request->url()]);
    AdminPagination::redirectOutOfRange($revisions, $request);

    return view('webblocks-cms::admin.sites.asset-history', [
      'site' => $site, 'asset' => $this->assets->read($site, $type), 'revisions' => $revisions,
      'screenTitle' => $this->historyTitle($site, $type),
      'canManageHistory' => app(SiteAssetPolicy::class)->manage($request->user(), $site),
      'historyLimit' => app(SystemSettings::class)->siteAssetHistoryLimit(),
    ]);
  }

  public function deleteHistory(SiteAssetHistoryDeleteRequest $request, Site $site, string $type): RedirectResponse
  {
    try {
      $count = app(DeleteSiteAssetHistory::class)->execute($site, $type, $request->validated('revision_ids'));
    } catch (HttpException $exception) {
      throw $exception;
    } catch (RuntimeException $exception) {
      return redirect()->route('admin.sites.assets.history', [$site, $type])->withErrors(['history' => $exception->getMessage()]);
    }

    return redirect()->route('admin.sites.assets.history', [$site, $type])
      ->with('status', __('webblocks-cms::site-assets.history_deleted', ['count' => $count]));
  }

  private function historyTitle(Site $site, string $type, ?string $savedAt = null): string
  {
    $history = __('webblocks-cms::site-assets.history_title', ['type' => strtoupper($type)]);
    if ($savedAt !== null) {
      $history = __('webblocks-cms::site-assets.version_title', ['type' => strtoupper($type), 'date' => $savedAt]);
    }

    return __(Site::query()->count() > 1 ? 'webblocks-cms::site-assets.history_site_screen' : 'webblocks-cms::site-assets.history_screen', ['site' => $site->name, 'history' => $history]);
  }

  public function revision(Request $request, Site $site, string $type, string $revision): mixed
  {
    try {
      $snapshot = $this->assets->revision($site, $type, $revision);
    } catch (HttpException $exception) {
      throw $exception;
    } catch (RuntimeException $exception) {
      throw ValidationException::withMessages(['revision' => $exception->getMessage()]);
    }
    if ($request->boolean('download')) {
      return response()->streamDownload(fn () => print ($snapshot['contents']), 'site-'.$revision, ['Content-Type' => 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff']);
    }

    return view('webblocks-cms::admin.sites.asset-revision', [
      'site' => $site, 'asset' => $this->assets->read($site, $type), 'snapshot' => $snapshot,
      'screenTitle' => $this->historyTitle($site, $type, Carbon::createFromFormat('YmdHis', substr($snapshot['id'], 0, 14))->format('Y-m-d H:i:s')),
      'canRestore' => $this->authorization->canMutateSiteSettings($request->user(), $site),
    ]);
  }

  public function download(Site $site, string $type): mixed
  {
    $asset = $this->assets->read($site, $type);

    return response()->streamDownload(fn () => print ($asset['contents']), 'site.'.$asset['type'], ['Content-Type' => 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff']);
  }

  public function restore(SiteAssetRestoreRequest $request, Site $site, string $type, string $revision): RedirectResponse
  {
    $this->authorization->abortUnlessSiteSettingsMutation($request->user(), $site);
    try {
      $asset = $this->assets->restore($site, $type, $revision, $request->validated('expected_checksum'));
    } catch (HttpException $exception) {
      throw $exception;
    } catch (RuntimeException $exception) {
      throw ValidationException::withMessages(['revision' => $exception->getMessage()]);
    }

    $response = redirect()->route('admin.site-assets.index', ['site' => $site, 'tab' => $type])->with('status', __('webblocks-cms::site-assets.restored'));

    return ($asset['history_cleanup_failed'] ?? false) ? $response->withErrors(['history' => __('webblocks-cms::site-assets.history_delete_failed')]) : $response;
  }
}
