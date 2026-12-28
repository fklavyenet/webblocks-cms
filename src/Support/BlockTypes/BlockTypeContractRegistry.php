<?php

namespace WebBlocks\Cms\Support\BlockTypes;

use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Models\BlockType;
use WebBlocks\Cms\Support\Appearance\BlockStyleCatalog;
use WebBlocks\Cms\Support\Blocks\BlockTranslationRegistry;
use WebBlocks\Cms\Support\Blocks\CoreBlockTypeCatalogSyncer;
use WebBlocks\Cms\Support\Blocks\DarkLogo;
use WebBlocks\Cms\Support\Blocks\MobileBlockMedia;
use WebBlocks\Cms\Support\Plugins\PluginBlockCatalog;
use WebBlocks\Cms\Support\Plugins\PluginBlockTypeDefinition;

class BlockTypeContractRegistry
{
  public function __construct(
    private readonly CoreBlockTypeCatalogSyncer $syncer,
    private readonly BlockTranslationRegistry $translationRegistry,
    private readonly PluginBlockCatalog $pluginBlockCatalog,
  ) {}

  /**
     * @return array<int, BlockTypeContract>
     */
  public function publishedCoreContracts(): array
  {
    return collect($this->publishedCoreDefinitions())
      ->sortBy(fn (array $definition): string => sprintf(
        '%03d-%s',
        (int) ($definition['sort_order'] ?? 0),
        (string) ($definition['slug'] ?? ''),
      ))
      ->map(fn (array $definition): BlockTypeContract => $this->resolve($definition['slug']))
      ->values()
      ->all();
  }

  public function resolve(BlockType|string|null $blockType): BlockTypeContract
  {
    $model = $blockType instanceof BlockType ? $blockType : null;
    $slug = trim((string) ($model?->slug ?? $blockType ?? ''));
    $catalog = $this->catalogDefinitionFor($slug) ?? $this->fallbackCatalogDefinition($model, $slug);
    $pluginDefinition = $this->pluginBlockCatalog->enabledDefinitionForCatalogSlug($slug);

    if ($pluginDefinition !== null) {
      return $this->pluginContract($catalog, $pluginDefinition);
    }

    $documented = $slug !== '' && array_key_exists($slug, $this->documentedContracts()) && $this->catalogDefinitionFor($slug) !== null;

    if (! $documented) {
      return $this->undocumentedContract($catalog);
    }

    $contract = $this->documentedContracts()[$slug];

    if (DarkLogo::supports($slug)) {
      $contract['admin_form_fields'][] = 'Dark logo (optional)';
      $contract['shared_settings_fields'][] = 'dark_logo_media_id';
      $contract['storage_fields'][] = 'block_media role dark_logo shared across locales';
      $contract['media_relationship_fields'][] = 'Top-level dark_logo_media_id assigns a public image. Send null to clear the override.';
      $contract['renderer_root_contract'] .= ' Dark mode uses the optional dark logo. A single logo is used in both modes.';
    }

    if (MobileBlockMedia::supports($slug)) {
      $contract['admin_form_fields'][] = 'Mobile image (optional)';
      $contract['shared_settings_fields'][] = 'mobile_media_id';
      $contract['storage_fields'][] = 'Optional mobile image is stored in block_media with role mobile_image; it is shared across locales.';
      $contract['media_relationship_fields'][] = 'mobile_media_id assigns an image Media Library record through block_media.mobile_image. Send null to clear the override.';
      $contract['renderer_root_contract'] .= ' At viewport widths up to 768px, a public mobile image overrides the default visual through picture/source or the background image; absent or unavailable overrides use the default image.';
    }

    $translationFamily = $this->translationRegistry->familyFor($slug);
    $block = $this->contractBlock($catalog);

    return new BlockTypeContract(
      slug: (string) ($catalog['slug'] ?? $slug),
      label: (string) ($catalog['name'] ?? $model?->name ?? str($slug)->replace(['-', '_'], ' ')->title()->toString()),
      category: (string) ($catalog['category'] ?? $model?->category ?? ''),
      status: (string) ($catalog['status'] ?? $model?->status ?? ''),
      sourceType: (string) ($catalog['source_type'] ?? $model?->source_type ?? 'static'),
      isSystem: (bool) ($catalog['is_system'] ?? $model?->is_system ?? false),
      isContainer: (bool) ($catalog['is_container'] ?? $model?->is_container ?? false),
      documented: true,
      translationFamily: $translationFamily,
      translationFamilyFields: $translationFamily ? $this->translationRegistry->translatedFieldMap($translationFamily) : [],
      adminFormSource: $this->viewPath('admin/blocks/types/'.$slug.'.blade.php'),
      adminFormFields: $contract['admin_form_fields'],
      translatableFields: $contract['translatable_fields'],
      sharedSettingsFields: $contract['shared_settings_fields'],
      storageFields: $contract['storage_fields'],
      mediaRelationshipFields: $contract['media_relationship_fields'],
      childContainerBehavior: $contract['child_container_behavior'],
      publicRendererSource: $this->viewPath('pages/partials/blocks/'.$slug.'.blade.php'),
      rendererRootContract: $contract['renderer_root_contract'],
      currentContractStatus: $contract['current_contract_status'],
      knownGaps: $contract['known_gaps'],
      supportsChildren: $block->canAcceptChildren(),
      allowedChildTypeSlugs: $block->allowedChildTypeSlugs(),
      supportsContentCollection: (bool) ($contract['content_collection']['enabled'] ?? false),
      contentCollectionChildTypeSlugs: $contract['content_collection']['child_types'] ?? null,
      ownsPublicRootHelper: $block->ownsPublicRoot(),
      appearanceParts: app(BlockStyleCatalog::class)->capabilities($slug),
    );
  }

  private function pluginContract(array $catalog, PluginBlockTypeDefinition $definition): BlockTypeContract
  {
    $fields = $definition->translatedFieldNames();
    $block = $this->contractBlock($catalog);

    return new BlockTypeContract(
      slug: (string) ($catalog['slug'] ?? $this->pluginBlockCatalog->catalogSlugForDefinition($definition)),
      label: (string) ($catalog['name'] ?? $definition->labelText()),
      category: (string) ($catalog['category'] ?? ''),
      status: (string) ($catalog['status'] ?? ''),
      sourceType: (string) ($catalog['source_type'] ?? 'static'),
      isSystem: (bool) ($catalog['is_system'] ?? false),
      isContainer: (bool) ($catalog['is_container'] ?? false),
      documented: true,
      translationFamily: $fields === [] ? null : BlockTranslationRegistry::PLUGIN_FAMILY,
      translationFamilyFields: $fields,
      adminFormSource: $definition->adminViewName(),
      adminFormFields: [...$fields, 'settings.*'],
      translatableFields: $fields,
      sharedSettingsFields: ['settings.*'],
      storageFields: ['settings', ...array_map(fn (string $field): string => 'plugin_translation.'.$field, $fields)],
      mediaRelationshipFields: [],
      childContainerBehavior: [],
      publicRendererSource: $definition->publicViewName(),
      rendererRootContract: 'Owned by the enabled plugin public renderer.',
      currentContractStatus: 'clear',
      knownGaps: [],
      supportsChildren: $block->canAcceptChildren(),
      allowedChildTypeSlugs: $block->allowedChildTypeSlugs(),
      supportsContentCollection: (bool) data_get($definition->metadataValues(), 'content_collection.enabled', false),
      contentCollectionChildTypeSlugs: $this->contentCollectionChildTypes($definition->metadataValues()),
      ownsPublicRootHelper: $block->ownsPublicRoot(),
      appearanceParts: $definition->appearanceParts(),
    );
  }

  private function undocumentedContract(array $catalog): BlockTypeContract
  {
    return new BlockTypeContract(
      slug: (string) ($catalog['slug'] ?? ''),
      label: (string) ($catalog['name'] ?? 'Unknown Block Type'),
      category: (string) ($catalog['category'] ?? ''),
      status: (string) ($catalog['status'] ?? ''),
      sourceType: (string) ($catalog['source_type'] ?? 'static'),
      isSystem: (bool) ($catalog['is_system'] ?? false),
      isContainer: (bool) ($catalog['is_container'] ?? false),
      documented: false,
      translationFamily: null,
      translationFamilyFields: [],
      adminFormSource: null,
      adminFormFields: [],
      translatableFields: [],
      sharedSettingsFields: [],
      storageFields: [],
      mediaRelationshipFields: [],
      childContainerBehavior: [],
      publicRendererSource: null,
      rendererRootContract: 'None documented.',
      currentContractStatus: 'not documented',
      knownGaps: [],
      supportsChildren: false,
      allowedChildTypeSlugs: null,
      supportsContentCollection: false,
      contentCollectionChildTypeSlugs: null,
      ownsPublicRootHelper: false,
      undocumentedMessage: 'No shipped contract is documented for this block type yet.',
    );
  }

