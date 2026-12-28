<?php

namespace WebBlocks\Cms\Http\Controllers\InternalContentApi;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use WebBlocks\Cms\Actions\Blocks\BatchUpdateBlockContent;
use WebBlocks\Cms\Actions\Blocks\MutatePageBlocks;
use WebBlocks\Cms\Actions\Blocks\PatchGalleryItems;
use WebBlocks\Cms\Actions\Blocks\SetBlockImage;
use WebBlocks\Cms\Actions\Blocks\SetBlockMobileMedia;
use WebBlocks\Cms\Actions\Blocks\UpdateBlockContent;
use WebBlocks\Cms\Actions\Locales\SaveLocale;
use WebBlocks\Cms\Actions\Media\CreateMediaFolder;
use WebBlocks\Cms\Actions\Pages\SavePageSettings;
use WebBlocks\Cms\Http\Requests\Admin\PrepareBrandMediaRequest;
use WebBlocks\Cms\Http\Requests\InternalContentApi\BatchUpdateBlockContentRequest;
use WebBlocks\Cms\Http\Requests\InternalContentApi\BlockMobileMediaRequest;
use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Models\BlockType;
use WebBlocks\Cms\Models\CmsApiToken;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Media;
use WebBlocks\Cms\Models\MediaFolder;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\PageLayout;
use WebBlocks\Cms\Models\PageSlot;
use WebBlocks\Cms\Models\SharedSlotBlock;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Models\SlotType;
use WebBlocks\Cms\Support\Blocks\BlockDeletionManager;
use WebBlocks\Cms\Support\Blocks\BlockLinkUrl;
use WebBlocks\Cms\Support\Blocks\BlockTranslationRegistry;
use WebBlocks\Cms\Support\Blocks\BlockTranslationWriter;
use WebBlocks\Cms\Support\Blocks\DarkLogo;
use WebBlocks\Cms\Support\Blocks\PageBlockStructure;
use WebBlocks\Cms\Support\BlockTypes\BlockSettingsValidator;
use WebBlocks\Cms\Support\BlockTypes\BlockTypeApiAuthoringPolicy;
use WebBlocks\Cms\Support\Contact\ContactConsentRequirements;
use WebBlocks\Cms\Support\Contact\ContactFormFields;
use WebBlocks\Cms\Support\ContentSources\ContentSourceAuthoring;
use WebBlocks\Cms\Support\ContentSources\ContentSourceAuthoringException;
use WebBlocks\Cms\Support\ContentSources\ContentSourceEditor;
use WebBlocks\Cms\Support\Icons\IconCatalog;
use WebBlocks\Cms\Support\InternalApiTokens\CmsApiTokenCapabilities;
use WebBlocks\Cms\Support\InternalContentApi\BlockSettingsPatchPolicy;
use WebBlocks\Cms\Support\InternalContentApi\DesignDirectionContract;
use WebBlocks\Cms\Support\InternalContentApi\DesignFixtureRegistry;
use WebBlocks\Cms\Support\InternalContentApi\InternalContentApiOperations;
use WebBlocks\Cms\Support\InternalContentApi\InternalContentApiPresenter;
use WebBlocks\Cms\Support\InternalContentApi\MediaContractRegistry;
use WebBlocks\Cms\Support\Locales\LocaleAuthoring;
use WebBlocks\Cms\Support\Locales\LocaleOptionCatalog;
use WebBlocks\Cms\Support\Locales\LocaleResolver;
use WebBlocks\Cms\Support\Media\BrandMedia;
use WebBlocks\Cms\Support\Media\MediaDeleter;
use WebBlocks\Cms\Support\Media\MediaInUseException;
use WebBlocks\Cms\Support\Media\MediaSearchMode;
use WebBlocks\Cms\Support\Media\MediaTransformService;
use WebBlocks\Cms\Support\Media\MediaUploader;
use WebBlocks\Cms\Support\Media\MediaUploadRules;
use WebBlocks\Cms\Support\Media\MediaUsageResolver;
use WebBlocks\Cms\Support\Media\RemoteMediaFetcher;
use WebBlocks\Cms\Support\Pages\PageDeleter;
use WebBlocks\Cms\Support\Pages\PageLayoutCatalog;
use WebBlocks\Cms\Support\Pages\PageLayoutManager;
use WebBlocks\Cms\Support\Pages\StagedPageTranslations;
use WebBlocks\Cms\Support\Plugins\PluginBlockCatalog;
use WebBlocks\Cms\Support\Users\AdminAuthorization;

class InternalContentResourceController extends Controller
{
  public function __construct(
    private readonly InternalContentApiPresenter $presenter,
    private readonly PageDeleter $pageDeleter,
    private readonly CmsApiTokenCapabilities $capabilities,
    private readonly MediaUploader $mediaUploader,
    private readonly RemoteMediaFetcher $remoteMediaFetcher,
    private readonly MediaDeleter $mediaDeleter,
    private readonly PluginBlockCatalog $pluginBlockCatalog,
    private readonly LocaleOptionCatalog $localeOptionCatalog,
    private readonly InternalContentApiOperations $operations,
    private readonly PageBlockStructure $blockStructure,
    private readonly BlockDeletionManager $blockDeletionManager,
    private readonly BlockTypeApiAuthoringPolicy $apiAuthoringPolicy,
    private readonly BlockTranslationRegistry $translationRegistry,
    private readonly BlockTranslationWriter $translationWriter,
    private readonly AdminAuthorization $adminAuthorization,
    private readonly ContentSourceAuthoring $contentSourceAuthoring,
    private readonly DesignDirectionContract $designDirectionContract,
    private readonly DesignFixtureRegistry $designFixtureRegistry,
  ) {}

  public function sites(): JsonResponse
  {
    $sites = Site::query()
      ->when(request()->attributes->has('cms_api_allowed_site_ids'), fn ($query) => $query->whereIn('id', request()->attributes->get('cms_api_allowed_site_ids')))
      ->with([
        'faviconMedia', 'darkFaviconMedia',
        'locales' => fn ($query) => $query->orderByDesc('is_default')->orderBy('name'),
        'socialImageMedia',
      ])
      ->primaryFirst()
      ->orderBy('name')
      ->get()
      ->map(fn (Site $site) => $this->presenter->site($site))
      ->values();

    return $this->ok(['sites' => $sites]);
  }

  public function locales(): JsonResponse
  {
    $locales = Locale::query()
      ->orderByDesc('is_default')
      ->orderBy('name')
      ->get()
      ->map(fn (Locale $locale) => $this->presenter->locale($locale))
      ->values();

    return $this->ok(['locales' => $locales]);
  }

  public function localeOptions(): JsonResponse
  {
    $installedCodes = Locale::query()->pluck('code')->all();
    $options = $this->localeOptionCatalog->options($installedCodes);

    return $this->ok([
      'locale_options' => $options,
      'count' => count($options),
      'selection_contract' => [
        'preferred_create_field' => 'locale_option',
        'accepted_locale_code_pattern' => Locale::CODE_PATTERN,
        'fallback_fields' => ['code', 'name'],
        'catalog_scope' => 'Curated standard language locales; use fallback fields for valid country variants or custom BCP 47 style tags.',
      ],
    ]);
  }

  public function storeLocale(Request $request): JsonResponse
  {
    $payload = $this->localePayloadWithSelectedOption($request);
    $validator = Validator::make($payload, LocaleAuthoring::rules(null) + [
      'is_enabled' => ['nullable', 'boolean'],
    ]);

    if ($validator->fails()) {
      return $this->validationErrors('invalid_locale_payload', 'Locale payload is invalid.', $validator->errors()->toArray());
    }

    try {
      $locale = app(SaveLocale::class)->execute($validator->validated(), requireEnabledDefault: true);
    } catch (ValidationException $exception) {
      return $this->validationErrors('invalid_locale_payload', 'Locale payload is invalid.', $exception->errors());
    }

    return response()->json([
      'ok' => true,
      'locale' => $this->presenter->locale($locale->fresh()),
      'writes' => [['type' => 'locale', 'id' => $locale->id]],
      'warnings' => [],
      'errors' => [],
    ], 201);
  }

  public function updateLocale(Request $request, Locale $locale): JsonResponse
  {
    $payload = $this->localePayloadWithSelectedOption($request);
    $validator = Validator::make($payload, LocaleAuthoring::rules($locale, partial: true) + [
      'is_enabled' => ['nullable', 'boolean'],
    ]);

    if ($validator->fails()) {
      return $this->validationErrors('invalid_locale_payload', 'Locale payload is invalid.', $validator->errors()->toArray());
    }

    try {
      $locale = app(SaveLocale::class)->execute($validator->validated(), $locale, requireEnabledDefault: true);
    } catch (ValidationException $exception) {
      return $this->validationErrors('invalid_locale_payload', 'Locale payload is invalid.', $exception->errors());
    }

    return $this->ok([
      'locale' => $this->presenter->locale($locale->fresh()),
      'writes' => [['type' => 'locale', 'id' => $locale->id]],
    ]);
  }

  public function pageLayouts(): JsonResponse
  {
    $layouts = PageLayout::query()
      ->with('layoutSlots.slotType')
      ->orderBy('sort_order')
      ->orderBy('name')
      ->get()
      ->map(fn (PageLayout $layout) => $this->presenter->pageLayout($layout))
      ->values();

    return $this->ok(['page_layouts' => $layouts]);
  }

  public function blockTypes(): JsonResponse
  {
    $blockTypes = BlockType::query()
      ->where('status', 'published')
      ->orderBy('sort_order')
      ->orderBy('name')
      ->get()
      ->pipe(fn ($blockTypes) => $this->pluginBlockCatalog->filterDiscoverableBlockTypes($blockTypes))
      ->map(fn (BlockType $blockType) => $this->apiBlockType($blockType))
      ->values();

    return $this->ok(['block_types' => $blockTypes]);
  }

  public function iconCatalog(Request $request, IconCatalog $iconCatalog): JsonResponse
  {
    $context = trim((string) $request->query('context', 'content'));
    $context = $context === '' ? 'content' : $context;

    if (! in_array($context, ['content', 'navigation'], true)) {
      return response()->json([
        'ok' => false,
        'code' => 'invalid_icon_catalog_context',
        'message' => 'Icon catalog context must be one of: content, navigation.',
        'warnings' => [],
        'errors' => [
          [
            'path' => 'context',
            'message' => 'Icon catalog context must be one of: content, navigation.',
          ],
        ],
      ], 422);
    }

    // Context tags rank suggestions; they do not prevent authors from choosing
    // another active catalog icon that better fits their content.
    $groups = $iconCatalog->groupedPickerOptions($context);

    $icons = $groups['suggested']
      ->map(fn (array $icon): array => $icon + ['suggested' => true])
      ->concat($groups['all']->map(fn (array $icon): array => $icon + ['suggested' => false]))
      ->map(fn (array $icon): array => [
        'slug' => $icon['slug'],
        'label' => $icon['label'],
        'context' => $context,
        'suggested' => $icon['suggested'],
      ])
      ->values();

    return $this->ok([
      'context' => $context,
      'icons' => $icons,
      'count' => $icons->count(),
      '_links' => [
        'self' => '/webadmin/api/icon-catalog?context='.$context,
        'content' => '/webadmin/api/icon-catalog?context=content',
        'navigation' => '/webadmin/api/icon-catalog?context=navigation',
        'content_contract' => '/webadmin/api/content-contract',
        'content_sources' => '/webadmin/api/content-sources',
        'content_source_preview' => '/webadmin/api/content-sources/{source}/preview',
      ],
    ]);
  }

