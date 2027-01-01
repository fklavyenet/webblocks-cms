<?php

namespace WebBlocks\Cms\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;
use WebBlocks\Cms\Http\Requests\InternalContentApi\BlockMobileMediaRequest;
use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Models\BlockType;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Media;
use WebBlocks\Cms\Models\NavigationItem;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\PageSlot;
use WebBlocks\Cms\Models\SharedSlot;
use WebBlocks\Cms\Models\SlotType;
use WebBlocks\Cms\Support\Applications\ApplicationRegistry;
use WebBlocks\Cms\Support\Applications\ApplicationSettingsValidator;
use WebBlocks\Cms\Support\Blocks\BlockComposition;
use WebBlocks\Cms\Support\Blocks\BlockLinkUrl;
use WebBlocks\Cms\Support\Blocks\BlockMediaCompatibility;
use WebBlocks\Cms\Support\Blocks\BlockTranslationRegistry;
use WebBlocks\Cms\Support\Blocks\BlockTranslationWriter;
use WebBlocks\Cms\Support\Blocks\CardMedia;
use WebBlocks\Cms\Support\Blocks\DarkLogo;
use WebBlocks\Cms\Support\Blocks\FeedbackControls;
use WebBlocks\Cms\Support\Blocks\MobileBlockMedia;
use WebBlocks\Cms\Support\Blocks\MobileContentOrder;
use WebBlocks\Cms\Support\Blocks\PageBlockStructure;
use WebBlocks\Cms\Support\BlockTypes\BlockSettingsSchema;
use WebBlocks\Cms\Support\BlockTypes\BlockSettingsValidator;
use WebBlocks\Cms\Support\Consent\ConsentPresets;
use WebBlocks\Cms\Support\Contact\ContactConsentRequirements;
use WebBlocks\Cms\Support\Contact\ContactFormFields;
use WebBlocks\Cms\Support\Contact\ContactPrivacyNotice;
use WebBlocks\Cms\Support\ContentSources\ContentSourceAuthoring;
use WebBlocks\Cms\Support\ContentSources\ContentSourceAuthoringException;
use WebBlocks\Cms\Support\ContentSources\ContentSourceEditor;
use WebBlocks\Cms\Support\ContentSources\ContentSourceRegistry;
use WebBlocks\Cms\Support\Icons\IconCatalog;
use WebBlocks\Cms\Support\Locales\LocaleResolver;
use WebBlocks\Cms\Support\Media\GalleryLayout;
use WebBlocks\Cms\Support\Media\VideoCaptions;
use WebBlocks\Cms\Support\Pages\PageListSettings;
use WebBlocks\Cms\Support\Pages\PagePath;
use WebBlocks\Cms\Support\Plugins\PluginBlockCatalog;
use WebBlocks\Cms\Support\PublicRendering\PublicIconPresenter;
use WebBlocks\Cms\Support\Translations\AdminLocaleResolver;
use WebBlocks\Cms\Support\Translations\CmsTranslator;
use WebBlocks\Cms\Support\Users\AdminAuthorization;

class BlockRequest extends FormRequest
{
  public function authorize(): bool
  {
    return true;
  }

  protected function prepareForValidation(): void
  {
    $selectedBlockTypeId = (int) ($this->input('block_type_id') ?: $this->route('block')?->block_type_id ?: 0);
    $selectedBlockType = $selectedBlockTypeId > 0 ? BlockType::query()->find($selectedBlockTypeId) : null;
    if ($selectedBlockType?->slug === 'external-content' && $this->filled('url')) {
      $embed = app(ConsentPresets::class)->embed((string) $this->input('url'));
      if ($embed) {
        $this->merge(['url' => $embed['url']]);
      }
    }
    $localeCode = Locale::normalizeCode($this->input('locale'));

    if ($selectedBlockType?->slug !== 'contact_form' || $localeCode !== null || $this->has('store_submissions')) {
      return;
    }

    $this->merge([
      'store_submissions' => '1',
    ]);
  }

