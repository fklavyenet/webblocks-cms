<?php

namespace WebBlocks\Cms\Support\Sites\ExportImport;

use Illuminate\Support\Collection;
use Illuminate\Support\Enumerable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Finder\SplFileInfo;
use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Models\BlockButtonTranslation;
use WebBlocks\Cms\Models\BlockContactFormTranslation;
use WebBlocks\Cms\Models\BlockGalleryItemTranslation;
use WebBlocks\Cms\Models\BlockImageTranslation;
use WebBlocks\Cms\Models\BlockMedia as BlockAsset;
use WebBlocks\Cms\Models\BlockTextTranslation;
use WebBlocks\Cms\Models\EmbeddedApplication;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Media;
use WebBlocks\Cms\Models\MediaFolder;
use WebBlocks\Cms\Models\NavigationItem;
use WebBlocks\Cms\Models\NavigationItemTranslation;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\PageAsset;
use WebBlocks\Cms\Models\PageSlot;
use WebBlocks\Cms\Models\PageTranslation;
use WebBlocks\Cms\Models\SharedSlot;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Models\SiteVariable;
use WebBlocks\Cms\Support\Appearance\SiteAppearanceTransfer;
use WebBlocks\Cms\Support\Contact\ContactFormFields;
use WebBlocks\Cms\Support\Pages\PageAssetPathValidator;
use WebBlocks\Cms\Support\Pages\PublicPageAccess;
use WebBlocks\Cms\Support\SharedSlots\SharedSlotSourcePageManager;

class SiteExportDataBuilder
{
  public function __construct(
    private readonly SharedSlotSourcePageManager $sharedSlotSourcePageManager,
    private readonly PageAssetPathValidator $pageAssetPathValidator,
  ) {}

