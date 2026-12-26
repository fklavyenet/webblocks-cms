<?php

namespace WebBlocks\Cms\Support\Pages;

use Illuminate\Http\Request;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\PageTranslation;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Support\Locales\LocaleResolver;
use WebBlocks\Cms\Support\PublicRendering\RequestMemo;
use WebBlocks\Cms\Support\Sites\ResolvedSite;
use WebBlocks\Cms\Support\Sites\SiteDomainNormalizer;
use WebBlocks\Cms\Support\Sites\SiteResolver;

class PageRouteResolver
{
  public function __construct(
    private readonly SiteResolver $siteResolver,
    private readonly LocaleResolver $localeResolver,
    private readonly SiteDomainNormalizer $siteDomainNormalizer,
    private readonly PublicMount $publicMount,
  ) {}

  public function currentSite(?Request $request = null): Site
  {
    return $this->siteResolver->current($request);
  }

  public function resolvedSite(?Request $request = null): ResolvedSite
  {
    return $this->siteResolver->resolve($request);
  }

  public function currentLocale(?Request $request = null): Locale
  {
    $resolvedSite = $this->resolvedSite($request);

    return $this->localeResolver->current($request, $resolvedSite->site);
  }

  public function homePath(?string $localeCode = null, ?Site $site = null): ?string
  {
    $resolvedSite = $site ?? $this->siteResolver->primary();
    $locale = $this->requestedLocale($localeCode, $resolvedSite);

    if (! $locale) {
      return null;
    }

    return $this->applyLocalePrefix('/', $locale);
  }

  public function homeUrl(?string $localeCode = null, ?Site $site = null): string
  {
    $resolvedSite = $site ?? $this->siteResolver->primary();
    $path = $this->homePath($localeCode, $resolvedSite) ?? '/';
    $domain = $this->canonicalDomainFor($resolvedSite);

    if (! $domain) {
      return url($path);
    }

    return $this->canonicalOrigin($domain).$path;
  }

  public function searchPath(?string $localeCode = null, ?Site $site = null): ?string
  {
    $resolvedSite = $site ?? $this->siteResolver->primary();
    $locale = $this->requestedLocale($localeCode, $resolvedSite);

    if (! $locale) {
      return null;
    }

    return $this->applyLocalePrefix('/search', $locale);
  }

  public function searchJsonPath(?string $localeCode = null, ?Site $site = null): ?string
  {
    $resolvedSite = $site ?? $this->siteResolver->primary();
    $locale = $this->requestedLocale($localeCode, $resolvedSite);

    if (! $locale) {
      return null;
    }

    return $this->applyLocalePrefix('/search.json', $locale);
  }

  public function pathFor(Page $page, Locale|string|null $locale = null, ?Site $site = null): ?string
  {
    if ($page->isSystemPage()) {
      return null;
    }
    $resolvedSite = $site ?? $page->site;
    $resolvedLocale = $this->requestedLocale($locale, $resolvedSite);

    if (! $resolvedSite || ! $resolvedLocale) {
      return null;
    }

    $translation = $this->translationFor($page, $resolvedLocale, $resolvedSite);

    if (! $translation) {
      return null;
    }

    return app(RequestMemo::class)->remember('page.path', [
      $page->getConnectionName(), $resolvedSite->id, $page->id, $resolvedLocale->id,
      $resolvedLocale->code, $resolvedLocale->is_default, $translation->path, $translation->slug, $this->publicMount->prefix(),
    ], fn () => $this->applyLocalePrefix($this->canonicalPublicPath($translation), $resolvedLocale));
  }

  public function urlFor(Page $page, Locale|string|null $locale = null, ?Site $site = null): ?string
  {
    $resolvedSite = $site ?? $page->site;
    $path = $this->pathFor($page, $locale, $resolvedSite);

    if (! $path) {
      return null;
    }

    $domain = $this->canonicalDomainFor($resolvedSite);

    if (! $domain) {
      return url($path);
    }

    return $this->canonicalOrigin($domain).$path;
  }

  public function canonicalUrlFor(Page $page, Locale|string|null $locale = null, ?Site $site = null): ?string
  {
    return $this->urlFor($page, $locale, $site);
  }

  public function previewMenuUrlFor(Page $page, ?string $locale, Site $site): ?string
  {
    $path = $this->pathFor($page, $locale, $site);
    if ($path === null && $locale !== null) {
      $path = $this->pathFor($page, site: $site);
    }
    if ($path === null) {
      return null;
    }

    $host = $this->siteDomainNormalizer->normalize(request()->getHost());
    $origin = app(RequestMemo::class)->remember('page.preview-menu-origin', [$site->getConnectionName(), $site->id, $host], function () use ($site, $host): string {
      $domain = $this->canonicalDomainFor($site);
      if (! $domain || $domain === $host || $this->siteResolver->activeSiteDomainFor($site, $host)) {
        return '';
      }

      return $this->canonicalOrigin($domain);
    });

    return $origin.$path;
  }