  public function rules(): array
  {
    $block = $this->route('block');
    $selectedBlockTypeId = (int) ($this->input('block_type_id') ?: $block?->block_type_id ?: 0);
    $selectedBlockType = $selectedBlockTypeId > 0 ? BlockType::query()->find($selectedBlockTypeId) : null;
    $translationRegistry = app(BlockTranslationRegistry::class);
    $sourceEditor = app(ContentSourceEditor::class);
    $supportsContentCollection = $selectedBlockType !== null && $sourceEditor->supportsCollection($selectedBlockType);
    $collectionFieldOptions = array_keys($sourceEditor->collectionFieldChoices(trim((string) $this->input('content_collection_source', ''))));
    $isTranslatedBuilderChild = in_array($selectedBlockType?->slug, ['column_item', 'feature-item', 'link-list-item'], true)
      && $translationRegistry->isTranslatable($selectedBlockType?->slug)
      && $this->filled('locale');
    $isBuilderChild = in_array($selectedBlockType?->slug, ['column_item', 'feature-item', 'link-list-item'], true);
    $isTextRequiredBuilderChild = in_array($selectedBlockType?->slug, ['column_item', 'feature-item'], true);
    $isTranslatedTextRequiredBuilderChild = in_array($selectedBlockType?->slug, ['column_item', 'feature-item'], true)
      && $translationRegistry->isTranslatable($selectedBlockType?->slug)
      && $this->filled('locale');
    $isColumns = $selectedBlockType?->slug === 'columns';
    $isFeatureGrid = $selectedBlockType?->slug === 'feature-grid';
    $isLinkList = $selectedBlockType?->slug === 'link-list';
    $isNavigationAuto = in_array($selectedBlockType?->slug, ['navigation-auto', 'menu'], true);
    $isContactForm = $selectedBlockType?->slug === 'contact_form';
    $isRating = $selectedBlockType?->slug === 'rating';
    $isComments = $selectedBlockType?->slug === 'comments';
    $isPageList = $selectedBlockType?->slug === 'page-list';
    $isApplication = $selectedBlockType?->slug === 'application';
    $isHero = $selectedBlockType?->slug === 'hero';
    $isCode = $selectedBlockType?->slug === 'code';
    $isHeader = $selectedBlockType?->slug === 'header';
    $isPlainText = $selectedBlockType?->slug === 'plain_text';
    $isRichText = $selectedBlockType?->slug === 'rich-text';
    $isContentHeader = $selectedBlockType?->slug === 'content_header';
    $isButtonLink = $selectedBlockType?->slug === 'button_link';
    $isAlert = $selectedBlockType?->slug === 'alert';
    $isImage = in_array($selectedBlockType?->slug, ['image', 'card_media'], true);
    $isGallery = $selectedBlockType?->slug === 'gallery';
    $isSlider = $selectedBlockType?->slug === 'slider';
    $isSlide = $selectedBlockType?->slug === 'slide';
    $isDownload = $selectedBlockType?->slug === 'download';
    $isFile = $selectedBlockType?->slug === 'file';
    $isVideo = $selectedBlockType?->slug === 'video';
    $isAudio = $selectedBlockType?->slug === 'audio';
    $isBreadcrumb = $selectedBlockType?->slug === 'breadcrumb';
    $isHeaderActions = $selectedBlockType?->slug === 'header-actions';
    $isStickyNavbar = $selectedBlockType?->slug === 'sticky-navbar';
    $isNavbarBrand = $selectedBlockType?->slug === 'navbar-brand';
    $isNavbarNavigation = $selectedBlockType?->slug === 'navbar-navigation';
    $isSidebarBrand = $selectedBlockType?->slug === 'sidebar-brand';
    $isSidebarNavigation = $selectedBlockType?->slug === 'sidebar-navigation';
    $isSidebarNavItem = $selectedBlockType?->slug === 'sidebar-nav-item';
    $isSidebarNavGroup = $selectedBlockType?->slug === 'sidebar-nav-group';
    $isSidebarFooter = $selectedBlockType?->slug === 'sidebar-footer';
    $isSearchForm = $selectedBlockType?->slug === 'search-form';
    $isAccordion = $selectedBlockType?->slug === 'accordion';
    $isAccordionItem = $selectedBlockType?->slug === 'accordion-item';
    $isStack = $selectedBlockType?->slug === 'stack';
    $isSplit = $selectedBlockType?->slug === 'split';
    $isCluster = $selectedBlockType?->slug === 'cluster';
    $isGrid = $selectedBlockType?->slug === 'grid';
    $isCard = $selectedBlockType?->slug === 'card';
    $isCardRegion = in_array($selectedBlockType?->slug, ['card_header', 'card_body', 'card_footer'], true);
    $isPluginBlock = $selectedBlockType?->slug !== null
      && app(PluginBlockCatalog::class)->isEnabledCatalogSlug($selectedBlockType->slug);
    $supportsPublicIcon = in_array($selectedBlockType?->slug, ['content_header', 'card_header', 'column_item', 'feature-item', 'link-list-item'], true);
    $supportsPublicBadgeLabel = in_array($selectedBlockType?->slug, ['content_header', 'column_item', 'feature-item', 'link-list-item'], true);
    $isStatCard = $selectedBlockType?->slug === 'stat-card';
    $supportsAlignment = $isHeader || $isPlainText || $isContentHeader;
    $supportsSectionSpacing = $selectedBlockType?->slug === 'section';
    $supportsContainerWidth = $selectedBlockType?->slug === 'container';
    $supportsClusterAlignment = $isCluster;
    $supportsClusterGap = $isCluster;
    $supportsGridColumns = $isGrid;
    $supportsGridGap = $isGrid;
    $isLayoutPrimitive = in_array($selectedBlockType?->slug, ['section', 'container', 'stack', 'split', 'cluster', 'grid', 'slider', 'slide'], true);
    $supportsBackgroundMedia = in_array($selectedBlockType?->slug, ['hero', 'section', 'card', 'cta', 'content_header', 'slide'], true);
    $isLocaleRequest = $this->filled('locale');
    $requiresContactCopy = $isContactForm && (! $isLocaleRequest || $this->route('block') instanceof Block);
    $contactCopyRules = [];
    foreach (BlockTranslationRegistry::CONTACT_FORM_FALLBACK_FIELDS as $field) {
      $contactCopyRules[$field] = [$requiresContactCopy ? 'required' : 'nullable', 'string', 'max:'.($field === 'submit_label' ? 255 : 1000)];
    }

    return [
      'page_id' => ['required', 'integer', 'exists:wbcms_pages,id'],
      'parent_id' => [
        'nullable',
        'integer',
        'exists:wbcms_blocks,id',
        Rule::notIn([$block?->id]),
      ],
      'replacement_block_id' => [$block instanceof Block ? 'nullable' : 'prohibited', 'integer', 'min:1', Rule::notIn([$block?->id])],
      'block_type_id' => ['required', 'integer', 'exists:wbcms_block_types,id'],
      'slot_type_id' => ['required', 'integer', 'exists:wbcms_slot_types,id'],
      'sort_order' => ['required', 'integer', 'min:0'],
      'locale' => ['nullable', 'string', 'regex:'.Locale::CODE_VALIDATION_PATTERN, 'exists:wbcms_locales,code'],
      'title' => [($isAccordionItem || $isContentHeader || $isStatCard || $isDownload || $isSidebarNavItem || $isSidebarNavGroup || $isSearchForm) ? 'required' : (($isBuilderChild || ($isLocaleRequest && $isTranslatedBuilderChild)) ? 'required' : 'nullable'), 'string', 'max:255'],
      'eyebrow' => ['prohibited', 'string', 'max:255'],
      'icon_slug' => [$supportsPublicIcon ? 'nullable' : 'prohibited', 'string', 'max:255'],
      'icon_tone' => [$supportsPublicIcon ? 'nullable' : 'prohibited', Rule::in(['', ...PublicIconPresenter::VISUAL_TONES])],
      'icon_size' => [$supportsPublicIcon ? 'nullable' : 'prohibited', Rule::in(['', ...PublicIconPresenter::SIZES])],
      'badge_label' => [$supportsPublicBadgeLabel ? 'nullable' : 'prohibited', 'string', 'max:255'],
      'badge_tone' => [$supportsPublicBadgeLabel ? 'nullable' : 'prohibited', Rule::in(['', ...PublicIconPresenter::BADGE_TONES])],
      'subtitle' => ['nullable', 'string', 'max:255'],
      'content' => [($isAlert || $isTextRequiredBuilderChild || ($isLocaleRequest && $isTranslatedTextRequiredBuilderChild) || $isSearchForm) ? 'required' : 'nullable', 'string'],
      'text' => [($isHeader || $isPlainText) ? 'required' : 'nullable', 'string'],
      'level' => [$isHeader ? 'required' : 'nullable', Rule::in(['h1', 'h2', 'h3', 'h4', 'h5', 'h6'])],
      'anchor' => [$isHeader ? 'nullable' : 'prohibited', 'string', 'max:255'],
      'include_in_toc' => [$isHeader ? 'nullable' : 'prohibited', 'boolean'],
      'toc_position' => [$selectedBlockType?->slug === 'toc' ? 'nullable' : 'prohibited', Rule::in(['left', 'right'])],
      'toc_hide_title' => [$selectedBlockType?->slug === 'toc' ? 'nullable' : 'prohibited', 'boolean'],
      'name' => [($isLayoutPrimitive || $isCard || $isCardRegion || $isStickyNavbar || $isSidebarNavigation || $isSidebarNavGroup) ? 'nullable' : 'prohibited', 'string', 'max:100'],
      'alignment' => [$supportsAlignment ? 'nullable' : 'prohibited', Rule::in(['', 'left', 'center', 'right'])],
      'spacing' => [$supportsSectionSpacing ? 'nullable' : 'prohibited', Rule::in(['', 'sm', 'lg'])],
      'section_flow' => [$supportsSectionSpacing ? 'nullable' : 'prohibited', Rule::in(['normal', 'offset-up', 'overlap-previous'])],
      'width' => [$supportsContainerWidth ? 'nullable' : 'prohibited', Rule::in(['', 'sm', 'md', 'lg', 'xl', 'full'])],
      'container_flow' => [$supportsContainerWidth ? 'nullable' : 'prohibited', Rule::in(['', 'none', 'stack'])],
      'caption_path' => [$isVideo ? 'nullable' : 'prohibited', 'regex:'.VideoCaptions::PATH],
      'accordion_single_open' => [$isAccordion ? 'nullable' : 'prohibited', 'boolean'],
      'stack_spacing' => [$isStack ? 'nullable' : 'prohibited', Rule::in(['', '1', '2', '3', '4', '6', '8'])],
      'split_gap' => [$isSplit ? 'nullable' : 'prohibited', Rule::in(['', '0', '1', '2', '3', '4', '6', '8'])],
      'split_align' => [$isSplit ? 'nullable' : 'prohibited', Rule::in(['', 'start', 'center', 'end', 'stretch'])],
      'split_width' => [$isSplit ? 'nullable' : 'prohibited', Rule::in(['', 'auto', 'full'])],
      'split_responsive' => [$isSplit ? 'nullable' : 'prohibited', Rule::in(['stack', 'preserve'])],
      'cluster_gap' => [$supportsClusterGap ? 'nullable' : 'prohibited', Rule::in(['', 'none', 'xs', 'sm', 'md', 'lg'])],
      'cluster_justify' => [$supportsClusterAlignment ? 'nullable' : 'prohibited', Rule::in(['', 'start', 'center', 'end', 'between'])],
      'cluster_align' => [$supportsClusterAlignment ? 'nullable' : 'prohibited', Rule::in(['', 'start', 'center', 'end', 'stretch'])],
      'cluster_wrap' => [$supportsClusterAlignment ? 'nullable' : 'prohibited', Rule::in(['', 'wrap', 'nowrap'])],
      'cluster_width' => [$supportsClusterAlignment ? 'nullable' : 'prohibited', Rule::in(['', 'auto', 'full'])],
      'grid_columns' => [$supportsGridColumns ? 'nullable' : 'prohibited', Rule::in(['2', '3', '4'])],
      'grid_ratio' => [$supportsGridColumns ? 'nullable' : 'prohibited', Rule::in(['equal', 'lead-left', 'lead-right'])],
      'mobile_order' => [($supportsGridColumns || $isSplit || $isHero) ? 'nullable' : 'prohibited', Rule::in(MobileContentOrder::OPTIONS)],
      'grid_gap' => [$supportsGridGap ? 'nullable' : 'prohibited', Rule::in(['', '3', '4', '6'])],
      'grid_alternate_media_text_sections' => [$supportsGridColumns ? 'nullable' : 'prohibited', 'boolean'],
      'grid_alternate_start' => [$supportsGridColumns ? 'nullable' : 'prohibited', Rule::in(['', 'media_left', 'text_left'])],
      'slider_height' => [$isSlider ? 'nullable' : 'prohibited', Rule::in(['', 'auto', 'fill', 'viewport', 'large', 'medium', 'small', 'custom'])],
      'slider_min_height' => [$isSlider ? 'nullable' : 'prohibited', 'regex:/^\d{2,4}(px|vh|svh|dvh)$/'],
      'slider_aspect_ratio' => [$isSlider ? 'nullable' : 'prohibited', Rule::in(['', 'auto', '16/9', '4/3', '1/1'])],
      'slider_transition' => [$isSlider ? 'nullable' : 'prohibited', Rule::in(['', 'slide', 'fade'])],
      'slider_interval_ms' => [$isSlider ? 'nullable' : 'prohibited', 'integer', 'min:1000', 'max:30000'],
      'slider_overlay' => [$isSlider ? 'nullable' : 'prohibited', Rule::in(['', 'none', 'soft', 'medium', 'dark', 'strong'])],
      'slider_content_position' => [$isSlider ? 'nullable' : 'prohibited', Rule::in(['', 'center', 'center-left', 'center-right', 'top-left', 'top-center', 'top-right', 'bottom-left', 'bottom-center', 'bottom-right'])],
      'slider_content_width' => [$isSlider ? 'nullable' : 'prohibited', Rule::in(['', 'narrow', 'medium', 'wide', 'full'])],
      'slider_text_color' => [$isSlider ? 'nullable' : 'prohibited', Rule::in(['', 'auto', 'light', 'dark'])],
      'slider_background_fit' => [$isSlider ? 'nullable' : 'prohibited', Rule::in(['', 'cover', 'contain'])],
      'slider_autoplay' => [$isSlider ? 'nullable' : 'prohibited', 'boolean'],
      'slider_pause_on_hover' => [$isSlider ? 'nullable' : 'prohibited', 'boolean'],
      'slider_show_arrows' => [$isSlider ? 'nullable' : 'prohibited', 'boolean'],
      'slider_show_dots' => [$isSlider ? 'nullable' : 'prohibited', 'boolean'],
      'slider_loop' => [$isSlider ? 'nullable' : 'prohibited', 'boolean'],
      'slider_swipe' => [$isSlider ? 'nullable' : 'prohibited', 'boolean'],
      'slider_keyboard' => [$isSlider ? 'nullable' : 'prohibited', 'boolean'],
      'slide_aria_label' => [$isSlide ? 'nullable' : 'prohibited', 'string', 'max:255'],
      'slide_content_position' => [$isSlide ? 'nullable' : 'prohibited', Rule::in(['', 'center', 'center-left', 'center-right', 'top-left', 'top-center', 'top-right', 'bottom-left', 'bottom-center', 'bottom-right'])],
      'slide_content_width' => [$isSlide ? 'nullable' : 'prohibited', Rule::in(['', 'narrow', 'medium', 'wide', 'full'])],
      'slide_text_color' => [$isSlide ? 'nullable' : 'prohibited', Rule::in(['', 'auto', 'light', 'dark'])],
      'slide_background_fit' => [$isSlide ? 'nullable' : 'prohibited', Rule::in(['', 'cover', 'contain'])],
      'intro_text' => [$isContentHeader ? 'nullable' : 'prohibited', 'string'],
      'meta_items' => [$isContentHeader ? 'nullable' : 'prohibited', 'array'],
      'meta_items.*' => [$isContentHeader ? 'nullable' : 'prohibited', 'string', 'max:255'],
      'title_level' => ['prohibited'],
      'url' => [(($isButtonLink || $selectedBlockType?->slug === 'link-list-item' || $isSidebarNavItem) && ! $isLocaleRequest) ? 'required' : 'nullable', 'string', 'max:2048'],
      'label' => [$isButtonLink ? 'required' : 'prohibited', 'string', 'max:255'],
      'target' => [($isButtonLink || $isNavbarBrand || $isSidebarBrand || $isSidebarNavItem) ? 'nullable' : 'prohibited', Rule::in(['_self', '_blank'])],
      'action_label' => ['prohibited', 'string', 'max:255'],
      'card_url' => [$isCard ? 'nullable' : 'prohibited', 'string', 'max:2048'],
      'card_target' => [$isCard ? 'nullable' : 'prohibited', Rule::in(['_self', '_blank'])],
      'card_variant' => ['prohibited', Rule::in(['default', 'promo'])],
      'image_alt' => ['prohibited', 'string', 'max:255'],
      'image_caption' => ['prohibited', 'string', 'max:255'],
      'image_position' => ['prohibited', Rule::in(['none', 'top', 'middle', 'bottom'])],
      'image_align' => ['prohibited', Rule::in(['start', 'center', 'end', 'stretch'])],
      'image_aspect' => ['prohibited', Rule::in(['auto', 'square', 'wide', 'portrait'])],
      ...($selectedBlockType?->slug === 'card_media' ? collect(CardMedia::rules())->mapWithKeys(fn ($rule, $key) => [$key => ['nullable', ...($rule[0] === 'enum' ? [Rule::in($rule[1])] : ($rule[0] === 'int' ? ['integer', 'min:'.$rule[1], 'max:'.$rule[2]] : []))]])->all() : []),
      'logo_position' => [$isNavbarBrand ? 'nullable' : 'prohibited', Rule::in(['existing', 'left', 'center', 'right'])],
      'logo_width' => [$isNavbarBrand ? 'nullable' : 'prohibited', 'integer', 'min:32', 'max:1600'],
      'logo_mobile_width' => [$isNavbarBrand ? 'nullable' : 'prohibited', 'integer', 'min:32', 'max:600'],
      'image_usage' => [$selectedBlockType?->slug === 'image' ? 'nullable' : 'prohibited', Rule::in(['content', 'logo', 'decorative'])],
      'image_viewer_enabled' => [$isImage ? 'nullable' : 'prohibited', 'boolean'],
      'image_viewer_group' => [$isImage ? 'nullable' : 'prohibited', 'string', 'max:64', 'regex:/^[a-z0-9][a-z0-9_-]*$/'],
      'feedback_appearance' => [($isAlert || $isButtonLink) ? 'nullable' : 'prohibited', Rule::in($isAlert ? ['soft'] : FeedbackControls::APPEARANCES)],
      'alert_icon' => [$isAlert ? 'nullable' : 'prohibited', Rule::in(FeedbackControls::ALERT_ICONS)],
      'alert_variant' => [$isAlert ? 'nullable' : 'prohibited', Rule::in(['info', 'success', 'warning', 'danger'])],
      'layout' => [$isHero ? 'nullable' : 'nullable', Rule::in(['left', 'centered', 'split', 'full-bleed'])],
      'title_tag' => [$isHero ? 'nullable' : 'nullable', Rule::in(['h1', 'h2', 'h3'])],
      'background_position' => [$supportsBackgroundMedia ? 'nullable' : 'prohibited', Rule::in(['', 'center', 'top', 'bottom', 'left', 'right'])],
      'background_overlay' => [$supportsBackgroundMedia ? 'nullable' : 'prohibited', Rule::in(['', 'none', 'soft', 'medium', 'strong'])],
      'language' => [$isCode ? 'nullable' : 'nullable', 'string', 'max:255'],
      'breadcrumb_home_label' => [$isBreadcrumb ? 'nullable' : 'prohibited', 'string', 'max:255'],
      'breadcrumb_include_current' => [$isBreadcrumb ? 'nullable' : 'prohibited', Rule::in(['0', '1'])],
      'rating_data_scope' => [$isRating ? 'nullable' : 'prohibited', Rule::in(['block', 'page'])],
      'comments_data_scope' => [$isComments ? 'nullable' : 'prohibited', Rule::in(['block', 'page'])],
      'rating_scale' => [$isRating ? 'required' : 'prohibited', Rule::in(['5'])],
      'rating_allow_change' => [$isRating ? 'nullable' : 'prohibited', 'boolean'],
      'rating_show_summary' => [$isRating ? 'nullable' : 'prohibited', 'boolean'],
      'rating_title' => ['prohibited'],
      'comments_form_enabled' => [$isComments ? 'nullable' : 'prohibited', 'boolean'],
      'comments_show_approved' => [$isComments ? 'nullable' : 'prohibited', 'boolean'],
      'comments_show_author_name' => [$isComments ? 'nullable' : 'prohibited', 'boolean'],
      'comments_sort_order' => [$isComments ? 'required' : 'prohibited', Rule::in(['newest', 'oldest'])],
      'page_list_scope' => [$isPageList ? 'required' : 'prohibited', Rule::in(PageListSettings::scopes())],
      'page_list_page_type' => [
        $isPageList && $this->input('page_list_scope') === PageListSettings::SCOPE_PAGE_TYPE ? 'required' : 'nullable',
        $isPageList ? 'string' : 'prohibited',
        'max:255',
      ],
      'page_list_path_prefix' => [
        $isPageList && $this->input('page_list_scope') === PageListSettings::SCOPE_PATH_PREFIX ? 'required' : 'nullable',
        $isPageList ? 'string' : 'prohibited',
        'max:2048',
      ],
      'page_list_sort' => [$isPageList ? 'required' : 'prohibited', Rule::in(PageListSettings::sorts())],
      'page_list_limit' => [
        $isPageList ? 'required' : 'prohibited',
        'integer',
        'min:'.PageListSettings::LIMIT_MIN,
        'max:'.PageListSettings::LIMIT_MAX,
      ],
      'page_list_layout' => [$isPageList ? 'required' : 'prohibited', Rule::in(PageListSettings::layouts())],
      'page_list_columns' => [$isPageList ? 'required' : 'prohibited', Rule::in(PageListSettings::columnOptions())],
      'page_list_show_thumbnail' => [$isPageList ? 'nullable' : 'prohibited', 'boolean'],
      'page_list_show_description' => [$isPageList ? 'nullable' : 'prohibited', 'boolean'],
      'page_list_exclude_current' => [$isPageList ? 'nullable' : 'prohibited', 'boolean'],
      'page_list_clickable_card' => [$isPageList ? 'nullable' : 'prohibited', 'boolean'],
      'application_handle' => [$isApplication ? 'required' : 'prohibited', 'string', 'max:64'],
      'application_settings' => [$isApplication ? 'nullable' : 'prohibited', 'array'],
      'application_width' => [$isApplication ? 'required' : 'prohibited', Rule::in(['content', 'wide', 'full'])],
      'application_loading' => [$isApplication ? 'required' : 'prohibited', Rule::in(['lazy', 'eager'])],
      'application_aspect_ratio' => [$isApplication ? 'required' : 'prohibited', Rule::in(['auto', '16/9', '4/3', '1/1'])],
      'application_min_height' => [$isApplication ? 'nullable' : 'prohibited', 'integer', 'min:0', 'max:2000'],
      'application_show_loading_state' => [$isApplication ? 'nullable' : 'prohibited', 'boolean'],
      'application_show_failure_state' => [$isApplication ? 'nullable' : 'prohibited', 'boolean'],
      'content_binding_selection' => ['nullable', 'array'],
      'content_binding_selection.*' => ['bail', 'nullable', 'string', 'max:500', function ($attribute, $value, $fail) use ($sourceEditor, $block): void {
        if ($value === null || $value === '') {
        return;
        }
        $source = app(ContentSourceRegistry::class)->find(explode('|', $value, 2)[0]);
        $target = substr($attribute, strlen('content_binding_selection.'));
        if ($source && $source->contract() === null && (! $block || $sourceEditor->selectedValue($block, $target) !== $value)) {
          $fail(app(CmsTranslator::class)->get('dynamic-content.standard_required'));
        }
      }],
      'content_collection_source' => ['bail', $supportsContentCollection ? 'nullable' : 'prohibited', 'string', 'max:160', function ($attribute, $value, $fail) use ($sourceEditor, $block): void {
        if ($value !== null && $value !== '' && ! $sourceEditor->collectionSelectionIsAllowed($block ?? new Block, $value)) {
          $fail(app(CmsTranslator::class)->get('dynamic-content.standard_required'));
        }
      }],
      'content_collection_template_id' => [$supportsContentCollection ? 'nullable' : 'prohibited', 'integer', 'min:1'],
      'content_collection_limit' => [$supportsContentCollection ? 'nullable' : 'prohibited', 'integer', 'min:1', 'max:50'],
      'content_collection_filter_field' => [$supportsContentCollection ? 'nullable' : 'prohibited', 'string', 'max:120', Rule::in(['', ...$collectionFieldOptions])],
      'content_collection_filter_value' => [$supportsContentCollection ? 'nullable' : 'prohibited', 'string', 'max:255'],
      'content_collection_sort_field' => [$supportsContentCollection ? 'nullable' : 'prohibited', 'string', 'max:120', Rule::in(['', ...$collectionFieldOptions])],
      'content_collection_sort_direction' => [$supportsContentCollection ? 'nullable' : 'prohibited', Rule::in(['asc', 'desc'])],
      'content_collection_paginate' => [$supportsContentCollection && $selectedBlockType?->slug !== 'slider' ? 'nullable' : 'prohibited', 'boolean'],
      'content_collection_per_page' => [$supportsContentCollection && $selectedBlockType?->slug !== 'slider' ? 'nullable' : 'prohibited', 'integer', 'min:1', 'max:50'],
      'content_collection_empty_behavior' => [$supportsContentCollection ? 'nullable' : 'prohibited', Rule::in(['hide_template', 'keep_template'])],
      'content_collection_error_behavior' => [$supportsContentCollection ? 'nullable' : 'prohibited', Rule::in(['hide_template', 'keep_template'])],
      'media_id' => ['nullable', 'integer', 'exists:wbcms_media,id'],
      'dark_logo_media_id' => DarkLogo::rules($selectedBlockType?->slug, $this->user()),
      'mobile_media_id' => BlockMobileMediaRequest::rulesForType($selectedBlockType?->slug),
      'asset_id' => ['nullable', 'integer', 'exists:wbcms_media,id'],
      'gallery_media_ids' => ['nullable', 'array'],
      'gallery_media_ids.*' => ['integer', 'exists:wbcms_media,id'],
      'gallery_asset_ids' => ['nullable', 'array'],
      'gallery_asset_ids.*' => ['integer', 'exists:wbcms_media,id'],
      'gallery_items' => [$isGallery ? 'nullable' : 'prohibited', 'array'],
      'gallery_items.*.media_id' => [$isGallery ? 'required' : 'prohibited', 'integer', 'exists:wbcms_media,id'],
      'gallery_items.*.sort_order' => [$isGallery ? 'nullable' : 'prohibited', 'integer', 'min:0'],
      'gallery_items.*.alt_text' => [$isGallery ? 'nullable' : 'prohibited', 'string', 'max:255'],
      'gallery_items.*.caption' => [$isGallery ? 'nullable' : 'prohibited', 'string', 'max:255'],
      'gallery_items.*.overlay_title' => [$isGallery ? 'nullable' : 'prohibited', 'string', 'max:255'],
      'gallery_items.*.overlay_text' => [$isGallery ? 'nullable' : 'prohibited', 'string'],
      'gallery_variant' => [$isGallery ? 'nullable' : 'prohibited', Rule::in([...GalleryLayout::VARIANTS, 'masonary'])],
      'gallery_unit' => [$isGallery ? 'nullable' : 'prohibited', Rule::in(array_keys(GalleryLayout::UNITS))],
      'gallery_vertical_alignment' => [$isGallery ? 'nullable' : 'prohibited', Rule::in(GalleryLayout::VERTICAL_ALIGNMENTS)],
      'gallery_items.*.physical_width_um' => [$isGallery ? 'nullable' : 'prohibited', 'required_if:gallery_variant,physical-scale', 'integer', 'min:1', 'max:'.GalleryLayout::MAX_DIMENSION],
      'gallery_items.*.physical_height_um' => [$isGallery ? 'nullable' : 'prohibited', 'required_if:gallery_variant,physical-scale', 'integer', 'min:1', 'max:'.GalleryLayout::MAX_DIMENSION],
      'gallery_columns' => [$isGallery ? 'nullable' : 'prohibited', Rule::in(['2', '3', '4', '5'])],
      'gallery_weights' => [$isGallery ? 'nullable' : 'prohibited', 'array', 'list', 'max:5'],
      'gallery_weights.*' => ['required', 'numeric', 'between:'.GalleryLayout::MIN_WEIGHT.','.GalleryLayout::MAX_WEIGHT],
      'gallery_gap' => [$isGallery ? 'nullable' : 'prohibited', Rule::in(['none', 'sm', 'md', 'lg'])],
      'gallery_aspect_ratio' => [$isGallery ? 'nullable' : 'prohibited', Rule::in(['auto', 'square', '4:3', '16:9', 'portrait'])],
      'gallery_captions_mode' => [$isGallery ? 'nullable' : 'prohibited', Rule::in(['hidden', 'below', 'overlay', 'on-hover'])],
      'gallery_overlay_mode' => [$isGallery ? 'nullable' : 'prohibited', Rule::in(['none', 'gradient', 'solid'])],
      'gallery_lightbox_enabled' => [$isGallery ? 'nullable' : 'prohibited', 'boolean'],
      'gallery_viewer_title' => [$isGallery ? 'nullable' : 'prohibited', 'string', 'max:255'],
      'attachment_media_id' => ['nullable', 'integer', 'exists:wbcms_media,id'],
      'attachment_asset_id' => ['nullable', 'integer', 'exists:wbcms_media,id'],
      'column_items' => ['nullable', 'array'],
      'column_items.*.id' => ['nullable', 'integer', 'exists:wbcms_blocks,id'],
      'column_items.*.block_type_id' => ['nullable', 'integer', 'exists:wbcms_block_types,id'],
      'column_items.*.title' => ['nullable', 'string', 'max:255'],
      'column_items.*.content' => ['nullable', 'string'],
      'column_items.*.url' => ['nullable', 'string', 'max:2048'],
      'column_items.*.icon_slug' => ['nullable', 'string', 'max:255'],
      'column_items.*.icon_tone' => ['nullable', Rule::in(['', ...PublicIconPresenter::VISUAL_TONES])],
      'column_items.*.icon_size' => ['nullable', Rule::in(['', ...PublicIconPresenter::SIZES])],
      'column_items.*.badge_label' => ['nullable', 'string', 'max:255'],
      'column_items.*.badge_tone' => ['nullable', Rule::in(['', 'neutral', 'info', 'success', 'warning', 'danger'])],
      'column_items.*.status' => ['nullable', Rule::in(['draft', 'published'])],
      'column_items.*.is_system' => ['nullable', 'boolean'],
      'column_items.*.sort_order' => ['nullable', 'integer', 'min:0'],
      'column_items.*._delete' => ['nullable', 'boolean'],
      'feature_items' => ['nullable', 'array'],
      'feature_items.*.id' => ['nullable', 'integer', 'exists:wbcms_blocks,id'],
      'feature_items.*.block_type_id' => ['nullable', 'integer', 'exists:wbcms_block_types,id'],
      'feature_items.*.title' => ['nullable', 'string', 'max:255'],
      'feature_items.*.content' => ['nullable', 'string'],
      'feature_items.*.url' => ['nullable', 'string', 'max:2048'],
      'feature_items.*.icon_slug' => ['nullable', 'string', 'max:255'],
      'feature_items.*.icon_tone' => ['nullable', Rule::in(['', ...PublicIconPresenter::VISUAL_TONES])],
      'feature_items.*.icon_size' => ['nullable', Rule::in(['', ...PublicIconPresenter::SIZES])],
      'feature_items.*.badge_label' => ['nullable', 'string', 'max:255'],
      'feature_items.*.badge_tone' => ['nullable', Rule::in(['', 'neutral', 'info', 'success', 'warning', 'danger'])],
      'feature_items.*.status' => ['nullable', Rule::in(['draft', 'published'])],
      'feature_items.*.is_system' => ['nullable', 'boolean'],
      'feature_items.*.sort_order' => ['nullable', 'integer', 'min:0'],
      'feature_items.*._delete' => ['nullable', 'boolean'],
      'row_layout' => [$isLinkList ? 'nullable' : 'prohibited', Rule::in(['', 'index', 'stacked'])],
      'list_frame' => [$isLinkList ? 'nullable' : 'prohibited', Rule::in(['', 'joined', 'cards'])],
      'thumb_size' => [$isLinkList ? 'nullable' : 'prohibited', Rule::in(['', 'square', 'wide'])],
      'link_list_items' => ['nullable', 'array'],
      'link_list_items.*.id' => ['nullable', 'integer', 'exists:wbcms_blocks,id'],
      'link_list_items.*.block_type_id' => ['nullable', 'integer', 'exists:wbcms_block_types,id'],
      'link_list_items.*.title' => ['nullable', 'string', 'max:255'],
      'link_list_items.*.subtitle' => ['nullable', 'string', 'max:255'],
      'link_list_items.*.content' => ['nullable', 'string'],
      'link_list_items.*.url' => ['nullable', 'string', 'max:2048'],
      'link_list_items.*.icon_slug' => ['nullable', 'string', 'max:255'],
      'link_list_items.*.icon_tone' => ['nullable', Rule::in(['', ...PublicIconPresenter::VISUAL_TONES])],
      'link_list_items.*.icon_size' => ['nullable', Rule::in(['', ...PublicIconPresenter::SIZES])],
      'link_list_items.*.badge_label' => ['nullable', 'string', 'max:255'],
      'link_list_items.*.badge_tone' => ['nullable', Rule::in(['', 'neutral', 'info', 'success', 'warning', 'danger'])],
      'link_list_items.*.status' => ['nullable', Rule::in(['draft', 'published'])],
      'link_list_items.*.is_system' => ['nullable', 'boolean'],
      'link_list_items.*.sort_order' => ['nullable', 'integer', 'min:0'],
      'link_list_items.*._delete' => ['nullable', 'boolean'],
      'variant' => [($isLayoutPrimitive || $isContentHeader || $isBreadcrumb) ? 'prohibited' : 'nullable', $selectedBlockType?->slug === 'cookie-settings' ? Rule::in(['text', 'primary', 'secondary']) : ($isButtonLink ? Rule::in(FeedbackControls::BUTTON_VARIANTS) : ($isDownload ? Rule::in(['primary', 'secondary', 'ghost']) : 'string')), 'max:255'],
      'meta' => [$isLayoutPrimitive ? 'prohibited' : 'nullable', 'string'],
      'settings' => [($isLayoutPrimitive || $isPluginBlock) ? 'prohibited' : 'nullable', 'string'],
      'plugin_settings' => [$isPluginBlock ? 'nullable' : 'prohibited', 'array'],
      'plugin_settings.*' => [$isPluginBlock ? 'nullable' : 'prohibited'],
      'heading' => [$isContactForm ? 'nullable' : 'nullable', 'string', 'max:255'],
      'intro_text' => [$isContactForm ? 'nullable' : 'nullable', 'string'],
      ...$contactCopyRules,
      'recipient_email' => [($isContactForm && ! $isLocaleRequest) ? 'nullable' : 'nullable', 'email:rfc', 'max:255'],
      'send_email_notification' => [($isContactForm && ! $isLocaleRequest) ? 'required' : 'nullable', 'boolean'],
      'store_submissions' => [($isContactForm && ! $isLocaleRequest) ? 'required' : 'nullable', 'boolean'],
      'consent_required' => [($isContactForm && ! $isLocaleRequest) ? 'nullable' : 'nullable', 'boolean'],
      BlockTranslationRegistry::CONTACT_FORM_NOTICE_FIELD => ['nullable', 'string', 'max:1000'],
      ...array_fill_keys(ContactFormFields::LABELS, [$isContactForm ? 'nullable' : 'prohibited', 'string', 'max:255']),
      'contact_show_name' => [$isContactForm ? 'nullable' : 'prohibited', 'boolean'],
      'contact_show_subject' => [$isContactForm ? 'nullable' : 'prohibited', 'boolean'],
      'privacy_notice_url' => [$isContactForm ? 'nullable' : 'prohibited', 'string', 'max:2048'],
      'navigation_menu_key' => [$isNavigationAuto ? 'required' : 'nullable', Rule::in(NavigationItem::menuKeys())],
      'header_actions_show_mode_toggle' => [$isHeaderActions ? 'nullable' : 'prohibited', 'boolean'],
      'header_actions_show_accent_toggle' => [$isHeaderActions ? 'nullable' : 'prohibited', 'boolean'],
      'header_actions_show_search' => [$isHeaderActions ? 'nullable' : 'prohibited', 'boolean'],
      'header_actions_show_language_switcher' => [$isHeaderActions ? 'nullable' : 'prohibited', 'boolean'],
      'sticky_navbar_mode' => [$isStickyNavbar ? 'nullable' : 'prohibited', Rule::in(['sticky', 'fixed', 'static'])],
      'navbar_brand_aria_label' => [$isNavbarBrand ? 'nullable' : 'prohibited', 'string', 'max:255'],
      'sidebar_brand_aria_label' => [$isSidebarBrand ? 'nullable' : 'prohibited', 'string', 'max:255'],
      'navbar_navigation_menu_key' => [$isNavbarNavigation ? 'required' : 'prohibited', Rule::in(NavigationItem::menuKeys())],
      'navbar_navigation_active_indicator' => [$isNavbarNavigation ? 'nullable' : 'prohibited', Rule::in(['underline', 'pill', 'dot', 'background', 'none'])],
      'navbar_navigation_active_matching' => [$isNavbarNavigation ? 'nullable' : 'prohibited', Rule::in(['path', 'section', 'current-page', 'exact', 'off'])],
      'sidebar_navigation_menu_key' => [$isSidebarNavigation ? 'nullable' : 'prohibited', Rule::in(array_merge([''], NavigationItem::menuKeys()))],
      'sidebar_navigation_show_icons' => [$isSidebarNavigation ? 'nullable' : 'prohibited', 'boolean'],
      'sidebar_navigation_active_matching' => [$isSidebarNavigation ? 'nullable' : 'prohibited', Rule::in(['path', 'current-page', 'exact'])],
      'sidebar_nav_item_icon' => [$isSidebarNavItem ? 'nullable' : 'prohibited', 'string', 'max:255'],
      'sidebar_nav_item_active_mode' => [$isSidebarNavItem ? 'nullable' : 'prohibited', Rule::in(['exact', 'path', 'current-page', 'manual'])],
      'sidebar_nav_item_manual_active' => [$isSidebarNavItem ? 'nullable' : 'prohibited', 'boolean'],
      'sidebar_nav_group_icon' => [$isSidebarNavGroup ? 'nullable' : 'prohibited', 'string', 'max:255'],
      'sidebar_nav_group_initially_open' => [$isSidebarNavGroup ? 'nullable' : 'prohibited', 'boolean'],
      'sidebar_footer_variant' => [$isSidebarFooter ? 'nullable' : 'prohibited', Rule::in(['info', 'success', 'warning', 'danger'])],
      'show_button' => [$isSearchForm ? 'nullable' : 'prohibited', 'boolean'],
      'search_form_path_prefix' => [$isSearchForm ? 'nullable' : 'prohibited', 'string', 'regex:'.PagePath::SECTION_PREFIX_PATTERN],
      'status' => ['required', Rule::in(['draft', 'published'])],
    ];
  }

