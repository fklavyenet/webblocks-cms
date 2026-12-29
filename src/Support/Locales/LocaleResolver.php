<?php

namespace WebBlocks\Cms\Support\Locales;

use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Support\Pages\PublicMount;
use WebBlocks\Cms\Support\PublicRendering\RequestMemo;
use WebBlocks\Cms\Support\Revisions\RestoreLookups;
use WebBlocks\Cms\Support\System\SystemSettings;

class LocaleResolver
{
  public function __construct(
    private readonly SystemSettings $systemSettings,
  ) {}

  public function current(?Request $request = null, ?Site $site = null): Locale
  {
    $request ??= request();
    $code = Locale::normalizeCode((string) $request->route('locale'));

    if ($code === null) {
      return $this->default();
    }

    return $this->enabled($code, $site) ?? $this->default();
  }

  /** A missing page can reach the renderer without a matched locale route. */
  public function forError(Request $request, ?Site $site): Locale
  {
    $path = app(PublicMount::class)->unmount($request->getPathInfo());
    $segment = explode('/', trim((string) $path, '/'), 2)[0];

    return $this->enabled((string) ($request->route('locale') ?? $segment), $site) ?? $this->default();
  }

  public function default(): Locale
  {
    if (app()->resolved(RestoreLookups::class)) {
      return app(RestoreLookups::class)->defaultLocale(fn () => $this->rememberDefault());
    }

    return $this->rememberDefault();
  }

  private function rememberDefault(): Locale
  {
    return app(RequestMemo::class)->remember('locale.default', [], fn () => $this->loadDefault());
  }

  private function loadDefault(): Locale
  {
    $configuredCode = $this->systemSettings->defaultLocaleCode();

    return Locale::query()
      ->where('is_enabled', true)
      ->where(function ($query) use ($configuredCode) {
        $query->where('code', $configuredCode)
          ->orWhere('is_default', true);
      })
      ->orderByRaw('case when code = ? then 0 else 1 end', [$configuredCode])
      ->orderByDesc('is_default')
      ->orderBy('id')
      ->firstOrFail();
  }

  public function enabled(string $code, ?Site $site = null): ?Locale
  {
    $code = Locale::normalizeCode($code);

    if ($code === null) {
      return null;
    }

    if ($site) {
      return $this->enabledForSite($site)->firstWhere('code', $code);
    }

    return app(RequestMemo::class)->remember('locale.enabled', [$code], fn () => Locale::query()
      ->where('code', $code)
      ->where('is_enabled', true)->first());
  }

  public function enabledForSite(Site $site): Collection
  {
    if ($site->relationLoaded('enabledLocales')) {
      return $site->getRelation('enabledLocales');
    }

    $connection = $site->getConnection();

    return app(RequestMemo::class)->remember('locale.site', [
      $connection->getName(), $connection->getDatabaseName(), $connection->getTablePrefix(), $site->id,
    ], fn () => $site->enabledLocales()->get());
  }

  public function resolveReference(string|int|float|null $value): ?Locale
  {
    return is_numeric($value)
      ? Locale::query()->find((int) $value)
      : $this->resolve((string) $value);
  }

  public function resolve(string $code): ?Locale
  {
    $code = Locale::normalizeCode($code);

    if ($code === null) {
      return null;
    }

    return app(RequestMemo::class)->remember('locale.resolve', [$code], fn () => Locale::query()->where('code', $code)->first());
  }
}
