<?php

namespace WebBlocks\Cms\Support\Sitemap;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use WebBlocks\Cms\Models\AutomaticPageAdoption;
use WebBlocks\Cms\Models\AutomaticPageRule;
use WebBlocks\Cms\Models\CmsModel;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\PageTranslation;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Models\SiteDomain;
use WebBlocks\Cms\Models\SiteLocale;
use WebBlocks\Cms\Support\ContentSources\AutomaticPageCatalogue;
use WebBlocks\Cms\Support\ContentSources\AutomaticPageDesign;
use WebBlocks\Cms\Support\Pages\PagePath;
use WebBlocks\Cms\Support\Pages\PageRouteResolver;
use WebBlocks\Cms\Support\Pages\PublicPageAccess;
use WebBlocks\Cms\Support\Pages\PublicPageDiscovery;
use WebBlocks\Cms\Support\Pages\PublicRouteDiscovery;

class SitemapGenerator
{
  public function __construct(
    private readonly PageRouteResolver $pageRouteResolver,
    private readonly SitemapCache $cache,
  ) {}

  public function pageCount(Site $site): int
  {
    return max(1, (int) ceil($this->entries($site)->count() / $this->maxUrls()));
  }

  public function sitemap(Site $site, ?int $page = null): ?string
  {
    $entries = $this->entries($site);
    $pageCount = max(1, (int) ceil($entries->count() / $this->maxUrls()));

    if ($page === null && $pageCount > 1) {
      return $this->index($site, $pageCount);
    }

    $page ??= 1;

    if ($page < 1 || $page > $pageCount) {
      return null;
    }

    return $this->urlset($entries->forPage($page, $this->maxUrls())->values());
  }

  public function sitemapUrl(Site $site): string
  {
    return rtrim($this->pageRouteResolver->homeUrl(null, $site), '/').'/sitemap.xml';
  }

  /** @return Collection<int, array{loc: string, lastmod: ?string, alternates: array<string, string>}> */
  private function entries(Site $site): Collection
  {
    $native = $this->nativeEntries($site);
    if (! Schema::hasTable('wbcms_automatic_page_rules')) {
      return $this->discoverableEntries($native, $site);
    }
    $rules = AutomaticPageRule::query()->where('site_id', $site->id)->where('status', 'active')->get();
    $homes = $site->enabledLocales()->get()->mapWithKeys(fn ($locale) => [
      $locale->code => rtrim($this->pageRouteResolver->homeUrl($locale->code, $site), '/'),
    ]);
    $prefixes = $rules->flatMap(fn ($rule) => $homes->values()->map(fn ($home) => $home.$rule->base_path.'/'));
    $native = $native->reject(fn ($entry) => $prefixes->contains(fn ($prefix) => str_starts_with($entry['loc'], $prefix)));
    $seen = $native->pluck('loc')->flip();
    $discovery = app(PublicPageDiscovery::class);
    $access = app(PublicPageAccess::class);
    foreach ($rules as $rule) {
      try {
        $slugs = app(AutomaticPageCatalogue::class)->sitemapSlugs($rule);
      } catch (\Throwable $exception) {
        report($exception);
        abort(503);
      }
      $adoptions = AutomaticPageAdoption::query()->where('automatic_page_rule_id', $rule->id)->pluck('page_id', 'record_key');
      $adopted = Page::query()->visibleInAdmin()->where('site_id', $site->id)
        ->whereIntegerInRaw('id', $adoptions->values()->all())
        ->when($access->available(), fn ($query) => $query->with('accessRule'))->get()->keyBy('id');
      $access->primeRules($adopted);
      $template = app(AutomaticPageDesign::class)->page($rule);
      $indexable = $template && $discovery->indexable($template);
      foreach ($slugs as $key => $slug) {
        if ($adoptions->has($key)) {
          $design = $adopted->get($adoptions->get($key));
          if (! $design || ! $discovery->indexable($design)) {
            continue;
          }
        } elseif (! $indexable) {
          continue;
        }
        $path = PagePath::canonicalize($rule->base_path.'/'.$slug);
        $alternates = $homes->map(fn ($home) => $home.$path)->all();
        foreach ($alternates as $url) {
          if (! $seen->has($url)) {
            $native->push(['loc' => $url, 'lastmod' => null, 'alternates' => $alternates]);
            $seen->put($url, true);
          }
        }
      }
    }

    return $this->discoverableEntries($native->values(), $site);
  }

  /** Apply live route knowledge after the native cache, including both loc and hreflang. */
  private function discoverableEntries(Collection $entries, Site $site): Collection
  {
    $entries = $entries->reject(fn (array $entry): bool => app(PublicRouteDiscovery::class)->redirects($entry['loc'], $site))->values();
    $available = $entries->pluck('loc')->flip();

    return $entries->map(function (array $entry) use ($site, $available): array {
      $urls = array_filter($entry['alternates'], fn ($url, $locale) => $locale !== 'x-default' && $available->has($url), ARRAY_FILTER_USE_BOTH);
      $entry['alternates'] = app(PublicPageDiscovery::class)->alternates($urls, $site);

      return $entry;
    });
  }

  private function nativeEntries(Site $site): Collection
  {
    $version = $this->cache->version((int) $site->id);
    $fingerprint = $this->fingerprint($site);
    $key = 'webblocks-cms:sitemap:site:'.$site->id.':entries:'.$version.':'.$fingerprint;
    $cached = Cache::get($key);

    if (is_array($cached)) {
      return collect($cached);
    }

    $entries = $this->buildEntries($site);

    Cache::put(
      $key,
      $entries->all(),
      now()->addSeconds(max(1, (int) config('webblocks-cms.sitemap.cache_seconds', 3600))),
    );

    return $entries;
  }