  public function contentContract(): JsonResponse
  {
    $blockContracts = BlockType::query()
      ->where('status', 'published')
      ->orderBy('sort_order')
      ->orderBy('name')
      ->get()
      ->pipe(fn ($blockTypes) => $this->pluginBlockCatalog->filterDiscoverableBlockTypes($blockTypes))
      ->map(fn (BlockType $blockType) => $this->safeBlockContract($blockType))
      ->values();

    return $this->ok([
      'api' => [
        'prefix' => '/webadmin/api',
        'content_validate' => '/webadmin/api/content/validate',
        'content_apply' => '/webadmin/api/content/apply',
        'icon_catalog' => '/webadmin/api/icon-catalog?context=content',
        'media' => '/webadmin/api/media',
        'media_update' => '/webadmin/api/media/{media}',
        'block_update' => '/webadmin/api/blocks/{block}',
        'page_publish' => '/webadmin/api/pages/{page}/publish',
        'page_owned_blocks_publish' => '/webadmin/api/pages/{page}/publish-page-owned-blocks',
        'preview_url_template' => '/webadmin/pages/{page}/preview',
        'modes' => [
          'create_draft_page',
          'replace_existing_draft_page',
          'create_staged_update_for_published_page',
          'replace_staged_page_update',
          'promote_staged_page_update',
        ],
      ],
      'safety' => [
        'draft_only' => false,
        'apply_requires_explicit_user_approval' => true,
        'publishes' => false,
        'page_publish_default_includes_blocks' => false,
        'staged_updates_use_promote_not_page_publish' => true,
        'overwrites_existing_content' => false,
        'draft_slot_replacement' => true,
        'published_page_staged_updates' => true,
        'remote_fetch' => false,
        'media_import' => false,
      ],
      'draft_slot_replacement' => [
        'mode' => 'replace_existing_draft_page',
        'validate_url' => '/webadmin/api/content/validate',
        'apply_url' => '/webadmin/api/content/apply',
        'requires_capability' => 'content.apply',
        'requires_page_status' => Page::STATUS_DRAFT,
        'requires_safety_guard' => 'expected_path or expected_updated_at',
        'shared_slot_backed_slots' => 'rejected',
        'publishes' => false,
        'example' => [
          'plan' => [
            'mode' => 'replace_existing_draft_page',
            'site' => 'default',
            'locale' => 'en',
            'page' => [
              'id' => 123,
              'expected_path' => '/contact',
              'status' => 'draft',
            ],
            'replace_slots' => [
              'main' => [
                [
                  'type' => 'plain_text',
                  'translations' => [
                    'content' => 'Replacement draft content.',
                  ],
                ],
              ],
            ],
          ],
        ],
      ],
      'publishing' => [
        'publish_page_url_template' => '/webadmin/api/pages/{page}/publish',
        'publish_page_owned_blocks_url_template' => '/webadmin/api/pages/{page}/publish-page-owned-blocks',
        'requires_capability' => 'content.publish',
        'default_include_page_owned_blocks' => false,
        'include_page_owned_blocks_field' => 'include_page_owned_blocks',
        'shared_slot_cascade' => 'unsupported',
        'shared_slot_content' => 'excluded and must be reviewed separately',
        'staged_update_pages' => 'rejected; use content/apply mode promote_staged_page_update',
      ],
      'existing_block_updates' => [
        'update_url_template' => '/webadmin/api/blocks/{block}',
        'method' => 'PATCH',
        'requires_capability' => 'content.apply',
        'shared_slot_source_blocks_require_capability' => 'shared-slots.write',
        'purpose' => 'Update safe native fields on an existing structured block without changing the block tree.',
        'supported_native_fields' => [
          'content_bindings or settings.content_bindings',
          'content_collection or settings.content_collection',
          'media_id or asset_id for navbar-brand/sidebar-brand logo media',
          'media_id or asset_id for hero/section/card/cta/content_header/slide background media',
          'dark_logo_media_id for navbar-brand and sidebar-brand (null clears)',
          'mobile_media_id for slide/image/hero/section/card/cta/content_header/link-list-item; null clears the mobile override',
          'settings.url',
          'settings.target',
          'settings.aria_label',
          'settings.background_position',
          'settings.background_overlay',
          'translations.title',
          'translations.subtitle',
          'url',
          'variant',
        ],
        'rejected_fields' => [
          'parent_id',
          'slot_type_id',
          'block_type_id',
          'type',
          'sort_order',
          'children',
          'html',
          'remote_url',
          'source_url',
        ],
        'media_discovery' => 'Use GET /webadmin/api/media?kind=image before assigning logo media. Do not invent public file paths or use HTML fallback blocks for native logo fields.',
        'topology_changes' => 'Use content/validate and content/apply for creating, replacing, nesting, or reordering blocks.',
      ],
      'media_library' => app(MediaContractRegistry::class)->section(),
      'locales' => [
        'index_url' => '/webadmin/api/locales',
        'options_url' => '/webadmin/api/locale-options',
        'create_url' => '/webadmin/api/locales',
        'update_url_template' => '/webadmin/api/locales/{locale}',
        'write_requires_capability' => 'site-settings.write',
        'preferred_create_field' => 'locale_option',
        'supported_write_fields' => [
          'locale_option',
          'code',
          'name',
          'is_default',
          'is_enabled',
        ],
        'default_locale_behavior' => 'Default locales are forced enabled and demote the previous default through the normal CMS locale invariant.',
        'selection_policy' => 'Read locale_options first and send locale_option for standard language locale creation; code and name remain available for controlled country-variant or custom operator cases.',
        'migration_note' => 'For language-only corrections on an existing install, PATCH the existing locale id so page, block, and site locale relations keep their ids.',
      ],
      'site_assets' => [
        'css_url_template' => '/webadmin/api/sites/{site}/assets/css',
        'js_url_template' => '/webadmin/api/sites/{site}/assets/js',
        'read_requires_capability' => 'site-assets.read',
        'write_requires_capability' => 'site-assets.write',
        'checksum_required' => true,
        'css_mode_policy' => [
          'Read asset.guidance and asset.analysis.mode_awareness before editing site.css.',
          'Keep site.css token-first and mode-aware so WebBlocks UI Light/Dark/Auto mode remains consistent.',
          'Prefer public theme custom properties, inherited wb-* component styling, and semantic site custom properties over raw light/dark colors.',
          'Use native block settings for content, media, background media, icon tones, and layout roles before adding CSS.',
          'If custom colors are unavoidable, define semantic variables with both light and dark values tied to active mode selectors or public theme tokens.',
          'Treat asset.analysis.mode_awareness.status = warning as work to review, report, or fix before considering a migration or new site setup complete.',
        ],
        'do_not_use' => [
          'hard-coded page-wide light backgrounds',
          'hard-coded dark text on surfaces that should follow tokens',
          'white card overrides that ignore dark mode',
          'one-off dark-mode palettes when public theme tokens can express the design',
        ],
      ],
      'design_direction' => $this->designDirectionContract->section(),
      'design_fixtures' => $this->designFixtureRegistry->section(),
      'published_page_staged_updates' => [
        'create_mode' => 'create_staged_update_for_published_page',
        'replace_mode' => 'replace_staged_page_update',
        'promote_mode' => 'promote_staged_page_update',
        'validate_url' => '/webadmin/api/content/validate',
        'apply_url' => '/webadmin/api/content/apply',
        'create_requires_capability' => 'content.apply',
        'replace_requires_capability' => 'content.apply',
        'promote_requires_capability' => 'content.apply + content.publish',
        'source_page_status' => Page::STATUS_PUBLISHED,
        'staged_page_status' => Page::STATUS_DRAFT,
        'source_public_route' => 'preserved until explicit promote',
        'staged_public_route' => 'not public because staged page remains draft',
        'preview_url_template' => '/webadmin/pages/{page}/preview',
        'requires_safety_guard' => 'expected_source_path or expected_source_updated_at',
        'shared_slot_backed_slots' => 'rejected for replace/promote',
        'promote_blocks_status' => 'promoted page-owned blocks are written as published',
        'shared_slot_cascade' => 'unsupported',
        'storage' => 'draft page with settings.staged_update metadata',
        'reuse_policy' => 'Only one active draft staged update is kept per published source page. Repeating create_staged_update_for_published_page for the same source returns the existing active staged draft with data.reused_staged_update=true; use replace_staged_page_update for later content revisions.',
        'wrong_endpoint_guard' => 'POST /webadmin/api/pages/{staged_page}/publish is rejected for staged updates. Use content/apply with mode promote_staged_page_update.',
        'promote_action_discovery' => 'GET /webadmin/api/pages/{staged_page} returns _actions.promote with the exact guarded payload.',
        'successful_promote_cleanup' => 'Successful promotion deletes the technical staged page in the same transaction after source-page safety versions are captured.',
        'discard_action_discovery' => 'GET /webadmin/api/pages/{staged_page} returns _actions.discard. DELETE /webadmin/api/pages/{staged_page}/staged-update requires content.apply and accepts only an active draft staged update.',
        'example' => [
          'create' => [
            'plan' => [
              'mode' => 'create_staged_update_for_published_page',
              'site' => 'default',
              'locale' => 'en',
              'page' => [
                'id' => 123,
              ],
              'expected_source_path' => '/docs',
              'managed_slots' => ['main'],
            ],
          ],
          'replace' => [
            'plan' => [
              'mode' => 'replace_staged_page_update',
              'staged_page_id' => 456,
              'expected_source_page_id' => 123,
              'expected_source_path' => '/docs',
              'replace_slots' => [
                'main' => [
                  [
                    'type' => 'plain_text',
                    'translations' => [
                      'content' => 'Replacement staged content.',
                    ],
                  ],
                ],
              ],
            ],
          ],
          'promote' => [
            'plan' => [
              'mode' => 'promote_staged_page_update',
              'staged_page_id' => 456,
              'expected_source_page_id' => 123,
              'expected_source_path' => '/docs',
              'promote_slots' => ['main'],
            ],
          ],
        ],
      ],
      'discovery' => [
        'sites' => '/webadmin/api/sites',
        'locales' => '/webadmin/api/locales',
        'locale_options' => '/webadmin/api/locale-options',
        'page_layouts' => '/webadmin/api/page-layouts',
        'block_types' => '/webadmin/api/block-types',
        'media' => '/webadmin/api/media',
        'media_update' => '/webadmin/api/media/{media}',
        'block_update' => '/webadmin/api/blocks/{block}',
        'navigation_menus' => '/webadmin/api/navigation-menus',
        'shared_slots' => '/webadmin/api/shared-slots',
        'shared_slot_blocks_publish' => '/webadmin/api/shared-slots/{sharedSlot}/publish-blocks',
        'page_layout_slots_sync' => '/webadmin/api/pages/{page}/sync-layout-slots',
        'site_public_theme' => '/webadmin/api/sites/{site}/public-theme',
        'site_asset_css' => '/webadmin/api/sites/{site}/assets/css',
        'site_asset_js' => '/webadmin/api/sites/{site}/assets/js',
        'page_publish' => '/webadmin/api/pages/{page}/publish',
        'page_owned_blocks_publish' => '/webadmin/api/pages/{page}/publish-page-owned-blocks',
      ],
      'recommended_patterns' => [
        'marketing_homepage' => [
          'section -> container -> grid(ratio: lead-left|lead-right) -> stack + image for an open editorial hero',
          'hero(layout: full-bleed) for one deliberate edge-to-edge photographic opening band',
          'section(flow: overlap-previous) after one dominant band when the direction calls for a controlled rhythm break',
          'section -> container -> columns(variant: plain) -> column_item for qualities, principles, and benefits',
          'section -> container -> alternating grid -> image + stack for narrative content',
          'section -> container -> grid -> card -> card_body only for independently bounded entities',
          'section -> container -> split|cluster -> content_header + button_link for an open CTA band',
          'section -> container -> cta only when the promotion is an independently bounded offer or interactive surface',
        ],
        'avoid' => [
          'single rich-text blob for a full page',
          'trusted html fallback when structured blocks can represent the content',
          'full-width hero/cta without a container unless intentionally edge-to-edge',
          'three cards merely because the source has three short items',
          'card or bordered panel used merely to organize a hero, section, CTA, navigation group, footer column, stat, or editorial split',
          'repeating equally weighted section -> heading -> grid -> card bands',
        ],
      ],
      'block_contracts' => $blockContracts,
    ]);
  }