  public function currentHostUrlFor(Page $page, Locale|string|null $locale = null, ?Request $request = null): ?string
  {
    $request ??= request();
    $resolvedSite = $page->site;
    $path = $this->pathFor($page, $locale, $resolvedSite);

    if (! $path) {
      return null;
    }

    $requestedHost = $this->siteDomainNormalizer->normalize($request?->getHost());
    $host = $requestedHost && $this->siteResolver->activeSiteDomainFor($resolvedSite, $requestedHost)
      ? $requestedHost
      : $this->canonicalDomainFor($resolvedSite);

    if (! $host) {
      return url($path);
    }

    $scheme = $request?->getScheme() ?: (parse_url((string) config('app.url'), PHP_URL_SCHEME) ?: 'http');

    return $scheme.'://'.$host.$path;
  }

  public function canonicalDomainFor(?Site $site = null): ?string
  {
    if (! $site) {
      return null;
    }

    return $this->siteResolver->primaryDomainFor($site)?->domain
      ?? $site->domain;
  }

  private function canonicalOrigin(string $domain): string
  {
    $appUrl = (string) config('app.url');
    $scheme = parse_url($appUrl, PHP_URL_SCHEME) ?: request()?->getScheme() ?: 'http';
    $appHost = $this->siteDomainNormalizer->normalize(parse_url($appUrl, PHP_URL_HOST));
    $port = parse_url($appUrl, PHP_URL_PORT);

    if ($appHost === $domain && is_int($port)) {
      return $scheme.'://'.$domain.':'.$port;
    }

    return $scheme.'://'.$domain;
  }

  public function findPublishedPage(Request $request, ?string $slug = null): ?Page
  {
    return $this->findPublishedPageByPath($request, $slug === null ? '/' : PageTranslation::pathFromSlug($slug));
  }

  public function findPublishedPageByPath(Request $request, string $path): ?Page
  {
    $site = $this->resolvedSite($request)->site;
    $localeCode = Locale::normalizeCode((string) $request->route('locale'));
    $locale = $localeCode !== null
      ? $this->localeResolver->enabled($localeCode, $site)
      : $this->localeResolver->default();

    if ($localeCode !== null && (! $locale || $locale->is_default)) {
      return null;
    }

    if (! $locale) {
      return null;
    }

    try {
      $path = PagePath::canonicalize($path);
    } catch (\InvalidArgumentException) {
      return null;
    }

    if (PagePath::isReserved($path)) {
      return null;
    }

    $legacyPath = $path !== '/' && ! str_starts_with($path, '/p/')
      ? '/p'.$path
      : null;

    $translation = PageTranslation::query()
      ->with(['page', 'locale'])
      ->where('site_id', $site->id)
      ->where('locale_id', $locale->id)
      ->where(fn ($query) => $query
        ->where('path', $path)
        ->when($legacyPath, fn ($legacyQuery) => $legacyQuery->orWhere('path', $legacyPath)))
      ->whereHas('page', fn ($query) => $query
        ->where('site_id', $site->id)
        ->whereNotIn('page_type', [Page::TYPE_SHARED_SLOT_SOURCE, Page::TYPE_SYSTEM])
        ->where('status', 'published'))
      ->first();

    if (! $translation) {
      return null;
    }

    $page = $translation->page;
    $page->setRelation('currentTranslation', $translation);
    $page->setRelation('site', $site);

    return $page;
  }

  /**
   * Rewrites an operator-entered internal link to the same page's path in the
   * requested locale, so a button pointing at "/products" lands on
   * "/es/productos" when the page renders in Spanish. Returns the URL
   * untouched when it is external, does not resolve to a published page, or
   * the page has no translation in the requested locale — never worse than
   * the stored link.
   */
  public function localizedPublicUrl(string $url, Locale|string|null $locale = null, ?Site $site = null): string
  {
    if (! $site || ! str_starts_with($url, '/') || str_starts_with($url, '//')) {
      return $url;
    }

    $targetLocale = $this->requestedLocale($locale, $site);

    if (! $targetLocale) {
      return $url;
    }

    return app(RequestMemo::class)->remember('page.localized-url', [
      $site->getConnectionName(), $site->id, $targetLocale->id, $targetLocale->code,
      $targetLocale->is_default, $this->publicMount->prefix(), $url,
    ], fn () => $this->resolveLocalizedUrl($url, $targetLocale, $site));
  }