  public function after(): array
  {
    return [function (Validator $validator): void {
      if (! $validator->errors()->any()) {
        $bindingBlock = $this->route('block') instanceof Block ? clone $this->route('block') : new Block;
        $bindingBlock->block_type_id = $this->integer('block_type_id');
        $bindingBlock->page_id = $this->integer('page_id');
        $bindingBlock->parent_id = $this->input('parent_id', $bindingBlock->parent_id);
        $bindingBlock->unsetRelation('parent');
        $bindingBlock->unsetRelation('page');
        $bindingBlock->unsetRelation('blockType');
        $bindings = (array) $bindingBlock->setting('content_bindings', []);
        foreach ((array) $this->input('content_binding_selection', []) as $target => $selection) {
          if ($selection === null || $selection === '') {
            unset($bindings[$target]);
          } else {
            $parts = explode('|', (string) $selection);
            $bindings[$target] = ['source' => $parts[0] ?? '', 'record' => $parts[1] ?? '', 'field' => $parts[2] ?? ''];
          }
        }
        $collection = $this->filled('content_collection_source') ? [
          'source' => $this->input('content_collection_source'),
          'template_block_id' => $this->integer('content_collection_template_id'),
          'filter_field' => $this->input('content_collection_filter_field', ''),
          'sort_field' => $this->input('content_collection_sort_field', ''),
        ] : null;
        try {
          $validatedSettings = app(ContentSourceAuthoring::class)->merge(
            $bindingBlock, $bindingBlock->decodedSettings(), $bindings, $this->has('content_binding_selection'), $collection, $this->has('content_collection_source'),
          );
          $bindingBlock->settings = $validatedSettings;
          app(ContentSourceAuthoring::class)->assertPlacement($bindingBlock);
        } catch (ContentSourceAuthoringException $exception) {
          $path = str_replace(['content_collection.template_block_id', 'content_collection.', 'content_bindings.'], ['content_collection_template_id', 'content_collection_', 'content_binding_selection.'], $exception->path);
          $validator->errors()->add($path, app(CmsTranslator::class)->get('dynamic-authoring.'.$exception->reason, app(AdminLocaleResolver::class)->locale()));
        }
      }
      $page = Page::query()->with('site.locales')->find($this->integer('page_id'));
      $localeCode = Locale::normalizeCode($this->input('locale'));

      if ($localeCode !== null && (! $page || ! $page->site || ! $page->site->hasEnabledLocale($localeCode))) {
        $validator->errors()->add('locale', __('webblocks-cms::admin-feedback.validation.block_locale_enabled'));
      }

      $parentId = $this->has('parent_id')
        ? $this->integer('parent_id')
        : (int) ($this->route('block')?->parent_id ?: 0);
      $existingBlock = $this->route('block');
      $existingBlock = $existingBlock instanceof Block ? $existingBlock : null;
      $selectedBlockTypeId = (int) ($this->input('block_type_id') ?: $this->route('block')?->block_type_id ?: 0);
      $selectedBlockType = $selectedBlockTypeId > 0 ? BlockType::query()->find($selectedBlockTypeId) : null;
      if (app(PluginBlockCatalog::class)->unavailable($selectedBlockType?->slug)) {
        $validator->errors()->add('block_type_id', __('webblocks-cms::plugin-removal.missing'));

        return;
      }
      if ($selectedBlockType?->slug === 'external-content' && $localeCode === null
        && app(ConsentPresets::class)->embed((string) $this->input('url', $existingBlock?->url)) === null) {
        $validator->errors()->add('url', __('webblocks-cms::consent.embed_help'));
      }
      if ($selectedBlockType?->slug === 'contact_form' && $this->filled('privacy_notice_url')
        && ContactPrivacyNotice::normalizeUrl($this->input('privacy_notice_url')) === null) {
        $validator->errors()->add('privacy_notice_url', app(CmsTranslator::class)->admin('blocks.contact_form.privacy_notice_invalid', app(AdminLocaleResolver::class)->locale()));
      }
      if ($selectedBlockType?->slug === 'contact_form') {
        $consent = app(ContactConsentRequirements::class);
        $editingLocale = $localeCode ?? app(LocaleResolver::class)->default()->code;
        $sharedEdit = $localeCode === null || Locale::where('code', $localeCode)->where('is_default', true)->exists();
        $required = $sharedEdit && $this->has('consent_required') ? $this->boolean('consent_required') : (bool) $existingBlock?->setting('consent_required', false);
        $notice = $consent->noticeForEdit($existingBlock, $editingLocale, $this->only('consent_label'));
        if ($consent->missing($required, $notice)) {
          $validator->errors()->add('consent_label', $consent->message());
        }
      }
      $supportsBackgroundMedia = in_array($selectedBlockType?->slug, ['hero', 'section', 'card', 'cta', 'content_header', 'slide'], true);
      $isColumns = $selectedBlockType?->slug === 'columns';
      $isFeatureGrid = $selectedBlockType?->slug === 'feature-grid';
      $isLinkList = $selectedBlockType?->slug === 'link-list';

      if ($selectedBlockType?->slug === 'application') {
        $handle = trim((string) $this->input('application_handle'));
        $definition = app(ApplicationRegistry::class)->find($handle);

        if (! $definition) {
          $validator->errors()->add('application_handle', __('webblocks-cms::admin-feedback.validation.application_select'));
        } elseif (! $definition->isReady()) {
          $validator->errors()->add('application_handle', __('webblocks-cms::admin-feedback.validation.application_not_ready'));
        } else {
          $applicationErrors = [];
          app(ApplicationSettingsValidator::class)->normalize(
            $definition,
            $this->input('application_settings', []),
            'application_settings',
            $applicationErrors,
          );

          foreach ($applicationErrors as $error) {
            $validator->errors()->add($error['path'], $error['message']);
          }
        }
      }

      if ($selectedBlockType?->slug === 'button_link') {
        $url = trim((string) $this->input('url', ''));

        if ($url !== '' && ! BlockLinkUrl::accepts($url)) {
          $validator->errors()->add('url', __('webblocks-cms::admin-feedback.validation.block_button_url'));
        }
      }

      if ($selectedBlockType?->slug === 'stat-card') {
        $url = trim((string) $this->input('url', ''));

        if ($url !== '' && ! BlockLinkUrl::accepts($url)) {
          $validator->errors()->add('url', __('webblocks-cms::admin-feedback.validation.block_stat_card_url'));
        }
      }

      if ($selectedBlockType?->slug === 'search-form') {
        if (blank($this->input('content'))) {
          $validator->errors()->add('content', __('webblocks-cms::admin-feedback.validation.block_search_placeholder'));
        }
      }

      if ($selectedBlockType?->slug === 'header') {
        $anchor = trim((string) $this->input('anchor', ''));

        if ($anchor !== '' && ! preg_match('/^[A-Za-z0-9][A-Za-z0-9\-_:.]*$/', $anchor)) {
          $validator->errors()->add('anchor', __('webblocks-cms::admin-feedback.validation.block_anchor_id'));
        }
      }

      if ($selectedBlockType?->slug === 'link-list-item') {
        $url = trim((string) $this->input('url', ''));

        if ($url !== '' && ! $this->isAllowedLinkListItemUrl($url)) {
          $validator->errors()->add('url', __('webblocks-cms::admin-feedback.validation.block_link_list_url'));
        }
      }

      if (in_array($selectedBlockType?->slug, ['navbar-brand', 'sidebar-brand', 'sidebar-nav-item'], true)) {
        $url = trim((string) $this->input('url', ''));

        if ($url !== '' && ! $this->isAllowedLinkListItemUrl($url)) {
          $validator->errors()->add('url', __('webblocks-cms::admin-feedback.validation.block_url'));
        }
      }

      if (in_array($selectedBlockType?->slug, ['navbar-brand', 'sidebar-brand'], true) && ($this->filled('media_id') || $this->filled('asset_id'))) {
        $asset = Media::query()->find((int) ($this->input('media_id') ?: $this->input('asset_id')));

        if (! $asset?->isImage()) {
          $validator->errors()->add('media_id', __('webblocks-cms::admin-feedback.validation.block_brand_logo'));
        }
      }

      if ($selectedBlockType?->slug === 'navbar-brand') {
        $hasTitle = trim((string) $this->input('title', '')) !== '';
        $hasLogo = (int) ($this->input('media_id') ?: $this->input('asset_id') ?: 0) > 0;

        if (! $hasTitle && ! $hasLogo) {
          $validator->errors()->add('title', __('webblocks-cms::admin-feedback.validation.block_navbar_brand'));
        }
      }

      if ($selectedBlockType?->slug === 'sidebar-brand') {
        $hasTitle = trim((string) $this->input('title', '')) !== '';
        $hasLogo = (int) ($this->input('media_id') ?: $this->input('asset_id') ?: 0) > 0;

        if (! $hasTitle && ! $hasLogo) {
          $validator->errors()->add('title', __('webblocks-cms::admin-feedback.validation.block_sidebar_brand'));
        }
      }

      if ($selectedBlockType?->slug === 'navbar-navigation' && $page && $page->site && ! NavigationItem::query()->forSite($page->site_id)->forMenu((string) $this->input('navbar_navigation_menu_key'))->visible()->exists()) {
        $validator->errors()->add('navbar_navigation_menu_key', __('webblocks-cms::admin-feedback.validation.block_navigation_empty'));
      }

      if ($selectedBlockType?->slug === 'sidebar-nav-item') {
        $icon = app(IconCatalog::class)->normalizeSlug($this->input('sidebar_nav_item_icon'));
        if (! app(IconCatalog::class)->isActiveSelection($icon)) {
          $validator->errors()->add('sidebar_nav_item_icon', __('webblocks-cms::admin-feedback.validation.icon_active'));
        }
      }

      if ($selectedBlockType?->slug === 'sidebar-nav-group') {
        $icon = app(IconCatalog::class)->normalizeSlug($this->input('sidebar_nav_group_icon'));
        if (! app(IconCatalog::class)->isActiveSelection($icon)) {
          $validator->errors()->add('sidebar_nav_group_icon', __('webblocks-cms::admin-feedback.validation.icon_active'));
        }
      }

      if (in_array($selectedBlockType?->slug, ['content_header', 'card_header', 'column_item', 'feature-item', 'link-list-item'], true)) {
        $icon = app(IconCatalog::class)->normalizeSlug($this->input('icon_slug'));

        if (! app(IconCatalog::class)->isActiveSelection($icon)) {
          $validator->errors()->add('icon_slug', __('webblocks-cms::admin-feedback.validation.icon_active'));
        }
      }

      if (in_array($selectedBlockType?->slug, ['image', 'card_media'], true)) {
        $url = trim((string) $this->input('url', ''));

        if ($url !== '' && ! BlockLinkUrl::accepts($url)) {
          $validator->errors()->add('url', __('webblocks-cms::admin-feedback.validation.image_link_url'));
        }

        if ($this->filled('media_id') || $this->filled('asset_id')) {
          $asset = Media::query()->find((int) ($this->input('media_id') ?: $this->input('asset_id')));

          if (! $asset?->isImage()) {
            $validator->errors()->add('media_id', __('webblocks-cms::admin-feedback.validation.block_image_media'));
          }
        }
      }

      if ($supportsBackgroundMedia && ($this->filled('media_id') || $this->filled('asset_id'))) {
        $asset = Media::query()->find((int) ($this->input('media_id') ?: $this->input('asset_id')));

        if (! $asset?->isImage()) {
          $validator->errors()->add('media_id', __('webblocks-cms::admin-feedback.validation.block_background_media'));
        }
      }

      if ($selectedBlockType?->slug === 'link-list-item' && ($this->filled('media_id') || $this->filled('asset_id'))) {
        $asset = Media::query()->find((int) ($this->input('media_id') ?: $this->input('asset_id')));

        if (! $asset?->isImage()) {
          $validator->errors()->add('media_id', __('webblocks-cms::admin-feedback.validation.block_link_thumbnail'));
        }
      }

      if ($selectedBlockType?->slug === 'gallery') {
        $galleryMediaIds = collect($this->input('gallery_items', []))
          ->pluck('media_id')
          ->whenEmpty(fn ($items) => $items->merge($this->input('gallery_media_ids', $this->input('gallery_asset_ids', []))))
          ->map(fn ($id) => (int) $id)
          ->filter(fn ($id) => $id > 0)
          ->values();

        if ($galleryMediaIds->isNotEmpty()) {
          $invalidGalleryMediaExists = Media::query()
            ->whereIn('id', $galleryMediaIds)
            ->where('kind', '!=', Media::KIND_IMAGE)
            ->exists();

          if ($invalidGalleryMediaExists) {
            $validator->errors()->add('gallery_media_ids', __('webblocks-cms::admin-feedback.validation.block_gallery_media'));
          }
        }
      }

      if (in_array($selectedBlockType?->slug, ['download', 'file', 'video', 'audio'], true)) {
        $url = trim((string) $this->input('url', ''));

        if ($url !== '' && ! preg_match('/^https?:\/\//i', $url)) {
          $validator->errors()->add('url', __('webblocks-cms::admin-feedback.validation.block_external_media_url'));
        }
      }

      if (in_array($selectedBlockType?->slug, ['download', 'file'], true) && ($this->filled('media_id') || $this->filled('asset_id'))) {
        $asset = Media::query()->find((int) ($this->input('media_id') ?: $this->input('asset_id')));

        if (! $asset || ! BlockMediaCompatibility::accepts($selectedBlockType->slug, $asset)) {
          $validator->errors()->add('media_id', __('webblocks-cms::admin-feedback.validation.block_file_media'));
        }
      }

      if ($selectedBlockType?->slug === 'video' && ($this->filled('media_id') || $this->filled('asset_id'))) {
        $asset = Media::query()->find((int) ($this->input('media_id') ?: $this->input('asset_id')));

        if (! $asset || ! BlockMediaCompatibility::accepts($selectedBlockType->slug, $asset)) {
          $validator->errors()->add('media_id', __('webblocks-cms::admin-feedback.validation.block_video_media'));
        }
      }

      if (! $parentId) {
        if (in_array($selectedBlockType?->slug, ['accordion-item', 'navbar-brand', 'navbar-navigation', 'sidebar-nav-item', 'sidebar-nav-group', 'card_header', 'card_body', 'card_footer', 'slide'], true)) {
          $validator->errors()->add('parent_id', __('webblocks-cms::admin-feedback.validation.block_parent_required'));

          return;
        }

        if (! in_array($selectedBlockType?->slug, ['columns', 'feature-grid', 'link-list'], true)) {
          return;
        }
      }

      if ($isColumns) {
        foreach ($this->input('column_items', []) as $index => $columnItem) {
          if ((bool) ($columnItem['_delete'] ?? false)) {
            continue;
          }

          // The row carries the item block type as a hidden field, filled from
          // the published catalog. An unpublished or missing catalog row leaves
          // it empty, and every row is then unusable -- say so instead of
          // saving a parent whose children could not be written.
          if (blank($columnItem['block_type_id'] ?? null)) {
            $validator->errors()->add("column_items.{$index}.block_type_id", __('webblocks-cms::admin-feedback.validation.block_column_type_missing'));

            continue;
          }

          if (blank($columnItem['title'] ?? null)) {
            $validator->errors()->add("column_items.{$index}.title", __('webblocks-cms::admin-feedback.validation.block_column_title'));
          }

          if (blank($columnItem['content'] ?? null)) {
            $validator->errors()->add("column_items.{$index}.content", __('webblocks-cms::admin-feedback.validation.block_column_text'));
          }

          $icon = app(IconCatalog::class)->normalizeSlug($columnItem['icon_slug'] ?? null);

          if (! app(IconCatalog::class)->isActiveSelection($icon)) {
            $validator->errors()->add("column_items.{$index}.icon_slug", __('webblocks-cms::admin-feedback.validation.icon_active'));
          }
        }
      }

      if ($isFeatureGrid) {
        foreach ($this->input('feature_items', []) as $index => $featureItem) {
          if ((bool) ($featureItem['_delete'] ?? false)) {
            continue;
          }

          // The row carries the item block type as a hidden field, filled from
          // the published catalog. An unpublished or missing catalog row leaves
          // it empty, and every row is then unusable -- say so instead of
          // saving a parent whose children could not be written.
          if (blank($featureItem['block_type_id'] ?? null)) {
            $validator->errors()->add("feature_items.{$index}.block_type_id", __('webblocks-cms::admin-feedback.validation.block_feature_type_missing'));

            continue;
          }

          if (blank($featureItem['title'] ?? null)) {
            $validator->errors()->add("feature_items.{$index}.title", __('webblocks-cms::admin-feedback.validation.block_feature_title'));
          }

          if (blank($featureItem['content'] ?? null)) {
            $validator->errors()->add("feature_items.{$index}.content", __('webblocks-cms::admin-feedback.validation.block_feature_text'));
          }

          $icon = app(IconCatalog::class)->normalizeSlug($featureItem['icon_slug'] ?? null);

          if (! app(IconCatalog::class)->isActiveSelection($icon)) {
            $validator->errors()->add("feature_items.{$index}.icon_slug", __('webblocks-cms::admin-feedback.validation.icon_active'));
          }
        }
      }

      if ($isLinkList) {
        foreach ($this->input('link_list_items', []) as $index => $item) {
          if ((bool) ($item['_delete'] ?? false)) {
            continue;
          }

          // The row carries the item block type as a hidden field, filled from
          // the published catalog. An unpublished or missing catalog row leaves
          // it empty, and every row is then unusable -- say so instead of
          // saving a parent whose children could not be written.
          if (blank($item['block_type_id'] ?? null)) {
            $validator->errors()->add("link_list_items.{$index}.block_type_id", __('webblocks-cms::admin-feedback.validation.block_link_item_type_missing'));

            continue;
          }

          if (blank($item['title'] ?? null)) {
            $validator->errors()->add("link_list_items.{$index}.title", __('webblocks-cms::admin-feedback.validation.block_link_item_title'));
          }

          if (blank($item['url'] ?? null)) {
            $validator->errors()->add("link_list_items.{$index}.url", __('webblocks-cms::admin-feedback.validation.block_link_item_url'));
          }

          $icon = app(IconCatalog::class)->normalizeSlug($item['icon_slug'] ?? null);

          if (! app(IconCatalog::class)->isActiveSelection($icon)) {
            $validator->errors()->add("link_list_items.{$index}.icon_slug", __('webblocks-cms::admin-feedback.validation.icon_active'));
          }
        }
      }

      if (! $parentId) {
        return;
      }

      $parent = Block::query()->with(['parent', 'blockType'])->find($parentId);
      $block = $this->route('block');
      $pageId = $this->integer('page_id');
      $slotTypeId = $this->integer('slot_type_id');

      if (! $parent || $parent->page_id !== $pageId) {
        $validator->errors()->add('parent_id', __('webblocks-cms::admin-feedback.validation.block_parent_same_page'));

        return;
      }

      if (! $parent->canAcceptChildren()) {
        $validator->errors()->add('parent_id', __('webblocks-cms::admin-feedback.validation.block_parent_rejects_children'));

        return;
      }

      // Placement rules describe where a block may be *put*. An edit that
      // leaves the block exactly where it already is is not a placement, and
      // re-checking it locks a block out of editing whenever the rules tighten
      // or the tree was built by an importer -- a footer brand block renders
      // publicly but could not have its own text saved.
      // Recheck placement when the page, slot, parent, or type changes.
      $placementUnchanged = $block instanceof Block
        && $block->page_id === $pageId
        && (int) $block->parent_id === (int) $parentId
        && $block->slot_type_id === $slotTypeId
        && (int) ($selectedBlockType?->id ?? 0) === (int) $block->block_type_id;

      if ($placementUnchanged) {
        return;
      }

      if (! app(PageBlockStructure::class)->parentBelongsToSlot($parent, $pageId, $slotTypeId)) {
        $validator->errors()->add('parent_id', __('webblocks-cms::admin.blocks.parent_slot_mismatch'));

        return;
      }

      if (! $parent->canAcceptMoreChildren($block instanceof Block ? $block->id : null)
        && ! ($parent->typeSlug() === 'split' && $this->filled('replacement_block_id'))) {
        $validator->errors()->add('parent_id', __('webblocks-cms::admin-feedback.validation.block_split_children'));

        return;
      }

      if ($selectedBlockType && ! $parent->canAcceptChildType($selectedBlockType->slug)) {
        $validator->errors()->add('parent_id', $selectedBlockType->name.' blocks cannot be placed inside '.$parent->typeName().'.');

        return;
      }

      if ($selectedBlockType?->slug === 'link-list-item' && ! $parent->isLinkList()) {
        $validator->errors()->add('parent_id', __('webblocks-cms::admin-feedback.validation.block_link_item_parent'));

        return;
      }

      if (in_array($selectedBlockType?->slug, ['navbar-brand', 'navbar-navigation'], true) && ! $parent->hasNavbarAncestorOrSelf()) {
        $validator->errors()->add('parent_id', __('webblocks-cms::admin-feedback.validation.block_navbar_parent'));

        return;
      }

      if ($selectedBlockType?->slug === 'sidebar-nav-item' && ! ($parent->isSidebarNavigation() || $parent->isSidebarNavGroup())) {
        $validator->errors()->add('parent_id', __('webblocks-cms::admin-feedback.validation.block_sidebar_item_parent'));

        return;
      }

      if ($selectedBlockType?->slug === 'sidebar-nav-group' && ! $parent->isSidebarNavigation()) {
        $validator->errors()->add('parent_id', __('webblocks-cms::admin-feedback.validation.block_sidebar_group_parent'));

        return;
      }

      if (! $block) {
        return;
      }

      if ($parent->id === $block->id) {
        $validator->errors()->add('parent_id', __('webblocks-cms::admin-feedback.validation.block_parent_self'));

        return;
      }

      if (app(PageBlockStructure::class)->wouldCreateCycle($block, $parent)) {
        $validator->errors()->add('parent_id', __('webblocks-cms::admin-feedback.validation.block_parent_descendant'));
      }
    }];
  }