  private function contractBlock(array $catalog): Block
  {
    $blockType = new BlockType([
      'name' => $catalog['name'] ?? null,
      'slug' => $catalog['slug'] ?? null,
      'category' => $catalog['category'] ?? null,
      'source_type' => $catalog['source_type'] ?? null,
      'is_system' => $catalog['is_system'] ?? false,
      'is_container' => $catalog['is_container'] ?? false,
      'sort_order' => $catalog['sort_order'] ?? 0,
      'status' => $catalog['status'] ?? null,
    ]);

    $block = new Block(['type' => $catalog['slug'] ?? null]);
    $block->setRelation('blockType', $blockType);

    return $block;
  }

  /** @param array<string, mixed> $metadata */
  private function contentCollectionChildTypes(array $metadata): ?array
  {
    $types = data_get($metadata, 'content_collection.child_types');

    if (! is_array($types)) {
      return null;
    }

    return collect($types)
      ->filter(fn (mixed $type): bool => is_string($type) && preg_match('/^[a-z0-9][a-z0-9:_-]*$/', $type) === 1)
      ->map(fn (string $type): string => trim($type))
      ->unique()
      ->values()
      ->all();
  }

  private function viewPath(string $relativePath): ?string
  {
    $rootRelativePath = 'resources/views/'.$relativePath;
    $packageRelativePath = 'packages/webblocks-cms/resources/views/'.$relativePath;

    if (is_file(base_path($rootRelativePath))) {
      return $rootRelativePath;
    }

    return is_file(base_path($packageRelativePath))
      ? $packageRelativePath
      : null;
  }

  private function catalogDefinitionFor(string $slug): ?array
  {
    if ($slug === '') {
      return null;
    }

    return $this->publishedCoreDefinitions()[$slug] ?? null;
  }

  private function fallbackCatalogDefinition(?BlockType $blockType, string $slug): array
  {
    return [
      'name' => $blockType?->name ?? str($slug !== '' ? $slug : 'block-type')->replace(['-', '_'], ' ')->title()->toString(),
      'slug' => $slug,
      'category' => $blockType?->category ?? '',
      'source_type' => $blockType?->source_type ?? 'static',
      'is_system' => (bool) ($blockType?->is_system ?? false),
      'is_container' => (bool) ($blockType?->is_container ?? false),
      'sort_order' => (int) ($blockType?->sort_order ?? 0),
      'status' => $blockType?->status ?? '',
    ];
  }

  /**
     * @return array<string, array<string, mixed>>
     */
  private function publishedCoreDefinitions(): array
  {
    return collect($this->syncer->definitions())
      ->filter(fn (array $definition): bool => ($definition['status'] ?? null) === 'published')
      ->keyBy('slug')
      ->all();
  }