  /** @return Collection<int, array{loc: string, lastmod: ?string, alternates: array<string, string>}> */
  private function buildEntries(Site $site): Collection
  {
    $enabledLocales = $site->enabledLocales()->orderByDesc('is_default')->orderBy('code')->get();
    $enabledLocaleIds = $enabledLocales->pluck('id')->map(fn ($id): int => (int) $id)->all();

    $access = app(PublicPageAccess::class);
    $pages = $access->scopePublic(Page::query())
      ->with(['site', 'translations.locale'])
      ->when($access->available(), fn ($query) => $query->with('accessRule'))
      ->where('site_id', $site->id)
      ->whereNotIn('page_type', [Page::TYPE_SHARED_SLOT_SOURCE, Page::TYPE_SYSTEM])
      ->where('status', Page::STATUS_PUBLISHED)
      ->orderBy('id')
      ->get();
    $access->primeRules($pages);
    $pages = $pages->filter(fn (Page $page): bool => app(PublicPageDiscovery::class)->indexable($page));

    return $pages->flatMap(function (Page $page) use ($site, $enabledLocales, $enabledLocaleIds): array {
      $translations = $page->translations
        ->filter(fn (PageTranslation $translation): bool => in_array((int) $translation->locale_id, $enabledLocaleIds, true));
      $alternates = $enabledLocales->mapWithKeys(function ($locale) use ($page, $site, $translations): array {
        if (! $translations->contains('locale_id', $locale->id)) {
          return [];
        }

        $url = $this->pageRouteResolver->urlFor($page, $locale, $site);

        return $url ? [$locale->code => $url] : [];
      })->all();

      if (count($alternates) > 1) {
        $defaultUrl = collect($alternates)->get($enabledLocales->firstWhere('is_default', true)?->code);

        if ($defaultUrl) {
          $alternates['x-default'] = $defaultUrl;
        }
      }

      return $translations->map(function (PageTranslation $translation) use ($page, $site, $alternates): ?array {
        $url = $this->pageRouteResolver->urlFor($page, $translation->locale, $site);

        if (! $url) {
          return null;
        }

        $updatedAt = collect([$page->updated_at, $translation->updated_at])
          ->filter()
          ->sortDesc()
          ->first();

        return [
          'loc' => $url,
          'lastmod' => $updatedAt?->toAtomString(),
          'alternates' => $alternates,
        ];
      })->filter()->all();
    })->values();
  }

  /** @param Collection<int, array{loc: string, lastmod: ?string, alternates: array<string, string>}> $entries */
  private function urlset(Collection $entries): string
  {
    $body = $entries->map(function (array $entry): string {
      $alternates = collect($entry['alternates'])->map(
        fn (string $href, string $locale): string => '    <xhtml:link rel="alternate" hreflang="'.$this->escape($locale).'" href="'.$this->escape($href).'"/>'
      )->implode("\n");
      $alternateXml = $alternates === '' ? '' : "\n".$alternates;

      return '  <url>'
        ."\n    <loc>".$this->escape($entry['loc']).'</loc>'
        .($entry['lastmod'] === null ? '' : "\n    <lastmod>".$this->escape($entry['lastmod']).'</lastmod>')
        .$alternateXml
        ."\n  </url>";
    })->implode("\n");

    return $this->document('<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">', $body, '</urlset>');
  }

  private function index(Site $site, int $pageCount): string
  {
    $base = rtrim($this->pageRouteResolver->homeUrl(null, $site), '/');
    $body = collect(range(1, $pageCount))->map(
      fn (int $page): string => "  <sitemap>\n    <loc>".$this->escape($base.'/sitemap/'.$page.'.xml')."</loc>\n  </sitemap>"
    )->implode("\n");

    return $this->document('<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">', $body, '</sitemapindex>');
  }

  private function document(string $root, string $body, string $closingRoot): string
  {
    return '<?xml version="1.0" encoding="UTF-8"?>'."\n".$root."\n".($body === '' ? '' : $body."\n").$closingRoot."\n";
  }

  private function escape(string $value): string
  {
    return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
  }

  private function maxUrls(): int
  {
    return max(1, min(50000, (int) config('webblocks-cms.sitemap.max_urls', 50000)));
  }

  private function fingerprint(Site $site): string
  {
    $state = collect([
      Page::class,
      PageTranslation::class,
      SiteDomain::class,
      SiteLocale::class,
    ])->map(function (string $modelClass) use ($site): array {
      /** @var CmsModel $model */
      $model = new $modelClass;
      $query = DB::table($model->getTable())->where('site_id', $site->id);

      return [
        'count' => (clone $query)->count(),
        'updated_at' => (clone $query)->max('updated_at'),
      ];
    })->all();

    $state['public_origin_and_mount'] = $this->pageRouteResolver->homeUrl(null, $site);
    // Pivot updates can share a timestamp with the previous value and bypass model events.
    $state['enabled_languages'] = $site->enabledLocales()->orderBy('code')->get()
      ->map(fn ($locale) => [$locale->id, $locale->code, $locale->is_default])->all();

    return hash('sha256', json_encode($state, JSON_THROW_ON_ERROR));
  }
}