  public function pages(Request $request): JsonResponse
  {
    $pages = Page::query()
      ->when($request->attributes->has('cms_api_allowed_site_ids'), fn ($query) => $query->whereIn('site_id', $request->attributes->get('cms_api_allowed_site_ids')))
      ->with(['site.locales', 'translations.locale', 'slots.slotType'])
      ->withCount(['slots', 'blocks'])
      ->when($request->filled('site'), function ($query) use ($request) {
        $site = (string) $request->query('site');

        $query->whereHas('site', fn ($siteQuery) => is_numeric($site)
          ? $siteQuery->whereKey((int) $site)
          : $siteQuery->where('handle', $site));
      })
      ->when($request->filled('status'), fn ($query) => $query->where('status', (string) $request->query('status')))
      ->orderByDesc('created_at')
      ->limit(min(max((int) $request->query('limit', 50), 1), 100))
      ->get()
      ->map(fn (Page $page) => $this->presenter->page($page))
      ->values();

    return $this->ok(['pages' => $pages]);
  }

  public function page(Request $request, Page $page): JsonResponse
  {
    $page->load([
      'site.locales',
      'translations.locale',
      'slots.slotType',
      'blocks.blockType',
      'blocks.blockAssets.asset',
      'blocks.slotType',
      'blocks.textTranslations',
      'blocks.buttonTranslations',
      'blocks.imageTranslations',
      'blocks.contactFormTranslations',
    ]);

    $payload = $this->presenter->page($page, true);
    $actions = $this->stagedUpdateActions($request, $page);

    if ($actions !== []) {
      $payload['_actions'] = $actions;
    }

    return $this->ok(['page' => $payload]);
  }

  private function stagedUpdateActions(Request $request, Page $page): array
  {
    $metadata = $page->settings['staged_update'] ?? null;

    if (! is_array($metadata) || ($metadata['type'] ?? null) !== 'published_page_update') {
      return [];
    }

    $token = $request->attributes->get('cms_api_token');
    $canPromote = $this->capabilities->has($token, CmsApiTokenCapabilities::CONTENT_APPLY)
      && $this->capabilities->has($token, CmsApiTokenCapabilities::CONTENT_PUBLISH);
    $isActiveDraft = $page->status === Page::STATUS_DRAFT && ($metadata['state'] ?? null) === 'draft';
    $managedSlots = is_array($metadata['managed_slots'] ?? null)
      ? array_values(array_filter($metadata['managed_slots'], 'is_string'))
      : [];

    return [
      'discard' => [
        'method' => 'DELETE',
        'url' => '/webadmin/api/pages/'.$page->id.'/staged-update',
        'available' => $this->capabilities->has($token, CmsApiTokenCapabilities::CONTENT_APPLY) && $isActiveDraft,
        'required_capabilities' => [CmsApiTokenCapabilities::CONTENT_APPLY],
        'required_state' => [
          'page_status' => Page::STATUS_DRAFT,
          'staged_update_state' => 'draft',
        ],
      ],
      'promote' => [
        'method' => 'POST',
        'url' => '/webadmin/api/content/apply',
        'available' => $canPromote && $isActiveDraft,
        'translation_changes' => app(StagedPageTranslations::class)->changes($page),
        'required_capabilities' => [
          CmsApiTokenCapabilities::CONTENT_APPLY,
          CmsApiTokenCapabilities::CONTENT_PUBLISH,
        ],
        'required_state' => [
          'page_status' => Page::STATUS_DRAFT,
          'staged_update_state' => 'draft',
        ],
        'body' => [
          'plan' => [
            'mode' => 'promote_staged_page_update',
            'staged_page_id' => $page->id,
            'expected_source_page_id' => $metadata['source_page_id'] ?? null,
            'expected_source_path' => $metadata['source_path'] ?? null,
            'promote_slots' => $managedSlots,
          ],
        ],
      ],
      'page_publish' => [
        'available' => false,
        'method' => 'POST',
        'url' => '/webadmin/api/pages/'.$page->id.'/publish',
        'reason' => 'This page is a staged update. Use _actions.promote instead of page publish.',
      ],
    ];
  }

  public function deletePage(Page $page): JsonResponse
  {

    $pageId = $page->id;

    $this->pageDeleter->delete($page);

    Log::info('Internal Content API page deleted.', [
      'page_id' => $pageId,
      'type' => 'page',
    ]);

    return response()->json([
      'ok' => true,
      'deleted' => [
        'type' => 'page',
        'id' => $pageId,
      ],
      'warnings' => [],
      'errors' => [],
    ]);
  }

  public function discardStagedUpdate(Page $page): JsonResponse
  {
    $metadata = is_array($page->settings) ? ($page->settings['staged_update'] ?? null) : null;

    if (
      $page->status !== Page::STATUS_DRAFT
      || ! is_array($metadata)
      || ($metadata['type'] ?? null) !== 'published_page_update'
      || ($metadata['state'] ?? 'draft') !== 'draft'
    ) {
      return response()->json([
        'ok' => false,
        'warnings' => [],
        'errors' => [[
          'path' => 'page.staged_update',
          'code' => 'page_not_active_staged_update',
          'message' => 'Only an active draft staged update can be discarded through this endpoint.',
        ]],
      ], 422);
    }

    $pageId = $page->id;
    $sourcePageId = $metadata['source_page_id'] ?? null;

    $this->pageDeleter->delete($page);

    Log::info('Internal Content API staged update discarded.', [
      'staged_page_id' => $pageId,
      'source_page_id' => $sourcePageId,
    ]);

    return response()->json([
      'ok' => true,
      'discarded' => [
        'type' => 'staged_page_update',
        'id' => $pageId,
        'source_page_id' => $sourcePageId,
      ],
      'warnings' => [],
      'errors' => [],
    ]);
  }

  /**
   * Writes a page's Page Layout (public_shell).
   *
   * The admin edit form could always change this; the Internal Content API
   * could only set it at page creation. Changing an existing page's layout
   * requires this exact write once the layout itself needs no other content
   * change. Existing content and Shared Slot bindings must remain compatible.
   * Columns sidebars can be selected explicitly. Use sync-layout-slots to
   * add other missing layout slots.
   */
  public function updatePageLayout(Request $request, Page $page): JsonResponse
  {
    $layouts = app(PageLayoutManager::class);
    $allowedHandles = $layouts->activeHandles();
    $layout = $layouts->layoutSettings($request->input('layout', $request->input('handle')));
    $sidebars = $request->validate([
      'column_sidebars' => ['sometimes', 'array', 'list', 'max:2'],
      'column_sidebars.*' => ['distinct', Rule::in(PageLayoutCatalog::COLUMN_SIDEBARS)],
    ]);
    if (array_key_exists('column_sidebars', $sidebars) && $layout['public_shell'] !== 'columns') {
      return $this->validationError('page.column_sidebars', 'Sidebars can only be selected for Columns.', 'invalid_page_layout');
    }

    if (! in_array($layout['public_shell'], $allowedHandles, true)) {
      if ($layout['public_shell'] === $page->publicShellPreset()) {
        return $this->ok(['page' => $this->presenter->page($page), 'writes' => []]);
      }

      return $this->validationError(
        'page.layout',
        'Layout must be one of: '.implode(', ', $allowedHandles).'.',
        'invalid_page_layout',
      );
    }

    try {
      app(SavePageSettings::class)->execute($page, ['settings' => $layout], $sidebars['column_sidebars'] ?? null,
        source: 'internal-content-api');
    } catch (ValidationException $exception) {
      $path = array_key_exists('column_sidebars', $exception->errors()) ? 'page.column_sidebars' : 'page.layout';

      return $this->validationError($path, $exception->validator->errors()->first(), 'layout_slot_in_use');
    }

    return response()->json([
      'ok' => true,
      'page' => $this->presenter->page($page->fresh()),
      'writes' => [['type' => 'page_layout', 'id' => $page->id]],
      'warnings' => [],
      'errors' => [],
    ]);
  }

  public function blocks(Request $request): JsonResponse
  {
    $blocks = Block::query()
      ->when($request->attributes->has('cms_api_allowed_site_ids'), fn ($query) => $query->whereHas('page', fn ($pageQuery) => $pageQuery->whereIn('site_id', $request->attributes->get('cms_api_allowed_site_ids'))))
      ->with(['blockType', 'slotType', 'media', 'blockAssets.asset', 'textTranslations', 'buttonTranslations', 'imageTranslations', 'contactFormTranslations'])
      ->when($request->filled('page'), fn ($query) => $query->where('page_id', (int) $request->query('page')))
      ->whereNull('parent_id')
      ->orderBy('sort_order')
      ->orderBy('id')
      ->limit(min(max((int) $request->query('limit', 100), 1), 200))
      ->get()
      ->map(fn (Block $block) => $this->presenter->block($block, false))
      ->values();

    return $this->ok(['blocks' => $blocks]);
  }

