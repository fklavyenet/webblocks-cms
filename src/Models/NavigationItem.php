<?php

namespace WebBlocks\Cms\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;
use WebBlocks\Cms\Support\Consent\ConsentConfiguration;
use WebBlocks\Cms\Support\Consent\ConsentPreferencesLink;
use WebBlocks\Cms\Support\Navigation\NavigationItemRules;
use WebBlocks\Cms\Support\Pages\PageRouteResolver;
use WebBlocks\Cms\Support\Translations\AdminLocaleResolver;
use WebBlocks\Cms\Support\Translations\CmsTranslator;

class NavigationItem extends CmsModel
{
  use HasFactory;

  public const MENU_PRIMARY = 'primary';

  public const MENU_FOOTER = 'footer';

  public const MENU_MOBILE = 'mobile';

  public const MENU_LEGAL = 'legal';

  public const MENU_DOCS = 'docs';

  public const LINK_PAGE = 'page';

  public const LINK_CUSTOM_URL = 'custom_url';

  public const LINK_GROUP = 'group';

  public const LINK_COOKIE_SETTINGS = 'cookie_settings';

  public const VISIBILITY_VISIBLE = 'visible';

  public const VISIBILITY_HIDDEN = 'hidden';

  protected $fillable = [
    'site_id',
    'menu_key',
    'parent_id',
    'page_id',
    'title',
    'link_type',
    'url',
    'target',
    'icon',
    'position',
    'visibility',
    'is_system',
  ];

  protected function casts(): array
  {
    return [
      'is_system' => 'boolean',
    ];
  }

  protected static function booted(): void
  {
    static::creating(function (self $item): void {
      if (! $item->site_id && Schema::hasColumn($item->getTable(), 'site_id')) {
        $item->site_id = $item->page?->site_id
          ?? ($item->page_id ? Page::query()->whereKey($item->page_id)->value('site_id') : null)
          ?? Site::primary()?->id;
      }
    });

    static::saving(function (self $item): void {
      if (! $item->page_id) {
        return;
      }

      $pageSiteId = $item->page?->site_id
        ?? Page::query()->whereKey($item->page_id)->value('site_id');

      if (! $pageSiteId) {
        throw new \RuntimeException('Navigation page links must reference an existing page.');
      }

      if ($item->site_id && (int) $item->site_id !== (int) $pageSiteId) {
        throw new \RuntimeException('Linked page must belong to the same site as the navigation item.');
      }

      $item->site_id = $pageSiteId;
    });
  }

  public static function menuKeys(): array
  {
    return [self::MENU_PRIMARY, self::MENU_FOOTER, self::MENU_MOBILE, self::MENU_LEGAL, self::MENU_DOCS];
  }

  public static function menuOptions(): array
  {
    return [
      self::MENU_PRIMARY => 'Primary',
      self::MENU_FOOTER => 'Footer',
      self::MENU_MOBILE => 'Mobile',
      self::MENU_LEGAL => 'Legal',
      self::MENU_DOCS => 'Docs',
    ];
  }

  public static function linkTypes(): array
  {
    return [self::LINK_PAGE, self::LINK_CUSTOM_URL, self::LINK_GROUP, self::LINK_COOKIE_SETTINGS];
  }

  public static function destinationFields(string $type, ?int $pageId, ?string $url, ?string $target, ?string $emptyUrl = null): array
  {
    return [
      'page_id' => $type === self::LINK_PAGE ? $pageId : null,
      'url' => $type === self::LINK_CUSTOM_URL ? $url : $emptyUrl,
      'target' => match ($type) {
        self::LINK_GROUP => null,
        self::LINK_COOKIE_SETTINGS => '_self',
        default => $target,
      },
    ];
  }

  public static function overridesCookieDestination(?string $url, mixed $pageId, mixed $target): bool
  {
    return ($url !== null && $url !== '') || $pageId || ($target !== null && $target !== '_self');
  }

  public static function visibilities(): array
  {
    return [self::VISIBILITY_VISIBLE, self::VISIBILITY_HIDDEN];
  }

  public static function locations(): array
  {
    return self::menuKeys();
  }

  public function page(): BelongsTo
  {
    return $this->belongsTo(Page::class);
  }

  public function site(): BelongsTo
  {
    return $this->belongsTo(Site::class);
  }

  public function parent(): BelongsTo
  {
    return $this->belongsTo(self::class, 'parent_id');
  }

  public function children(): HasMany
  {
    return $this->hasMany(self::class, 'parent_id')->orderBy('position');
  }

  public function translations(): HasMany
  {
    return $this->hasMany(NavigationItemTranslation::class);
  }

  public function scopeVisible($query)
  {
    return $query->where('visibility', self::VISIBILITY_VISIBLE);
  }

  public function scopeActive($query)
  {
    return $this->scopeVisible($query);
  }

  public function scopeForSite($query, Site|int|null $site)
  {
    $siteId = $site instanceof Site ? $site->id : $site;

    if ($siteId) {
      return $query->where('site_id', $siteId);
    }

    return $query;
  }

  public function scopeForMenu($query, string $menuKey)
  {
    return $query->where('menu_key', $menuKey);
  }