  /**
   * @param  list<int>|null  $pageIds  Only these pages, or null for all of them.
   */
  public function build(Site $site, bool $includesMedia, ?array $pageIds = null, bool $stream = false): array
  {
    $read = fn ($query) => $stream ? TransferQuery::rows($query) : $query->get();
    $finish = fn ($rows) => $stream ? $rows : $rows->all();
    if ($stream) {
      $metadataRows = SharedSlot::query()->where('site_id', $site->id)->count()
        + $site->siteDomains()->count() + $site->siteLocales()->count();
      TransferMemory::requireBytes($metadataRows * 16384 + 1048576);
    }
    $site = $site->loadMissing(['siteLocales', 'locales', 'siteDomains']);
    $sharedSlots = SharedSlot::query()
      ->where('site_id', $site->id)
      ->orderBy('id')
      ->get();
    $sharedSlotSourcePages = $sharedSlots
      ->mapWithKeys(fn (SharedSlot $sharedSlot) => [$sharedSlot->id => $this->sharedSlotSourcePageManager->findFor($sharedSlot)])
      ->filter(fn (?Page $page) => $page instanceof Page);
    // A null selection means the whole site, which keeps the CLI and the API
    // exporting exactly what they did before the picker existed. Everything
    // downstream keys off these ids, so blocks, translations and slots follow
    // the selection without any further filtering.
    $pagesQuery = Page::query()
      ->where('site_id', $site->id)
      ->where('page_type', '!=', Page::TYPE_SHARED_SLOT_SOURCE)
      ->when(Schema::hasTable('wbcms_system_pages'),
        fn ($query) => $query->where(fn ($pages) => $pages->where('page_type', '!=', Page::TYPE_SYSTEM)->orWhereHas('systemPage')),
        fn ($query) => $query->where('page_type', '!=', Page::TYPE_SYSTEM))
      ->when($pageIds !== null, fn ($query) => $query->whereIn('id', $pageIds))
      ->with(['translations', 'slots.slotType', 'pageType', 'layout'])
      ->orderBy('id');
    $pages = $read($pagesQuery);
    // Subqueries keep large selections out of PHP id arrays and SQL bindings.
    $pageIds = (clone $pagesQuery)->reorder()->select('wbcms_pages.id');
    $blockPageIds = Page::query()->where(function ($query) use ($pageIds, $sharedSlotSourcePages): void {
      $query->whereIn('id', $pageIds)->orWhereIn('id', $sharedSlotSourcePages->pluck('id'));
    })->select('wbcms_pages.id');
    $blocksQuery = Block::query()->whereIn('page_id', $blockPageIds)
      ->with(['blockType', 'slotType'])->orderBy('id');
    $blocks = $read($blocksQuery);
    $blockIds = (clone $blocksQuery)->reorder()->select('wbcms_blocks.id');
    $applicationHandles = $blocks->map(function (Block $block): string {
      $settings = $block->settings;
      if (! is_array($settings)) {
        $settings = json_decode((string) $block->serializedSettings(), true);
      }

      return trim((string) data_get($settings, 'application_handle', ''));
    })->filter()->unique()->values()->all();
    $embeddedApplications = $read(EmbeddedApplication::query()
      ->whereIn('handle', $applicationHandles)->orderBy('handle'));
    $navigationItems = $read(NavigationItem::query()->where('site_id', $site->id)->orderBy('id'));
    $siteVariables = $read($site->siteVariables()->getQuery()->orderBy('sort_order')->orderBy('id'));
    $pageAssets = $read(PageAsset::query()->whereIn('page_id', $pageIds)->orderBy('sort_order')->orderBy('id'));
    $allSitePublicAssets = $this->sitePublicAssetsFor($site);
    $sitePublicAssets = $includesMedia
      ? $allSitePublicAssets
      : $allSitePublicAssets->filter(fn (array $asset): bool => str_starts_with((string) ($asset['sub_path'] ?? ''), 'applications/'))->values();
    $assetIds = DB::table('wbcms_blocks')->whereIn('page_id', $blockPageIds)->select('media_id')
      ->union(DB::table('wbcms_sites')->where('id', $site->id)->select('favicon_media_id'))
      ->union(DB::table('wbcms_sites')->where('id', $site->id)->select('dark_favicon_media_id'))
      ->union(DB::table('wbcms_block_media')->whereIn('block_id', $blockIds)->select('media_id'))
      ->union(DB::table('wbcms_page_translations')->whereIn('page_id', $pageIds)->select('og_image_media_id'));
    $assets = $includesMedia ? $read(Media::query()->whereIn('id', $assetIds)->orderBy('id')) : collect();
    $assetFolders = $includesMedia ? $this->mediaFoldersFor($assets) : collect();
    $locales = Locale::query()->whereIn('id', $site->siteLocales->pluck('locale_id'))->orderBy('id')->get();
    $translationQueries = [
      'text' => BlockTextTranslation::query()->whereIn('block_id', $blockIds)->orderBy('block_id')->orderBy('id'),
      'button' => BlockButtonTranslation::query()->whereIn('block_id', $blockIds)->orderBy('block_id')->orderBy('id'),
      'image' => BlockImageTranslation::query()->whereIn('block_id', $blockIds)->orderBy('block_id')->orderBy('id'),
      'contact' => BlockContactFormTranslation::query()->whereIn('block_id', $blockIds)->orderBy('block_id')->orderBy('id'),
    ];
    $galleryQuery = BlockGalleryItemTranslation::query()->whereIn('block_media_id', BlockAsset::query()->whereIn('block_id', $blockIds)->select('id'))->orderBy('block_media_id')->orderBy('id');
    $navigationTranslationsQuery = NavigationItemTranslation::query()->whereIn('navigation_item_id', NavigationItem::query()->where('site_id', $site->id)->select('id'))->orderBy('navigation_item_id')->orderBy('id');

    return [
      'appearance' => app(SiteAppearanceTransfer::class)->export($site),
      // Everything the Edit Site form owns travels with the site. Carrying only
      // name/handle/domain silently dropped five of its nine tabs, so an
      // imported site lost its brand palette and fell back to the product
      // default theme while looking, in the admin, like a complete import.
      // Media references are ids in the source install: they are exported as
      // given and remapped on import through the asset map.
      'site' => [
        'id' => $site->id,
        'name' => $site->name,
        'handle' => $site->handle,
        'domain' => $site->domain,
        'is_primary' => (bool) $site->is_primary,
        'display_name' => $site->display_name,
        'tagline' => $site->tagline,
        'favicon_media_id' => $site->favicon_media_id,
        'dark_favicon_media_id' => $site->dark_favicon_media_id,
        'social_image_media_id' => $site->social_image_media_id,
        'seo_title' => $site->seo_title,
        'seo_description' => $site->seo_description,
        'seo_keywords' => $site->seo_keywords,
        'contact_recipient_email' => $site->contact_recipient_email,
        'timezone' => $site->timezone,
        'public_theme_preset' => $site->public_theme_preset,
        'custom_head_html' => $site->custom_head_html,
        'brand_accent' => $site->brand_accent,
        'brand_accent_secondary' => $site->brand_accent_secondary,
        'brand_surface' => $site->brand_surface,
        'brand_text' => $site->brand_text,
        'brand_font_heading' => $site->brand_font_heading,
        'brand_font_body' => $site->brand_font_body,
        'created_at' => $site->created_at?->toDateTimeString(),
        'updated_at' => $site->updated_at?->toDateTimeString(),
      ],
      'site_domains' => $site->siteDomains->sortBy(fn ($siteDomain) => sprintf('%d-%s', $siteDomain->is_primary ? 0 : 1, $siteDomain->domain))->values()->map(fn ($siteDomain) => [
        'id' => $siteDomain->id,
        'site_id' => $siteDomain->site_id,
        'domain' => $siteDomain->domain,
        'is_primary' => (bool) $siteDomain->is_primary,
        'redirect_to_primary' => (bool) $siteDomain->redirect_to_primary,
        'status' => $siteDomain->status,
        'created_at' => $siteDomain->created_at?->toDateTimeString(),
        'updated_at' => $siteDomain->updated_at?->toDateTimeString(),
      ])->pipe($finish),
      'locales' => $locales->map(fn (Locale $locale) => [
        'id' => $locale->id,
        'code' => $locale->code,
        'name' => $locale->name,
        'is_default' => (bool) $locale->is_default,
        'is_enabled' => (bool) $locale->is_enabled,
        'created_at' => $locale->created_at?->toDateTimeString(),
        'updated_at' => $locale->updated_at?->toDateTimeString(),
      ])->pipe($finish),
      'site_locales' => $site->siteLocales->sortBy('id')->values()->map(fn ($siteLocale) => [
        'id' => $siteLocale->id,
        'site_id' => $siteLocale->site_id,
        'locale_id' => $siteLocale->locale_id,
        'is_enabled' => (bool) $siteLocale->is_enabled,
        'created_at' => $siteLocale->created_at?->toDateTimeString(),
        'updated_at' => $siteLocale->updated_at?->toDateTimeString(),
      ])->pipe($finish),
      'site_variables' => $siteVariables->map(fn (SiteVariable $siteVariable) => [
        'id' => $siteVariable->id,
        'site_id' => $siteVariable->site_id,
        'key' => $siteVariable->key,
        'label' => $siteVariable->label,
        'value' => $siteVariable->value,
        'sort_order' => (int) $siteVariable->sort_order,
        'is_enabled' => (bool) $siteVariable->is_enabled,
        'created_at' => $siteVariable->created_at?->toDateTimeString(),
        'updated_at' => $siteVariable->updated_at?->toDateTimeString(),
      ])->pipe($finish),
      'site_public_assets' => $sitePublicAssets->pipe($finish),
      'embedded_applications' => $embeddedApplications->map(fn (EmbeddedApplication $application) => [
        'handle' => $application->handle,
        'name' => $application->name,
        'description' => $application->description,
        'version' => $application->version,
        'render_mode' => $application->render_mode,
        'entry_url' => $application->entry_url,
        'mount_element' => $application->mount_element,
        'mount_classes' => $application->mount_classes,
        'css_assets' => $application->css_assets,
        'js_assets' => $application->js_assets,
        'supports' => $application->supports,
        'settings_schema' => $application->settings_schema,
        'is_enabled' => (bool) $application->is_enabled,
      ])->pipe($finish),
      'pages' => $pages->map(fn (Page $page) => [
        'id' => $page->id,
        'site_id' => $page->site_id,
        'title' => $page->defaultTranslation()?->name,
        'slug' => $page->defaultTranslation()?->slug,
        'page_type' => $page->page_type,
        'system_page_key' => $page->isSystemPage() ? $page->systemPage?->key : null,
        'page_type_slug' => $page->page_type_id ? optional($page->pageType)->slug : null,
        'layout_slug' => $page->layout_id ? optional($page->layout)->slug : null,
        'status' => app(PublicPageAccess::class)->protected($page) ? Page::STATUS_DRAFT : $page->status,
        'access_rule' => app(PublicPageAccess::class)->exportRule($page),
        'public_shell' => $page->publicShellPreset(),
        'settings' => Page::sanitizeSettings($page->settings),
        'created_at' => $page->created_at?->toDateTimeString(),
        'updated_at' => $page->updated_at?->toDateTimeString(),
      ])->pipe($finish),
      'page_translations' => $read(PageTranslation::query()->whereIn('page_id', $pageIds)->orderBy('id'))->map(fn (PageTranslation $translation) => [
        'id' => $translation->id,
        'page_id' => $translation->page_id,
        'locale_id' => $translation->locale_id,
        'name' => $translation->name,
        'slug' => $translation->slug,
        'path' => $translation->path,
        'seo_title' => $translation->seo_title,
        'seo_description' => $translation->seo_description,
        'seo_keywords' => $translation->seo_keywords,
        'list_excerpt' => $translation->list_excerpt,
        'og_title' => $translation->og_title,
        'og_description' => $translation->og_description,
        'og_image_media_id' => $includesMedia ? $translation->og_image_media_id : null,
        'created_at' => $translation->created_at?->toDateTimeString(),
        'updated_at' => $translation->updated_at?->toDateTimeString(),
      ])->pipe($finish),
      'page_slots' => $read(PageSlot::query()->whereIn('page_id', $pageIds)->orderBy('id')->with('slotType'))->map(fn (PageSlot $slot) => [
        'id' => $slot->id,
        'page_id' => $slot->page_id,
        'page_export_id' => $slot->page_id,
        'slot_type_id' => $slot->slot_type_id,
        'slot_type_slug' => optional($slot->slotType)->slug,
        'source_type' => $slot->runtimeSourceType(),
        'shared_slot_handle' => $slot->runtimeSourceType() === PageSlot::SOURCE_TYPE_SHARED_SLOT
          ? $slot->sharedSlot()->value('handle')
          : null,
        'sort_order' => $slot->sort_order,
        'settings' => $slot->serializedSettings(),
        'created_at' => $slot->created_at?->toDateTimeString(),
        'updated_at' => $slot->updated_at?->toDateTimeString(),
      ])->pipe($finish),
      'page_assets' => $pageAssets->map(fn (PageAsset $pageAsset) => [
        'id' => $pageAsset->id,
        'page_id' => $pageAsset->page_id,
        'type' => $pageAsset->type,
        'path' => $pageAsset->path,
        'load_position' => $pageAsset->load_position,
        'is_defer' => (bool) $pageAsset->is_defer,
        'is_async' => (bool) $pageAsset->is_async,
        'is_module' => (bool) $pageAsset->is_module,
        'is_enabled' => (bool) $pageAsset->is_enabled,
        'sort_order' => $pageAsset->sort_order,
        'created_at' => $pageAsset->created_at?->toDateTimeString(),
        'updated_at' => $pageAsset->updated_at?->toDateTimeString(),
      ])->pipe($finish),
      'shared_slots' => $sharedSlots->map(function (SharedSlot $sharedSlot) use ($sharedSlotSourcePages) {
        $sourcePage = $sharedSlotSourcePages->get($sharedSlot->id);

        return [
          'id' => $sharedSlot->id,
          'site_id' => $sharedSlot->site_id,
          'name' => $sharedSlot->name,
          'handle' => $sharedSlot->handle,
          'slot_name' => $sharedSlot->slot_name,
          'public_shell' => $sharedSlot->public_shell,
          'is_active' => (bool) $sharedSlot->is_active,
          'source_page_id' => $sourcePage?->id,
          'source_page_slug' => $sourcePage?->slug,
          'created_at' => $sharedSlot->created_at?->toDateTimeString(),
          'updated_at' => $sharedSlot->updated_at?->toDateTimeString(),
        ];
      })->pipe($finish),
      'blocks' => $blocks->map(fn (Block $block) => [
        'id' => $block->id,
        'page_id' => $block->page_id,
        'parent_id' => $block->parent_id,
        'type' => $block->type,
        'block_type_slug' => $block->blockType?->slug,
        'source_type' => $block->source_type,
        'slot' => $block->slot,
        'slot_type_slug' => $block->slotType?->slug,
        'sort_order' => $block->sort_order,
        'title' => $block->getRawOriginal('title'),
        'subtitle' => $block->getRawOriginal('subtitle'),
        'content' => $block->getRawOriginal('content'),
        'url' => $block->getRawOriginal('url'),
        'media_id' => $includesMedia ? $block->media_id : null,
        'variant' => $block->getRawOriginal('variant'),
        'meta' => $block->getRawOriginal('meta'),
        'settings' => $block->serializedSettings(),
        'status' => $block->status,
        'is_system' => (bool) $block->is_system,
        'created_at' => $block->created_at?->toDateTimeString(),
        'updated_at' => $block->updated_at?->toDateTimeString(),
      ])->pipe($finish),
      'block_media' => $includesMedia
        ? $read(BlockAsset::query()->whereIn('block_id', $blockIds)->orderBy('id'))->map(fn (BlockAsset $blockAsset) => [
          'id' => $blockAsset->id,
          'block_id' => $blockAsset->block_id,
          'media_id' => $blockAsset->media_id,
          'role' => $blockAsset->role,
          'position' => $blockAsset->position,
          ...$blockAsset->galleryDimensions(),
          'created_at' => $blockAsset->created_at?->toDateTimeString(),
          'updated_at' => $blockAsset->updated_at?->toDateTimeString(),
        ])->pipe($finish)
        : [],
      'block_text_translations' => $read(clone $translationQueries['text'])->map(fn ($translation) => [
        'id' => $translation->id,
        'block_id' => $translation->block_id,
        'locale_id' => $translation->locale_id,
        'title' => $translation->title,
        'eyebrow' => $translation->eyebrow,
        'subtitle' => $translation->subtitle,
        'content' => $translation->content,
        'meta' => $translation->meta,
        'created_at' => $translation->created_at?->toDateTimeString(),
        'updated_at' => $translation->updated_at?->toDateTimeString(),
      ])->values()->pipe($finish),
      'block_button_translations' => $read(clone $translationQueries['button'])->map(fn ($translation) => [
        'id' => $translation->id,
        'block_id' => $translation->block_id,
        'locale_id' => $translation->locale_id,
        'title' => $translation->title,
        'created_at' => $translation->created_at?->toDateTimeString(),
        'updated_at' => $translation->updated_at?->toDateTimeString(),
      ])->values()->pipe($finish),
      'block_image_translations' => $read(clone $translationQueries['image'])->map(fn ($translation) => [
        'id' => $translation->id,
        'block_id' => $translation->block_id,
        'locale_id' => $translation->locale_id,
        'caption' => $translation->caption,
        'alt_text' => $translation->alt_text,
        'created_at' => $translation->created_at?->toDateTimeString(),
        'updated_at' => $translation->updated_at?->toDateTimeString(),
      ])->values()->pipe($finish),
      'block_contact_form_translations' => $read(clone $translationQueries['contact'])->map(fn ($translation) => [
        'id' => $translation->id,
        'block_id' => $translation->block_id,
        'locale_id' => $translation->locale_id,
        'title' => $translation->title,
        'content' => $translation->content,
        'submit_label' => $translation->submit_label,
        'success_message' => $translation->success_message,
        'consent_label' => $translation->consent_label,
        ...$translation->only(ContactFormFields::LABELS),
        'created_at' => $translation->created_at?->toDateTimeString(),
        'updated_at' => $translation->updated_at?->toDateTimeString(),
      ])->values()->pipe($finish),
      'block_gallery_item_translations' => $read(clone $galleryQuery)->map(fn (BlockGalleryItemTranslation $translation) => [
        'id' => $translation->id,
        'block_media_id' => $translation->block_media_id,
        'locale_id' => $translation->locale_id,
        'alt_text' => $translation->alt_text,
        'caption' => $translation->caption,
        'overlay_title' => $translation->overlay_title,
        'overlay_text' => $translation->overlay_text,
        'created_at' => $translation->created_at?->toDateTimeString(),
        'updated_at' => $translation->updated_at?->toDateTimeString(),
      ])->values()->pipe($finish),
      'navigation_items' => $navigationItems->map(fn (NavigationItem $item) => [
        'id' => $item->id,
        'site_id' => $item->site_id,
        'menu_key' => $item->menu_key,
        'parent_id' => $item->parent_id,
        'page_id' => $item->page_id,
        'title' => $item->title,
        'link_type' => $item->link_type,
        'url' => $item->url,
        'target' => $item->target,
        'icon' => $item->icon,
        'position' => $item->position,
        'visibility' => $item->visibility,
        'is_system' => (bool) $item->is_system,
        'created_at' => $item->created_at?->toDateTimeString(),
        'updated_at' => $item->updated_at?->toDateTimeString(),
      ])->pipe($finish),
      'navigation_item_translations' => $read(clone $navigationTranslationsQuery)->map(fn (NavigationItemTranslation $translation) => [
        'id' => $translation->id,
        'navigation_item_id' => $translation->navigation_item_id,
        'locale_id' => $translation->locale_id,
        'title' => $translation->title,
        'created_at' => $translation->created_at?->toDateTimeString(),
        'updated_at' => $translation->updated_at?->toDateTimeString(),
      ])->values()->pipe($finish),
      'media_folders' => $assetFolders->map(fn (MediaFolder $folder) => [
        'id' => $folder->id,
        'parent_id' => $folder->parent_id,
        'name' => $folder->name,
        'slug' => $folder->slug,
        'created_at' => $folder->created_at?->toDateTimeString(),
        'updated_at' => $folder->updated_at?->toDateTimeString(),
      ])->pipe($finish),
      'media' => $assets->map(fn (Media $asset) => [
        'id' => $asset->id,
        'folder_id' => $asset->folder_id,
        'disk' => $asset->disk,
        'path' => $asset->path,
        'filename' => $asset->filename,
        'original_name' => $asset->original_name,
        'extension' => $asset->extension,
        'mime_type' => $asset->mime_type,
        'size' => $asset->size,
        'kind' => $asset->kind,
        'visibility' => $asset->visibility,
        'title' => $asset->title,
        'alt_text' => $asset->alt_text,
        'caption' => $asset->caption,
        'description' => $asset->description,
        'width' => $asset->width,
        'height' => $asset->height,
        'duration' => $asset->duration,
        'uploaded_by' => $asset->uploaded_by,
        'created_at' => $asset->created_at?->toDateTimeString(),
        'updated_at' => $asset->updated_at?->toDateTimeString(),
      ])->pipe($finish),
      'counts' => [
        'locales' => $locales->count(),
        'site_locales' => $site->siteLocales->count(),
        'site_variables' => $siteVariables->count(),
        'pages' => $pages->count(),
        'page_translations' => PageTranslation::query()->whereIn('page_id', $pageIds)->count(),
        'page_slots' => PageSlot::query()->whereIn('page_id', $pageIds)->count(),
        'page_assets' => $pageAssets->count(),
        'shared_slots' => $sharedSlots->count(),
        'blocks' => $blocks->count(),
        'block_media' => $includesMedia ? BlockAsset::query()->whereIn('block_id', $blockIds)->count() : 0,
        'block_text_translations' => (clone $translationQueries['text'])->count(),
        'block_button_translations' => (clone $translationQueries['button'])->count(),
        'block_image_translations' => (clone $translationQueries['image'])->count(),
        'block_contact_form_translations' => (clone $translationQueries['contact'])->count(),
        'block_gallery_item_translations' => (clone $galleryQuery)->count(),
        'navigation_items' => $navigationItems->count(),
        'navigation_item_translations' => (clone $navigationTranslationsQuery)->count(),
        'media_folders' => $assetFolders->count(),
        'media' => $assets->count(),
        'site_public_assets' => $sitePublicAssets->count(),
        'page_asset_files' => $includesMedia
          ? $pageAssets->filter(function (PageAsset $pageAsset): bool {
            try {
              $this->pageAssetPathValidator->relativePublicPath($pageAsset->path);

              return true;
            } catch (\InvalidArgumentException) {
              return false;
            }
          })->count()
          : 0,
      ],
    ];
  }