  public function block(Block $block): JsonResponse
  {
    $block->load([
      'blockType',
      'slotType',
      'media',
      'blockAssets.asset',
      'textTranslations',
      'buttonTranslations',
      'imageTranslations',
      'contactFormTranslations',
      'children.blockType',
      'children.slotType',
      'children.media',
      'children.blockAssets.asset',
      'children.textTranslations',
      'children.buttonTranslations',
      'children.imageTranslations',
      'children.contactFormTranslations',
    ]);

    return $this->ok(['block' => $this->presenter->block($block)]);
  }

  public function mediaFolders(Request $request): JsonResponse
  {
    if (! $this->hasAnyCapability($request, [CmsApiTokenCapabilities::MEDIA_READ, CmsApiTokenCapabilities::CONTENT_READ])) {
      return $this->capabilityError(CmsApiTokenCapabilities::MEDIA_READ, 'Reading Media Library records requires media.read.');
    }

    $user = $request->attributes->get('cms_api_user');

    return $this->ok([
      'media_folders' => MediaFolder::query()
        ->when(
          $user,
          fn ($query) => $query->withCount([
            'media' => fn ($mediaQuery) => $this->adminAuthorization->scopeMediaForUser($mediaQuery, $user),
          ]),
          fn ($query) => $query->withCount('media'),
        )
        ->orderBy('name')
        ->get()
        ->map(fn (MediaFolder $folder) => $this->presenter->mediaFolder($folder))
        ->values(),
    ]);
  }

  /**
   * Uploads could always be filed into a folder, but only one an operator had
   * already made: folder_id resolved against existing rows and there was no way
   * to add one. A tool could fill the Media Library and never organize it.
   */
  public function storeMediaFolder(Request $request): JsonResponse
  {
    $validator = Validator::make($request->json()->all(), [
      'name' => ['required', 'string', 'max:255'],
      'slug' => ['nullable', 'string', 'max:255'],
      'parent_id' => ['nullable', 'integer', 'exists:wbcms_media_folders,id'],
    ]);

    if ($validator->fails()) {
      return $this->validationErrors('invalid_media_folder', 'The media folder payload is not valid.', $validator->errors()->toArray());
    }

    $data = $validator->validated();
    $name = trim($data['name']);
    $slug = CreateMediaFolder::slug($name, trim((string) ($data['slug'] ?? '')));
    $folder = app(CreateMediaFolder::class)->execute($name, $slug, $data['parent_id'] ?? null);

    if (! $folder->wasRecentlyCreated) {
      return response()->json([
        'ok' => false,
        'code' => 'media_folder_exists',
        'message' => 'A folder with this name already exists here. Use it instead of creating a duplicate.',
        'media_folder' => $this->presenter->mediaFolder($folder),
        'warnings' => [],
        'errors' => [['path' => 'name', 'message' => 'Folder '.$folder->id.' already uses this name under the same parent.']],
      ], 422);
    }

    return response()->json([
      'ok' => true,
      'media_folder' => $this->presenter->mediaFolder($folder->fresh()),
      'writes' => [['type' => 'media_folder', 'id' => $folder->id]],
      'warnings' => [],
      'errors' => [],
    ], 201);
  }

  public function media(Request $request): JsonResponse
  {
    if (! $this->hasAnyCapability($request, [CmsApiTokenCapabilities::MEDIA_READ, CmsApiTokenCapabilities::CONTENT_READ])) {
      return $this->capabilityError(CmsApiTokenCapabilities::MEDIA_READ, 'Reading Media Library records requires media.read.');
    }

    // Existing API callers use SQL LIKE patterns when no mode is supplied.
    $searchMode = MediaSearchMode::fromInput($request->query('search_mode', MediaSearchMode::Pattern->value));
    if ($searchMode === null) {
      return $this->validationError('search_mode', 'Search mode must be literal or pattern.', 'invalid_media_search_mode');
    }

    $media = Media::query()
      ->when($request->attributes->get('cms_api_user'), fn ($query, $user) => $this->adminAuthorization->scopeMediaForUser($query, $user))
      ->when($request->filled('kind'), fn ($query) => $query->where('kind', (string) $request->query('kind')))
      ->when($request->boolean('image_only'), fn ($query) => $query->where('kind', Media::KIND_IMAGE))
      ->when($request->filled('search'), fn ($query) => $query->matchingText(
        trim((string) $request->query('search')), ['title', 'filename', 'original_name', 'alt_text'], literal: $searchMode === MediaSearchMode::Literal,
      ))
      ->orderByDesc('created_at')
      ->orderByDesc('id')
      ->limit(min(max((int) $request->query('limit', 50), 1), 100))
      ->get()
      ->map(fn (Media $media) => $this->presenter->media($media))
      ->values();

    return $this->ok(['media' => $media]);
  }

  public function updateMedia(Request $request, Media $media): JsonResponse
  {
    $blockedFields = array_values(array_intersect(array_keys($request->all()), [
      'id',
      'folder_id',
      'disk',
      'path',
      'filename',
      'original_name',
      'extension',
      'mime_type',
      'size',
      'kind',
      'visibility',
      'width',
      'height',
      'duration',
      'uploaded_by',
      'remote_url',
      'source_url',
      'file',
      'upload',
      'delete',
      'replace',
    ]));

    if ($blockedFields !== []) {
      return response()->json([
        'ok' => false,
        'code' => 'unsupported_media_update_fields',
        'message' => 'Media API updates may only change safe descriptive metadata.',
        'blocked_fields' => $blockedFields,
        'warnings' => [],
        'errors' => [
          [
            'path' => implode(',', $blockedFields),
            'message' => 'Use the browser admin Media Library for file replacement, upload, delete, storage, folder, or binary changes.',
          ],
        ],
      ], 422);
    }

    $input = $request->only(array_keys(MediaUploadRules::METADATA_LIMITS));

    if ($input === []) {
      return $this->validationError('media', 'Provide at least one safe media metadata field: title, alt_text, caption, or description.');
    }

    $validator = Validator::make($input, MediaUploadRules::metadata($media, $input));
    if ($validator->fails()) {
      return $this->validationErrors('invalid_media_metadata', 'Media metadata failed validation.', $validator->errors()->toArray());
    }

    $media->fill(MediaUploadRules::normalizeMetadataPatch($validator->validated()));
    $media->save();
    $media->refresh();

    return $this->ok(['media' => $this->presenter->media($media)]);
  }

  public function prepareBranding(PrepareBrandMediaRequest $request, Media $media): JsonResponse
  {
    if ($user = $request->attributes->get('cms_api_user')) {
      $this->adminAuthorization->abortUnlessMediaAccess($user, $media);
    }
    $data = $request->validated();
    try {
      return $this->ok(['preparation' => app(BrandMedia::class)->prepare($media, $data['purpose'])]);
    } catch (\Throwable) {
      return $this->validationError('media', __('webblocks-cms::brand-media.failed'), 'brand_media_unavailable');
    }
  }

  public function showMedia(Request $request, Media $media): JsonResponse
  {
    if (! $this->hasAnyCapability($request, [CmsApiTokenCapabilities::MEDIA_READ, CmsApiTokenCapabilities::CONTENT_READ])) {
      return $this->capabilityError(CmsApiTokenCapabilities::MEDIA_READ, 'Reading Media Library records requires media.read.');
    }

    return $this->ok([
      'media' => $this->presenter->media($media),
      'usages' => app(MediaUsageResolver::class)->resolve($media, request()->user())->values()->all(),
      'usage_count' => $media->usageCount(),
    ]);
  }

  public function storeMedia(Request $request): JsonResponse
  {
    $validator = Validator::make($request->all(), [
      'folder_id' => ['nullable', 'integer', 'exists:wbcms_media_folders,id'],
      'file' => MediaUploadRules::file(),
    ] + MediaUploadRules::metadata());

    if ($validator->fails()) {
      return response()->json([
        'ok' => false,
        'code' => 'invalid_media_upload',
        'message' => 'Media upload failed validation.',
        'warnings' => [],
        'errors' => collect($validator->errors()->toArray())
          ->map(fn (array $messages, string $field) => [
            'path' => $field,
            'message' => $messages[0] ?? 'Invalid value.',
          ])
          ->values()
          ->all(),
      ], 422);
    }

    $media = $this->mediaUploader->upload($request->file('file'), $validator->validated());
    $media->refresh();

    return response()->json([
      'ok' => true,
      'media' => $this->presenter->media($media),
      'writes' => [['type' => 'media_upload', 'id' => $media->id]],
      'warnings' => [],
      'errors' => [],
    ], 201);
  }

  public function fetchRemoteMedia(Request $request): JsonResponse
  {
    $validator = Validator::make($request->all(), [
      'folder_id' => ['nullable', 'integer', 'exists:wbcms_media_folders,id'],
      'source_url' => ['required', 'url:http,https', 'max:2048'],
    ] + MediaUploadRules::metadata());

    if ($validator->fails()) {
      return $this->validationErrors('invalid_remote_media_fetch', 'Remote media fetch failed validation.', $validator->errors()->toArray());
    }

    $data = $validator->validated();

    try {
      $media = $this->remoteMediaFetcher->fetch((string) $data['source_url'], $data);
    } catch (ConnectionException|\RuntimeException $exception) {
      return response()->json([
        'ok' => false,
        'code' => 'remote_media_fetch_failed',
        'message' => $exception->getMessage(),
        'warnings' => [],
        'errors' => [
          [
            'path' => 'source_url',
            'message' => $exception->getMessage(),
          ],
        ],
      ], 422);
    }

    $media->refresh();

    return response()->json([
      'ok' => true,
      'media' => $this->presenter->media($media),
      'writes' => [['type' => 'media_remote_fetch', 'id' => $media->id]],
      'warnings' => [],
      'errors' => [],
    ], 201);
  }