  public function scopeForLocation($query, string $location)
  {
    return $this->scopeForMenu($query, $location);
  }

  public function scopeRoots($query)
  {
    return $query->whereNull('parent_id');
  }

  public function scopeOrdered($query)
  {
    return $query->orderBy('position')->orderBy('id');
  }

  public function resolvedTitle(?Locale $locale = null): string
  {
    return $this->resolveTitleForLocaleCode($locale?->code);
  }

  public function resolvedTitleForBlock(Block $block): string
  {
    $localeCode = $block->getAttribute('render_preview') ? $block->renderLocaleCode() : null;

    return $localeCode === null ? $this->resolvedTitle() : $this->resolveTitleForLocaleCode($localeCode);
  }

  private function resolveTitleForLocaleCode(?string $localeCode): string
  {
    $translatedTitle = $this->translatedTitle($localeCode);

    if ($this->link_type === self::LINK_COOKIE_SETTINGS && ! $translatedTitle && ! $this->title) {
      return app(ConsentPreferencesLink::class)->label($this->site, $localeCode ?? request()?->route('locale') ?? request()?->query('locale'));
    }

    return $translatedTitle
      ?? ($this->title ?: ($this->page?->name ?: ($this->link_type === self::LINK_GROUP ? 'Untitled Group' : (string) $this->url)));
  }

  public function resolvedLabel(?Locale $locale = null): string
  {
    return $this->resolvedTitle($locale);
  }

  public function translationForLocale(Locale|string|null $locale): ?NavigationItemTranslation
  {
    $code = $locale instanceof Locale
      ? $locale->code
      : Locale::normalizeCode((string) $locale);

    if ($code === null) {
      return null;
    }

    if ($this->relationLoaded('translations')) {
      return $this->translations->first(fn (NavigationItemTranslation $translation) => $translation->locale?->code === $code);
    }

    return $this->translations()
      ->whereHas('locale', fn ($query) => $query->where('code', $code))
      ->first();
  }

  private function translatedTitle(?string $localeCode): ?string
  {
    $requested = $localeCode ?? request()?->route('locale');

    if (! is_string($requested) || $requested === '') {
      return null;
    }

    $title = trim((string) $this->translationForLocale($requested)?->title);

    return $title !== '' ? $title : null;
  }

  public function resolvedUrlForBlock(Block $block): ?string
  {
    if ($this->link_type === self::LINK_PAGE
      && $block->getAttribute('render_preview')
      && request()?->routeIs('admin.pages.preview')
      && ($site = $block->renderSite())
      && ($page = $this->page)) {
      return app(PageRouteResolver::class)->previewMenuUrlFor($page, $block->renderLocaleCode(), $site);
    }

    return $this->resolvedUrl();
  }

  public function resolvedUrl(): ?string
  {
    $requestedLocale = request()?->route('locale');

    return match ($this->link_type) {
      self::LINK_PAGE => $this->page?->publicPath(is_string($requestedLocale) && $requestedLocale !== '' ? $requestedLocale : null),
      self::LINK_CUSTOM_URL => app(NavigationItemRules::class)->isSafeUrl((string) $this->url) ? $this->url : null,
      self::LINK_COOKIE_SETTINGS => app(ConsentConfiguration::class)->settings($this->site)['enabled']
        ? app(ConsentPreferencesLink::class)->url($this->site, is_string($requestedLocale) ? $requestedLocale : request()?->query('locale')) : null,
      default => null,
    };
  }

  public function sidebarIcon(): ?string
  {
    return IconCatalogItem::normalizeSlug($this->icon);
  }

  public function typeLabel(): string
  {
    return match ($this->link_type) {
      self::LINK_PAGE => 'Page',
      self::LINK_CUSTOM_URL => 'URL',
      self::LINK_GROUP => 'Group',
      self::LINK_COOKIE_SETTINGS => app(CmsTranslator::class)->admin('navigation_form.cookie_settings', app(AdminLocaleResolver::class)->locale()),
      default => 'Item',
    };
  }

  public function visibilityLabel(): string
  {
    return $this->visibility === self::VISIBILITY_HIDDEN ? 'Hidden' : 'Visible';
  }

  public function metaLabel(): string
  {
    $requestedLocale = request()?->route('locale');
    $pagePath = $this->page?->publicPath(is_string($requestedLocale) && $requestedLocale !== '' ? $requestedLocale : null);

    if ($this->link_type === self::LINK_PAGE) {
      if ($this->page?->name && $pagePath) {
        return $this->page->name.' '.$pagePath;
      }

      return $this->page?->name ?: ($pagePath ?: 'Linked page');
    }

    if ($this->link_type === self::LINK_CUSTOM_URL) {
      return $this->url ?: 'Custom URL';
    }

    if ($this->link_type === self::LINK_COOKIE_SETTINGS) {
      return $this->resolvedUrl() ?? $this->typeLabel();
    }

    return 'Dropdown group';
  }

  public function isVisible(): bool
  {
    return $this->visibility !== self::VISIBILITY_HIDDEN
      && ($this->link_type !== self::LINK_COOKIE_SETTINGS || $this->resolvedUrl() !== null);
  }
}