  public function messages(): array
  {
    return [
      'locale.regex' => __('webblocks-cms::admin-feedback.blocks.invalid_locale_code'),
      'search_form_path_prefix.regex' => app(CmsTranslator::class)
        ->get('validation.search.path_prefix', app(AdminLocaleResolver::class)->locale($this->user())),
      'locale.exists' => __('webblocks-cms::admin-feedback.blocks.invalid_locale'),
    ];
  }

  protected function getRedirectUrl(): string
  {
    $slotRedirectUrl = $this->slotEditorRedirectUrl();

    if ($slotRedirectUrl !== null) {
      return $slotRedirectUrl;
    }

    return parent::getRedirectUrl();
  }

  private function isAllowedLinkListItemUrl(string $url): bool
  {
    $url = trim($url);

    // The editor historically accepts network paths. Public rendering still
    // applies the canonical URL policy when resolving an editorial destination.
    return Block::safePublicUrl($url) !== null
      || (str_starts_with($url, '//') && preg_match('/\s/', $url) !== 1);
  }

  private function slotEditorRedirectUrl(): ?string
  {
    $mode = trim((string) $this->input('_slot_block_mode', ''));

    if (! in_array($mode, ['create', 'edit'], true)) {
      return null;
    }

    $page = $this->route('block')?->page;

    if (! $page instanceof Page) {
      $page = Page::query()->find($this->integer('page_id'));
    }

    if (! $page instanceof Page) {
      return null;
    }

    $sharedSlot = $this->requestedSharedSlot($page);
    $locale = Locale::normalizeCode($this->input('locale'));
    $returnUrl = trim((string) $this->input('return_url', ''));
    $parameters = array_filter([
      'locale' => $locale,
      'return_url' => $returnUrl !== '' ? $returnUrl : null,
    ], fn (mixed $value) => $value !== null && $value !== '');

    if ($mode === 'create') {
      $parameters['picker'] = 1;
      $parameters['block_type_id'] = $this->integer('block_type_id') ?: null;
      $parameters['parent_id'] = $this->filled('parent_id') ? $this->integer('parent_id') : null;
    }

    if ($mode === 'edit') {
      $block = $this->route('block');

      if (! $block instanceof Block) {
        return null;
      }

      $parameters['edit'] = $block->id;
    }

    $parameters = array_filter($parameters, fn (mixed $value) => $value !== null && $value !== '');

    if ($sharedSlot instanceof SharedSlot) {
      return route('admin.shared-slots.blocks.edit', ['shared_slot' => $sharedSlot] + $parameters);
    }

    $slotTypeId = $this->integer('slot_type_id') ?: (int) ($this->route('block')?->slot_type_id ?: 0);
    $pageSlot = $slotTypeId > 0
      ? PageSlot::query()
        ->where('page_id', $page->id)
        ->where('slot_type_id', $slotTypeId)
        ->first()
      : null;

    if (! $pageSlot instanceof PageSlot) {
      return null;
    }

    return route('admin.pages.slots.blocks', ['page' => $page, 'slot' => $pageSlot] + $parameters);
  }

  private function requestedSharedSlot(Page $page): ?SharedSlot
  {
    $sharedSlotId = $this->integer('shared_slot_id');

    if ($sharedSlotId > 0) {
      return SharedSlot::query()->find($sharedSlotId);
    }

    if (! $page->isSharedSlotSourcePage()) {
      return null;
    }

    $sourceSharedSlotId = (int) data_get($page->settings, 'shared_slot_id');

    return $sourceSharedSlotId > 0
      ? SharedSlot::query()->find($sourceSharedSlotId)
      : null;
  }