  public function replaceMedia(Request $request, Media $media): JsonResponse
  {
    $input = $request->all();
    $validator = Validator::make($input, [
      'file' => MediaUploadRules::file(),
    ] + MediaUploadRules::metadata($media, $input));

    if ($validator->fails()) {
      return $this->validationErrors('invalid_media_replace', 'Media replace failed validation.', $validator->errors()->toArray());
    }

    $oldDisk = $media->disk;
    $oldPath = $media->path;
    $stored = $this->mediaUploader->storeFile($request->file('file'));

    if (($stored['kind'] ?? null) !== $media->kind) {
      Storage::disk((string) $stored['disk'])->delete((string) $stored['path']);

      return response()->json([
        'ok' => false,
        'code' => 'incompatible_media_replacement',
        'message' => 'Replacement media must keep the same media kind as the existing record.',
        'warnings' => [],
        'errors' => [
          [
            'path' => 'file',
            'message' => 'Expected '.$media->kind.' media, received '.($stored['kind'] ?? 'unknown').'.',
          ],
        ],
      ], 422);
    }

    $metadata = MediaUploadRules::normalizeMetadataPatch($validator->validated());

    app(MediaTransformService::class)->clear($media);

    $media->forceFill([
      ...$stored,
      ...$metadata,
    ])->save();

    Storage::disk($oldDisk)->delete($oldPath);
    $media->refresh();

    return $this->ok([
      'media' => $this->presenter->media($media),
      'usages' => app(MediaUsageResolver::class)->resolve($media, request()->user())->values()->all(),
      'usage_count' => $media->usageCount(),
      'writes' => [['type' => 'media_replace', 'id' => $media->id]],
    ]);
  }

  public function moveMedia(Request $request, Media $media): JsonResponse
  {
    $validator = Validator::make($request->all(), [
      'folder_id' => ['present', 'nullable', 'integer', 'exists:wbcms_media_folders,id'],
    ]);

    if ($validator->fails()) {
      return $this->validationErrors('invalid_media_move', 'Media move failed validation.', $validator->errors()->toArray());
    }

    $data = $validator->validated();

    $media->forceFill(['folder_id' => $data['folder_id'] ?? null])->save();
    $media->refresh()->load('folder');

    return $this->ok([
      'media' => $this->presenter->media($media),
      'writes' => [['type' => 'media_move', 'id' => $media->id]],
    ]);
  }

  public function deleteMedia(Media $media): JsonResponse
  {
    $payload = $this->presenter->media($media);

    try {
      $this->mediaDeleter->delete($media);
    } catch (MediaInUseException $exception) {
      return response()->json([
        'ok' => false,
        'code' => 'media_in_use',
        'message' => 'Media cannot be deleted because it is in use.',
        'usage_count' => $exception->usages()->count(),
        'usages' => $exception->usages()->values()->all(),
        'warnings' => [],
        'errors' => [
          [
            'path' => 'media',
            'message' => $exception->summary() ?: 'Media is in use.',
          ],
        ],
      ], 422);
    }

    return $this->ok([
      'deleted_media' => $payload,
      'writes' => [['type' => 'media_delete', 'id' => $payload['id']]],
    ]);
  }

  public function updateBlock(Request $request, Block $block): JsonResponse
  {
    if (! $this->apiAuthoringPolicy->isApiWritable($block->typeSlug())) {
      return $this->apiAuthoringPolicy->rejectionResponse('block.type', $block->typeSlug());
    }

    $blockedFields = array_values(array_intersect(array_keys($request->all()), [
      'id',
      'page_id',
      'parent_id',
      'slot',
      'slot_type_id',
      'block_type_id',
      'type',
      'sort_order',
      'children',
      'html',
      'raw_html',
      'remote_url',
      'source_url',
    ]));

    if ($blockedFields !== []) {
      return response()->json([
        'ok' => false,
        'code' => 'unsupported_existing_block_update_fields',
        'message' => 'Existing block updates may only change safe content fields such as settings, translations, url, variant, and supported media_id.',
        'blocked_fields' => $blockedFields,
        'warnings' => [],
        'errors' => [
          [
            'path' => implode(',', $blockedFields),
            'message' => 'Use content/apply for block tree topology changes.',
          ],
        ],
      ], 422);
    }

    $sharedSlotBlock = SharedSlotBlock::query()
      ->with('sharedSlot')
      ->where('block_id', $block->id)
      ->first();

    if ($sharedSlotBlock && ! $this->hasCapability($request, CmsApiTokenCapabilities::SHARED_SLOTS_WRITE)) {
      return response()->json([
        'ok' => false,
        'code' => 'missing_internal_api_capability',
        'message' => 'Updating a Shared Slot source block requires shared-slots.write.',
        'required_capability' => CmsApiTokenCapabilities::SHARED_SLOTS_WRITE,
        'warnings' => [],
        'errors' => [
          [
            'path' => 'Authorization',
            'message' => 'The API token does not have the required capability for Shared Slot content.',
          ],
        ],
      ], 403);
    }

    $block->loadMissing(['blockType', 'page.site', 'children.blockType', 'textTranslations', 'buttonTranslations', 'imageTranslations', 'contactFormTranslations']);
    $type = (string) $block->typeSlug();
    $mediaId = $request->has('media_id') ? $request->input('media_id') : $request->input('asset_id');
    $mediaChanged = $request->has('media_id') || $request->has('asset_id');

    if ($mediaChanged) {
      $media = $mediaId ? Media::query()->find((int) $mediaId) : null;

      if ($mediaId && ! $media) {
        return $this->validationError('media_id', 'The selected media item does not exist.');
      }

      $allowedKinds = $this->directMediaKindsForBlockType($type);

      if ($allowedKinds === []) {
        return $this->validationError('media_id', 'This existing block update endpoint does not support direct media assignment for this block type.');
      }

      if ($media && ! InternalContentApiOperations::acceptsDirectMedia($type, $media)) {
        return $this->validationError('media_id', 'Selected media kind is not compatible with this block type.');
      }
    }

    $logoValidator = Validator::make($request->only('dark_logo_media_id'), [
      'dark_logo_media_id' => DarkLogo::rules($type, $request->attributes->get('cms_api_user')),
    ]);
    if ($logoValidator->fails()) {
      return $this->validationError('dark_logo_media_id', $logoValidator->errors()->first('dark_logo_media_id'));
    }

    $mobileMediaValidator = Validator::make(
      $request->only('mobile_media_id'),
      ['mobile_media_id' => BlockMobileMediaRequest::rulesForType($type)],
    );

    if ($mobileMediaValidator->fails()) {
      return $this->validationError('mobile_media_id', $mobileMediaValidator->errors()->first('mobile_media_id'));
    }

    $locale = $request->has('locale')
      ? $this->resolveBlockPatchLocale($request->input('locale'))
      : $this->resolveLocale($request);

    if ($locale === null) {
      return $this->validationError('locale', 'Locale must be an existing code or integer ID.', 'invalid_block_translation_locale');
    }

    $translations = $request->input('translations', []);

    if ($translations !== [] && ! is_array($translations)) {
      return $this->validationError('translations', 'Translations must be an object.');
    }

    $translationPayload = $this->normalizeBlockTranslations($block, $translations);

    if ($translationPayload instanceof JsonResponse) {
      return $translationPayload;
    }

    // The translation models refuse a locale the block's site does not publish,
    // and that guard throws rather than answering, so check it here while the
    // request can still be reported as a validation failure.
    if ($translationPayload !== [] && ! $block->page?->site?->hasEnabledLocale($locale)) {
      return $this->validationError(
        'locale',
        'Translations can only be written for a locale the block page site has enabled. Assign it with PUT /webadmin/api/sites/{site}/locales first.',
        'invalid_block_translation_locale',
      );
    }

    if ($type === 'cookie-settings') {
      if ($request->filled('url')) {
        return $this->validationError('url', 'Cookie settings use the site preference destination.');
      }
      if ($request->has('variant')) {
        $incoming = $request->input('settings', []);
        if (is_array($incoming)) {
          $request->merge(['settings' => array_replace($incoming, ['variant' => $request->input('variant')])]);
        }
      }
    }

    // Both wire aliases describe one destination. Normalize them before the
    // shared settings validator and persist the canonical setting together.
    if ($request->has('url') && in_array($type, BlockLinkUrl::SETTING_TYPES, true)) {
      $incoming = $request->input('settings', []);
      if (is_array($incoming)) {
        $request->merge(['settings' => array_replace($incoming, ['url' => $this->safeUrl($request->input('url'))])]);
      }
    }
    $settings = $this->mergeSettings($block, $request);
    if ($block->typeSlug() === 'contact_form') {
      $consent = app(ContactConsentRequirements::class);
      $notice = $consent->noticeForEdit($block, $locale->code, $translationPayload, $translationPayload !== []);
      if ($consent->missing((bool) ($settings['consent_required'] ?? false), $notice)) {
        return $this->validationError('translations.consent_label', $consent->message(), $consent::CODE);
      }
    }

    try {
      $settingsInput = is_array($request->input('settings')) ? $request->input('settings') : [];
      $hasBindings = $request->has('content_bindings') || array_key_exists('content_bindings', $settingsInput);
      $hasCollection = $request->has('content_collection') || array_key_exists('content_collection', $settingsInput);
      $settings = $this->contentSourceAuthoring->merge(
        $block,
        $settings,
        $request->has('content_bindings') ? $request->input('content_bindings') : ($settingsInput['content_bindings'] ?? null),
        $hasBindings,
        $request->has('content_collection') ? $request->input('content_collection') : ($settingsInput['content_collection'] ?? null),
        $hasCollection,
      );
    } catch (ContentSourceAuthoringException $exception) {
      return $this->validationError($exception->path, $exception->getMessage(), 'invalid_content_source_configuration');
    }

    $update = function (Block $block) use ($request, $mediaChanged, $mediaId, $settings, $translationPayload, $locale): void {
      if ($request->has('gallery_items')) {
        app(PatchGalleryItems::class)->execute($block, $locale, $request->input('gallery_items'));
      }

      $updates = [];

      if ($mediaChanged) {
        $updates['media_id'] = $mediaId ? (int) $mediaId : null;
      }

      if ($request->has('url')) {
        $updates['url'] = $this->safeUrl($request->input('url'));
      }

      if ($request->has('variant')) {
        $updates['variant'] = trim((string) $request->input('variant')) ?: null;
      }

      $incomingSettings = $request->input('settings', []);
      foreach (['variant' => ['cookie-settings', 'card', 'header', 'hero', 'cta', 'columns', 'feature-grid', 'button_link', 'download', 'table', 'quote', 'search-form', 'gallery'],
        'url' => BlockLinkUrl::SETTING_TYPES] as $field => $types) {
        if (is_array($incomingSettings) && array_key_exists($field, $incomingSettings) && ! $request->has($field)
          && in_array($block->typeSlug(), $types, true) && $incomingSettings[$field] !== $block->setting($field)) {
          $updates[$field] = $settings[$field] ?? null;
        }
      }

      if ($request->has('settings') || $request->has('content_bindings') || $request->has('content_collection')) {
        $updates['settings'] = $settings === [] ? null : json_encode($settings, JSON_UNESCAPED_SLASHES);
      }

      if ($updates !== []) {
        $block->fill($updates);
        $block->save();
      }

      if ($request->has('dark_logo_media_id')) {
        app(SetBlockImage::class)->execute($block, DarkLogo::ROLE, $request->integer('dark_logo_media_id') ?: null);
      }

      if ($request->has('mobile_media_id')) {
        app(SetBlockMobileMedia::class)->execute($block, $request->input('mobile_media_id') ? (int) $request->input('mobile_media_id') : null);
      }

      if ($translationPayload !== []) {
        $block->load(['textTranslations', 'buttonTranslations', 'imageTranslations', 'contactFormTranslations']);

        $this->translationWriter->sync($block, $translationPayload, $locale->code);
      }
    };

    try {
      app(UpdateBlockContent::class)->execute($block, $block->page, $update,
        $request->attributes->get('cms_api_user'), source: 'internal-content-api');
    } catch (ValidationException $exception) {
      return $this->validationErrors('invalid_existing_block_update', $exception->getMessage(), $exception->errors());
    }

    $block->refresh()->load([
      'blockType',
      'slotType',
      'media',
      'blockAssets.asset',
      'textTranslations',
      'buttonTranslations',
      'imageTranslations',
      'contactFormTranslations',
      'children.blockType',
      'children.slotType',
      'children.media',
      'children.blockAssets.asset',
      'children.textTranslations',
      'children.buttonTranslations',
      'children.imageTranslations',
      'children.contactFormTranslations',
    ]);

    return $this->ok([
      'block' => $this->presenter->block($block),
      'shared_slot' => $sharedSlotBlock?->sharedSlot ? [
        'id' => $sharedSlotBlock->sharedSlot->id,
        'handle' => $sharedSlotBlock->sharedSlot->handle,
      ] : null,
    ]);
  }