  /**
   * Every file under the site's public override directory.
   *
   * This used to name site.css and site.js and nothing else, which meant a
   * site whose CSS declared @font-face rules arrived without a single font
   * file — the stylesheet transferred, the faces it pointed at did not. The
   * directory is the unit the site owns, so the directory is what travels.
   *
   * `type` stays on the two canonical entries for older importers; the
   * relative path is what the current importer rebuilds the target from.
   */
  private function sitePublicAssetsFor(Site $site): Collection
  {
    $root = public_path('site'.DIRECTORY_SEPARATOR.$site->handle);

    if (! is_dir($root)) {
      return collect();
    }

    // Bound file metadata before File::allFiles() sorts/materializes it.
    $fileCount = 0;
    foreach (Finder::create()->files()->ignoreDotFiles(true)->in($root) as $file) {
      TransferMemory::requireBytes(++$fileCount * 16384 + 1048576);
    }
    $files = collect(File::allFiles($root))
      ->sortBy(fn (SplFileInfo $file) => $file->getRelativePathname())
      ->values();

    $budget = (int) config('webblocks-cms.export.site_asset_max_bytes', 52428800);
    $total = $files->sum(fn (SplFileInfo $file) => $file->getSize());

    if ($total > $budget) {
      throw new RuntimeException(sprintf(
        'The site override directory is %s, over the %s export limit. Move large files out of public/site/%s or raise webblocks-cms.export.site_asset_max_bytes.',
        $this->humanBytes($total),
        $this->humanBytes($budget),
        $site->handle,
      ));
    }

    return $files->map(function (SplFileInfo $file) use ($site): array {
      $subPath = str_replace(DIRECTORY_SEPARATOR, '/', $file->getRelativePathname());

      return [
        'type' => match ($subPath) {
          'css/site.css' => 'css',
          'js/site.js' => 'js',
          default => null,
        },
        'sub_path' => $subPath,
        'path' => '/site/'.$site->handle.'/'.$subPath,
        'relative_path' => 'site/'.$site->handle.'/'.$subPath,
      ];
    })->values();
  }

