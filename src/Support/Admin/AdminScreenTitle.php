<?php

namespace WebBlocks\Cms\Support\Admin;

use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Support\PublicRendering\RequestMemo;
use WebBlocks\Cms\Support\Translations\AdminLocaleResolver;
use WebBlocks\Cms\Support\Translations\CmsTranslator;

/** Raw screen titles; the shared admin layout owns the browser product suffix. */
class AdminScreenTitle
{
  public static function make(string $key, ?string $name = null): string
  {
    $label = self::text($key);

    return $name === null || $name === '' ? $label : self::text('record', ['label' => $label, 'name' => $name]);
  }

  public static function context(string $parent, ?string $name): string
  {
    return $name === null || $name === '' ? $parent : self::text('context', ['parent' => $parent, 'name' => $name]);
  }

  public static function workspace(string $key, ?Site $site, ?string $allSites = null): string
  {
    return self::make($key, self::hasMultipleSites() ? ($site?->name ?? $allSites) : null);
  }

  public static function siteRecord(?Site $site, string $name): string
  {
    return $site && self::hasMultipleSites() ? self::context($site->name, $name) : $name;
  }

  public static function hasMultipleSites(): bool
  {
    return app(RequestMemo::class)->remember('admin-screen-title-sites', [], fn () => Site::query()->limit(2)->get(['id'])->count() > 1);
  }

  private static function text(string $key, array $replace = []): string
  {
    return app(CmsTranslator::class)->get('screen-titles.'.$key, app(AdminLocaleResolver::class)->locale(), $replace);
  }
}