  public function updateBlocks(BatchUpdateBlockContentRequest $request, Page $page): JsonResponse
  {
    $result = app(BatchUpdateBlockContent::class)->execute(
      $page,
      $request->validated('updates'),
      function (Block $block, array $payload) use ($request): JsonResponse {
        $patch = Request::create($request->url(), 'PATCH', $payload);
        $patch->attributes->add($request->attributes->all());
        $patch->setUserResolver($request->getUserResolver());

        return $this->updateBlock($patch, $block);
      },
      $request->attributes->get('cms_api_user'),
    );

    return $this->ok(['page_id' => $page->id, ...$result]);
  }

  public function storeSlotBlock(Request $request, Page $page, string $slot): JsonResponse
  {
    $resolved = $this->resolvePageOwnedSlot($page, $slot);

    if ($resolved instanceof JsonResponse) {
      return $resolved;
    }

    [, $slotType] = $resolved;

    $warnings = [];
    $locale = $this->resolveLocale($request);

    $block = DB::transaction(function () use ($request, $page, $slotType, $locale, &$warnings): Block|JsonResponse {
      $errors = [];
      $parent = $this->parentBlockForPageSlot($request, $page, $slotType, $errors);
      $blockPayload = $request->json()->all();
      unset($blockPayload['parent_id'], $blockPayload['parent_block_id']);
      $normalized = $this->operations->normalizeBlock($blockPayload, 'block', $parent, $errors, $warnings);

      if ($errors !== [] || ! $normalized) {
        return $this->blockValidationError($errors);
      }

      $block = app(MutatePageBlocks::class)->execute($page, function () use ($page, $slotType, $parent, $normalized, $locale): Block {
        $lastOrder = Block::query()->where('page_id', $page->id)->where('slot_type_id', $slotType->id)
          ->where('parent_id', $parent?->id)->max('sort_order');
        $sortOrder = $this->blockStructure->nextSortOrder($lastOrder, firstOrder: 1);

        return $this->operations->createPageSlotBlock($page, $slotType, $normalized, $locale->code, $parent, $sortOrder);
      }, $request->attributes->get('cms_api_user'), source: 'internal-content-api', event: 'block_created');

      return $block;
    });

    if ($block instanceof JsonResponse) {
      return $block;
    }

    $block->refresh()->load([
      'blockType', 'slotType', 'media',
      'textTranslations', 'buttonTranslations', 'imageTranslations', 'contactFormTranslations',
      'children.blockType', 'children.slotType', 'children.media',
      'children.textTranslations', 'children.buttonTranslations', 'children.imageTranslations',
      'children.contactFormTranslations',
    ]);

    return response()->json([
      'ok' => true,
      'block' => $this->presenter->block($block),
      'writes' => [['type' => 'page_slot_block', 'id' => $block->id]],
      'warnings' => $warnings,
      'errors' => [],
    ], 201);
  }

  public function reorderSlotBlocks(Request $request, Page $page, string $slot): JsonResponse
  {
    $resolved = $this->resolvePageOwnedSlot($page, $slot);

    if ($resolved instanceof JsonResponse) {
      return $resolved;
    }

    [, $slotType] = $resolved;

    $blockIds = collect($request->input('blocks', []));

    if ($blockIds->isEmpty() || $blockIds->count() !== $blockIds->unique()->count()
      || $blockIds->contains(fn ($id) => ! is_numeric($id))) {
      return $this->blockValidationError([
        ['path' => 'blocks', 'message' => 'Provide a non-empty list of distinct block ids in the desired order.'],
      ]);
    }

    $blockIds = $blockIds->map(fn ($id) => (int) $id)->values();

    $blocks = Block::query()
      ->whereIn('id', $blockIds)
      ->where('page_id', $page->id)
      ->where('slot_type_id', $slotType->id)
      ->get(['id', 'parent_id']);

    if ($blocks->count() !== $blockIds->count()) {
      return $this->blockValidationError([
        ['path' => 'blocks', 'message' => 'Submitted blocks must belong to the current page and slot.'],
      ]);
    }

    if (! $this->blockStructure->hasSingleParentGroup($blocks)) {
      return $this->blockValidationError([
        ['path' => 'blocks', 'message' => 'Submitted blocks must belong to the same parent group.'],
      ]);
    }

    $parentId = $blocks->first()->parent_id;

    return DB::transaction(function () use ($page, $slotType, $blockIds, $parentId, $request): JsonResponse {
      Page::query()->lockForUpdate()->findOrFail($page->id);
      $siblings = Block::query()
        ->where('page_id', $page->id)
        ->where('slot_type_id', $slotType->id)
        ->where('parent_id', $parentId)
        ->orderBy('id')
        ->lockForUpdate()
        ->get(['id', 'sort_order']);

      $orderedIds = $blockIds->all();
      if (! $this->blockStructure->containsExactly($siblings, $orderedIds)) {
        return $this->blockValidationError([
          ['path' => 'blocks', 'message' => 'Submitted blocks must contain the full sibling group for one parent.'],
        ]);
      }

      app(MutatePageBlocks::class)->execute($page, fn () => $this->blockStructure->saveOrder($siblings, $orderedIds),
        $request->attributes->get('cms_api_user'), source: 'internal-content-api', event: 'block_reordered');

      return $this->ok(['message' => 'Saved']);
    });
  }

  public function deleteSlotBlock(Request $request, Page $page, string $slot, Block $block): JsonResponse
  {
    if (! $this->hasCapability($request, CmsApiTokenCapabilities::CONTENT_BLOCKS_DELETE)) {
      return $this->capabilityError(
        CmsApiTokenCapabilities::CONTENT_BLOCKS_DELETE,
        'Deleting a page-owned block requires content.blocks.delete.',
      );
    }

    $resolved = $this->resolvePageOwnedSlot($page, $slot);

    if ($resolved instanceof JsonResponse) {
      return $resolved;
    }

    [, $slotType] = $resolved;

    if ($block->page_id !== $page->id || $block->slot_type_id !== $slotType->id) {
      return $this->validationError('block', 'The block does not belong to this page slot.', 'block_not_in_slot');
    }

    if (SharedSlotBlock::query()->where('block_id', $block->id)->exists()) {
      return $this->validationError('block', 'Shared Slot source blocks cannot be deleted through this endpoint. Use the Shared Slot endpoints.', 'shared_slot_block');
    }

    $deletedCount = app(MutatePageBlocks::class)->execute($page, fn () => $this->blockDeletionManager->deleteSubtree($block),
      $request->attributes->get('cms_api_user'), source: 'internal-content-api', event: 'block_deleted');

    return $this->ok([
      'message' => 'Deleted',
      'deleted_blocks_count' => $deletedCount,
    ]);
  }

  /**
   * @return array{0: PageSlot, 1: SlotType}|JsonResponse
   */
  private function resolvePageOwnedSlot(Page $page, string $slot): array|JsonResponse
  {
    if ($page->status !== Page::STATUS_DRAFT) {
      return response()->json([
        'ok' => false,
        'code' => 'page_not_draft',
        'message' => 'Direct block edits are draft-only. Use content/apply staged updates for published pages.',
        'warnings' => [],
        'errors' => [
          ['path' => 'page.status', 'message' => 'Only draft pages accept direct block topology changes.'],
        ],
      ], 409);
    }

    $slotType = SlotType::query()->where('slug', $slot)->first();
    $pageSlot = $slotType
      ? PageSlot::query()->where('page_id', $page->id)->where('slot_type_id', $slotType->id)->first()
      : null;

    if (! $slotType || ! $pageSlot) {
      return response()->json([
        'ok' => false,
        'code' => 'page_slot_not_found',
        'message' => 'The requested slot does not exist on this page.',
        'warnings' => [],
        'errors' => [
          ['path' => 'slot', 'message' => 'Slot must be an existing page-owned slot.'],
        ],
      ], 404);
    }

    if ($pageSlot->source_type === PageSlot::SOURCE_TYPE_SHARED_SLOT) {
      return response()->json([
        'ok' => false,
        'code' => 'shared_slot_backed_slot',
        'message' => 'This slot is backed by a Shared Slot. Use the Shared Slot endpoints instead.',
        'warnings' => [],
        'errors' => [
          ['path' => 'slot', 'message' => 'Shared Slot-backed slots are not editable through page block endpoints.'],
        ],
      ], 422);
    }

    return [$pageSlot, $slotType];
  }

  private function parentBlockForPageSlot(Request $request, Page $page, SlotType $slotType, array &$errors): ?Block
  {
    $parentId = $request->input('parent_id', $request->input('parent_block_id'));

    if ($parentId === null || $parentId === '') {
      return null;
    }

    if (! is_numeric($parentId) || (int) $parentId < 1) {
      $errors[] = ['path' => 'block.parent_id', 'message' => 'Parent block id must be a positive integer.'];

      return null;
    }

    $parent = Block::query()
      ->with('blockType')
      ->where('page_id', $page->id)
      ->lockForUpdate()
      ->find((int) $parentId);

    if (! $parent || ! $this->blockStructure->parentBelongsToSlot($parent, $page->id, $slotType->id)) {
      $errors[] = ['path' => 'block.parent_id', 'message' => 'Parent block must belong to this page slot.'];

      return null;
    }

    $chain = $this->blockStructure->placementChain($parent, lock: true);
    if ($chain === null || ! $this->blockStructure->allowsPlacementChain($chain)) {
      $errors[] = ['path' => 'block.parent_id', 'message' => 'Parent block must have a valid ancestor chain in this page slot.'];

      return null;
    }

    if (! $parent->canAcceptMoreChildren()) {
      $errors[] = ['path' => 'block.parent_id', 'message' => $parent->typeSlug() === 'split'
        ? 'Split already has its two direct child blocks. Put a Stack inside either side when it needs multiple blocks.'
        : 'Parent block cannot accept child blocks.'];

      return null;
    }

    return $parent;
  }