  public function validatedData(): array
  {
    /** @var AdminAuthorization $authorization */
    $authorization = app(AdminAuthorization::class);
    $data = $this->validated();
    $existingBlock = $this->route('block');
    $existingBlock = $existingBlock instanceof Block ? $existingBlock : null;
    $data['locale'] = Locale::normalizeCode($data['locale'] ?? null);
    $pageId = (int) $data['page_id'];

    if (! empty($data['parent_id'])) {
      $parentMatchesPage = Block::query()
        ->whereKey($data['parent_id'])
        ->where('page_id', $pageId)
        ->exists();

      if (! $parentMatchesPage) {
        $data['parent_id'] = null;
      }
    }

    $settings = trim((string) ($data['settings'] ?? ''));
    $data['settings'] = $settings === '' ? null : $settings;
    if ($settings !== '') {
      $rawSettings = json_decode($settings, true);
      $schemaErrors = [];
      if (! is_array($rawSettings)) {
        throw ValidationException::withMessages(['settings' => __('webblocks-cms::block-settings.invalid')]);
      }
      $type = BlockType::query()->find($data['block_type_id'])?->slug ?? '';
      $rawSettings = app(BlockSettingsValidator::class)->normalize($type, $rawSettings, 'settings', $schemaErrors, 'admin', $existingBlock?->decodedSettings() ?? []);
      if ($schemaErrors !== []) {
        throw ValidationException::withMessages(collect($schemaErrors)->mapWithKeys(fn ($error) => [$error['path'] => $error['message']])->all());
      }
      $data['settings'] = json_encode($rawSettings, JSON_UNESCAPED_SLASHES);
    }

    $meta = trim((string) ($data['meta'] ?? ''));
    $data['meta'] = $meta === '' ? null : $meta;
    $data['media_id'] = $authorization->normalizeAllowedMediaId($this->user(), ! empty($data['media_id']) ? (int) $data['media_id'] : (! empty($data['asset_id']) ? (int) $data['asset_id'] : null));

    if ($data['media_id'] === null && $existingBlock && ! $this->has('media_id') && ! $this->has('asset_id')) {
      $data['media_id'] = $existingBlock->media_id;
    }

    $canChangeGalleryMeasurements = $data['locale'] === null;
    $submittedGalleryItems = collect($data['gallery_items'] ?? [])
      ->map(function (array $item, int $index) use ($canChangeGalleryMeasurements): array {
        return [
          'media_id' => (int) ($item['media_id'] ?? 0),
          'sort_order' => (int) ($item['sort_order'] ?? $index),
          'alt_text' => trim((string) ($item['alt_text'] ?? '')) ?: null,
          'caption' => trim((string) ($item['caption'] ?? '')) ?: null,
          'overlay_title' => trim((string) ($item['overlay_title'] ?? '')) ?: null,
          'overlay_text' => trim((string) ($item['overlay_text'] ?? '')) ?: null,
          ...($canChangeGalleryMeasurements ? GalleryLayout::dimensions($item) : []),
        ];
      })
      ->sortBy('sort_order')
      ->values();

    $galleryAssetIds = $authorization->filterAllowedMediaIds(
      $this->user(),
      $submittedGalleryItems->isNotEmpty()
        ? $submittedGalleryItems->pluck('media_id')->all()
        : ($data['gallery_media_ids'] ?? $data['gallery_asset_ids'] ?? []),
    );
    $attachmentAssetId = $authorization->normalizeAllowedMediaId($this->user(), ! empty($data['attachment_media_id']) ? (int) $data['attachment_media_id'] : (! empty($data['attachment_asset_id']) ? (int) $data['attachment_asset_id'] : null));

    $decodedSettings = [];

    if (! empty($data['settings'])) {
      $parsedSettings = json_decode((string) $data['settings'], true);
      $decodedSettings = is_array($parsedSettings) ? $parsedSettings : [];
    }

    $data['settings'] = $decodedSettings === []
      ? null
      : json_encode($decodedSettings, JSON_UNESCAPED_SLASHES);

    unset($data['asset_id']);
    unset($data['gallery_asset_ids']);
    unset($data['gallery_media_ids']);
    unset($data['gallery_items']);
    unset($data['attachment_asset_id']);
    unset($data['attachment_media_id']);

    $data['_block_media'] = [
      'gallery_item' => $galleryAssetIds,
      'attachment' => $attachmentAssetId ? [$attachmentAssetId] : [],
    ];
    $selectedType = BlockType::query()->find($data['block_type_id'] ?? null)?->slug;

    if (DarkLogo::supports($selectedType)) {
      $darkLogo = $this->has('dark_logo_media_id') ? ($data['dark_logo_media_id'] ?? null) : $existingBlock?->darkLogoMedia()?->id;
      $data['_block_media'][DarkLogo::ROLE] = $darkLogo ? [(int) $darkLogo] : [];
    }
    unset($data['dark_logo_media_id']);

    if (MobileBlockMedia::supports($selectedType)) {
      $mobileMediaId = $this->has('mobile_media_id')
        ? $authorization->normalizeAllowedMediaId($this->user(), ! empty($data['mobile_media_id']) ? (int) $data['mobile_media_id'] : null)
        : $existingBlock?->mobileMedia()?->id;
      $data['_block_media'][MobileBlockMedia::ROLE] = $mobileMediaId ? [$mobileMediaId] : [];
    }

    unset($data['mobile_media_id']);

    $data['_gallery_items'] = $submittedGalleryItems
      ->filter(fn (array $item) => in_array($item['media_id'], $galleryAssetIds, true))
      ->values()
      ->all();

    if (! empty($data['block_type_id'])) {
      $blockType = BlockType::query()->find($data['block_type_id']);
      $data['type'] = $blockType?->slug;
      $data['source_type'] = $blockType?->source_type ?? 'static';
      $data['is_system'] = (bool) ($blockType?->is_system ?? false);

      if ($blockType?->slug !== null && app(PluginBlockCatalog::class)->isEnabledCatalogSlug($blockType->slug)) {
        $definition = app(PluginBlockCatalog::class)->enabledDefinitionForCatalogSlug($blockType->slug);
        $raw = $data['plugin_settings'] ?? [];
        if ($definition?->settingRules() !== null) {
          $copy = array_intersect_key($raw, array_flip(app(BlockTranslationRegistry::class)->pluginFieldsFor($blockType->slug)));
          $errors = [];
          $shared = app(BlockSettingsValidator::class)->normalize($blockType->slug, array_diff_key($raw, $copy), 'plugin_settings', $errors, 'admin', $existingBlock?->decodedSettings() ?? []);
          if ($errors !== []) {
            throw ValidationException::withMessages(collect($errors)->mapWithKeys(fn ($error) => [$error['path'] => $error['message']])->all());
          }
          $settings = array_replace($existingBlock?->decodedSettings() ?? [], $shared, $copy);
        } else {
          $settings = $this->sanitizePluginSettings($raw);
        }

        $data['settings'] = $settings === []
          ? null
          : json_encode($settings, JSON_UNESCAPED_SLASHES);
        $data['meta'] = null;
      }

      if (in_array($blockType?->slug, ['accordion', 'accordion-item'], true)) {
        $settings = $existingBlock?->decodedSettings() ?? [];
        if ($blockType->slug === 'accordion' && $this->has('accordion_single_open') && $data['locale'] === null) {
          $settings['single_open'] = $this->boolean('accordion_single_open');
        }
        $data['settings'] = $settings === [] ? null : json_encode($settings, JSON_UNESCAPED_SLASHES);
        unset($data['accordion_single_open']);
        foreach (['subtitle', 'meta', 'url', 'variant', 'media_id'] as $field) {
          $data[$field] = null;
        }
        if ($blockType->slug === 'accordion-item') {
          $data['content'] = null;
        }
      }

      if ($blockType?->slug === 'cookie-settings') {
        foreach (['title', 'content', 'subtitle', 'meta', 'url', 'settings'] as $field) {
          $data[$field] = null;
        }
        $data['variant'] = ($data['variant'] ?? null) ?: 'text';
      }

      if ($blockType?->slug === 'hero') {
        $existingSettings = $this->route('block') instanceof Block
          ? json_decode((string) $this->route('block')->serializedSettings(), true)
          : [];
        $existingSettings = is_array($existingSettings) ? $existingSettings : [];
        $isTranslatedHeroEdit = $data['locale'] !== null;

        $layout = trim((string) ($data['layout'] ?? ''));
        $titleTag = trim((string) ($data['title_tag'] ?? ''));

        $settings = $existingSettings;

        if (! $isTranslatedHeroEdit) {
          $settings['layout'] = $layout !== '' ? $layout : null;
          $settings['mobile_order'] = $data['mobile_order'] ?? $settings['mobile_order'] ?? null;
          $settings['title_tag'] = in_array($titleTag, ['h1', 'h2', 'h3'], true) ? $titleTag : null;
          $settings = $this->applyBackgroundMediaSettings($settings, $data);
        }

        $data['url'] = null;
        $data['variant'] = $isTranslatedHeroEdit
          ? ($this->route('block')?->getRawOriginal('variant'))
          : (trim((string) ($data['variant'] ?? '')) ?: null);
        $data['settings'] = json_encode(array_filter($settings, fn ($value) => $value !== null && $value !== '' && $value !== []), JSON_UNESCAPED_SLASHES);

        if ($data['settings'] === '[]' || $data['settings'] === '{}') {
          $data['settings'] = null;
        }
      }

      if ($blockType?->slug === 'cta') {
        $isTranslatedCtaEdit = $data['locale'] !== null;
        $existingSettings = $this->route('block') instanceof Block
          ? json_decode((string) $this->route('block')->serializedSettings(), true)
          : [];
        $existingSettings = is_array($existingSettings) ? $existingSettings : [];
        $settings = $existingSettings;

        if (! $isTranslatedCtaEdit) {
          $settings = $this->applyBackgroundMediaSettings($settings, $data);
        }

        $data['url'] = null;

        // The background image is shared across locales, so a translated edit
        // keeps the stored media. Never re-add asset_id here: its setter writes
        // media_id, and fill() would apply it last and wipe the background.
        if ($isTranslatedCtaEdit) {
          $data['media_id'] = $this->route('block')?->getRawOriginal('media_id');
        }

        $data['variant'] = $isTranslatedCtaEdit
          ? ($this->route('block')?->getRawOriginal('variant'))
          : (trim((string) ($data['variant'] ?? '')) ?: null);
        $data['settings'] = $settings === []
          ? null
          : json_encode(array_filter($settings, fn ($value) => $value !== null && $value !== '' && $value !== []), JSON_UNESCAPED_SLASHES);
      }

      if (in_array($blockType?->slug, ['image', 'card_media'], true)) {
        $existingSettings = $existingBlock?->settings;
        $existingSettings = is_array($existingSettings)
          ? $existingSettings
          : (json_decode((string) $existingSettings, true) ?: []);
        $isTranslatedImageEdit = $data['locale'] !== null;
        $settings = $existingSettings;

        if (! $isTranslatedImageEdit) {
          if ($blockType?->slug === 'image' && array_key_exists('image_usage', $data)) {
            $settings['image_usage'] = $data['image_usage'];
          }
          $settings['viewer_enabled'] = (bool) ($data['image_viewer_enabled'] ?? false);
          $settings['viewer_group'] = trim((string) ($data['image_viewer_group'] ?? '')) ?: null;
        }

        if (($settings['viewer_enabled'] ?? false) !== true) {
          unset($settings['viewer_enabled'], $settings['viewer_group']);
        }

        $data['settings'] = $settings === []
          ? null
          : json_encode($settings, JSON_UNESCAPED_SLASHES);
      }

      if ($blockType?->slug === 'code') {
        $existingSettings = $this->route('block') instanceof Block
          ? json_decode((string) $this->route('block')->serializedSettings(), true)
          : [];
        $existingSettings = is_array($existingSettings) ? $existingSettings : [];
        $isTranslatedCodeEdit = $data['locale'] !== null;
        $language = trim((string) ($data['language'] ?? ''));
        $settings = $existingSettings;

        unset($settings['lang']);

        if (! $isTranslatedCodeEdit) {
          $settings['language'] = $language !== '' ? $language : null;
        }

        $data['url'] = null;
        $data['asset_id'] = null;
        $data['settings'] = json_encode(array_filter($settings, fn ($value) => $value !== null && $value !== '' && $value !== []), JSON_UNESCAPED_SLASHES);

        if ($data['settings'] === '[]' || $data['settings'] === '{}') {
          $data['settings'] = null;
        }

        $data['title'] = trim((string) ($data['title'] ?? '')) ?: null;
        $data['subtitle'] = trim((string) ($data['subtitle'] ?? '')) ?: null;
        $data['content'] = is_string($data['content'] ?? null)
          ? $data['content']
          : null;
        $data['variant'] = null;
        $data['meta'] = null;
      }

      if ($blockType?->slug === 'table') {
        $isTranslatedTableEdit = $data['locale'] !== null;
        $variant = trim((string) ($data['variant'] ?? 'header-row'));

        $data['title'] = trim((string) ($data['title'] ?? '')) ?: null;
        $data['subtitle'] = null;
        $data['content'] = is_string($data['content'] ?? null)
          ? $data['content']
          : null;
        $data['url'] = null;
        $data['asset_id'] = null;
        $data['meta'] = null;
        $data['settings'] = null;
        $data['variant'] = $isTranslatedTableEdit
          ? ($this->route('block')?->getRawOriginal('variant'))
          : (in_array($variant, ['header-row', 'plain'], true) ? $variant : 'header-row');
      }

      if (in_array($blockType?->slug, ['navigation-auto', 'menu'], true)) {
        $data['title'] = null;
        $data['subtitle'] = null;
        $data['content'] = null;
        $data['url'] = null;
        $data['variant'] = null;
        $data['meta'] = null;
        $data['asset_id'] = null;
        $data['settings'] = json_encode([
          'menu_key' => $data['navigation_menu_key'] ?? NavigationItem::MENU_PRIMARY,
        ], JSON_UNESCAPED_SLASHES);
      }

      if ($blockType?->slug === 'page-list') {
        /*
         * A system block with a derived list: no editorial copy, no media, no
         * children. Everything the editor chose lives in settings, normalized
         * through the same class the renderer reads.
         */
        $data['title'] = null;
        $data['subtitle'] = null;
        $data['content'] = null;
        $data['url'] = null;
        $data['variant'] = null;
        $data['meta'] = null;
        $data['asset_id'] = null;
        $data['settings'] = json_encode(PageListSettings::fromArray([
          'scope' => $data['page_list_scope'] ?? null,
          'page_type' => $data['page_list_page_type'] ?? null,
          'path_prefix' => $data['page_list_path_prefix'] ?? null,
          'sort' => $data['page_list_sort'] ?? null,
          'limit' => $data['page_list_limit'] ?? null,
          'layout' => $data['page_list_layout'] ?? null,
          'columns' => $data['page_list_columns'] ?? null,
          'show_thumbnail' => $data['page_list_show_thumbnail'] ?? false,
          'show_description' => $data['page_list_show_description'] ?? false,
          'exclude_current' => $data['page_list_exclude_current'] ?? false,
          'clickable_card' => $data['page_list_clickable_card'] ?? false,
        ])->toArray(), JSON_UNESCAPED_SLASHES);
      }

      if ($blockType?->slug === 'contact_form') {
        $existingSettings = $this->route('block') instanceof Block
          ? json_decode((string) $this->route('block')->serializedSettings(), true)
          : [];
        $existingSettings = is_array($existingSettings) ? $existingSettings : [];
        $isTranslatedContactFormEdit = $data['locale'] !== null;
        $isNonDefaultContactFormEdit = $data['locale'] !== null
          && ! Locale::query()->where('code', $data['locale'])->where('is_default', true)->exists();

        $data['title'] = trim((string) ($data['heading'] ?? '')) ?: null;
        $data['subtitle'] = null;
        $data['content'] = trim((string) ($data['intro_text'] ?? '')) ?: null;
        $data['url'] = null;
        $data['variant'] = null;
        $data['meta'] = null;
        $data['asset_id'] = null;
        $data['settings'] = json_encode([
          'recipient_email' => $isTranslatedContactFormEdit
            ? ($existingSettings['recipient_email'] ?? null)
            : (trim((string) ($data['recipient_email'] ?? '')) ?: null),
          'send_email_notification' => $isTranslatedContactFormEdit
            ? (bool) ($existingSettings['send_email_notification'] ?? true)
            : (bool) ($data['send_email_notification'] ?? true),
          'store_submissions' => $isTranslatedContactFormEdit
            ? (bool) ($existingSettings['store_submissions'] ?? true)
            : (bool) ($data['store_submissions'] ?? true),
          // Shared like the other three: the requirement is one policy for the
          // form, while the wording it is enforced against is translated.
          'consent_required' => $isNonDefaultContactFormEdit || ! array_key_exists('consent_required', $data)
            ? (bool) ($existingSettings['consent_required'] ?? false)
            : (bool) $data['consent_required'],
          'privacy_notice_url' => $isNonDefaultContactFormEdit || ! array_key_exists('privacy_notice_url', $data)
            ? ($existingSettings['privacy_notice_url'] ?? null)
            : ContactPrivacyNotice::normalizeUrl($data['privacy_notice_url']),
          'show_name' => $isNonDefaultContactFormEdit || ! isset($data['contact_show_name'])
            ? (bool) ($existingSettings['show_name'] ?? true)
            : (bool) $data['contact_show_name'],
          'show_subject' => $isNonDefaultContactFormEdit || ! isset($data['contact_show_subject'])
            ? (bool) ($existingSettings['show_subject'] ?? true)
            : (bool) $data['contact_show_subject'],
        ], JSON_UNESCAPED_SLASHES);
      }

      if ($blockType?->slug === 'application') {
        $definition = app(ApplicationRegistry::class)->ready(trim((string) ($data['application_handle'] ?? '')));
        $applicationErrors = [];
        $applicationSettings = $definition
          ? app(ApplicationSettingsValidator::class)->normalize($definition, $data['application_settings'] ?? [], 'application_settings', $applicationErrors)
          : [];

        $data['title'] = null;
        $data['subtitle'] = null;
        $data['content'] = null;
        $data['url'] = null;
        $data['variant'] = null;
        $data['meta'] = null;
        $data['asset_id'] = null;
        $data['settings'] = json_encode([
          'application_handle' => $definition?->handle,
          'application_settings' => $applicationSettings,
          'width' => $data['application_width'] ?? 'content',
          'loading' => $data['application_loading'] ?? 'lazy',
          'aspect_ratio' => $data['application_aspect_ratio'] ?? 'auto',
          'min_height' => (int) ($data['application_min_height'] ?? 0),
          'show_loading_state' => (bool) ($data['application_show_loading_state'] ?? true),
          'show_failure_state' => (bool) ($data['application_show_failure_state'] ?? false),
        ], JSON_UNESCAPED_SLASHES);
      }

      if ($blockType?->slug === 'header') {
        $isTranslatedHeaderEdit = $data['locale'] !== null;
        $existingSettings = $this->route('block') instanceof Block
          ? json_decode((string) $this->route('block')->serializedSettings(), true)
          : [];
        $existingSettings = is_array($existingSettings) ? $existingSettings : [];
        $settings = $existingSettings;
        $alignment = trim((string) ($data['alignment'] ?? ''));
        $anchor = trim((string) ($data['anchor'] ?? ''));

        if (! $isTranslatedHeaderEdit) {
          if (array_key_exists('include_in_toc', $data)) {
            $settings['include_in_toc'] = (bool) $data['include_in_toc'];
          }
          if (in_array($alignment, ['left', 'center', 'right'], true)) {
            $settings['alignment'] = $alignment;
          } else {
            unset($settings['alignment']);
          }

          if ($anchor !== '') {
            $settings['anchor'] = $anchor;
          } else {
            unset($settings['anchor']);
          }
        }

        $data['title'] = trim((string) ($data['text'] ?? '')) ?: null;
        $data['subtitle'] = null;
        $data['content'] = null;
        $data['url'] = $isTranslatedHeaderEdit
          ? ($this->route('block')?->getRawOriginal('url'))
          : ($anchor !== '' ? $anchor : null);
        $data['asset_id'] = null;
        $data['meta'] = null;
        $data['settings'] = $settings === []
          ? null
          : json_encode($settings, JSON_UNESCAPED_SLASHES);
        $data['variant'] = $isTranslatedHeaderEdit
          ? ($this->route('block')?->getRawOriginal('variant'))
          : (trim((string) ($data['level'] ?? '')) ?: 'h2');
      }

      if ($blockType?->slug === 'toc') {
        $settings = $this->route('block') instanceof Block ? $this->route('block')->decodedSettings() : [];
        $settings['toc_position'] = $data['toc_position'] ?? ($settings['toc_position'] ?? 'right');
        $data['settings'] = json_encode($settings, JSON_UNESCAPED_SLASHES);
        if (array_key_exists('title', $data) || array_key_exists('toc_hide_title', $data)) {
          $title = trim((string) ($data['title'] ?? ''));
          $locale = $data['locale'] ?? app(LocaleResolver::class)->default()->code;
          $standard = $title === '' || $title === Block::tocDefaultTitle($locale);
          $data['title'] = ! empty($data['toc_hide_title']) ? '' : ($standard ? null : $title);
        }
      }

      if ($blockType?->slug === 'content_header') {
        $isTranslatedContentHeaderEdit = $data['locale'] !== null;
        $existingSettings = $this->route('block') instanceof Block
          ? json_decode((string) $this->route('block')->serializedSettings(), true)
          : [];
        $existingSettings = is_array($existingSettings) ? $existingSettings : [];
        $settings = $existingSettings;
        $alignment = trim((string) ($data['alignment'] ?? ''));
        $metaItems = collect($data['meta_items'] ?? [])
          ->map(fn ($item) => trim((string) $item))
          ->filter()
          ->values()
          ->all();

        if (! $isTranslatedContentHeaderEdit) {
          if (in_array($alignment, ['left', 'center', 'right'], true)) {
            $settings['alignment'] = $alignment;
          } else {
            unset($settings['alignment']);
          }

          $settings = $this->applyPublicIconBadgeSettings($settings, $data);
          $settings = $this->applyBackgroundMediaSettings($settings, $data);
        }

        $contentHeaderTitle = trim((string) ($data['title'] ?? ''));
        $contentHeaderBadgeLabel = trim((string) ($data['badge_label'] ?? ''));
        $contentHeaderIntro = trim((string) ($data['intro_text'] ?? ''));

        $data['title'] = $contentHeaderTitle !== '' ? $contentHeaderTitle : null;
        $data['eyebrow'] = $contentHeaderBadgeLabel !== '' ? $contentHeaderBadgeLabel : null;
        $data['subtitle'] = $contentHeaderIntro !== '' ? $contentHeaderIntro : null;
        $data['content'] = null;
        $data['meta'] = $metaItems === []
          ? null
          : json_encode($metaItems, JSON_UNESCAPED_SLASHES);
        $data['url'] = null;

        // The background image is shared across locales, so a translated edit
        // keeps the stored media. Never re-add asset_id here: its setter writes
        // media_id, and fill() would apply it last and wipe the background.
        if ($isTranslatedContentHeaderEdit) {
          $data['media_id'] = $this->route('block')?->getRawOriginal('media_id');
        }

        $data['settings'] = $settings === []
          ? null
          : json_encode($settings, JSON_UNESCAPED_SLASHES);
        $data['variant'] = null;
      }

      if ($blockType?->slug === 'columns') {
        $isTranslatedColumnsEdit = $data['locale'] !== null;

        $data['title'] = trim((string) ($data['title'] ?? '')) ?: null;
        $data['subtitle'] = trim((string) ($data['subtitle'] ?? '')) ?: null;
        $data['content'] = trim((string) ($data['content'] ?? '')) ?: null;
        $data['url'] = null;
        $data['asset_id'] = null;
        $data['meta'] = null;
        $data['settings'] = null;
        $data['variant'] = $isTranslatedColumnsEdit
          ? ($this->route('block')?->getRawOriginal('variant'))
          : (in_array(trim((string) ($data['variant'] ?? 'plain')), ['cards', 'plain', 'stats'], true) ? trim((string) ($data['variant'] ?? 'plain')) : 'plain');
      }

      if ($blockType?->slug === 'feature-grid') {
        $data['title'] = trim((string) ($data['title'] ?? '')) ?: null;
        $data['subtitle'] = trim((string) ($data['subtitle'] ?? '')) ?: null;
        $data['content'] = trim((string) ($data['content'] ?? '')) ?: null;
        $data['url'] = null;
        $data['asset_id'] = null;
        $data['variant'] = null;
        $data['meta'] = null;
        $data['settings'] = null;
      }

      if (in_array($blockType?->slug, ['column_item', 'feature-item'], true)) {
        $isTranslatedStructuredChildEdit = $data['locale'] !== null;
        $existingSettings = $this->route('block') instanceof Block
          ? json_decode((string) $this->route('block')->serializedSettings(), true)
          : [];
        $existingSettings = is_array($existingSettings) ? $existingSettings : [];
        $settings = $existingSettings;

        if (in_array($blockType?->slug, ['column_item', 'feature-item'], true) && ! $isTranslatedStructuredChildEdit) {
          $settings = $this->applyPublicIconBadgeSettings($settings, $data);
        }

        $structuredTitle = trim((string) ($data['title'] ?? ''));
        $structuredBadgeLabel = trim((string) ($data['badge_label'] ?? ''));
        $structuredSubtitle = trim((string) ($data['subtitle'] ?? ''));
        $structuredContent = trim((string) ($data['content'] ?? ''));

        $data['title'] = $structuredTitle !== '' ? $structuredTitle : null;
        $data['eyebrow'] = in_array($blockType?->slug, ['column_item', 'feature-item'], true) && $structuredBadgeLabel !== ''
          ? $structuredBadgeLabel
          : null;
        $data['subtitle'] = $structuredSubtitle !== '' ? $structuredSubtitle : null;
        $data['content'] = $structuredContent !== '' ? $structuredContent : null;
        $data['url'] = $isTranslatedStructuredChildEdit
          ? ($this->route('block')?->getRawOriginal('url'))
          : (trim((string) ($data['url'] ?? '')) ?: null);
        $data['asset_id'] = null;
        $data['variant'] = null;
        $data['meta'] = null;
        $data['settings'] = in_array($blockType?->slug, ['column_item', 'feature-item'], true) && $settings !== []
          ? json_encode(array_filter($settings, fn ($value) => $value !== null && $value !== ''), JSON_UNESCAPED_SLASHES)
          : null;

        if ($data['settings'] === '[]' || $data['settings'] === '{}') {
          $data['settings'] = null;
        }
      }

      if ($blockType?->slug === 'button_link') {
        $isTranslatedButtonLinkEdit = $data['locale'] !== null;
        $existingSettings = $this->route('block') instanceof Block
          ? json_decode((string) $this->route('block')->serializedSettings(), true)
          : [];
        $existingSettings = is_array($existingSettings) ? $existingSettings : [];
        $settings = $existingSettings;

        if (! $isTranslatedButtonLinkEdit) {
          $settings['url'] = trim((string) ($data['url'] ?? '')) ?: null;
          $settings['target'] = ($data['target'] ?? '_self') === '_blank' ? '_blank' : '_self';
          if (array_key_exists('feedback_appearance', $data)) {
            $settings['visual_variant'] = $data['feedback_appearance'] ?: null;
          }
        }

        $data['title'] = trim((string) ($data['label'] ?? '')) ?: null;
        $data['subtitle'] = null;
        $data['content'] = null;
        $data['meta'] = null;
        $data['url'] = null;
        $data['asset_id'] = null;
        $settings = array_filter($settings, fn ($value) => $value !== null && $value !== '');
        $data['settings'] = json_encode($settings, JSON_UNESCAPED_SLASHES);

        if ($data['settings'] === '[]' || $data['settings'] === '{}') {
          $data['settings'] = null;
        }

        $data['variant'] = $isTranslatedButtonLinkEdit
          ? ($this->route('block')?->getRawOriginal('variant'))
          : (in_array(trim((string) ($data['variant'] ?? 'primary')), FeedbackControls::BUTTON_VARIANTS, true) ? trim((string) ($data['variant'] ?? 'primary')) : 'primary');
      }

      if (in_array($blockType?->slug, ['card', 'card_header', 'card_body', 'card_footer'], true)) {
        $existingSettings = $this->route('block') instanceof Block
          ? json_decode((string) $this->route('block')->serializedSettings(), true)
          : [];
        $existingSettings = is_array($existingSettings) ? $existingSettings : [];
        $settings = $existingSettings;
        $layoutName = trim((string) ($data['name'] ?? ''));

        if ($layoutName === '') {
          unset($settings['layout_name']);
        } else {
          $settings['layout_name'] = $layoutName;
        }

        if ($blockType?->slug === 'card') {
          $settings = $this->applyBackgroundMediaSettings($settings, $data);
          $settings['url'] = trim((string) ($data['card_url'] ?? '')) ?: null;
          $settings['target'] = ($data['card_target'] ?? '_self') === '_blank' ? '_blank' : '_self';
        }

        if ($blockType?->slug === 'card_header') {
          $settings = $this->applyPublicIconBadgeSettings($settings, $data);
        }

        $data['title'] = null;
        $data['eyebrow'] = null;
        $data['subtitle'] = null;
        $data['content'] = null;
        $data['meta'] = null;
        $data['url'] = null;
        if ($blockType?->slug !== 'card') {
          $data['media_id'] = null;
        }
        $data['variant'] = null;
        unset($data['asset_id']);
        $settings = array_filter($settings, fn ($value) => $value !== null && $value !== '');
        $data['settings'] = $settings === []
          ? null
          : json_encode($settings, JSON_UNESCAPED_SLASHES);
      }

      if ($blockType?->slug === 'alert') {
        $isTranslatedAlertEdit = $data['locale'] !== null;
        $existingSettings = $this->route('block') instanceof Block
          ? json_decode((string) $this->route('block')->serializedSettings(), true)
          : [];
        $existingSettings = is_array($existingSettings) ? $existingSettings : [];
        $settings = $existingSettings;

        if (! $isTranslatedAlertEdit) {
          foreach (['feedback_appearance' => 'visual_variant', 'alert_icon' => 'icon'] as $input => $setting) {
            if (array_key_exists($input, $data)) {
              $settings[$setting] = $data[$input] ?: null;
            }
          }
          $settings['variant'] = in_array(trim((string) ($data['alert_variant'] ?? 'info')), ['info', 'success', 'warning', 'danger'], true)
            ? trim((string) ($data['alert_variant'] ?? 'info'))
            : 'info';
        }

        $data['title'] = trim((string) ($data['title'] ?? '')) ?: null;
        $data['subtitle'] = null;
        $data['content'] = trim((string) ($data['content'] ?? '')) ?: null;
        $data['url'] = null;
        $data['asset_id'] = null;
        $data['variant'] = null;
        $data['meta'] = null;
        $settings = array_filter($settings, fn ($value) => $value !== null && $value !== '');
        $data['settings'] = json_encode($settings, JSON_UNESCAPED_SLASHES);

        if ($data['settings'] === '[]' || $data['settings'] === '{}') {
          $data['settings'] = null;
        }
      }

      if ($blockType?->slug === 'link-list-item') {
        $isTranslatedLinkListItemEdit = $data['locale'] !== null;
        $existingSettings = $this->route('block') instanceof Block
          ? json_decode((string) $this->route('block')->serializedSettings(), true)
          : [];
        $existingSettings = is_array($existingSettings) ? $existingSettings : [];
        $settings = $existingSettings;

        if (! $isTranslatedLinkListItemEdit) {
          $settings = $this->applyPublicIconBadgeSettings($settings, $data);
        }

        $title = trim((string) ($data['title'] ?? ''));
        $badgeLabel = trim((string) ($data['badge_label'] ?? ''));
        $subtitle = trim((string) ($data['subtitle'] ?? ''));
        $content = trim((string) ($data['content'] ?? ''));

        $data['title'] = $title !== '' ? $title : null;
        $data['eyebrow'] = $badgeLabel !== '' ? $badgeLabel : null;
        $data['subtitle'] = $subtitle !== '' ? $subtitle : null;
        $data['content'] = $content !== '' ? $content : null;
        $data['url'] = $isTranslatedLinkListItemEdit
          ? ($this->route('block')?->getRawOriginal('url'))
          : (trim((string) ($data['url'] ?? '')) ?: null);

        // The thumbnail is shared across locales, so a translated edit keeps the
        // stored media instead of the locale form's copy. Never re-add asset_id
        // here: its setter writes media_id, and fill() would apply it last and
        // wipe the resolved thumbnail.
        if ($isTranslatedLinkListItemEdit) {
          $data['media_id'] = $this->route('block')?->getRawOriginal('media_id');
        }

        $data['variant'] = null;
        $data['meta'] = null;
        $settings = array_filter($settings, fn ($value) => $value !== null && $value !== '');
        $data['settings'] = $settings === []
          ? null
          : json_encode($settings, JSON_UNESCAPED_SLASHES);
      }

      if (in_array($blockType?->slug, ['image', 'card_media'], true)) {
        $isTranslatedImageEdit = $data['locale'] !== null;

        foreach (['title', 'subtitle'] as $field) {
          if (array_key_exists($field, $data)) {
            $value = trim((string) $data[$field]);
            $data[$field] = $value === '' ? null : $value;
          }
        }
        $data['content'] = null;
        $data['url'] = $isTranslatedImageEdit
          ? ($this->route('block')?->getRawOriginal('url'))
          : (trim((string) ($data['url'] ?? '')) ?: null);
        $data['variant'] = null;
        $data['meta'] = null;
      }

      if ($blockType?->slug === 'gallery') {
        $existingSettings = $this->route('block') instanceof Block
          ? json_decode((string) $this->route('block')->serializedSettings(), true)
          : [];
        $existingSettings = is_array($existingSettings) ? $existingSettings : [];
        $isTranslatedGalleryEdit = $data['locale'] !== null;
        $settings = $existingSettings;

        if (! $isTranslatedGalleryEdit) {
          $submittedVariant = trim((string) ($data['gallery_variant'] ?? 'grid'));
          $settings['variant'] = GalleryLayout::variant($submittedVariant);
          if (isset($data['gallery_unit'])) {
            $settings['gallery_unit'] = $data['gallery_unit'];
          }
          if ($settings['variant'] === 'physical-scale' && isset($data['gallery_vertical_alignment'])) {
            $settings['gallery_vertical_alignment'] = $data['gallery_vertical_alignment'];
          }
          if (isset($data['gallery_weights'])) {
            $settings['gallery_weights'] = array_map(floatval(...), $data['gallery_weights']);
          }
          $settings['columns'] = in_array(trim((string) ($data['gallery_columns'] ?? '3')), ['2', '3', '4', '5'], true)
            ? trim((string) ($data['gallery_columns'] ?? '3'))
            : '3';
          $settings['gap'] = in_array(trim((string) ($data['gallery_gap'] ?? 'md')), ['none', 'sm', 'md', 'lg'], true)
            ? trim((string) ($data['gallery_gap'] ?? 'md'))
            : 'md';
          $settings['aspect_ratio'] = in_array(trim((string) ($data['gallery_aspect_ratio'] ?? 'auto')), ['auto', 'square', '4:3', '16:9', 'portrait'], true)
            ? trim((string) ($data['gallery_aspect_ratio'] ?? 'auto'))
            : 'auto';
          $settings['captions_mode'] = in_array(trim((string) ($data['gallery_captions_mode'] ?? 'below')), ['hidden', 'below', 'overlay', 'on-hover'], true)
            ? trim((string) ($data['gallery_captions_mode'] ?? 'below'))
            : 'below';
          $settings['overlay_mode'] = in_array(trim((string) ($data['gallery_overlay_mode'] ?? 'gradient')), ['none', 'gradient', 'solid'], true)
            ? trim((string) ($data['gallery_overlay_mode'] ?? 'gradient'))
            : 'gradient';
          $settings['lightbox_enabled'] = (bool) ($data['gallery_lightbox_enabled'] ?? true);
          $settings['viewer_title'] = trim((string) ($data['gallery_viewer_title'] ?? '')) ?: null;
        }

        $data['title'] = array_key_exists('title', $data)
          ? (trim((string) ($data['title'] ?? '')) ?: null)
          : ($existingBlock?->getRawOriginal('title'));
        $data['subtitle'] = array_key_exists('subtitle', $data)
          ? (trim((string) ($data['subtitle'] ?? '')) ?: null)
          : ($existingBlock?->getRawOriginal('subtitle'));
        $data['content'] = null;
        $data['url'] = null;
        $data['variant'] = null;
        $data['meta'] = null;
        $data['settings'] = json_encode(array_filter($settings, fn ($value) => $value !== null && $value !== '' && $value !== []), JSON_UNESCAPED_SLASHES);

        if ($data['settings'] === '[]' || $data['settings'] === '{}') {
          $data['settings'] = null;
        }
      }

      if ($blockType?->slug === 'download') {
        $isTranslatedDownloadEdit = $data['locale'] !== null;

        $data['title'] = trim((string) ($data['title'] ?? '')) ?: null;
        $data['subtitle'] = trim((string) ($data['subtitle'] ?? '')) ?: null;
        $data['content'] = null;
        $data['url'] = null;
        $data['meta'] = null;
        $data['settings'] = null;
        $data['variant'] = $isTranslatedDownloadEdit
          ? ($this->route('block')?->getRawOriginal('variant'))
          : (in_array(trim((string) ($data['variant'] ?? 'secondary')), ['primary', 'secondary', 'ghost'], true) ? trim((string) ($data['variant'] ?? 'secondary')) : 'secondary');
      }

      if (in_array($blockType?->slug, ['file', 'video', 'audio'], true)) {
        $isTranslatedMediaCardEdit = $data['locale'] !== null;

        $data['title'] = trim((string) ($data['title'] ?? '')) ?: null;
        $data['subtitle'] = null;
        $data['content'] = trim((string) ($data['content'] ?? '')) ?: null;
        $data['url'] = $isTranslatedMediaCardEdit
          ? ($this->route('block')?->getRawOriginal('url'))
          : (trim((string) ($data['url'] ?? '')) ?: null);
        $data['variant'] = null;
        $data['meta'] = null;
        $captionSettings = [];
        if ($blockType?->slug === 'video') {
          $incomingSettings = json_decode((string) ($data['settings'] ?? ''), true) ?? [];
          $tracks = $incomingSettings['caption_tracks'] ?? $existingBlock?->setting('caption_tracks', []) ?? [];
          if (array_key_exists('caption_path', $data)) {
            $captionLocale = $data['locale'] ?? app(LocaleResolver::class)->default()->code;
            if (trim((string) $data['caption_path']) === '') {
              unset($tracks[$captionLocale]);
            } else {
              $tracks[$captionLocale] = $data['caption_path'];
            }
          }
          if ($tracks !== []) {
            $captionSettings['caption_tracks'] = $tracks;
          }
        }
        $data['settings'] = $captionSettings === [] ? null : json_encode($captionSettings, JSON_UNESCAPED_SLASHES);
      }

      if ($blockType?->slug === 'breadcrumb') {
        $existingSettings = $this->route('block') instanceof Block
          ? json_decode((string) $this->route('block')->serializedSettings(), true)
          : [];
        $existingSettings = is_array($existingSettings) ? $existingSettings : [];
        $settings = $existingSettings;

        $homeLabel = trim((string) ($data['breadcrumb_home_label'] ?? ''));

        if ($homeLabel !== '') {
          $settings['home_label'] = $homeLabel;
        } else {
          unset($settings['home_label']);
        }

        $settings['include_current'] = ($data['breadcrumb_include_current'] ?? '1') !== '0';

        $data['title'] = null;
        $data['subtitle'] = null;
        $data['content'] = null;
        $data['url'] = null;
        $data['asset_id'] = null;
        $data['variant'] = null;
        $data['meta'] = null;
        $data['settings'] = $settings === [] ? null : json_encode($settings, JSON_UNESCAPED_SLASHES);
      }

      if ($blockType?->slug === 'rating') {
        $existingSettings = $this->route('block') instanceof Block
          ? json_decode((string) $this->route('block')->serializedSettings(), true)
          : [];
        $settings = is_array($existingSettings) ? $existingSettings : [];

        if (! $isLocaleRequest) {
          $settings['data_scope'] = $data['rating_data_scope'] ?? $settings['data_scope'] ?? 'block';
          $settings['scale'] = 5;
          $settings['allow_change'] = (bool) ($data['rating_allow_change'] ?? true);
          $settings['show_summary'] = (bool) ($data['rating_show_summary'] ?? true);
          unset($settings['title']);
        }

        $data['title'] = trim((string) ($data['title'] ?? '')) ?: null;
        $data['subtitle'] = trim((string) ($data['subtitle'] ?? '')) ?: null;
        $data['content'] = null;
        $data['url'] = null;
        $data['asset_id'] = null;
        $data['variant'] = null;
        $data['meta'] = null;
        $data['settings'] = json_encode($settings, JSON_UNESCAPED_SLASHES);
      }

      if ($blockType?->slug === 'comments') {
        $settings = [
          'data_scope' => $data['comments_data_scope'] ?? ($this->route('block') instanceof Block ? $this->route('block')->setting('data_scope', 'block') : 'block'),
          'form_enabled' => (bool) ($data['comments_form_enabled'] ?? true),
          'show_approved' => (bool) ($data['comments_show_approved'] ?? true),
          'show_author_name' => (bool) ($data['comments_show_author_name'] ?? false),
          'sort_order' => in_array(($data['comments_sort_order'] ?? 'newest'), ['newest', 'oldest'], true)
            ? $data['comments_sort_order']
            : 'newest',
        ];

        $data['title'] = null;
        $data['subtitle'] = null;
        $data['content'] = null;
        $data['url'] = null;
        $data['asset_id'] = null;
        $data['variant'] = null;
        $data['meta'] = null;
        $data['settings'] = json_encode($settings, JSON_UNESCAPED_SLASHES);
      }

      if ($blockType?->slug === 'stat-card') {
        $isTranslatedStatCardEdit = $data['locale'] !== null;
        $title = trim((string) ($data['title'] ?? ''));
        $subtitle = trim((string) ($data['subtitle'] ?? ''));
        $content = trim((string) ($data['content'] ?? ''));

        $data['title'] = $title !== '' ? $title : null;
        $data['subtitle'] = $subtitle !== '' ? $subtitle : null;
        $data['content'] = $content !== '' ? $content : null;
        $data['url'] = $isTranslatedStatCardEdit
          ? ($this->route('block')?->getRawOriginal('url'))
          : (trim((string) ($data['url'] ?? '')) ?: null);
        $data['asset_id'] = null;
        $data['variant'] = null;
        $data['meta'] = null;
        $data['settings'] = null;
      }

      if ($blockType?->slug === 'link-list') {
        $isTranslatedLinkListEdit = $data['locale'] !== null;
        $existingSettings = $this->route('block') instanceof Block
          ? json_decode((string) $this->route('block')->serializedSettings(), true)
          : [];
        $settings = is_array($existingSettings) ? $existingSettings : [];

        // List presentation is shared across locales, so a translated edit keeps
        // the stored styles instead of the locale form's copy.
        if (! $isTranslatedLinkListEdit) {
          $rowLayout = trim((string) ($data['row_layout'] ?? ''));
          $listFrame = trim((string) ($data['list_frame'] ?? ''));
          $thumbSize = trim((string) ($data['thumb_size'] ?? ''));

          $settings['row_layout'] = $rowLayout === 'stacked' ? 'stacked' : null;
          $settings['list_frame'] = $listFrame === 'cards' ? 'cards' : null;
          $settings['thumb_size'] = $thumbSize === 'wide' ? 'wide' : null;
        }

        $data['title'] = trim((string) ($data['title'] ?? '')) ?: null;
        $data['subtitle'] = trim((string) ($data['subtitle'] ?? '')) ?: null;
        $data['content'] = trim((string) ($data['content'] ?? '')) ?: null;
        $data['url'] = null;
        // The list itself carries no media; only its child rows do. Cleared as
        // media_id rather than by re-adding asset_id, whose setter writes
        // media_id last and wipes media on the types that do support it.
        $data['media_id'] = null;
        $data['variant'] = null;
        $data['meta'] = null;
        $settings = array_filter($settings, fn ($value) => $value !== null && $value !== '');
        $data['settings'] = $settings === []
          ? null
          : json_encode($settings, JSON_UNESCAPED_SLASHES);
      }

      if ($blockType?->slug === 'header-actions') {
        $existingSettings = $this->route('block') instanceof Block
          ? json_decode((string) $this->route('block')->serializedSettings(), true)
          : [];
        $existingSettings = is_array($existingSettings) ? $existingSettings : [];
        $isTranslatedHeaderActionsEdit = $data['locale'] !== null;
        $settings = $existingSettings;

        if (! $isTranslatedHeaderActionsEdit) {
          $settings['show_mode_toggle'] = (bool) ($data['header_actions_show_mode_toggle'] ?? true);
          $settings['show_accent_toggle'] = (bool) ($data['header_actions_show_accent_toggle'] ?? false);
          $settings['show_search'] = (bool) ($data['header_actions_show_search'] ?? true);
          $settings['show_language_switcher'] = (bool) ($data['header_actions_show_language_switcher'] ?? true);
        }

        $data['title'] = null;
        $data['subtitle'] = null;
        $data['content'] = null;
        $data['url'] = null;
        $data['asset_id'] = null;
        $data['variant'] = null;
        $data['meta'] = null;
        $data['settings'] = json_encode($settings, JSON_UNESCAPED_SLASHES);
      }

      if ($blockType?->slug === 'sticky-navbar') {
        $existingSettings = $this->route('block') instanceof Block
          ? json_decode((string) $this->route('block')->serializedSettings(), true)
          : [];
        $existingSettings = is_array($existingSettings) ? $existingSettings : [];
        $isTranslatedStickyNavbarEdit = $data['locale'] !== null;
        $settings = $existingSettings;

        if (! $isTranslatedStickyNavbarEdit) {
          $layoutName = trim((string) ($data['name'] ?? ''));
          $stickyMode = trim((string) ($data['sticky_navbar_mode'] ?? 'sticky'));

          if ($layoutName !== '') {
            $settings['layout_name'] = $layoutName;
          } else {
            unset($settings['layout_name']);
          }

          $settings['sticky_mode'] = in_array($stickyMode, ['sticky', 'fixed', 'static'], true) ? $stickyMode : 'sticky';
          unset($settings['menu_key'], $settings['visual_variant'], $settings['compact'], $settings['brand_url'], $settings['logo_path'], $settings['width']);
        }

        $data['title'] = null;
        $data['subtitle'] = null;
        $data['content'] = null;
        $data['url'] = null;
        $data['variant'] = null;
        $data['meta'] = null;
        $data['asset_id'] = null;
        $data['settings'] = json_encode($settings, JSON_UNESCAPED_SLASHES);

        if ($data['settings'] === '[]' || $data['settings'] === '{}') {
          $data['settings'] = null;
        }
      }

      if ($blockType?->slug === 'navbar-brand') {
        $existingSettings = $this->route('block') instanceof Block
          ? json_decode((string) $this->route('block')->serializedSettings(), true)
          : [];
        $existingSettings = is_array($existingSettings) ? $existingSettings : [];
        $isTranslatedNavbarBrandEdit = $data['locale'] !== null;
        $settings = $existingSettings;

        if (! $isTranslatedNavbarBrandEdit) {
          $settings['url'] = trim((string) ($data['url'] ?? '')) ?: null;
          $settings['target'] = ($data['target'] ?? '_self') === '_blank' ? '_blank' : '_self';
          $settings['aria_label'] = trim((string) ($data['navbar_brand_aria_label'] ?? '')) ?: null;
        }
        if (array_key_exists('logo_position', $data)) {
          $settings['logo_position'] = $data['logo_position'];
        }
        foreach (['logo_width', 'logo_mobile_width'] as $key) {
          if (array_key_exists($key, $data)) {
            $settings[$key] = isset($data[$key]) ? (int) $data[$key] : null;
          }
        }

        $data['title'] = trim((string) ($data['title'] ?? '')) ?: null;
        $data['subtitle'] = trim((string) ($data['subtitle'] ?? '')) ?: null;
        $data['content'] = null;
        $data['url'] = null;
        $data['variant'] = null;
        $data['meta'] = null;
        $settings = array_filter($settings, fn ($value) => $value !== null && $value !== '');
        $data['settings'] = $settings === [] ? null : json_encode($settings, JSON_UNESCAPED_SLASHES);
      }

      if ($blockType?->slug === 'navbar-navigation') {
        $existingSettings = $this->route('block') instanceof Block
          ? json_decode((string) $this->route('block')->serializedSettings(), true)
          : [];
        $existingSettings = is_array($existingSettings) ? $existingSettings : [];
        $isTranslatedNavbarNavigationEdit = $data['locale'] !== null;
        $settings = $existingSettings;

        if (! $isTranslatedNavbarNavigationEdit) {
          $settings['menu_key'] = $data['navbar_navigation_menu_key'] ?? NavigationItem::MENU_PRIMARY;
          $settings['active_indicator'] = $data['navbar_navigation_active_indicator'] ?? 'underline';
          $settings['active_matching'] = $data['navbar_navigation_active_matching'] ?? 'path';
        }

        $data['title'] = trim((string) ($data['title'] ?? '')) ?: 'Primary navigation';
        $data['subtitle'] = null;
        $data['content'] = null;
        $data['url'] = null;
        $data['asset_id'] = null;
        $data['variant'] = null;
        $data['meta'] = null;
        $data['settings'] = json_encode($settings, JSON_UNESCAPED_SLASHES);

        if ($data['settings'] === '[]' || $data['settings'] === '{}') {
          $data['settings'] = null;
        }
      }

      if ($blockType?->slug === 'sidebar-brand') {
        $existingSettings = $this->route('block') instanceof Block
          ? json_decode((string) $this->route('block')->serializedSettings(), true)
          : [];
        $existingSettings = is_array($existingSettings) ? $existingSettings : [];
        $isTranslatedSidebarBrandEdit = $data['locale'] !== null;
        $settings = $existingSettings;

        if (! $isTranslatedSidebarBrandEdit) {
          $settings['url'] = trim((string) ($data['url'] ?? '')) ?: null;
          $settings['target'] = ($data['target'] ?? '_self') === '_blank' ? '_blank' : '_self';
          $settings['aria_label'] = trim((string) ($data['sidebar_brand_aria_label'] ?? '')) ?: null;
        }

        $data['title'] = trim((string) ($data['title'] ?? '')) ?: null;
        $data['subtitle'] = trim((string) ($data['subtitle'] ?? '')) ?: null;
        $data['content'] = null;
        $data['url'] = null;
        $data['variant'] = null;
        $data['meta'] = null;
        $settings = array_filter($settings, fn ($value) => $value !== null && $value !== '');
        $data['settings'] = $settings === [] ? null : json_encode($settings, JSON_UNESCAPED_SLASHES);
      }

      if ($blockType?->slug === 'sidebar-navigation') {
        $existingSettings = $this->route('block') instanceof Block
          ? json_decode((string) $this->route('block')->serializedSettings(), true)
          : [];
        $existingSettings = is_array($existingSettings) ? $existingSettings : [];
        $isTranslatedSidebarNavigationEdit = $data['locale'] !== null;
        $settings = $existingSettings;

        if (! $isTranslatedSidebarNavigationEdit) {
          $menuKey = trim((string) ($data['sidebar_navigation_menu_key'] ?? ''));
          $layoutName = trim((string) ($data['name'] ?? ''));
          $activeMatching = trim((string) ($data['sidebar_navigation_active_matching'] ?? 'path'));

          if ($menuKey !== '' && in_array($menuKey, NavigationItem::menuKeys(), true)) {
            $settings['menu_key'] = $menuKey;
          } else {
            unset($settings['menu_key']);
          }

          $settings['show_icons'] = (bool) ($data['sidebar_navigation_show_icons'] ?? true);
          $settings['active_matching'] = in_array($activeMatching, ['path', 'current-page', 'exact'], true)
            ? $activeMatching
            : 'path';

          if ($layoutName !== '') {
            $settings['layout_name'] = $layoutName;
          } else {
            unset($settings['layout_name']);
          }
        }

        $data['title'] = trim((string) ($data['title'] ?? '')) ?: null;
        $data['subtitle'] = null;
        $data['content'] = null;
        $data['url'] = null;
        $data['asset_id'] = null;
        $data['variant'] = null;
        $data['meta'] = null;
        $data['settings'] = $settings === [] ? null : json_encode($settings, JSON_UNESCAPED_SLASHES);
      }

      if ($blockType?->slug === 'sidebar-nav-item') {
        $existingSettings = $this->route('block') instanceof Block
          ? json_decode((string) $this->route('block')->serializedSettings(), true)
          : [];
        $existingSettings = is_array($existingSettings) ? $existingSettings : [];
        $isTranslatedSidebarNavItemEdit = $data['locale'] !== null;
        $settings = $existingSettings;

        if (! $isTranslatedSidebarNavItemEdit) {
          $icon = app(IconCatalog::class)->normalizeSlug($data['sidebar_nav_item_icon'] ?? null);
          $activeMode = trim((string) ($data['sidebar_nav_item_active_mode'] ?? 'path'));

          $settings['url'] = trim((string) ($data['url'] ?? '')) ?: null;
          $settings['target'] = ($data['target'] ?? '_self') === '_blank' ? '_blank' : '_self';
          $settings['active_mode'] = in_array($activeMode, ['exact', 'path', 'current-page', 'manual'], true)
            ? $activeMode
            : 'path';
          $settings['manual_active'] = (bool) ($data['sidebar_nav_item_manual_active'] ?? false);

          if ($icon !== null) {
            $settings['icon'] = $icon;
          } else {
            unset($settings['icon']);
          }
        }

        $data['title'] = trim((string) ($data['title'] ?? '')) ?: null;
        $data['subtitle'] = null;
        $data['content'] = null;
        $data['url'] = null;
        $data['asset_id'] = null;
        $data['variant'] = null;
        $data['meta'] = null;
        $settings = array_filter($settings, fn ($value) => $value !== null && $value !== '');
        $data['settings'] = $settings === [] ? null : json_encode($settings, JSON_UNESCAPED_SLASHES);
      }

      if ($blockType?->slug === 'sidebar-nav-group') {
        $existingSettings = $this->route('block') instanceof Block
          ? json_decode((string) $this->route('block')->serializedSettings(), true)
          : [];
        $existingSettings = is_array($existingSettings) ? $existingSettings : [];
        $isTranslatedSidebarNavGroupEdit = $data['locale'] !== null;
        $settings = $existingSettings;

        if (! $isTranslatedSidebarNavGroupEdit) {
          $icon = app(IconCatalog::class)->normalizeSlug($data['sidebar_nav_group_icon'] ?? null);
          $layoutName = trim((string) ($data['name'] ?? ''));

          $settings['initially_open'] = (bool) ($data['sidebar_nav_group_initially_open'] ?? false);

          if ($icon !== null) {
            $settings['icon'] = $icon;
          } else {
            unset($settings['icon']);
          }

          if ($layoutName !== '') {
            $settings['layout_name'] = $layoutName;
          } else {
            unset($settings['layout_name']);
          }
        }

        $data['title'] = trim((string) ($data['title'] ?? '')) ?: null;
        $data['subtitle'] = null;
        $data['content'] = null;
        $data['url'] = null;
        $data['asset_id'] = null;
        $data['variant'] = null;
        $data['meta'] = null;
        $data['settings'] = $settings === [] ? null : json_encode($settings, JSON_UNESCAPED_SLASHES);
      }

      if ($blockType?->slug === 'sidebar-footer') {
        $existingSettings = $this->route('block') instanceof Block
          ? json_decode((string) $this->route('block')->serializedSettings(), true)
          : [];
        $existingSettings = is_array($existingSettings) ? $existingSettings : [];
        $isTranslatedSidebarFooterEdit = $data['locale'] !== null;
        $settings = $existingSettings;

        if (! $isTranslatedSidebarFooterEdit) {
          $settings['variant'] = in_array(trim((string) ($data['sidebar_footer_variant'] ?? 'info')), ['info', 'success', 'warning', 'danger'], true)
            ? trim((string) ($data['sidebar_footer_variant'] ?? 'info'))
            : 'info';
        }

        $data['title'] = trim((string) ($data['title'] ?? '')) ?: null;
        $data['subtitle'] = trim((string) ($data['subtitle'] ?? '')) ?: null;
        $data['content'] = trim((string) ($data['content'] ?? '')) ?: null;
        $data['url'] = null;
        $data['asset_id'] = null;
        $data['variant'] = null;
        $data['meta'] = null;
        $data['settings'] = json_encode($settings, JSON_UNESCAPED_SLASHES);
      }

      if ($blockType?->slug === 'plain_text') {
        $existingSettings = $this->route('block') instanceof Block
          ? json_decode((string) $this->route('block')->serializedSettings(), true)
          : [];
        $existingSettings = is_array($existingSettings) ? $existingSettings : [];
        $settings = $existingSettings;
        $alignment = trim((string) ($data['alignment'] ?? ''));

        if (in_array($alignment, ['left', 'center', 'right'], true)) {
          $settings['alignment'] = $alignment;
        } else {
          unset($settings['alignment']);
        }

        $data['content'] = trim((string) ($data['text'] ?? '')) ?: null;
        $data['title'] = null;
        $data['subtitle'] = null;
        $data['url'] = null;
        $data['asset_id'] = null;
        $data['variant'] = null;
        $data['meta'] = null;
        $data['settings'] = $settings === []
          ? null
          : json_encode($settings, JSON_UNESCAPED_SLASHES);
      }

      if ($blockType?->slug === 'rich-text') {
        $data['title'] = null;
        $data['subtitle'] = null;
        $data['url'] = null;
        $data['asset_id'] = null;
        $data['variant'] = null;
        $data['meta'] = null;
        $data['settings'] = null;
        $data['content'] = is_string($data['content'] ?? null)
          ? $data['content']
          : null;
      }

      if (in_array($blockType?->slug, ['section', 'container', 'stack', 'split', 'cluster', 'grid', 'slider', 'slide'], true)) {
        $existingSettings = $this->route('block') instanceof Block
          ? json_decode((string) $this->route('block')->serializedSettings(), true)
          : [];
        $existingSettings = is_array($existingSettings) ? $existingSettings : [];
        $layoutName = trim((string) ($data['name'] ?? ''));
        $settings = $existingSettings;
        $spacing = trim((string) ($data['spacing'] ?? ''));
        $sectionFlow = trim((string) ($data['section_flow'] ?? 'normal'));
        $width = trim((string) ($data['width'] ?? ''));
        $containerFlow = trim((string) ($data['container_flow'] ?? ''));
        $stackSpacing = trim((string) ($data['stack_spacing'] ?? ''));
        $splitGap = trim((string) ($data['split_gap'] ?? ''));
        $splitAlign = trim((string) ($data['split_align'] ?? ''));
        $splitWidth = trim((string) ($data['split_width'] ?? ''));
        $splitResponsive = trim((string) ($data['split_responsive'] ?? BlockComposition::DEFAULT_SPLIT_RESPONSIVE));
        $clusterGap = trim((string) ($data['cluster_gap'] ?? ''));
        $clusterJustify = trim((string) ($data['cluster_justify'] ?? ''));
        $clusterAlign = trim((string) ($data['cluster_align'] ?? ''));
        $clusterWrap = trim((string) ($data['cluster_wrap'] ?? ''));
        $clusterWidth = trim((string) ($data['cluster_width'] ?? ''));
        $gridColumns = trim((string) ($data['grid_columns'] ?? ''));
        $gridRatio = trim((string) ($data['grid_ratio'] ?? 'equal'));
        $gridGap = trim((string) ($data['grid_gap'] ?? ''));
        $gridAlternateStart = trim((string) ($data['grid_alternate_start'] ?? ''));
        $sliderHeight = trim((string) ($data['slider_height'] ?? ''));
        $sliderMinHeight = trim((string) ($data['slider_min_height'] ?? ''));
        $sliderAspectRatio = trim((string) ($data['slider_aspect_ratio'] ?? ''));
        $sliderOverlay = trim((string) ($data['slider_overlay'] ?? ''));
        $sliderContentPosition = trim((string) ($data['slider_content_position'] ?? ''));
        $sliderContentWidth = trim((string) ($data['slider_content_width'] ?? ''));
        $sliderTextColor = trim((string) ($data['slider_text_color'] ?? ''));
        $sliderBackgroundFit = trim((string) ($data['slider_background_fit'] ?? ''));
        $slideAriaLabel = trim((string) ($data['slide_aria_label'] ?? ''));
        $slideContentPosition = trim((string) ($data['slide_content_position'] ?? ''));
        $slideContentWidth = trim((string) ($data['slide_content_width'] ?? ''));
        $slideTextColor = trim((string) ($data['slide_text_color'] ?? ''));
        $slideBackgroundFit = trim((string) ($data['slide_background_fit'] ?? ''));

        if ($layoutName !== '') {
          $settings['layout_name'] = $layoutName;
        } else {
          unset($settings['layout_name']);
        }

        if ($blockType->slug === 'section') {
          if (in_array($spacing, ['sm', 'lg'], true)) {
            $settings['spacing'] = $spacing;
          } else {
            unset($settings['spacing']);
          }

          if (in_array($sectionFlow, ['offset-up', 'overlap-previous'], true)) {
            $settings['flow'] = $sectionFlow;
          } else {
            unset($settings['flow']);
          }

          $settings = $this->applyBackgroundMediaSettings($settings, $data);
          unset($settings['width']);
        }

        if ($blockType->slug === 'container') {
          if (in_array($width, ['sm', 'md', 'lg', 'xl', 'full'], true)) {
            $settings['width'] = $width;
          } else {
            unset($settings['width']);
          }

          if (in_array($containerFlow, ['none', 'stack'], true)) {
            $settings['flow'] = $containerFlow;
          } else {
            unset($settings['flow']);
          }

          unset($settings['spacing']);
        }

        if ($blockType->slug === 'stack') {
          if (in_array($stackSpacing, ['1', '2', '3', '4', '6', '8'], true)) {
            $settings['spacing'] = $stackSpacing;
          } else {
            unset($settings['spacing']);
          }

          unset($settings['width'], $settings['gap'], $settings['items_alignment']);
        }

        if (in_array($blockType->slug, ['grid', 'split'], true) && array_key_exists('mobile_order', $data)) {
          if ($data['mobile_order'] === null) {
            unset($settings['mobile_order']);
          } else {
            $settings['mobile_order'] = $data['mobile_order'];
          }
        }

        if ($blockType->slug === 'split') {
          if (in_array($splitGap, ['0', '1', '2', '3', '4', '6', '8'], true)) {
            $settings['gap'] = $splitGap;
          } else {
            unset($settings['gap']);
          }

          if (in_array($splitAlign, ['start', 'end', 'stretch'], true)) {
            $settings['items_alignment'] = $splitAlign;
          } else {
            unset($settings['items_alignment']);
          }

          if ($splitWidth === 'full') {
            $settings['width'] = $splitWidth;
          } else {
            unset($settings['width']);
          }

          if ($splitResponsive === 'stack') {
            $settings['responsive'] = 'stack';
          } else {
            unset($settings['responsive']);
          }

          unset($settings['spacing']);
        }

        if ($blockType->slug === 'cluster') {
          if (in_array($clusterGap, ['none', 'xs', 'sm', 'md', 'lg'], true)) {
            $settings['gap'] = $clusterGap;
          } else {
            unset($settings['gap']);
          }

          if (in_array($clusterJustify, ['center', 'end', 'between'], true)) {
            $settings['alignment'] = $clusterJustify;
          } else {
            unset($settings['alignment']);
          }

          if (in_array($clusterAlign, ['start', 'end', 'stretch'], true)) {
            $settings['items_alignment'] = $clusterAlign;
          } else {
            unset($settings['items_alignment']);
          }

          if ($clusterWrap === 'nowrap') {
            $settings['wrap'] = $clusterWrap;
          } else {
            unset($settings['wrap']);
          }

          if ($clusterWidth === 'full') {
            $settings['width'] = $clusterWidth;
          } else {
            unset($settings['width']);
          }

          unset($settings['spacing']);
        }

        if ($blockType->slug === 'grid') {
          if (in_array($gridColumns, ['2', '3', '4'], true)) {
            $settings['columns'] = $gridColumns;
          } else {
            unset($settings['columns']);
          }

          if (in_array($gridGap, ['3', '4', '6'], true)) {
            $settings['gap'] = $gridGap;
          } else {
            unset($settings['gap']);
          }

          $settings['ratio'] = $gridRatio;

          $settings['alternate_media_text_sections'] = (bool) ($data['grid_alternate_media_text_sections'] ?? false);

          if (in_array($gridAlternateStart, ['media_left', 'text_left'], true)) {
            $settings['alternate_start'] = $gridAlternateStart;
          } else {
            unset($settings['alternate_start']);
          }

          $settings = BlockComposition::normalizeGrid($settings);

          unset($settings['spacing'], $settings['width'], $settings['alignment']);
        }

        if ($blockType->slug === 'slider') {
          $settings['height'] = in_array($sliderHeight, ['auto', 'fill', 'viewport', 'large', 'medium', 'small', 'custom'], true)
            ? $sliderHeight
            : 'fill';

          if ($settings['height'] === 'custom' && $sliderMinHeight !== '') {
            $settings['min_height'] = $sliderMinHeight;
          } else {
            unset($settings['min_height']);
          }

          if (in_array($sliderAspectRatio, ['16/9', '4/3', '1/1'], true)) {
            $settings['aspect_ratio'] = $sliderAspectRatio;
          } else {
            unset($settings['aspect_ratio']);
          }

          $settings['transition'] = 'slide';
          $settings['interval_ms'] = min(max((int) ($data['slider_interval_ms'] ?? 6000), 1000), 30000);
          $settings['autoplay'] = (bool) ($data['slider_autoplay'] ?? false);
          $settings['pause_on_hover'] = (bool) ($data['slider_pause_on_hover'] ?? true);
          $settings['show_arrows'] = (bool) ($data['slider_show_arrows'] ?? true);
          $settings['show_dots'] = (bool) ($data['slider_show_dots'] ?? true);
          $settings['loop'] = (bool) ($data['slider_loop'] ?? true);
          $settings['swipe'] = (bool) ($data['slider_swipe'] ?? true);
          $settings['keyboard'] = (bool) ($data['slider_keyboard'] ?? true);

          if (in_array($sliderOverlay, ['soft', 'medium', 'dark', 'strong'], true)) {
            $settings['overlay'] = $sliderOverlay;
          } else {
            unset($settings['overlay']);
          }

          if (in_array($sliderContentPosition, ['center-left', 'center-right', 'top-left', 'top-center', 'top-right', 'bottom-left', 'bottom-center', 'bottom-right'], true)) {
            $settings['content_position'] = $sliderContentPosition;
          } else {
            unset($settings['content_position']);
          }

          if (in_array($sliderContentWidth, ['narrow', 'wide', 'full'], true)) {
            $settings['content_width'] = $sliderContentWidth;
          } else {
            unset($settings['content_width']);
          }

          if (in_array($sliderTextColor, ['light', 'dark'], true)) {
            $settings['text_color'] = $sliderTextColor;
          } else {
            unset($settings['text_color']);
          }

          if ($sliderBackgroundFit === 'contain') {
            $settings['background_fit'] = 'contain';
          } else {
            unset($settings['background_fit']);
          }

          unset($settings['spacing'], $settings['width'], $settings['alignment'], $settings['background_position'], $settings['background_overlay']);
        }

        if ($blockType->slug === 'slide') {
          $settings = $this->applyBackgroundMediaSettings($settings, $data, storeSoftOverlay: true);

          if ($slideAriaLabel !== '') {
            $settings['aria_label'] = $slideAriaLabel;
          } else {
            unset($settings['aria_label']);
          }

          if (in_array($slideContentPosition, ['center-left', 'center-right', 'top-left', 'top-center', 'top-right', 'bottom-left', 'bottom-center', 'bottom-right'], true)) {
            $settings['content_position'] = $slideContentPosition;
          } else {
            unset($settings['content_position']);
          }

          if (in_array($slideContentWidth, ['narrow', 'wide', 'full'], true)) {
            $settings['content_width'] = $slideContentWidth;
          } else {
            unset($settings['content_width']);
          }

          if (in_array($slideTextColor, ['light', 'dark'], true)) {
            $settings['text_color'] = $slideTextColor;
          } else {
            unset($settings['text_color']);
          }

          if ($slideBackgroundFit === 'contain') {
            $settings['background_fit'] = 'contain';
          } else {
            unset($settings['background_fit']);
          }

          unset($settings['spacing'], $settings['width'], $settings['alignment']);
        }

        $data['title'] = null;
        $data['subtitle'] = null;
        $data['content'] = null;
        $data['url'] = null;
        if ($blockType->slug === 'slider') {
          $data['media_id'] = null;
        }
        unset($data['asset_id']);
        $data['variant'] = null;
        $data['meta'] = null;
        $data['settings'] = $settings === []
          ? null
          : json_encode($settings, JSON_UNESCAPED_SLASHES);
      }

      if ($blockType?->slug === 'search-form') {
        $existingSettings = $this->route('block') instanceof Block
          ? json_decode((string) $this->route('block')->serializedSettings(), true)
          : [];
        $existingSettings = is_array($existingSettings) ? $existingSettings : [];
        $isTranslatedSearchFormEdit = $data['locale'] !== null;
        $settings = $existingSettings;

        if (! $isTranslatedSearchFormEdit) {
          $settings['show_button'] = (bool) ($data['show_button'] ?? true);
          if (array_key_exists('search_form_path_prefix', $data)) {
            $pathPrefix = $data['search_form_path_prefix'];
            if (filled($pathPrefix)) {
              $settings['path_prefix'] = $pathPrefix;
            } else {
              unset($settings['path_prefix']);
            }
          }
        }

        $data['title'] = trim((string) ($data['title'] ?? '')) ?: 'Search';
        $data['subtitle'] = trim((string) ($data['subtitle'] ?? '')) ?: 'Search';
        $data['content'] = trim((string) ($data['content'] ?? '')) ?: 'Search this site';
        $data['url'] = null;
        $data['asset_id'] = null;
        $data['meta'] = null;
        $data['settings'] = json_encode($settings, JSON_UNESCAPED_SLASHES);

        if ($data['settings'] === '[]' || $data['settings'] === '{}') {
          $data['settings'] = null;
        }

        $data['variant'] = $isTranslatedSearchFormEdit
          ? ($this->route('block')?->getRawOriginal('variant'))
          : (in_array(trim((string) ($data['variant'] ?? 'primary')), ['primary', 'secondary'], true) ? trim((string) ($data['variant'] ?? 'primary')) : 'primary');
      }
    }

    if (! empty($data['slot_type_id'])) {
      $slotType = SlotType::query()->find($data['slot_type_id']);
      $data['slot'] = $slotType?->slug;
    }

    unset($data['heading'], $data['intro_text'], $data['recipient_email'], $data['send_email_notification'], $data['store_submissions'], $data['consent_required'], $data['privacy_notice_url']);
    unset($data['contact_show_name'], $data['contact_show_subject']);
    unset($data['layout']);
    unset($data['title_tag'], $data['mobile_order']);
    unset($data['language']);
    unset($data['navigation_menu_key']);
    unset($data['text'], $data['level'], $data['anchor']);
    unset($data['toc_position'], $data['toc_hide_title'], $data['include_in_toc']);
    unset($data['rating_data_scope'], $data['rating_scale'], $data['rating_allow_change'], $data['rating_show_summary'], $data['rating_title']);
    unset($data['comments_data_scope'], $data['comments_form_enabled'], $data['comments_show_approved'], $data['comments_show_author_name'], $data['comments_sort_order']);
    unset($data['feedback_appearance'], $data['alert_icon'], $data['image_usage'], $data['label'], $data['target'], $data['action_label'], $data['card_url'], $data['card_target'], $data['card_variant'], $data['image_position'], $data['image_align'], $data['image_aspect'], $data['image_viewer_enabled'], $data['image_viewer_group'], $data['alert_variant']);
    unset($data['header_actions_show_mode_toggle'], $data['header_actions_show_accent_toggle']);
    unset($data['logo_width'], $data['logo_mobile_width'], $data['logo_position']);
    unset($data['sticky_navbar_mode'], $data['navbar_brand_aria_label'], $data['navbar_navigation_menu_key']);
    unset($data['navbar_navigation_active_indicator'], $data['navbar_navigation_active_matching']);
    unset($data['sidebar_navigation_menu_key'], $data['sidebar_navigation_show_icons'], $data['sidebar_navigation_active_matching']);
    unset($data['sidebar_nav_item_icon'], $data['sidebar_nav_item_active_mode'], $data['sidebar_nav_item_manual_active']);
    unset($data['sidebar_nav_group_icon'], $data['sidebar_nav_group_initially_open'], $data['sidebar_footer_variant']);
    unset($data['show_button'], $data['search_form_path_prefix']);
    unset($data['icon_slug'], $data['icon_tone'], $data['icon_size'], $data['badge_label'], $data['badge_tone']);
    unset($data['background_position'], $data['background_overlay']);
    unset($data['name'], $data['alignment'], $data['spacing'], $data['section_flow'], $data['width'], $data['container_flow'], $data['stack_spacing'], $data['split_gap'], $data['split_align'], $data['split_width'], $data['split_responsive'], $data['cluster_gap'], $data['cluster_justify'], $data['cluster_align'], $data['cluster_wrap'], $data['cluster_width'], $data['grid_columns'], $data['grid_ratio'], $data['grid_gap'], $data['grid_alternate_media_text_sections'], $data['grid_alternate_start'], $data['intro_text'], $data['meta_items'], $data['title_level']);
    unset($data['caption_path']);
    unset($data['slider_height'], $data['slider_min_height'], $data['slider_aspect_ratio'], $data['slider_transition'], $data['slider_interval_ms']);
    unset($data['slider_overlay'], $data['slider_content_position'], $data['slider_content_width'], $data['slider_text_color'], $data['slider_background_fit']);
    unset($data['slider_autoplay'], $data['slider_pause_on_hover'], $data['slider_show_arrows'], $data['slider_show_dots'], $data['slider_loop'], $data['slider_swipe'], $data['slider_keyboard']);
    unset($data['slide_aria_label'], $data['slide_content_position'], $data['slide_content_width'], $data['slide_text_color'], $data['slide_background_fit']);

    $settings = json_decode((string) ($data['settings'] ?? ''), true);
    $settings = is_array($settings) ? $settings : [];
    $existingBindings = $this->route('block') instanceof Block
      ? $this->route('block')->setting('content_bindings', [])
      : [];
    $bindings = is_array($existingBindings) ? $existingBindings : [];
    $bindingBlock = $existingBlock ? clone $existingBlock : new Block;
    $bindingBlock->type = $data['type'] ?? $existingBlock?->type;
    $bindingBlock->page_id = $pageId;
    $sourceEditor = app(ContentSourceEditor::class);

    foreach (($data['content_binding_selection'] ?? []) as $target => $selection) {
      if (! array_key_exists($target, $sourceEditor->targets($bindingBlock))) {
        continue;
      }

      $parts = explode('|', (string) $selection, 3);

      if (count($parts) === 3
        && $parts[0] !== '' && $parts[1] !== '' && $parts[2] !== ''
        && $sourceEditor->selectionIsAllowed($bindingBlock, $target, (string) $selection)) {
        $bindings[$target] = array_replace($bindings[$target] ?? [], ['source' => $parts[0], 'record' => $parts[1], 'field' => $parts[2]]);
      } else {
        unset($bindings[$target]);
      }
    }

    if ($bindings !== []) {
      $settings['content_bindings'] = $bindings;
    } else {
      unset($settings['content_bindings']);
    }

    $collectionContainerType = $data['type'] ?? $existingBlock?->typeSlug();

    if ($sourceEditor->supportsCollection((string) $collectionContainerType) && array_key_exists('content_collection_source', $data)) {
      $sourceHandle = trim((string) ($data['content_collection_source'] ?? ''));
      $templateId = (int) ($data['content_collection_template_id'] ?? 0);
      $validSource = array_key_exists($sourceHandle, $sourceEditor->collectionChoices());
      $filterField = trim((string) ($data['content_collection_filter_field'] ?? ''));
      $sortField = trim((string) ($data['content_collection_sort_field'] ?? ''));
      $validTemplateQuery = Block::query()
        ->whereKey($templateId)
        ->where('parent_id', $existingBlock?->id);
      $template = $validTemplateQuery->first();
      $validTemplate = $template instanceof Block
        && $sourceEditor->collectionTemplateIsAllowed((string) $collectionContainerType, (string) $template->typeSlug());

      if ($sourceHandle !== '' && $validSource && $validTemplate
        && $sourceEditor->collectionFieldIsAllowed($sourceHandle, $filterField)
        && $sourceEditor->collectionFieldIsAllowed($sourceHandle, $sortField)) {
        $settings['content_collection'] = array_replace((array) $existingBlock?->setting('content_collection', []), [
          'source' => $sourceHandle,
          'template_block_id' => $templateId,
          'limit' => min(max((int) ($data['content_collection_limit'] ?? 12), 1), 50),
          'filter_field' => $filterField,
          'filter_value' => trim((string) ($data['content_collection_filter_value'] ?? '')),
          'sort_field' => $sortField,
          'sort_direction' => ($data['content_collection_sort_direction'] ?? 'asc') === 'desc' ? 'desc' : 'asc',
          'paginate' => $collectionContainerType !== 'slider' && (bool) ($data['content_collection_paginate'] ?? false),
          'per_page' => min(max((int) ($data['content_collection_per_page'] ?? 12), 1), 50),
          'empty_behavior' => ($data['content_collection_empty_behavior'] ?? 'hide_template') === 'keep_template' ? 'keep_template' : 'hide_template',
          'error_behavior' => ($data['content_collection_error_behavior'] ?? 'keep_template') === 'hide_template' ? 'hide_template' : 'keep_template',
        ]);
      } else {
        unset($settings['content_collection']);
      }
    }

    $data['settings'] = $settings === [] ? null : json_encode($settings, JSON_UNESCAPED_SLASHES);

    $schema = app(BlockSettingsSchema::class)->forType((string) ($data['type'] ?? ''));
    $oldSettings = $existingBlock?->decodedSettings() ?? [];
    $settings = array_replace(array_diff_key($oldSettings, $schema['fields']), $settings);
    $schemaErrors = [];
    $translatedKeys = app(BlockTranslationRegistry::class)->pluginFieldsFor((string) ($data['type'] ?? ''));
    $copy = array_intersect_key($settings, array_flip($translatedKeys));
    $settings = array_replace(app(BlockSettingsValidator::class)->normalize((string) ($data['type'] ?? ''), array_diff_key($settings, $copy), 'settings', $schemaErrors, 'admin', $oldSettings), $copy);
    if ($schemaErrors !== []) {
      throw ValidationException::withMessages(collect($schemaErrors)->mapWithKeys(fn ($error) => [$error['path'] => $error['message']])->all());
    }
    $data['settings'] = $settings === [] ? null : json_encode($settings, JSON_UNESCAPED_SLASHES);

    $postedPluginCopy = array_intersect_key($data['plugin_settings'] ?? [], array_flip($translatedKeys));
    unset($data['plugin_settings'], $data['content_binding_selection']);
    if ($postedPluginCopy !== []) {
      // An explicitly emptied field clears its translation. Omitted fields keep theirs.
      $data['plugin_settings'] = array_map(
        static fn (mixed $value): ?string => is_scalar($value) ? Str::limit(trim((string) $value), 2000, '') : null,
        $postedPluginCopy,
      );
    }
    unset($data['content_collection_source'], $data['content_collection_template_id'], $data['content_collection_limit']);
    unset($data['content_collection_filter_field'], $data['content_collection_filter_value'], $data['content_collection_sort_field'], $data['content_collection_sort_direction']);
    unset($data['content_collection_paginate'], $data['content_collection_per_page']);
    unset($data['content_collection_empty_behavior']);
    unset($data['content_collection_error_behavior']);

    if ($existingBlock && ($data['status'] ?? null) === 'published'
      && ($existingBlock->status !== 'published' || (! $existingBlock->setting('consent_required', false) && ($settings['consent_required'] ?? false)))) {
      $preview = clone $existingBlock;
      $preview->fill(array_intersect_key($data, array_flip(['status', 'parent_id', 'slot_type_id', 'settings'])));
      if ($preview->typeSlug() === 'contact_form') {
        app(BlockTranslationWriter::class)->preview($preview, $existingBlock, $data, $data['locale'] ?? app(LocaleResolver::class)->default()->code);
      }
      app(ContactConsentRequirements::class)->assertBlock($preview, $existingBlock->page->fresh());
      app(ContactConsentRequirements::class)->assertPage($existingBlock->page->fresh(), override: $preview);
    }

    if ($blockType?->slug === 'card_media') {
      $settings = array_replace($existingBlock?->decodedSettings() ?? [], $settings);
      foreach (CardMedia::rules() as $key => $rule) {
        if (($data['locale'] ?? null) === null && $this->exists($key)) {
          $settings[$key] = $data[$key] ?? null;
          unset($data[$key]);
        }
      }
      if (($data['locale'] ?? null) === null) {
        $settings['viewer_enabled'] = $this->has('image_viewer_enabled') ? $this->boolean('image_viewer_enabled') : ($settings['viewer_enabled'] ?? false);
        $settings['viewer_group'] = $this->input('image_viewer_group', $settings['viewer_group'] ?? 'page-images');
      }
      foreach (array_keys(CardMedia::rules()) as $key) {
      unset($data[$key]);
      }
      $cardMediaErrors = [];
      $settings = app(BlockSettingsValidator::class)->normalize('card_media', $settings, 'settings', $cardMediaErrors, 'admin', $existingBlock?->decodedSettings() ?? []);
      if ($cardMediaErrors !== []) {
        throw ValidationException::withMessages(collect($cardMediaErrors)->mapWithKeys(fn ($error) => [$error['path'] => $error['message']])->all());
      }
      $data['settings'] = json_encode($settings, JSON_UNESCAPED_SLASHES);
    }

    return $data;
  }