  /**
     * @return array<string, array<string, mixed>>
     */
  private function documentedContracts(): array
  {
    return [
      'accordion' => [
        'admin_form_fields' => ['Section heading (optional)', 'Introductory text (optional)', 'Opening behavior'],
        'translatable_fields' => ['title', 'content'],
        'shared_settings_fields' => ['settings.single_open'],
        'storage_fields' => ['Heading and introduction use text translations. Opening behavior uses the typed relational single_open field, including revision snapshots.'],
        'media_relationship_fields' => ['Media belongs to nested body blocks.'],
        'child_container_behavior' => ['Accepts only accordion-item children. Use the existing block editor and child picker. Empty containers are allowed during incremental editing; content plans require children.'],
        'renderer_root_contract' => 'Owns a section root containing a native WebBlocks UI accordion. Single-open mode defaults to true and uses a unique native details name per rendered group; multiple-open mode omits name. All items start closed. Historical title/content child items remain readable without data conversion.',
        'current_contract_status' => 'clear',
        'known_gaps' => [],
      ],
      'accordion-item' => [
        'admin_form_fields' => ['Item title'],
        'translatable_fields' => ['title'],
        'shared_settings_fields' => [],
        'storage_fields' => ['Required title uses text translations. Ordered child blocks make up the body; no body HTML or settings blob is introduced.'],
        'media_relationship_fields' => ['Images and other media use the existing nested block relationships.'],
        'child_container_behavior' => ['Requires an accordion parent. Body types follow published content, layout, form and pattern categories, plus Link list and enabled plugin blocks declared in those categories. Child-only regions/items, site navigation, system-only and advanced blocks are not direct body choices. Existing placement and authorization rules still apply.'],
        'renderer_root_contract' => 'Owns details.wb-accordion-item with summary.wb-accordion-trigger and one wb-accordion-body. Body children render through their existing public partials inside a native vertical stack. Native open state and UI-owned chevrons require no custom CSS or JavaScript.',
        'current_contract_status' => 'clear',
        'known_gaps' => [],
      ],
      'header' => [
        'admin_form_fields' => ['Text', 'Level', 'Anchor ID', 'Table of contents inclusion'],
        'translatable_fields' => ['title'],
        'shared_settings_fields' => ['variant', 'settings.alignment', 'settings.anchor', 'settings.include_in_toc'],
        'storage_fields' => [
          'Translated heading text lives in block text translation rows.',
          'Shared heading level stays on the block variant column.',
          'Shared anchors use settings.anchor with legacy url fallback. New headings receive a stable stored automatic anchor; historical missing anchors use block identity. Explicit collisions keep the lowest-ID heading target and give other headings unique automatic targets.',
        ],
        'media_relationship_fields' => ['Same-page TOC blocks consume anchored Header blocks by relationship, not by direct foreign key.'],
        'child_container_behavior' => ['Not a container in the current contract.'],
        'renderer_root_contract' => 'Owns its public root heading element (`<h1>` through `<h6>`).',
        'current_contract_status' => 'clear',
        'known_gaps' => [],
      ],
      'plain_text' => [
        'admin_form_fields' => ['Text'],
        'translatable_fields' => ['content'],
        'shared_settings_fields' => ['settings.alignment'],
        'storage_fields' => [
          'Translated paragraph copy lives in block text translation rows.',
          'Shared alignment stays in block settings.',
        ],
        'media_relationship_fields' => ['Not applicable.'],
        'child_container_behavior' => ['Not a container in the current contract.'],
        'renderer_root_contract' => 'Owns its public root paragraph element.',
        'current_contract_status' => 'clear',
        'known_gaps' => [],
      ],
      'rich-text' => [
        'admin_form_fields' => ['Content'],
        'translatable_fields' => ['content'],
        'shared_settings_fields' => [],
        'storage_fields' => ['Translated rich text content lives in block text translation rows.'],
        'media_relationship_fields' => ['Not applicable.'],
        'child_container_behavior' => ['Not a container in the current contract.'],
        'renderer_root_contract' => 'Owns its `.wb-rich-text` public root when translated content is present.',
        'current_contract_status' => 'clear',
        'known_gaps' => [],
      ],
      'code' => [
        'admin_form_fields' => ['Title', 'Filename / Language Label', 'Code', 'Syntax Language'],
        'translatable_fields' => ['title', 'subtitle', 'content'],
        'shared_settings_fields' => ['settings.language'],
        'storage_fields' => [
          'Translated code title, label, and snippet body live in block text translation rows.',
          'Shared syntax language stays in block settings.',
        ],
        'media_relationship_fields' => ['Not applicable.'],
        'child_container_behavior' => ['Not a container. Historical child rows may still exist, but new child placement is not supported and the public renderer ignores child trees.'],
        'renderer_root_contract' => 'Owns its public `<pre><code>` root.',
        'current_contract_status' => 'clear',
        'known_gaps' => [],
      ],
      'cookie-settings' => [
        'admin_form_fields' => ['Appearance'],
        'translatable_fields' => [],
        'shared_settings_fields' => ['variant'],
        'storage_fields' => ['Appearance uses the existing shared block variant column: text (default), primary or secondary. The label and destination are resolved from the site and render locale.'],
        'media_relationship_fields' => ['Not applicable.'],
        'child_container_behavior' => ['Not a container. Can be placed in ordinary layout containers, Hero/CTA action areas and Navbar, including Shared Slots.'],
        'renderer_root_contract' => 'Owns an accessible preference-link anchor. Opens the single site preference center; its real, mount-aware localized URL also works as a direct entry. Hidden publicly when site consent is disabled.',
        'current_contract_status' => 'clear',
        'known_gaps' => [],
      ],
      'button_link' => [
        'admin_form_fields' => ['Label', 'URL', 'Target', 'Tone', 'Appearance'],
        'translatable_fields' => ['title'],
        'shared_settings_fields' => ['settings.url', 'settings.target', 'variant', 'settings.visual_variant'],
        'storage_fields' => [
          'Translated button label lives in block text translation rows.',
          'Shared URL, target, and variant stay on shared block fields or settings. Optional typed settings.visual_variant selects solid, outline, soft or ghost; variant selects primary, neutral, success, warning, danger or info. Legacy secondary maps to neutral only when an appearance is selected. Missing appearance preserves legacy primary/secondary classes; other tones default to solid.',
        ],
        'media_relationship_fields' => ['Not applicable.'],
        'child_container_behavior' => ['Not a container in the current contract.'],
        'renderer_root_contract' => 'Owns its public button-link anchor root.',
        'current_contract_status' => 'clear',
        'known_gaps' => [],
      ],
      'card' => [
        'admin_form_fields' => ['Admin label', 'Card style', 'Background media', 'Background position', 'Background overlay', 'Card URL', 'Link target'],
        'translatable_fields' => [],
        'shared_settings_fields' => ['media_id', 'variant', 'settings.layout_name', 'settings.background_position', 'settings.background_overlay', 'settings.url', 'settings.target'],
        'storage_fields' => [
          'Card shell settings stay in block settings.',
          'The optional visual style lives on the shared block variant column and renders WebBlocks UI card variant classes: flat, muted, highlight, or accent. An empty variant renders the default card.',
          'Optional background image ownership stays on the canonical block media_id column.',
          'Optional URL and target stay in shared settings; a Card with a safe URL owns an anchor root so its complete surface is one keyboard-accessible link.',
          'Older saved card rows may still carry translated copy, media, and action data for legacy fallback rendering when the card has no region children.',
        ],
        'media_relationship_fields' => ['Optional card background media is owned through the direct block media_id relation. Child region blocks are the primary relationship.'],
        'child_container_behavior' => ['Container-capable. Allowed direct child types are `card_header`, `card_body`, `card_footer`, and the opt-in `card_media`. Recommended structure is one of each region, but duplicates are not currently blocked.'],
        'renderer_root_contract' => 'Owns its public `article.wb-card` root, or an `a.wb-card` root when a safe Card URL is configured.',
        'current_contract_status' => 'clear',
        'known_gaps' => ['Legacy fallback rendering remains only for older saved cards that have no region children yet.'],
      ],
      'card_media' => [
        'admin_form_fields' => ['Media', 'Placement', 'Fit', 'Aspect ratio', 'Thumbnail size', 'Background', 'Focal point', 'Media width', 'Alt text', 'Caption', 'Link URL', 'Gallery viewer'],
        'translatable_fields' => ['title', 'subtitle'],
        'shared_settings_fields' => ['media_id', 'url', 'card_media_layout', 'card_media_fit', 'card_media_aspect', 'card_media_size', 'card_media_surface', 'card_media_focus_x', 'card_media_focus_y', 'card_media_width', 'viewer_enabled', 'viewer_group'],
        'storage_fields' => ['Image relation and image-family translations are independent from the parent card background. Presentation settings use declared typed relational fields.'],
        'media_relationship_fields' => ['Canonical media_id owns the image; mobile_image owns the optional mobile override.'],
        'child_container_behavior' => ['Not a container. Belongs to a card or one of its header/body/footer regions. One managed image per card. Layout writes move the same node atomically.'],
        'renderer_root_contract' => 'Opt-in figure.wb-card-media.wb-card-media--frame with a direct viewport and an optional uncropped figcaption. Hidden placement retains authored media. Whole-card links never nest interactive media.',
        'current_contract_status' => 'clear',
        'known_gaps' => [],
      ],
      'card_header' => [
        'admin_form_fields' => ['Admin label', 'Icon', 'Icon tone', 'Icon size'],
        'translatable_fields' => [],
        'shared_settings_fields' => ['settings.layout_name', 'settings.icon_slug', 'settings.icon_tone', 'settings.icon_size'],
        'storage_fields' => [
          'Card Header shell settings stay in block settings.',
          'Optional icon slug, icon tone, and icon size stay in shared block settings.',
        ],
        'media_relationship_fields' => ['Child blocks are the primary relationship.'],
        'child_container_behavior' => ['Container-capable. Child types are not explicitly restricted beyond the generic block model, but this block may only be placed inside `card`.'],
        'renderer_root_contract' => 'Owns its public `<div class="wb-card-header">` root and renders a decorative active catalog icon as `wb-icon wb-icon-{slug}` when configured.',
        'current_contract_status' => 'clear',
        'known_gaps' => [],
      ],
      'card_body' => [
        'admin_form_fields' => ['Admin label'],
        'translatable_fields' => [],
        'shared_settings_fields' => ['settings.layout_name'],
        'storage_fields' => ['Card Body shell settings stay in block settings.'],
        'media_relationship_fields' => ['Child blocks are the primary relationship.'],
        'child_container_behavior' => ['Container-capable. Child types are not explicitly restricted beyond the generic block model, but this block may only be placed inside `card`.'],
        'renderer_root_contract' => 'Owns its public `<div class="wb-card-body">` root.',
        'current_contract_status' => 'clear',
        'known_gaps' => [],
      ],
      'card_footer' => [
        'admin_form_fields' => ['Admin label'],
        'translatable_fields' => [],
        'shared_settings_fields' => ['settings.layout_name'],
        'storage_fields' => ['Card Footer shell settings stay in block settings.'],
        'media_relationship_fields' => ['Child blocks are the primary relationship.'],
        'child_container_behavior' => ['Container-capable. Child types are not explicitly restricted beyond the generic block model, but this block may only be placed inside `card`.'],
        'renderer_root_contract' => 'Owns its public `<div class="wb-card-footer">` root.',
        'current_contract_status' => 'clear',
        'known_gaps' => [],
      ],
      'stat-card' => [
        'admin_form_fields' => ['Label', 'Value', 'Description', 'Optional URL'],
        'translatable_fields' => ['title', 'subtitle', 'content'],
        'shared_settings_fields' => ['canonical url'],
        'storage_fields' => [
          'Translated label, value, and description live in block text translation rows.',
          'Optional URL stays on the canonical block url column.',
        ],
        'media_relationship_fields' => ['Not applicable.'],
        'child_container_behavior' => ['Not a container in the current contract.'],
        'renderer_root_contract' => 'Owns its public stat-card root.',
        'current_contract_status' => 'clear',
        'known_gaps' => [],
      ],
      'image' => [
        'admin_form_fields' => ['Image purpose', 'Media', 'Alt text', 'Link URL', 'Caption', 'Open in Gallery Viewer', 'Viewer Group'],
        'translatable_fields' => ['title', 'subtitle'],
        'shared_settings_fields' => ['media_id', 'url', 'settings.image_usage', 'settings.viewer_enabled', 'settings.viewer_group'],
        'storage_fields' => [
          'Translated caption and alt text live in block image translation rows.',
          'Shared media ownership stays on the canonical block media_id column.',
          'Shared link URL stays on the canonical block url column.',
          'Image purpose (content or logo), viewer enablement and the page-local group key use declared typed relational settings.',
        ],
        'media_relationship_fields' => ['Primary image media is owned through the direct block media_id relation.'],
        'child_container_behavior' => ['Not a container. Historical child rows may still exist, but new child placement is not supported and the public renderer ignores child trees.'],
        'renderer_root_contract' => 'Owns its semantic `<figure>` root when an image source exists. Unlinked images may join a named Gallery Viewer group through viewer_enabled and viewer_group.',
        'current_contract_status' => 'clear',
        'known_gaps' => [],
      ],
      'gallery' => [
        'admin_form_fields' => ['Gallery title', 'Description', 'Gallery media', 'Vertical alignment (Physical scale)'],
        'translatable_fields' => ['title', 'subtitle'],
        'shared_settings_fields' => ['ordered block_media gallery_item relations', 'settings.gallery_vertical_alignment'],
        'storage_fields' => [
          'Translated gallery title and description live in block text translation rows.',
          'Ordered gallery media ownership stays in block_media rows with the gallery_item role.',
          'Physical scale vertical alignment is shared across locales and stored in the typed media settings relation.',
          'Legacy settings-based gallery item fallbacks remain readable for older saved content.',
        ],
        'media_relationship_fields' => ['Gallery media is ordered through block_media.gallery_item rows; the public renderer also preserves older settings fallback items when needed.'],
        'child_container_behavior' => ['Not a container. Historical child rows may still exist, but new child placement is not supported and the public renderer ignores child trees.'],
        'renderer_root_contract' => 'Owns its gallery wrapper root and registers one matching viewer modal under the shared `#wb-overlay-root` contract.',
        'current_contract_status' => 'transitional',
        'known_gaps' => ['Public rendering still preserves legacy settings-based gallery items when no canonical block_media rows exist.'],
      ],
      'download' => [
        'admin_form_fields' => ['Download label', 'Helper text', 'Document media', 'Variant'],
        'translatable_fields' => ['title', 'subtitle'],
        'shared_settings_fields' => ['media_id', 'variant'],
        'storage_fields' => [
          'Translated download label and helper text live in block text translation rows.',
          'Shared media ownership stays on the canonical block media_id column.',
          'Shared button styling stays on the block variant column.',
        ],
        'media_relationship_fields' => ['Download media is owned through the direct block media_id relation.'],
        'child_container_behavior' => ['Not a container. Historical child rows may still exist, but new child placement is not supported and the public renderer ignores child trees.'],
        'renderer_root_contract' => 'Owns its CTA wrapper root and renders nothing when no usable media source exists.',
        'current_contract_status' => 'clear',
        'known_gaps' => [],
      ],
      'file' => [
        'admin_form_fields' => ['File title', 'External file URL', 'Supporting copy', 'Media file'],
        'translatable_fields' => ['title', 'content'],
        'shared_settings_fields' => ['media_id', 'url'],
        'storage_fields' => [
          'Translated title and supporting copy live in block text translation rows.',
          'Shared media ownership stays on the canonical block media_id column.',
          'Shared external URL stays on the canonical block url column.',
        ],
        'media_relationship_fields' => ['File media is owned through the direct block media_id relation, with external URL fallback support.'],
        'child_container_behavior' => ['Not a container. Historical child rows may still exist, but new child placement is not supported and the public renderer ignores child trees.'],
        'renderer_root_contract' => 'Owns its file card root and avoids empty action links when neither media nor URL is usable.',
        'current_contract_status' => 'clear',
        'known_gaps' => [],
      ],
      'external-content' => [
        'admin_form_fields' => ['Title', 'Description', 'Provider URL or Google Maps embed code'],
        'translatable_fields' => ['title', 'content'],
        'shared_settings_fields' => ['url'],
        'storage_fields' => ['Translated title and content use block text rows; the shared provider URL uses the canonical url column.'],
        'media_relationship_fields' => [],
        'child_container_behavior' => ['Not a container.'],
        'renderer_root_contract' => 'Owns an external-content card. Known YouTube, Vimeo and Google Maps URLs become inert iframe templates with a local consent placeholder; the CMS consent runtime loads only explicitly permitted services.',
        'current_contract_status' => 'clear', 'known_gaps' => [],
      ],
      'video' => [
        'admin_form_fields' => ['Video title', 'External video URL', 'Supporting copy', 'Hosted video'],
        'translatable_fields' => ['title', 'content'],
        'shared_settings_fields' => ['media_id', 'url'],
        'storage_fields' => [
          'Translated title and supporting copy live in block text translation rows.',
          'Shared uploaded media ownership stays on the canonical block media_id column.',
          'Shared external video URL stays on the canonical block url column.',
        ],
        'media_relationship_fields' => ['Video media is owned through the direct block media_id relation, with external URL fallback support for safe provider handling.'],
        'child_container_behavior' => ['Not a container. Historical child rows may still exist, but new child placement is not supported and the public renderer ignores child trees.'],
        'renderer_root_contract' => 'Owns its video card root and renders native `<video controls>` for hosted media, consent-managed inert embed templates for known providers, or an external link fallback.',
        'current_contract_status' => 'clear',
        'known_gaps' => [],
      ],
      'audio' => [
        'admin_form_fields' => ['Audio title', 'External audio URL', 'Supporting copy', 'Hosted audio'],
        'translatable_fields' => ['title', 'content'],
        'shared_settings_fields' => ['media_id', 'url'],
        'storage_fields' => [
          'Translated title and supporting copy live in block text translation rows.',
          'Shared uploaded media ownership stays on the canonical block media_id column.',
          'Shared external audio URL stays on the canonical block url column.',
        ],
        'media_relationship_fields' => ['Audio media is owned through the direct block media_id relation, with external URL fallback support.'],
        'child_container_behavior' => ['Not a container. Historical child rows may still exist, but new child placement is not supported and the public renderer ignores child trees.'],
        'renderer_root_contract' => 'Owns its audio card root and renders native `<audio controls>` only when a usable source exists.',
        'current_contract_status' => 'clear',
        'known_gaps' => [],
      ],
      'table' => [
        'admin_form_fields' => ['Table Title', 'Table Style', 'Table Rows'],
        'translatable_fields' => ['title', 'content'],
        'shared_settings_fields' => ['variant'],
        'storage_fields' => [
          'Translated table title and row payload live in block text translation rows.',
          'Renderer still checks a legacy `settings.rows` fallback path that the core admin form does not currently write.',
        ],
        'media_relationship_fields' => ['Not applicable.'],
        'child_container_behavior' => ['Not a container. Historical child rows may still exist, but new child placement is not supported and the public renderer ignores child trees.'],
        'renderer_root_contract' => 'Owns its public table wrapper root.',
        'current_contract_status' => 'mostly clear',
        'known_gaps' => [
          'Renderer still supports a legacy settings fallback path for rows.',
        ],
      ],
      'quote' => [
        'admin_form_fields' => ['Style', 'Quote', 'Author', 'Source'],
        'translatable_fields' => [],
        'shared_settings_fields' => ['variant', 'canonical title', 'canonical subtitle', 'canonical content'],
        'storage_fields' => ['Current quote content is stored canonically on the block row.'],
        'media_relationship_fields' => ['Not applicable.'],
        'child_container_behavior' => ['Not a container. Historical child rows may still exist, but new child placement is not supported and the public renderer ignores child trees.'],
        'renderer_root_contract' => 'Owns its public quote or testimonial root.',
        'current_contract_status' => 'clear',
        'known_gaps' => [],
      ],
      'section' => [
        'content_collection' => ['enabled' => true, 'child_types' => null],
        'admin_form_fields' => ['Admin label', 'Spacing', 'Flow', 'Background media', 'Background position', 'Background overlay'],
        'translatable_fields' => [],
        'shared_settings_fields' => ['media_id', 'settings.layout_name', 'settings.spacing', 'settings.flow', 'settings.background_position', 'settings.background_overlay'],
        'storage_fields' => ['Shared layout-wrapper settings stay in block settings.', 'Optional background image ownership stays on the canonical block media_id column.'],
        'media_relationship_fields' => ['Optional section background media is owned through the direct block media_id relation. Child blocks are the primary relationship.'],
        'child_container_behavior' => ['Container-capable. Child types are not explicitly restricted in the current helper.'],
        'renderer_root_contract' => 'Owns its public `<section>` root. Optional offset-up and overlap-previous flow modifiers create deliberate vertical rhythm and reset to normal flow on small screens.',
        'current_contract_status' => 'clear',
        'known_gaps' => [],
      ],
      'container' => [
        'content_collection' => ['enabled' => true, 'child_types' => null],
        'admin_form_fields' => ['Admin label', 'Width', 'Flow'],
        'translatable_fields' => [],
        'shared_settings_fields' => ['settings.layout_name', 'settings.width', 'settings.flow'],
        'storage_fields' => ['Shared width and flow settings stay in block settings.'],
        'media_relationship_fields' => ['Child blocks are the primary relationship.'],
        'child_container_behavior' => ['Container-capable. Child types are not explicitly restricted in the current helper.'],
        'renderer_root_contract' => 'Owns its public container `<div>` root.',
        'current_contract_status' => 'clear',
        'known_gaps' => [],
      ],
      'stack' => [
        'content_collection' => ['enabled' => true, 'child_types' => null],
        'admin_form_fields' => ['Admin label', 'Spacing'],
        'translatable_fields' => [],
        'shared_settings_fields' => ['settings.layout_name', 'settings.spacing'],
        'storage_fields' => ['Shared vertical spacing stays in block settings.'],
        'media_relationship_fields' => ['Child blocks are the primary relationship.'],
        'child_container_behavior' => ['Container-capable. Child types are not explicitly restricted.'],
        'renderer_root_contract' => 'Owns its public stack `<div>` root.',
        'current_contract_status' => 'clear',
        'known_gaps' => [],
      ],
      'split' => [
        'admin_form_fields' => ['Admin label', 'Responsive behavior', 'Gap', 'Align', 'Width', 'Mobile order'],
        'translatable_fields' => [],
        'shared_settings_fields' => ['settings.layout_name', 'settings.gap', 'settings.items_alignment', 'settings.width', 'settings.responsive', 'settings.mobile_order'],
        'storage_fields' => ['Shared two-sided layout settings stay in block settings.'],
        'media_relationship_fields' => ['Exactly two direct child blocks form the growing and content-sized sides.'],
        'child_container_behavior' => ['Container-capable. Accepts any renderable child type, with exactly two direct children required for the intended layout.'],
        'renderer_root_contract' => 'Owns its public split `<div>` root.',
        'current_contract_status' => 'clear',
        'known_gaps' => [],
      ],
      'cluster' => [
        'content_collection' => ['enabled' => true, 'child_types' => null],
        'admin_form_fields' => ['Admin label', 'Gap', 'Justify', 'Align', 'Wrap', 'Width'],
        'translatable_fields' => [],
        'shared_settings_fields' => ['settings.layout_name', 'settings.gap', 'settings.alignment', 'settings.items_alignment', 'settings.wrap', 'settings.width'],
        'storage_fields' => ['Shared cluster layout settings stay in block settings.'],
        'media_relationship_fields' => ['Child blocks are the primary relationship.'],
        'child_container_behavior' => ['Container-capable. Child types are not explicitly restricted in the current helper.'],
        'renderer_root_contract' => 'Owns its public cluster `<div>` root.',
        'current_contract_status' => 'clear',
        'known_gaps' => [],
      ],
      'grid' => [
        'content_collection' => ['enabled' => true, 'child_types' => null],
        'admin_form_fields' => ['Admin label', 'Columns', 'Column ratio', 'Gap', 'Alternate media/text sections', 'First section layout', 'Mobile order'],
        'translatable_fields' => [],
        'shared_settings_fields' => ['settings.layout_name', 'settings.columns', 'settings.ratio', 'settings.gap', 'settings.alternate_media_text_sections', 'settings.alternate_start', 'settings.mobile_order'],
        'storage_fields' => ['Shared grid layout settings stay in block settings.'],
        'media_relationship_fields' => ['Child blocks are the primary relationship.'],
        'child_container_behavior' => ['Container-capable. Child types are not explicitly restricted in the current helper.'],
        'renderer_root_contract' => 'Owns its public grid `<div>` root.',
        'current_contract_status' => 'clear',
        'known_gaps' => [],
      ],
      'slider' => [
        'content_collection' => ['enabled' => true, 'child_types' => ['slide']],
        'admin_form_fields' => ['Admin label', 'Height', 'Custom min height', 'Aspect ratio', 'Autoplay interval', 'Overlay', 'Content position', 'Content width', 'Text color', 'Background fit', 'Autoplay', 'Pause on hover', 'Show arrows', 'Show dots', 'Loop', 'Swipe', 'Keyboard navigation'],
        'translatable_fields' => [],
        'shared_settings_fields' => ['settings.layout_name', 'settings.height', 'settings.min_height', 'settings.aspect_ratio', 'settings.transition', 'settings.interval_ms', 'settings.autoplay', 'settings.pause_on_hover', 'settings.show_arrows', 'settings.show_dots', 'settings.loop', 'settings.swipe', 'settings.keyboard', 'settings.overlay', 'settings.content_position', 'settings.content_width', 'settings.text_color', 'settings.background_fit'],
        'storage_fields' => [
          'Slider presentation and interaction settings stay in block settings.',
          'Content position accepts center/default, center-left, center-right, top-left, top-center, top-right, bottom-left, bottom-center, and bottom-right.',
          'Slides are stored as nested `slide` child block relationships.',
          'Slider does not own direct media; slide children own background media.',
        ],
        'media_relationship_fields' => ['Child `slide` blocks are the primary relationship. Slider itself does not support direct media ownership.'],
        'child_container_behavior' => ['Container-capable. Allowed child type is `slide`.'],
        'renderer_root_contract' => 'Owns its public `<section data-wb-slider>` root, internal track, controls, and dot navigation.',
        'current_contract_status' => 'clear',
        'known_gaps' => [],
      ],
      'slide' => [
        'content_collection' => ['enabled' => true, 'child_types' => null],
        'admin_form_fields' => ['Admin label', 'Accessible label', 'Background media', 'Background position', 'Background overlay', 'Content position', 'Content width', 'Text color', 'Background fit'],
        'translatable_fields' => [],
        'shared_settings_fields' => ['media_id', 'settings.layout_name', 'settings.aria_label', 'settings.background_position', 'settings.background_overlay', 'settings.content_position', 'settings.content_width', 'settings.text_color', 'settings.background_fit'],
        'storage_fields' => [
          'Slide presentation settings stay in block settings.',
          'Content position accepts center/default, center-left, center-right, top-left, top-center, top-right, bottom-left, bottom-center, and bottom-right.',
          'Optional background image ownership stays on the canonical block media_id column.',
          'Visible slide content is composed from nested child blocks.',
        ],
        'media_relationship_fields' => ['Optional slide background media is owned through the direct block media_id relation. Child blocks are the visible content relationship.'],
        'child_container_behavior' => ['Container-capable. Child types are not explicitly restricted in the current helper.'],
        'renderer_root_contract' => 'Owns its public `<article class="wb-slide">` root and delegates visible copy/UI to nested child blocks.',
        'current_contract_status' => 'clear',
        'known_gaps' => [],
      ],
      'content_header' => [
        'admin_form_fields' => ['Title', 'Intro text', 'Icon', 'Icon tone', 'Icon size', 'Badge label', 'Badge tone', 'Background media', 'Background position', 'Background overlay', 'Meta items'],
        'translatable_fields' => ['title', 'eyebrow as badge_label', 'subtitle', 'meta'],
        'shared_settings_fields' => ['media_id', 'settings.alignment', 'settings.icon_slug', 'settings.icon_tone', 'settings.icon_size', 'settings.badge_tone', 'settings.background_position', 'settings.background_overlay'],
        'storage_fields' => [
          'Translated title, badge label, intro, and meta copy live in block text translation rows.',
          'Content Header titles always render as H1.',
          'Shared alignment, active catalog icon slug, icon tone, and badge tone stay in block settings.',
          'Optional background image ownership stays on the canonical block media_id column.',
        ],
        'media_relationship_fields' => ['Optional content-header background media is owned through the direct block media_id relation. Structured meta items are stored as content data rather than as media relationships.'],
        'child_container_behavior' => ['Not a container in the current contract.'],
        'renderer_root_contract' => 'Owns its public `<header>` root.',
        'current_contract_status' => 'clear',
        'known_gaps' => [],
      ],
      'hero' => [
        'admin_form_fields' => ['Eyebrow / Label', 'Title', 'Subtitle / Intro', 'Background media', 'Background position', 'Background overlay', 'Variant', 'Layout', 'Title tag', 'Mobile order'],
        'translatable_fields' => ['title', 'subtitle', 'content'],
        'shared_settings_fields' => ['media_id', 'variant', 'settings.layout', 'settings.title_tag', 'settings.background_position', 'settings.background_overlay', 'settings.mobile_order'],
        'storage_fields' => [
          'Translated eyebrow, title, and intro copy live in block text translation rows using subtitle as the visible eyebrow field.',
          'Shared variant plus layout and title-tag settings stay on shared block fields or settings.',
          'Optional hero image ownership stays on the canonical block media_id column. It renders as a background image for the left, centered, and full-bleed layouts, and as a foreground image beside the copy when settings.layout is split.',
          'Action buttons are ordinary child `button_link` blocks owned by their own admin form. Their labels are translated per locale and their URLs stay shared, exactly as for any other button_link.',
          'Internal Content API callers may still send primary_cta and secondary_cta objects ({label, url}) as a shorthand; the CMS appends the same `button_link` children an editor would add by hand. Declaring the buttons as explicit children is the canonical form.',
        ],
        'media_relationship_fields' => ['Optional hero background media is owned through the direct block media_id relation. Action buttons are stored as child block relationships.'],
        'child_container_behavior' => ['Container-capable. Allowed child types are `button_link`, `cookie-settings` (and legacy `button`), with no fixed count.'],
        'renderer_root_contract' => 'Owns its public promo `<section>` root. Legacy layouts retain `wb-card wb-promo`; split adds `wb-promo--split` and foreground media. Full-bleed uses the unframed `wb-promo wb-public-hero--full-bleed` root and background media.',
        'current_contract_status' => 'transitional',
        'known_gaps' => ['Public renderer still preserves legacy settings fallbacks for eyebrow, title, and body copy when canonical translated fields are empty.'],
      ],
      'columns' => [
        'content_collection' => ['enabled' => true, 'child_types' => ['column_item']],
        'admin_form_fields' => ['Columns Title', 'Columns Subtitle', 'Columns Variant', 'Intro Text', 'Column Items'],
        'translatable_fields' => ['title', 'subtitle', 'content'],
        'shared_settings_fields' => ['variant'],
        'storage_fields' => [
          'Translated intro title, subtitle, and copy live in block text translation rows.',
          'Shared presentation variant stays on the block variant column.',
          'Child column items are stored as nested block relationships.',
        ],
        'media_relationship_fields' => ['Child `column_item` blocks are the primary relationship.'],
        'child_container_behavior' => ['Container-capable. Allowed child type is `column_item`.'],
        'renderer_root_contract' => 'Owns its public structured-content `<section>` root.',
        'current_contract_status' => 'clear',
        'known_gaps' => [],
      ],
      'column_item' => [
        'admin_form_fields' => ['Column Title', 'Optional Link', 'Column Text', 'Icon', 'Icon tone', 'Icon size', 'Badge label', 'Badge tone'],
        'translatable_fields' => ['title', 'eyebrow as badge_label', 'subtitle', 'content'],
        'shared_settings_fields' => ['url', 'settings.icon_slug', 'settings.icon_tone', 'settings.icon_size', 'settings.badge_tone'],
        'storage_fields' => [
          'Translated item title, badge label, optional value/subtitle, and content live in block text translation rows.',
          'Shared optional link URL stays on the canonical block url field.',
          'Shared active catalog icon slug, icon tone, and badge tone stay in block settings.',
        ],
        'media_relationship_fields' => ['Parent `columns` block is the primary relationship context.'],
        'child_container_behavior' => ['Not a container in the current contract. Intended to render through parent-driven columns variants.'],
        'renderer_root_contract' => 'Renderer owns the item root it emits for the active parent-driven variant when rendered directly.',
        'current_contract_status' => 'clear',
        'known_gaps' => ['Current stats-style presentation still reuses subtitle as the visible value because there is no dedicated numeric value field.'],
      ],
      'feature-grid' => [
        'content_collection' => ['enabled' => true, 'child_types' => ['feature-item', 'column_item']],
        'admin_form_fields' => ['Feature Grid Title', 'Feature Grid Subtitle', 'Intro Text', 'Feature Items'],
        'translatable_fields' => ['title', 'subtitle', 'content'],
        'shared_settings_fields' => [],
        'storage_fields' => [
          'Translated intro title, subtitle, and copy live in block text translation rows.',
          'Child feature items are stored as nested block relationships.',
        ],
        'media_relationship_fields' => ['Child `feature-item` rows are primary, while legacy `column_item` children remain renderable for compatibility.'],
        'child_container_behavior' => ['Container-capable. Allowed child types are `feature-item` and legacy-compatible `column_item`.'],
        'renderer_root_contract' => 'Delegates public rendering through the Columns cards pattern and currently relies on the generic public wrapper rather than a dedicated feature-grid root.',
        'current_contract_status' => 'transitional',
        'known_gaps' => ['Feature Grid remains a first-class compatibility alias over the Columns cards presentation path.'],
      ],
      'feature-item' => [
        'admin_form_fields' => ['Feature Title', 'Optional Link', 'Feature Text', 'Icon', 'Icon tone', 'Icon size', 'Badge label', 'Badge tone'],
        'translatable_fields' => ['title', 'eyebrow as badge_label', 'content'],
        'shared_settings_fields' => ['url', 'settings.icon_slug', 'settings.icon_tone', 'settings.icon_size', 'settings.badge_tone'],
        'storage_fields' => [
          'Translated feature title, badge label, and content live in block text translation rows.',
          'Shared optional link URL stays on the canonical block url field.',
          'Shared active catalog icon slug, icon tone, and badge tone stay in block settings.',
        ],
        'media_relationship_fields' => ['Parent `feature-grid` block is the primary relationship context.'],
        'child_container_behavior' => ['Not a container in the current contract. Public rendering delegates to the shared column-item cards presentation.'],
        'renderer_root_contract' => 'Delegates public rendering to the shared column-item cards variant and does not own a dedicated standalone root contract.',
        'current_contract_status' => 'transitional',
        'known_gaps' => ['Feature Item currently shares the same public cards shell as Column Item instead of owning distinct feature-specific markup.'],
      ],
      'alert' => [
        'admin_form_fields' => ['Title (optional)', 'Content', 'Variant', 'Appearance', 'Icon (optional)'],
        'translatable_fields' => ['title', 'content'],
        'shared_settings_fields' => ['settings.variant', 'settings.visual_variant', 'settings.icon'],
        'storage_fields' => [
          'Translated alert copy lives in block text translation rows.',
          'Shared variant stays in block settings. Optional typed visual_variant=soft selects the new palette; icon is one of info, check, triangle-alert or octagon-alert. Missing appearance/icon preserves legacy rendering. Soft or an icon enables the structured content wrapper, without reserved space for an absent icon; translated title remains optional.',
        ],
        'media_relationship_fields' => ['Not applicable.'],
        'child_container_behavior' => ['Not a container in the current contract.'],
        'renderer_root_contract' => 'Owns its public alert root.',
        'current_contract_status' => 'clear',
        'known_gaps' => [],
      ],
      'cta' => [
        'admin_form_fields' => ['Eyebrow / Label', 'Heading', 'Body Copy', 'Background media', 'Background position', 'Background overlay', 'Variant'],
        'translatable_fields' => ['title', 'subtitle', 'content'],
        'shared_settings_fields' => ['media_id', 'variant', 'settings.background_position', 'settings.background_overlay'],
        'storage_fields' => [
          'Translated eyebrow, heading, and body copy live in block text translation rows using subtitle as the visible eyebrow field.',
          'Shared promo variant stays on the block variant column.',
          'Optional background image ownership stays on the canonical block media_id column.',
          'Action buttons are ordinary child `button_link` blocks owned by their own admin form. Their labels are translated per locale and their URLs stay shared, exactly as for any other button_link.',
          'Internal Content API callers may still send primary_cta and secondary_cta objects ({label, url}) as a shorthand; the CMS appends the same `button_link` children an editor would add by hand. Declaring the buttons as explicit children is the canonical form.',
        ],
        'media_relationship_fields' => ['Optional CTA background media is owned through the direct block media_id relation. Action buttons are stored as child block relationships.'],
        'child_container_behavior' => ['Container-capable. Allowed child types are `button_link`, `cookie-settings` (and legacy `button`), with no fixed count.'],
        'renderer_root_contract' => 'Owns its public promo `<section>` root.',
        'current_contract_status' => 'clear',
        'known_gaps' => [],
      ],
      'link-list' => [
        'content_collection' => ['enabled' => true, 'child_types' => ['link-list-item']],
        'admin_form_fields' => ['Intro title', 'Intro subtitle', 'Intro content', 'Row layout', 'List frame', 'Thumbnail size', 'Link list items'],
        'translatable_fields' => ['title', 'subtitle', 'content'],
        'shared_settings_fields' => ['settings.row_layout', 'settings.list_frame', 'settings.thumb_size'],
        'storage_fields' => [
          'Translated intro copy lives in block text translation rows.',
          'Shared row layout, list frame, and thumbnail size styles stay in block settings.',
          'Child link-list-item rows are stored as nested block relationships.',
        ],
        'media_relationship_fields' => ['Child `link-list-item` blocks are the primary relationship.'],
        'child_container_behavior' => ['Container-capable. Allowed child type is `link-list-item`.'],
        'renderer_root_contract' => 'Owns its public `.wb-link-list` root when published child rows exist, adding `wb-link-list--stacked`, `wb-link-list--cards`, and `wb-link-list--thumb-wide` for the selected styles.',
        'current_contract_status' => 'clear',
        'known_gaps' => [],
      ],
      'link-list-item' => [
        'admin_form_fields' => ['Title', 'URL', 'Optional Meta', 'Optional Thumbnail', 'Icon', 'Icon tone', 'Icon size', 'Badge label', 'Badge tone', 'Optional Description'],
        'translatable_fields' => ['required title', 'optional eyebrow as badge_label', 'optional subtitle', 'optional content'],
        'shared_settings_fields' => ['url', 'media_id', 'settings.icon_slug', 'settings.icon_tone', 'settings.icon_size', 'settings.badge_tone'],
        'storage_fields' => [
          'Translated row copy and badge label live in block text translation rows.',
          'Shared URL stays on the canonical block url field.',
          'Optional thumbnail image ownership stays on the canonical block media_id column.',
          'Shared active catalog icon slug, icon tone, and badge tone stay in block settings.',
        ],
        'media_relationship_fields' => ['Optional row thumbnail media is owned through the direct block media_id relation. Parent `link-list` block is the primary relationship context.'],
        'child_container_behavior' => ['Not a container in the current contract.'],
        'renderer_root_contract' => 'Owns its public row-link root, adds the leading-visual modifier when a thumbnail or icon renders, and omits the description element when content is blank.',
        'current_contract_status' => 'clear',
        'known_gaps' => [],
      ],
      'toc' => [
        'admin_form_fields' => ['Localized title prefilled for the selected page language', 'Restore default title', 'Hide title for the selected language', 'Position (left/right)'],
        'translatable_fields' => ['title'],
        'shared_settings_fields' => ['settings.toc_position'],
        'storage_fields' => [
          'Title overrides use an optional block text translation row for the selected locale. The Internal Content API accepts text, null to use the standard title, or false to hide the title.',
          'Locales without an override use the localized standard title on new blocks. The exact shared title “On this page” resolves to the localized standard title on existing blocks. Other shared titles and existing titleless blocks retain their behavior.',
          'Position is a typed relational setting, default right.',
        ],
        'media_relationship_fields' => ['Same-slot visible H2/H3 Header blocks with nonblank text and include_in_toc enabled are discovered in document order. H3 entries nest under the preceding eligible H2.'],
        'child_container_behavior' => ['Not a container. Historical child rows may still exist, but new child placement is not supported and the public renderer ignores child trees.'],
        'renderer_root_contract' => 'Renders wb-section-nav only when eligible headings exist. Its visible title and aria-label use the same text in the public or preview language when the title is shown. The first eligible direct-child TOC controls a left/right rail in its slot on all layouts. Narrow screens put the rail above content. Nested and additional TOCs stay inline.',
        'current_contract_status' => 'clear',
        'known_gaps' => [],
      ],
      'contact_form' => [
        'admin_form_fields' => ['Heading', 'Intro text', 'Submit label', 'Success message', 'Recipient email', 'Send email notification', 'Store submissions', 'Privacy notice URL', 'Require a consent checkbox', 'Consent notice and reset', 'Visitor field visibility and localized labels'],
        'translatable_fields' => ['title', 'content', ...BlockTranslationRegistry::CONTACT_FORM_COPY_FIELDS],
        'shared_settings_fields' => ['settings.recipient_email', 'settings.send_email_notification', 'settings.store_submissions', 'settings.consent_required', 'settings.privacy_notice_url', 'settings.show_name', 'settings.show_subject'],
        'storage_fields' => [
          'Translated visible copy lives in block_contact_form_translations rows.',
          'Shared recipient and notification settings stay in block settings.',
          'Name and Subject are visible by default and can be hidden across all languages. Hidden values are discarded before validation and storage. Email and Message stay required. Blank or missing field label overrides use the visitor language’s standard label.',
          'The native editor offers a default consent notice in the selected content language when required. Reset replaces only the unsaved notice for that language; existing custom wording takes precedence until edited or reset and saved.',
          'Optional privacy_notice_url is a shared internal path or HTTP(S) URL in typed relational settings, preserved in revisions and staging. It renders a separately labelled link without changing consent policy. Internal page paths follow the visitor locale with the existing stored-URL fallback; external URLs stay unchanged.',
          'Public submissions are stored as contact_messages rows before notification delivery is attempted.',
          'Required consent rejects missing, null, empty or whitespace-only notice wording on native saves, API creation and translation PATCH. Omission preserves an existing locale notice; new locale rows need their own wording. Page/block/bulk publication, staged promotion and live revision restore check enabled site locales, visible content and active Shared Slots; absent rows use default fallback but existing blank rows fail before publication. Historical drafts remain repairable.',
          'When settings.consent_required is true, the resolved locale must have a nonblank consent_label. Missing wording disables the public submit button and all submissions are rejected before storage or notification, even with a forged acceptance. An accepted submission records consent_accepted_at plus a copy of the wording, displayed in message Technical details independently of later block edits.',
        ],
        'media_relationship_fields' => ['Not applicable.'],
        'child_container_behavior' => ['Not a container in the current contract.'],
        'renderer_root_contract' => 'Owns its public `section.wb-card` root and emits a native CSRF-protected browser form that posts to `/contact-messages`.',
        'current_contract_status' => 'clear',
        'known_gaps' => [],
      ],
      'rating' => [
        'admin_form_fields' => ['Heading', 'Supporting text', 'Vote changes', 'Public summary', 'Feedback scope'],
        'translatable_fields' => ['title', 'subtitle'],
        'shared_settings_fields' => ['settings.scale', 'settings.allow_change', 'settings.show_summary', 'settings.data_scope'],
        'storage_fields' => [
          'Optional localized heading and supporting text live in block_text_translations rows.',
          'Legacy settings.title values remain a public-render fallback until the block is saved through the translated editor.',
          'Rating behavior settings stay in block settings.',
          'Public rating submissions are stored as content_ratings rows; block scope uses a block visitor hash, while page scope uses a stable page visitor hash and serializes writes under the owning page lock.',
        ],
        'media_relationship_fields' => ['Current page, site, block, visitor hash, and source URL are recorded on rating rows.'],
        'child_container_behavior' => ['Not a container in the current contract.'],
        'renderer_root_contract' => 'Owns its public `section.wb-card.wb-rating` root, renders optional localized title/subtitle copy, a read-only `wb-rating-stars` average, and a no-JS `wb-rating-input` star form that posts each submit to `/content-ratings`.',
        'current_contract_status' => 'clear',
        'known_gaps' => [],
      ],
      'comments' => [
        'admin_form_fields' => ['Comment form', 'Approved comments', 'Author display', 'Sort order', 'Feedback scope'],
        'translatable_fields' => [],
        'shared_settings_fields' => ['settings.form_enabled', 'settings.show_approved', 'settings.show_author_name', 'settings.sort_order', 'settings.data_scope'],
        'storage_fields' => [
          'Visible heading and helper copy are intentionally composed with neighboring content blocks.',
          'Comment behavior settings stay in block settings.',
          'Public comment submissions are stored as comment_entries rows and default to pending moderation unless protection classifies them as spam; approved public results may use explicit block or site/page scope and paginate 25 per page.',
        ],
        'media_relationship_fields' => ['Current page, site, block, visitor hash, and source URL are recorded on comment rows.'],
        'child_container_behavior' => ['Not a container in the current contract.'],
        'renderer_root_contract' => 'Owns its public `section.wb-card` root, renders approved comments, and emits a native CSRF-protected comment form that posts to `/comment-entries`.',
        'current_contract_status' => 'clear',
        'known_gaps' => [],
      ],
      'page-list' => [
        'admin_form_fields' => ['Scope', 'Page type', 'Path prefix', 'Sort', 'Limit', 'Layout', 'Columns', 'Thumbnail toggle', 'Description toggle', 'Exclude current page', 'Clickable card toggle'],
        'translatable_fields' => [],
        'shared_settings_fields' => [
          'settings.scope', 'settings.page_type', 'settings.path_prefix', 'settings.sort', 'settings.limit',
          'settings.layout', 'settings.columns', 'settings.show_thumbnail', 'settings.show_description', 'settings.exclude_current', 'settings.clickable_card',
        ],
        'storage_fields' => [
          'The block stores only its query and presentation settings; it has no editorial copy of its own.',
          'Listed titles come from the page translation name, descriptions from the translation SEO description, and thumbnails from the translation Open Graph image.',
        ],
        'media_relationship_fields' => ['No block media. Thumbnails resolve from each listed page translation at render time.'],
        'child_container_behavior' => ['Not a container. Rows come from a page query, not from child blocks.'],
        'renderer_root_contract' => 'Owns its public root: a `wb-grid` of `wb-card` articles or whole-card anchors in the cards layout, or a `wb-link-list` of `wb-link-list-item` anchors in the links layout. Renders nothing when the query returns no pages.',
        'current_contract_status' => 'clear',
        'known_gaps' => [
          'Card descriptions and thumbnails reuse the SEO description and Open Graph image, which are authored for search and social rather than for a card. Dedicated list_excerpt and list_image page settings are planned.',
        ],
      ],
      'application' => [
        'admin_form_fields' => ['Registered application', 'Application settings', 'Width', 'Loading', 'Aspect ratio', 'Minimum height', 'Loading state', 'Failure state'],
        'translatable_fields' => [],
        'shared_settings_fields' => [
          'settings.application_handle', 'settings.application_settings', 'settings.width', 'settings.loading',
          'settings.aspect_ratio', 'settings.min_height', 'settings.show_loading_state', 'settings.show_failure_state',
        ],
        'storage_fields' => [
          'The block stores a stable registry handle and settings normalized against that application manifest.',
          'Application source, asset paths, render mode, and security capabilities remain owned by the registry definition.',
        ],
        'media_relationship_fields' => ['No direct CMS Media relationship. Executable application assets are registry-owned files, not editorial media.'],
        'child_container_behavior' => ['Not a container. The application runtime owns its internal DOM.'],
        'renderer_root_contract' => 'Owns a `.wb-application` root. Inline definitions receive a safe mount element; iframe definitions receive a CMS-owned iframe wrapper. Missing or invalid definitions never break the surrounding page.',
        'current_contract_status' => 'phase 1: manifest registry and inline/iframe rendering',
        'known_gaps' => [
          'Trusted operator definitions, plugin-provided definitions, registry mutation APIs, and the iframe message bridge are deferred.',
        ],
      ],
      'navigation-auto' => [
        'admin_form_fields' => ['Navigation menu'],
        'translatable_fields' => [],
        'shared_settings_fields' => ['settings.menu_key'],
        'storage_fields' => [
          'The selected CMS navigation menu handle lives in block settings as menu_key; settings.location is a legacy compatibility input.',
          'Visible link labels, URLs, targets, order, and visibility stay on Navigation records, not on this block.',
        ],
        'media_relationship_fields' => ['Current site and locale context resolve the rendered menu tree at render time.'],
        'child_container_behavior' => ['Not a container. Menu items come from Navigation records, not from child blocks.'],
        'renderer_root_contract' => 'Owns its public `<nav class="wb-stack wb-gap-2" data-wb-menu-key="...">` root and renders the visible menu tree as nested `<ul>` lists of `wb-link` anchors.',
        'current_contract_status' => 'clear',
        'known_gaps' => [],
      ],
      'breadcrumb' => [
        'admin_form_fields' => ['Home label', 'Current page item'],
        'translatable_fields' => [],
        'shared_settings_fields' => ['settings.home_label', 'settings.include_current'],
        'storage_fields' => ['Shared breadcrumb display settings are intended to live in block settings.'],
        'media_relationship_fields' => ['Current page, site, locale, and home-page translation context are resolved at render time.'],
        'child_container_behavior' => ['Not a container in the current contract.'],
        'renderer_root_contract' => 'Owns its public `<nav class="wb-breadcrumb">` root.',
        'current_contract_status' => 'clear',
        'known_gaps' => [],
      ],
      'header-actions' => [
        'admin_form_fields' => ['Show mode toggle', 'Show accent toggle', 'Show search'],
        'translatable_fields' => [],
        'shared_settings_fields' => ['settings.show_mode_toggle', 'settings.show_accent_toggle', 'settings.show_search', 'settings.show_language_switcher'],
        'storage_fields' => ['Shared header action toggles stay in block settings.'],
        'media_relationship_fields' => ['Search route and public WebBlocks UI mode behavior are consumed at render time; preset/accent controls are suppressed while site-level Public Theme presets own public theme selection.'],
        'child_container_behavior' => ['Not a container in the current contract.'],
        'renderer_root_contract' => 'Owns its inner public action cluster only; it does not own the outer header shell.',
        'current_contract_status' => 'clear',
        'known_gaps' => [],
      ],
      'sticky-navbar' => [
        'admin_form_fields' => ['Admin label', 'Position'],
        'translatable_fields' => [],
        'shared_settings_fields' => ['settings.layout_name', 'settings.sticky_mode'],
        'storage_fields' => ['Shared navbar wrapper settings stay in block settings.'],
        'media_relationship_fields' => ['Nested navbar blocks are stored as child block relationships.'],
        'child_container_behavior' => ['Container-capable. Allowed child types are `container`, `cluster`, `header`, `plain_text`, `rich-text`, `button_link`, `cookie-settings`, `navbar-brand`, `navbar-navigation`, `header-actions`, and `search-form`.'],
        'renderer_root_contract' => 'Public renderer owns the outer `<nav class="wb-navbar">` root.',
        'current_contract_status' => 'clear',
        'known_gaps' => [],
      ],
      'navbar-brand' => [
        'admin_form_fields' => ['Logo', 'Brand Title', 'URL', 'Subtitle', 'Accessible Label', 'Target'],
        'translatable_fields' => ['title', 'subtitle'],
        'shared_settings_fields' => ['settings.url', 'settings.target', 'settings.aria_label'],
        'storage_fields' => [
          'Translated title and subtitle live in block text translation rows.',
          'Shared URL, target, accessible label, and logo media stay on shared block fields or settings.',
        ],
        'media_relationship_fields' => ['Logo media is owned through the block media_id relation.'],
        'child_container_behavior' => ['Not a container in the current contract. Intended to live somewhere inside a Navbar tree.'],
        'renderer_root_contract' => 'Owns the inner brand-link root only; it does not own the outer navbar shell.',
        'current_contract_status' => 'clear',
        'known_gaps' => [],
      ],
      'navbar-navigation' => [
        'admin_form_fields' => ['Menu', 'ARIA label', 'Active Indicator', 'Active Matching'],
        'translatable_fields' => [],
        'shared_settings_fields' => ['title', 'settings.menu_key', 'settings.active_indicator', 'settings.active_matching'],
        'storage_fields' => ['Shared menu binding and shared ARIA label are stored on canonical block fields or settings.'],
        'media_relationship_fields' => ['Navigation structure is resolved from shared NavigationItem rows.'],
        'child_container_behavior' => ['Not a container in the current contract. Intended to live somewhere inside a Navbar tree.'],
        'renderer_root_contract' => 'Owns the inner navbar-navigation wrapper, renders configured active catalog icons with their visible labels, and maps active indicator settings to WebBlocks UI navbar active classes.',
        'current_contract_status' => 'clear',
        'known_gaps' => [],
      ],
      'sidebar-brand' => [
        'admin_form_fields' => ['Logo', 'Title', 'URL', 'Subtitle', 'Accessible Label', 'Target'],
        'translatable_fields' => ['title', 'subtitle'],
        'shared_settings_fields' => ['settings.url', 'settings.target', 'settings.aria_label'],
        'storage_fields' => [
          'Translated title and subtitle live in block text translation rows.',
          'Shared URL, target, accessible label, and logo media stay on shared block fields or settings.',
        ],
        'media_relationship_fields' => ['Logo media is owned through the block media_id relation.'],
        'child_container_behavior' => ['Not a container in the current contract.'],
        'renderer_root_contract' => 'Owns the inner sidebar-brand link root only.',
        'current_contract_status' => 'clear',
        'known_gaps' => [],
      ],
      'sidebar-navigation' => [
        'admin_form_fields' => ['Menu', 'ARIA label', 'Admin label', 'Show icons', 'Active matching'],
        'translatable_fields' => ['title'],
        'shared_settings_fields' => ['settings.menu_key', 'settings.layout_name', 'settings.show_icons', 'settings.active_matching'],
        'storage_fields' => [
          'Translated visible label lives in block text translation rows.',
          'Shared menu-mode and manual-navigation settings stay in block settings.',
        ],
        'media_relationship_fields' => ['Can resolve CMS NavigationItem trees or manual child blocks depending on settings and children.'],
        'child_container_behavior' => ['Container-capable. Allowed child types are `sidebar-nav-item` and `sidebar-nav-group`.'],
        'renderer_root_contract' => 'Owns its public `<nav class="wb-sidebar-nav">` root.',
        'current_contract_status' => 'clear',
        'known_gaps' => [],
      ],
      'sidebar-nav-item' => [
        'admin_form_fields' => ['Title', 'URL', 'Icon', 'Active mode', 'Target', 'Manual active'],
        'translatable_fields' => ['title'],
        'shared_settings_fields' => ['settings.url', 'settings.target', 'settings.icon', 'settings.active_mode', 'settings.manual_active'],
        'storage_fields' => [
          'Translated visible label lives in block text translation rows.',
          'Shared link, icon, and active-state settings stay in block settings.',
        ],
        'media_relationship_fields' => ['Icon uses a shared icon-catalog slug rather than media ownership.'],
        'child_container_behavior' => ['Not a container in the current contract.'],
        'renderer_root_contract' => 'Owns its public sidebar-link root.',
        'current_contract_status' => 'clear',
        'known_gaps' => [],
      ],
      'sidebar-nav-group' => [
        'admin_form_fields' => ['Title', 'Icon', 'Admin label', 'Initially open'],
        'translatable_fields' => ['title'],
        'shared_settings_fields' => ['settings.icon', 'settings.initially_open', 'settings.layout_name'],
        'storage_fields' => [
          'Translated group label lives in block text translation rows.',
          'Shared icon, open-state, and admin-label settings stay in block settings.',
        ],
        'media_relationship_fields' => ['Child sidebar-nav-item blocks are the primary relationship.'],
        'child_container_behavior' => ['Container-capable. Allowed child type is `sidebar-nav-item`.'],
        'renderer_root_contract' => 'Owns its public `.wb-nav-group` root.',
        'current_contract_status' => 'clear',
        'known_gaps' => [],
      ],
      'search-form' => [
        'admin_form_fields' => ['Accessible label', 'Placeholder', 'Button label', 'Button variant', 'Show button', 'Search path prefix'],
        'translatable_fields' => ['title', 'subtitle', 'content'],
        'shared_settings_fields' => ['variant', 'settings.show_button', 'settings.path_prefix'],
        'storage_fields' => [
          'Translated label, button label, and placeholder text live in block text translation rows.',
          'Button visibility and the optional path prefix use typed relational block content settings; button variant is shared.',
        ],
        'media_relationship_fields' => ['Search route, site, and locale context are resolved at render time.'],
        'child_container_behavior' => ['Not a container in the current contract.'],
        'renderer_root_contract' => 'Owns its public `<form role="search">` root.',
        'current_contract_status' => 'clear',
        'known_gaps' => [],
      ],
      'sidebar-footer' => [
        'admin_form_fields' => ['Title', 'Variant', 'Content', 'Footer text'],
        'translatable_fields' => ['title', 'subtitle', 'content'],
        'shared_settings_fields' => ['settings.variant'],
        'storage_fields' => [
          'Translated footer copy lives in block text translation rows.',
          'Shared variant stays in block settings.',
        ],
        'media_relationship_fields' => ['Not applicable.'],
        'child_container_behavior' => ['Not a container in the current contract.'],
        'renderer_root_contract' => 'Owns its inner sidebar-footer block root.',
        'current_contract_status' => 'clear',
        'known_gaps' => [],
      ],
      'html' => [
        'admin_form_fields' => ['Trusted HTML content'],
        'translatable_fields' => ['content'],
        'shared_settings_fields' => [],
        'storage_fields' => ['Trusted HTML content is stored in block_text_translations.content per locale.'],
        'media_relationship_fields' => ['Trusted HTML can push shared overlay and body-end fragments through public registries at render time.'],
        'child_container_behavior' => ['Not a container. Historical child rows may still exist, but new child placement is not supported and the public renderer ignores child trees.'],
        'renderer_root_contract' => 'Owns a wrapper `<div>` around trusted markup and can also emit out-of-band overlay or body-end content.',
        'current_contract_status' => 'mostly clear',
        'known_gaps' => ['Trusted markup can also affect shared overlay or body-end output beyond the visible root.'],
      ],
    ];
  }
}