  private function blockValidationError(array $errors, string $code = 'invalid_block'): JsonResponse
  {
    return response()->json([
      'ok' => false,
      'code' => $code,
      'message' => 'The block request could not be validated.',
      'warnings' => [],
      'errors' => $errors === []
        ? [['path' => 'block', 'message' => 'Invalid block payload.']]
        : array_values($errors),
    ], 422);
  }

  private function hasCapability(Request $request, string $capability): bool
  {
    $token = $request->attributes->get('cms_api_token');

    return $token instanceof CmsApiToken && $this->capabilities->has($token, $capability);
  }

  private function hasAnyCapability(Request $request, array $capabilities): bool
  {
    foreach ($capabilities as $capability) {
      if ($this->hasCapability($request, $capability)) {
        return true;
      }
    }

    return false;
  }

  private function capabilityError(string $capability, string $message): JsonResponse
  {
    return response()->json([
      'ok' => false,
      'code' => 'missing_internal_api_capability',
      'message' => $message,
      'required_capability' => $capability,
      'warnings' => [],
      'errors' => [
        [
          'path' => 'Authorization',
          'message' => $message,
        ],
      ],
      'api_discovery_url' => '/webadmin/api',
      'openapi_url' => '/webadmin/api/openapi.json',
      'documentation_url' => '/docs/internal-content-api',
      'example_url' => '/webadmin/api/examples',
    ], 403);
  }

  private function localePayloadWithSelectedOption(Request $request): array
  {
    return LocaleAuthoring::withSelectedOption($request->all());
  }

  private function validationErrors(string $code, string $message, array $errors): JsonResponse
  {
    return response()->json([
      'ok' => false,
      'code' => $code,
      'message' => $message,
      'warnings' => [],
      'errors' => collect($errors)
        ->map(fn (array $messages, string $field) => [
          'path' => $field,
          'message' => $messages[0] ?? 'Invalid value.',
        ])
        ->values()
        ->all(),
    ], 422);
  }

  private function directMediaKindsForBlockType(string $type): array
  {
    return InternalContentApiOperations::DIRECT_MEDIA_KIND_RULES[$type] ?? [];
  }

  private function resolveLocale(Request $request): Locale
  {
    $locale = (string) $request->input('locale', $request->query('locale', ''));

    return Locale::query()
      ->when($locale !== '', fn ($query) => is_numeric($locale)
        ? $query->whereKey((int) $locale)
        : $query->where('code', $locale))
      ->first()
      ?? Locale::query()->where('is_default', true)->firstOrFail();
  }

  private function resolveBlockPatchLocale(mixed $value): ?Locale
  {
    if (! is_int($value) && (! is_string($value) || (is_numeric($value) && ! ctype_digit($value)))) {
      return null;
    }

    return app(LocaleResolver::class)->resolveReference($value);
  }

  /**
   * Turn the submitted translations object into the payload BlockTranslationWriter
   * expects for this block's translation family, or a 422 when the caller sent a
   * field the family cannot store. Every translatable family is routed here so a
   * button or contact form edit lands in its own translation table instead of
   * being written to the text table, where the renderer would never read it.
   *
   * Fields may be sent flat or nested under the family name (translations.text,
   * translations.contact_form). Image blocks accept both the translation column
   * names (caption, alt_text) and the block field names the writer maps them
   * from (title, subtitle).
   */
  private function normalizeBlockTranslations(Block $block, array $translations): array|JsonResponse
  {
    $family = $this->translationRegistry->familyFor($block);
    $families = BlockTranslationRegistry::coreFamilies();
    $foreign = array_values(array_diff(array_intersect(array_keys($translations), $families), [$family]));

    if ($foreign !== []) {
      return $this->validationError(
        'translations.'.$foreign[0],
        sprintf(
          'This block belongs to the %s translation family, so %s translation fields cannot be written to it.',
          $family ?? 'shared',
          $foreign[0],
        ),
        'unsupported_block_translation_fields',
      );
    }

    $nested = $family !== null && is_array($translations[$family] ?? null) ? $translations[$family] : null;
    $input = $nested ?? array_diff_key($translations, array_flip($families));

    if ($family === null) {
      if ($input === []) {
        return [];
      }

      return $this->validationError(
        'translations',
        'This block type does not carry translations. Its shared fields are edited through settings, url, variant, or media_id.',
        'unsupported_block_translations',
      );
    }

    $isToc = $block->typeSlug() === 'toc';
    $accepted = $isToc ? ['title' => 'title'] : $this->translationRegistry->blockFieldsForFamily($family);
    if (in_array($block->typeSlug(), ['accordion', 'accordion-item'], true)) {
      $fields = $this->translationRegistry->translatedFieldsFor($block);
      $accepted = array_combine($fields, $fields);
    }

    if ($family === 'image') {
      // Both spellings are accepted; the translation column name wins.
      foreach (BlockTranslationRegistry::IMAGE_BLOCK_FIELDS as $field => $alias) {
        if (array_key_exists($field, $input)) {
          unset($input[$alias]);
        }
      }
    }

    $unsupported = array_values(array_diff(array_keys($input), array_keys($accepted)));

    if ($unsupported !== []) {
      return $this->validationError(
        'translations.'.$unsupported[0],
        sprintf(
          'A %s block only accepts these translated fields: %s.',
          $family,
          implode(', ', in_array($block->typeSlug(), ['accordion', 'accordion-item'], true) ? array_keys($accepted) : ($isToc ? ['title'] : $this->translationRegistry->translatedFieldMap($family))),
        ),
        'unsupported_block_translation_fields',
      );
    }

    // The writer reads an empty string as "not submitted" for these fields and
    // keeps the stored value, so accepting one would be a silent no-op.
    $rejectsEmpty = match ($family) {
      'button' => array_keys($accepted),
      'contact_form' => BlockTranslationRegistry::CONTACT_FORM_FALLBACK_FIELDS,
      default => [],
    };
    if ($block->typeSlug() === 'accordion-item') {
      $rejectsEmpty = ['title'];
    }
    if (in_array($block->typeSlug(), ['accordion', 'accordion-item'], true)) {
      foreach ($input as $field => $value) {
        if (($value !== null && ! is_string($value)) || ($field === 'title' && is_string($value) && mb_strlen($value) > 255)) {
          return $this->validationError('translations.'.$field, 'Use text for accordion fields and at most 255 characters for a title.');
        }
      }
    }

    $payload = [];

    foreach ($input as $field => $value) {
      if ($isToc) {
        if (! BlockTranslationRegistry::validTocTitle($value)) {
          return $this->validationError('translations.title', 'Use text of at most 255 characters, null for the standard title, or false to hide it.');
        }
        $payload['title'] = $value;

        continue;
      }
      if ($family === 'contact_form' && in_array($field, ContactFormFields::LABELS, true)
        && ! ContactFormFields::validLabel($value)) {
        return $this->validationError('translations.'.$field, 'Use a text label of at most 255 characters or null.', 'invalid_block_translation_field');
      }
      $normalized = is_array($value)
        ? json_encode($value, JSON_UNESCAPED_SLASHES)
        : trim((string) $value);

      if ($normalized === '' && in_array($field, $rejectsEmpty, true)) {
        return $this->validationError(
          'translations.'.$field,
          'This field cannot be set to an empty value. Send the text it should carry in this locale.',
          'empty_block_translation_field',
        );
      }

      $payload[$accepted[$field]] = $normalized;
    }

    return $payload;
  }

  private function mergeSettings(Block $block, Request $request): array
  {
    $settings = json_decode((string) $block->serializedSettings(), true);
    $settings = is_array($settings) ? $settings : [];

    if (! $request->has('settings')) {
      return $settings;
    }

    $incoming = $request->input('settings');

    if (! is_array($incoming)) {
      abort(response()->json([
        'ok' => false,
        'code' => 'invalid_settings',
        'message' => 'Settings must be an object.',
        'warnings' => [],
        'errors' => [
          [
            'path' => 'settings',
            'message' => 'Settings must be an object.',
          ],
        ],
      ], 422));
    }

    $type = (string) $block->typeSlug();
    $errors = [];
    $incoming = app(BlockSettingsValidator::class)->normalize($type, $incoming, 'settings', $errors, 'patch', $settings);
    if ($errors !== []) {
      abort(response()->json([
        'ok' => false, 'code' => $errors[0]['code'], 'message' => $errors[0]['message'],
        'blocked_fields' => array_column($errors, 'path'), 'warnings' => [], 'errors' => $errors,
      ], 422));
    }

    $operations = app(InternalContentApiOperations::class);
    $changed = array_filter($incoming, fn ($value, $key) => ! array_key_exists($key, $settings) || $settings[$key] !== $value, ARRAY_FILTER_USE_BOTH);
    if ($block->blockType) {
      $changed = $operations->normalizePublicIconSlugSettings($changed, $block->blockType, 'block', $errors);
      $changed = $operations->normalizePublicIconToneSettings($changed, $block->blockType, 'block', $errors);
      $changed = $operations->normalizePublicIconSizeSettings($changed, $block->blockType, 'block', $errors);
    }
    if ($errors !== []) {
      abort(response()->json(['ok' => false, 'code' => 'invalid_block_settings', 'warnings' => [], 'errors' => array_map(fn ($error) => [...$error, 'path' => preg_replace('/^block\./', '', $error['path'])], $errors)], 422));
    }
    // Touch only submitted keys. Unrelated historical nulls, empty values and
    // nested extension settings must survive exactly as stored.
    foreach ($incoming as $key => $value) {
      if (array_key_exists($key, $settings) && $settings[$key] === $value) {
        continue;
      }
      if ($value === null || ! array_key_exists($key, $changed)) {
        unset($settings[$key]);
      } elseif (array_key_exists($key, $changed)) {
        $settings[$key] = $changed[$key];
      }
    }
    if ($type === 'application' && array_intersect(array_keys($changed), ['application_handle', 'application_settings']) !== []) {
      $applicationKeys = array_keys(BlockSettingsPatchPolicy::rulesFor('application'));
      $normalizedApplication = $operations->normalizeApplicationSettings(array_intersect_key($settings, array_flip($applicationKeys)), $block->blockType, 'block', $errors);
      $settings = array_replace($settings, array_intersect_key($normalizedApplication, array_flip(['application_handle', 'application_settings'])));
      if ($errors !== []) {
        abort(response()->json(['ok' => false, 'code' => $errors[0]['code'] ?? 'invalid_block_settings', 'warnings' => [], 'errors' => array_map(fn ($error) => [...$error, 'path' => preg_replace('/^block\./', '', $error['path'])], $errors)], 422));
      }
    }
    if ($type === 'grid' && array_intersect(array_keys($changed), ['columns', 'ratio', 'alternate_media_text_sections', 'alternate_start']) !== []) {
      $settings = $operations->normalizeCompositionDefaults($settings, $block->blockType);
    }
    if ($type === 'image' && array_intersect(array_keys($changed), ['viewer_enabled', 'viewer_group']) !== []) {
      $settings = $operations->normalizeImageViewerSettings($settings, $block->blockType, 'block', $errors);
    }

    return $settings;
  }