  private function humanBytes(int $bytes): string
  {
    return $bytes >= 1048576
      ? round($bytes / 1048576, 1).' MB'
      : round($bytes / 1024).' KB';
  }

  private function mediaFoldersFor(Enumerable $assets): Collection
  {
    $folderIds = collect();
    foreach ($assets as $asset) {
      if ($asset->folder_id && ! $folderIds->has((int) $asset->folder_id)) {
        TransferMemory::requireBytes(($folderIds->count() + 1) * 16384 + 1048576);
        $folderIds->put((int) $asset->folder_id, (int) $asset->folder_id);
      }
    }
    $folderIds = $folderIds->values();

    if ($folderIds->isEmpty()) {
      return collect();
    }

    $folders = MediaFolder::query()->whereIn('id', $folderIds)->get()->keyBy('id');
    $allFolderIds = $folderIds->values();

    foreach ($folders as $folder) {
      $parentId = $folder->parent_id;

      while ($parentId) {
        TransferMemory::requireBytes(($allFolderIds->count() + 1) * 16384 + 1048576);
        $allFolderIds->push((int) $parentId);
        $parentId = MediaFolder::query()->whereKey($parentId)->value('parent_id');
      }
    }

    return MediaFolder::query()->whereIn('id', $allFolderIds->unique()->values())->orderBy('id')->get();
  }
}
