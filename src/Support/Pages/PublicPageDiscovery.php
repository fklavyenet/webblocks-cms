<?php

namespace WebBlocks\Cms\Support\Pages;

use Illuminate\Support\Collection;
use WebBlocks\Cms\Models\AutomaticPageRule;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Support\Database\RequestSchema;
use WebBlocks\Cms\Support\Locales\LocaleResolver;
use WebBlocks\Cms\Support\PublicRendering\RequestMemo;

/** Shared discovery policy, separate from authorization and public route execution. */
class PublicPageDiscovery
{
  public function indexable(Page $page): bool
  {
    $settings = is_array($page->settings) ? $page->settings : [];
    $robots = strtolower((string) data_get($settings, 'seo.robots', data_get($settings, 'robots', '')));
    $redirect = data_get($settings, 'redirect.url') ?? data_get($settings, 'redirect.to')
      ?? data_get($settings, 'redirect_url') ?? data_get($settings, 'redirect_to');

    return ! $page->isSystemPage() && ! $page->isSharedSlotSourcePage()
      && ! app(PublicPageAccess::class)->protected($page)
      && ! filter_var(data_get($settings, 'seo.noindex', data_get($settings, 'noindex', false)), FILTER_VALIDATE_BOOL)
      && data_get($settings, 'indexable', true) !== false && ! str_contains($robots, 'noindex')
      && ! (is_string($redirect) && trim($redirect) !== '');
  }

  /** @return array<string, string> Enabled language URLs, without x-default. */
  public function urls(Page $page, Site $site, ?AutomaticPageRule $automatic = null, bool $preview = false): array
  {
    if ((int) $page->site_id !== (int) $site->id) {
      return [];
    }
    $published = $automatic
      ? $automatic->status === 'active' && (int) $automatic->site_id === (int) $site->id
      : $page->status === Page::STATUS_PUBLISHED;
    if (! $preview && (! $published || ! $this->indexable($page))) {
      return [];
    }
    $routes = app(PageRouteResolver::class);
    $urls = [];
    foreach ($this->locales($site) as $locale) {
      $url = $routes->urlFor($page, $locale, $site);
      if ($url && ($preview || ($automatic || ! $this->ownedByAutomaticRule($url, $site)))
        && ($preview || ! app(PublicRouteDiscovery::class)->redirects($url, $site))) {
        $urls[$locale->code] = $url;
      }
    }

    return $urls;
  }

  /** @param array<string, string> $urls @return array<string, string> */
  public function alternates(array $urls, Site $site): array
  {
    if (count($urls) < 2) {
      return [];
    }
    $default = $this->locales($site)->firstWhere('is_default', true);
    if ($default && isset($urls[$default->code])) {
      $urls['x-default'] = $urls[$default->code];
    }

    return $urls;
  }

  private function ownedByAutomaticRule(string $url, Site $site): bool
  {
    $rules = app(RequestMemo::class)->remember('discovery.automatic-rules', [$site->id], fn () => app(RequestSchema::class)->hasTable('wbcms_automatic_page_rules')
      ? AutomaticPageRule::query()->where('site_id', $site->id)->where('status', 'active')->get() : collect());
    $routes = app(PageRouteResolver::class);
    foreach ($rules as $rule) {
      foreach ($this->locales($site) as $locale) {
        if (str_starts_with($url, rtrim($routes->homeUrl($locale->code, $site), '/').$rule->base_path.'/')) {
          return true;
        }
      }
    }

    return false;
  }

  private function locales(Site $site): Collection
  {
    return app(LocaleResolver::class)->enabledForSite($site)
      ->sortBy(fn ($locale) => [! $locale->is_default, $locale->code])->values();
  }
}