  private function safeUrl(mixed $url): ?string
  {
    $url = trim((string) $url);

    if ($url === '') {
      return null;
    }

    if (BlockLinkUrl::accepts($url)) {
      return $url;
    }

    abort(response()->json([
      'ok' => false,
      'code' => 'unsafe_url',
      'message' => __('validation.url', ['attribute' => 'url']),
      'warnings' => [],
      'errors' => [
        [
          'path' => 'url',
          'message' => __('validation.url', ['attribute' => 'url']),
        ],
      ],
    ], 422));
  }

  private function validationError(string $path, string $message, string $code = 'invalid_existing_block_update'): JsonResponse
  {
    return response()->json([
      'ok' => false,
      'code' => $code,
      'message' => $message,
      'warnings' => [],
      'errors' => [
        [
          'path' => $path,
          'message' => $message,
        ],
      ],
    ], 422);
  }

  private function ok(array $data): JsonResponse
  {
    return response()->json([
      'ok' => true,
      ...$data,
      'warnings' => [],
      'errors' => [],
    ]);
  }

  private function apiBlockType(BlockType $blockType): array
  {
    $payload = $this->presenter->blockType($blockType);

    if ($blockType->slug === 'webblocks-commerce-buy-button') {
      $payload['settings_schema'] = $this->commerceBuyButtonSettingsSchema();
      $payload['commerce_products_url'] = '/webadmin/api/commerce/products';
    }

    return $payload;
  }

  private function safeBlockContract(BlockType $blockType): array
  {
    $blockTypePayload = $this->presenter->blockType($blockType);
    $contract = $blockTypePayload['contract'] ?? [];

    $payload = [
      'handle' => $blockType->slug,
      'slug' => $blockType->slug,
      'label' => $blockType->name,
      'category' => $blockType->category,
      'status' => $blockType->status,
      'is_active' => $blockType->status === 'published',
      'source_type' => $blockType->source_type,
      'is_system' => (bool) $blockType->is_system,
      'is_container' => (bool) $blockType->is_container,
      'supports_children' => (bool) ($contract['supports_children'] ?? false),
      'allowed_child_handles' => $contract['allowed_child_type_slugs'] ?? null,
      'supports_content_collection' => (bool) ($contract['supports_content_collection'] ?? false),
      'content_collection_child_handles' => $contract['content_collection_child_type_slugs'] ?? null,
      'content_source_binding_targets' => app(ContentSourceEditor::class)->targets(new Block(['type' => $blockType->slug])),
      'translatable_fields' => $contract['translatable_fields'] ?? [],
      'translation_family' => $contract['translation_family'] ?? null,
      'translation_family_fields' => $contract['translation_family_fields'] ?? [],
      'shared_settings_fields' => $contract['shared_settings_fields'] ?? [],
      'authoring_settings_schema' => $blockTypePayload['authoring_settings_schema'],
      'renderer_root_contract' => $contract['renderer_root_contract'] ?? null,
      'owns_public_root' => (bool) ($contract['owns_public_root_helper'] ?? false),
      'documented_contract' => (bool) ($contract['documented'] ?? false),
      'contract_status' => $contract['current_contract_status'] ?? null,
      'unreachable_child_handles' => $this->unreachableChildHandles($contract['allowed_child_type_slugs'] ?? null),
    ];

    if (in_array($blockType->slug, ['hero', 'cta'], true)) {
      // allowed_child_handles reads as a dead end on its own: the only permitted
      // child is `button`, which has no published catalog row, so a client that
      // only looks at that field concludes the action row cannot be authored.
      // It can — through these fields, which produce the same managed children
      // the block editor maintains.
      $payload['managed_action_fields'] = [
        'primary_cta' => 'object with required label and url, or null to clear. Safe internal path or http(s) URL.',
        'secondary_cta' => 'object with required label and url, or null to clear. Safe internal path or http(s) URL.',
        'note' => 'Use these instead of creating child blocks. The CMS turns them into the managed button_link children the Page editor maintains, so the result stays editable in the admin. Free-form button children are refused by design.',
      ];
    }

    if ($blockType->slug === 'contact_form') {
      $payload['settings_schema'] = [
        'recipient_email' => 'nullable email string; overrides the site and environment recipient fallback chain when present',
        'send_email_notification' => 'boolean; default true',
        'store_submissions' => 'boolean; always true in the native CMS contract',
        'show_name' => 'boolean; default true. Shared across locales and PATCH-writable. Hidden submissions do not store a name.',
        'show_subject' => 'boolean; default true. Shared across locales and PATCH-writable. Hidden submissions do not store a subject.',
        'privacy_notice_url' => 'nullable internal path starting with / or valid HTTP(S) URL, max 2048 characters. Shared across locales and PATCH-writable. The separate privacy notice link follows internal page translations in the visitor locale; missing translations fall back to the stored URL. External URLs are unchanged. Omission preserves and null/blank clears the link without changing consent_required.',
        'consent_required' => 'boolean; default false. When true, requires an accepted checkbox and nonblank consent_label for the resolved locale. Missing wording disables the public submit button and all submissions are rejected before storage or notification, even with a forged acceptance. Accepted submissions record consent_accepted_at plus a copy of the wording.',
      ];
      $payload['public_submit_endpoint'] = [
        'method' => 'POST',
        'path' => '/contact-messages',
        'route_name' => 'contact-messages.store',
        'csrf' => 'required for browser submissions',
      ];
      $payload['validation_rules'] = [
        'block_id' => 'required integer existing block id',
        'page_id' => 'nullable integer existing page id',
        'name' => 'required string max 255 when visible; ignored otherwise',
        'email' => 'required RFC email max 255',
        'subject' => 'nullable string max 255 when visible; ignored otherwise',
        'message' => 'required string',
        'consent' => 'when consent_required is true, an accepted value and a nonblank resolved notice are both mandatory',
        '_form_check_name' => 'renderer-generated signed metadata; not normal visitor input',
        'form_check_{token}' => 'renderer-generated anti-spam check field; not normal visitor input',
        '_form_stamp' => 'renderer-issued timestamp bound to this form and protected by an HMAC signature',
      ];
      $payload['spam_behavior'] = [
        'check_field' => 'renderer-generated form_check_{token} field signed by _form_check_name',
        'check_response' => 'generic success redirect without storing or notifying when the generated check field is filled or invalid',
        'classification' => 'stored submissions default to local protection; an installation-wide opt-in adds central WebBlocks Antispam assessments for configured sites, with separate learning-feedback sharing; unavailable enabled central results remain pending for review',
        'delivery' => 'quarantined and spam submissions are retained for review without sending notifications or running external actions',
      ];
      $payload['storage_behavior'] = 'Legitimate submissions are stored in contact_messages before email notification is attempted; notification status fields do not change the editorial message status.';
      $payload['notification_behavior'] = [
        'recipient_order' => ['block recipient_email', 'site contact_recipient_email', 'CONTACT_RECIPIENT_EMAIL', 'MAIL_FROM_ADDRESS'],
        'failure_detail' => 'generic delivery outcome stored on the message; SMTP payloads and exceptions are never retained',
        'site_policy' => '/webadmin/api/sites/{site}/notifications: full or alert_only; immediate, batched or daily; plugins inherit the same policy',
        'privacy' => 'alert_only contains only trusted site copy, counts and an authenticated CMS inbox link; no visitor-derived bodies, subjects, headers or attachments',
        'scheduler' => 'webblocks:notifications:dispatch runs every minute through the Laravel scheduler; daily summaries distinguish unread and awaiting reply and never contain visitor details',
      ];
      $payload['admin_review_behavior'] = 'Stored messages appear under /webadmin/contact-messages with editorial status, spam score/reasons, notification status, and safe failure detail.';
    }

    if ($blockType->slug === 'webblocks-commerce-buy-button') {
      $payload['settings_schema'] = $this->commerceBuyButtonSettingsSchema();
      $payload['commerce_products_url'] = '/webadmin/api/commerce/products';
      $payload['public_behavior'] = 'Renders a plugin-owned buy button that links visitors to the public Commerce checkout page for the selected active product.';
      $payload['validation_rules'] = [
        'settings.commerce_product_id' => 'required integer id from GET /webadmin/api/commerce/products',
        'settings.label' => 'nullable string max 80',
        'settings.show_price' => 'nullable boolean; default true',
        'settings.alignment' => 'nullable one of start, center, end',
      ];
    }

    // Authoring reach comes from the central policy, never from per-block
    // copies of the rule. Human-only types also drop any writable example.
    $payload += $this->apiAuthoringPolicy->contractFor($blockType->slug);

    if (! $this->apiAuthoringPolicy->isApiWritable($blockType->slug)) {
      unset($payload['example'], $payload['example_payload'], $payload['validation_rules'], $payload['settings_schema']);
    }

    return $payload;
  }

  /**
   * The subset of a block type's allowed child handles that no published
   * catalog row can satisfy.
   *
   * Hero and CTA allow only `button`, which is not a published type, so
   * allowed_child_handles alone reads as a documented dead end. Naming the
   * unreachable handles explicitly lets a client tell "compose a child of this
   * type" apart from "this parent is authored some other way" instead of
   * discovering the difference by getting a 422.
   *
   * @param  array<int, string>|null  $allowedChildHandles
   * @return array<int, string>
   */
  private function unreachableChildHandles(?array $allowedChildHandles): array
  {
    if (! $allowedChildHandles) {
      return [];
    }

    $published = BlockType::query()
      ->where('status', 'published')
      ->whereIn('slug', $allowedChildHandles)
      ->pluck('slug')
      ->all();

    return array_values(array_diff($allowedChildHandles, $published));
  }

  private function commerceBuyButtonSettingsSchema(): array
  {
    return [
      'commerce_product_id' => 'required integer; use an active product id from GET /webadmin/api/commerce/products',
      'label' => 'nullable string max 80; default Buy Now',
      'show_price' => 'boolean; default true',
      'alignment' => 'start|center|end; default start',
    ];
  }
}