  /**
   * @return array<string, mixed>
   */
  private function sanitizePluginSettings(mixed $settings): array
  {
    if (! is_array($settings)) {
      return [];
    }

    $sanitized = [];

    foreach ($settings as $key => $value) {
      if (! is_string($key) || preg_match('/^[A-Za-z0-9_.-]{1,80}$/', $key) !== 1) {
        continue;
      }

      if (is_bool($value) || is_int($value) || is_float($value)) {
        $sanitized[$key] = $value;

        continue;
      }

      if (is_string($value)) {
        $value = trim($value);
        $sanitized[$key] = Str::limit($value, 2000, '');
      }
    }

    return array_filter($sanitized, fn (mixed $value): bool => $value !== null && $value !== '');
  }

  /**
   * @param  bool  $storeSoftOverlay  Keep an explicit `soft` instead of dropping
   *                                  it as the default. True for slides, where
   *                                  the absent key means "inherit the slider's
   *                                  overlay", so soft is a real choice and not
   *                                  the same thing as leaving it alone.
   */
  private function applyBackgroundMediaSettings(array $settings, array $data, bool $storeSoftOverlay = false): array
  {
    $position = trim((string) ($data['background_position'] ?? 'center'));
    $overlay = trim((string) ($data['background_overlay'] ?? 'soft'));
    $storableOverlays = $storeSoftOverlay
      ? ['none', 'soft', 'medium', 'strong']
      : ['none', 'medium', 'strong'];

    if (in_array($position, ['top', 'bottom', 'left', 'right'], true)) {
      $settings['background_position'] = $position;
    } else {
      unset($settings['background_position']);
    }

    if (in_array($overlay, $storableOverlays, true)) {
      $settings['background_overlay'] = $overlay;
    } else {
      unset($settings['background_overlay']);
    }

    return $settings;
  }

  private function applyPublicIconBadgeSettings(array $settings, array $data): array
  {
    $icon = app(IconCatalog::class)->normalizeSlug($data['icon_slug'] ?? null);
    $iconTone = app(PublicIconPresenter::class)->visualTone($data['icon_tone'] ?? null);
    $iconSize = app(PublicIconPresenter::class)->iconSize($data['icon_size'] ?? null);
    $badgeTone = trim((string) ($data['badge_tone'] ?? 'neutral'));

    if ($icon !== null) {
      $settings['icon_slug'] = $icon;
    } else {
      unset($settings['icon_slug']);
    }

    if ($iconTone !== null && $iconTone !== 'default') {
      $settings['icon_tone'] = $iconTone;
    } else {
      unset($settings['icon_tone']);
    }

    if ($iconSize !== null && $iconSize !== 'default') {
      $settings['icon_size'] = $iconSize;
    } else {
      unset($settings['icon_size']);
    }

    if (in_array($badgeTone, ['info', 'success', 'warning', 'danger'], true)) {
      $settings['badge_tone'] = $badgeTone;
    } else {
      unset($settings['badge_tone']);
    }

    return $settings;
  }
}