  private function resolveLocalizedUrl(string $url, Locale $targetLocale, Site $site): string
  {
    $source = $this->sourceLink($url, $site);
    if ($source === null) {
      return $url;
    }
    [$authorLocale, $path, $suffix] = $source;
    if ($this->canProjectLinks()) {
      $identity = $this->linkIdentity($site, $authorLocale, $path);
      $memo = app(RequestMemo::class);
      if (! $memo->has('page.link-projection', $identity)) {
        $this->primeSourceLinks($site, $authorLocale, [$path]);
      }
      $translations = $memo->remember('page.link-projection', $identity, fn () => null);
      $translation = $translations?->firstWhere('locale_id', $targetLocale->id);

      return $translation ? $this->applyLocalePrefix($this->canonicalPublicPath($translation), $targetLocale).$suffix : $url;
    }
    $identity = [$site->getConnectionName(), $site->id, $authorLocale->id, $path];
    $memo = app(RequestMemo::class);
    if (! $memo->has('page.link-source', $identity)) {
      $this->primeSourceLinks($site, $authorLocale, [$path]);
    }
    $translation = $memo->remember('page.link-source', $identity, fn () => null);
    if (! $translation?->page) {
      return $url;
    }

    $localizedPath = $this->pathFor($translation->page, $targetLocale, $site);

    return $localizedPath ? $localizedPath.$suffix : $url;
  }

  /** Batch only links present in this render, never the entire site's catalog. */
  public function primeLocalizedUrls(array $urls, Site $site): void
  {
    $groups = [];
    foreach (array_unique($urls) as $url) {
      $source = $this->sourceLink($url, $site);
      if ($source !== null) {
        [$authorLocale, $path] = $source;
        $groups[$authorLocale->id]['locale'] = $authorLocale;
        $groups[$authorLocale->id]['paths'][] = $path;
      }
    }
    foreach ($groups as $group) {
      $this->primeSourceLinks($site, $group['locale'], $group['paths']);
    }
  }

  private function sourceLink(string $url, Site $site): ?array
  {
    if (! str_starts_with($url, '/') || str_starts_with($url, '//')) {
      return null;
    }
    $suffixStart = strcspn($url, '?#');
    $path = substr($url, 0, $suffixStart);
    // Accept already-mounted page links as well as stored content-relative links.
    $path = $this->publicMount->unmount($path) ?? $path;
    $suffix = substr($url, $suffixStart);

    // Authors may paste an already-prefixed path ("/tr/urunler"); strip the
    // locale segment and look the page up in that locale instead of the
    // default one.
    $authorLocale = $this->localeResolver->default();
    $segments = array_values(array_filter(explode('/', trim($path, '/')), fn (string $segment) => $segment !== ''));
    $prefixLocale = $segments === [] ? null : $this->localeResolver->enabled($segments[0], $site);

    if ($prefixLocale && ! $prefixLocale->is_default) {
      $authorLocale = $prefixLocale;
      $path = '/'.implode('/', array_slice($segments, 1));
    }

    if (! $authorLocale) {
      return null;
    }

    try {
      $path = PagePath::canonicalize($path);
    } catch (\InvalidArgumentException) {
      return null;
    }

    if (PagePath::isReserved($path)) {
      return null;
    }

    return [$authorLocale, $path, $suffix];
  }

  private function primeSourceLinks(Site $site, Locale $authorLocale, array $paths): void
  {
    if ($this->canProjectLinks()) {
      $this->primeLinkProjections($site, $authorLocale, $paths);

      return;
    }
    $memo = app(RequestMemo::class);
    $paths = array_values(array_filter(array_unique($paths), fn ($path) => ! $memo->has('page.link-source', [$site->getConnectionName(), $site->id, $authorLocale->id, $path])));
    foreach (array_chunk($paths, 100) as $chunk) {
      $translations = PageTranslation::query()
      ->with('page.translations')
      ->where('site_id', $site->id)
      ->where('locale_id', $authorLocale->id)
      ->whereIn('path', $chunk)
      ->whereHas('page', fn ($query) => $query
        ->where('site_id', $site->id)
        ->whereNotIn('page_type', [Page::TYPE_SHARED_SLOT_SOURCE, Page::TYPE_SYSTEM])
        ->where('status', 'published'))
      ->get()->keyBy('path');
      foreach ($chunk as $path) {
        $translation = $translations->get($path);
        $translation?->page?->setRelation('site', $site);
        $memo->put('page.link-source', [$site->getConnectionName(), $site->id, $authorLocale->id, $path], $translation);
      }
    }
  }

  private function canProjectLinks(): bool
  {
    if (static::class !== self::class) {
      return false;
    }
    foreach ([Page::class, PageTranslation::class] as $class) {
      if ((new $class)->getGlobalScopes() !== [] || app('events')->hasListeners('eloquent.retrieved: '.$class)) {
        return false;
      }
    }

    return true;
  }

  private function linkIdentity(Site $site, Locale $authorLocale, string $path): array
  {
    $connection = $site->getConnection();

    return [$connection->getName(), $connection->getDatabaseName(), $connection->getTablePrefix(), $site->id, $authorLocale->id, $path];
  }

  private function primeLinkProjections(Site $site, Locale $authorLocale, array $paths): void
  {
    $memo = app(RequestMemo::class);
    $paths = array_values(array_filter(array_unique($paths), fn ($path) => ! $memo->has('page.link-projection', $this->linkIdentity($site, $authorLocale, $path))));
    foreach (array_chunk($paths, 100) as $chunk) {
      $sources = PageTranslation::query()->where('site_id', $site->id)->where('locale_id', $authorLocale->id)
        ->whereIn('path', $chunk)->whereHas('page', fn ($query) => $query->where('site_id', $site->id)
          ->whereNotIn('page_type', [Page::TYPE_SHARED_SLOT_SOURCE, Page::TYPE_SYSTEM])->where('status', 'published'))
        ->get(['id', 'page_id', 'locale_id', 'path', 'slug'])->keyBy('path');
      $translations = $sources->isEmpty() ? collect() : PageTranslation::query()->whereIn('page_id', $sources->pluck('page_id')->unique())
        ->get(['id', 'page_id', 'locale_id', 'path', 'slug'])->groupBy('page_id');
      foreach ($chunk as $path) {
        $source = $sources->get($path);
        $memo->put('page.link-projection', $this->linkIdentity($site, $authorLocale, $path), $source === null ? null : $translations->get($source->page_id, collect()));
      }
    }
  }

  public function legacyRedirectPath(Request $request, string $legacyPath): ?string
  {
    $path = '/'.ltrim($legacyPath, '/');
    $page = $this->findPublishedPageByPath($request, $path);

    if (! $page) {
      return null;
    }

    return $this->pathFor($page, $request->route('locale'), $page->site);
  }

  public function translationFor(Page $page, Locale|string|null $locale = null, ?Site $site = null): ?PageTranslation
  {
    $resolvedSite = $site ?? $page->site;
    $resolvedLocale = $this->requestedLocale($locale, $resolvedSite);

    if (! $resolvedLocale) {
      return null;
    }

    if ($resolvedSite && (int) $page->site_id !== (int) $resolvedSite->id) {
      return null;
    }

    $translations = $page->relationLoaded('translations') ? $page->translations : null;

    if ($page->relationLoaded('currentTranslation')) {
      $currentTranslation = $page->getRelation('currentTranslation');

      if ($currentTranslation?->locale_id === $resolvedLocale->id) {
        return $currentTranslation;
      }
    }

    if ($translation = $translations?->first(fn (PageTranslation $candidate) => $candidate->locale_id === $resolvedLocale->id)) {
      return $translation;
    }

    return app(RequestMemo::class)->remember('page.translation', [$page->getConnectionName(), $page->site_id, $page->id, $resolvedLocale->id], fn () => $page->translations()->where('locale_id', $resolvedLocale->id)->first());
  }

  public function siteLocale(?string $localeCode = null, ?Site $site = null): Locale
  {
    $resolvedSite = $site ?? $this->siteResolver->primary();
    $locale = $this->requestedLocale($localeCode, $resolvedSite);

    return $locale ?? $this->localeResolver->default();
  }

  private function requestedLocale(Locale|string|null $locale = null, ?Site $site = null): ?Locale
  {
    if ($locale === null) {
      $defaultLocale = $this->localeResolver->default();

      return $site && ! $site->hasEnabledLocale($defaultLocale) ? null : $defaultLocale;
    }

    if ($locale instanceof Locale) {
      return $site && ! $site->hasEnabledLocale($locale) ? null : $locale;
    }

    if (is_string($locale) && Locale::normalizeCode($locale) !== null) {
      if ($site) {
        return $this->localeResolver->enabled($locale, $site);
      }

      return $this->localeResolver->enabled($locale);
    }

    return null;
  }

  private function applyLocalePrefix(string $path, Locale $locale): string
  {
    $normalizedPath = '/'.ltrim($path, '/');

    if ($normalizedPath === '//') {
      $normalizedPath = '/';
    }

    if ($locale->is_default) {
      return $this->publicMount->path($normalizedPath);
    }

    return $this->publicMount->path($normalizedPath === '/'
      ? '/'.$locale->code
      : '/'.$locale->code.$normalizedPath);
  }

  private function canonicalPublicPath(PageTranslation $translation): string
  {
    $path = $translation->path ?: PageTranslation::pathFromSlug($translation->slug);

    if (str_starts_with($path, '/p/')) {
      return '/'.ltrim(substr($path, 3), '/');
    }

    return $path;
  }
}
