<?php

namespace WebBlocks\Cms\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use WebBlocks\Cms\Models\BlockType;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\PageTranslation;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Support\Applications\ApplicationRegistry;
use WebBlocks\Cms\Support\Applications\ApplicationSettingsValidator;
use WebBlocks\Cms\Support\Media\GalleryLayout;
use WebBlocks\Cms\Support\Pages\PageLayoutCatalog;
use WebBlocks\Cms\Support\Pages\PageLayoutManager;
use WebBlocks\Cms\Support\Pages\PageListSettings;
use WebBlocks\Cms\Support\Pages\PageTranslationPayload;
use WebBlocks\Cms\Support\Users\AdminAuthorization;

class PageRequest extends FormRequest
{
  public function authorize(): bool
  {
    return true;
  }

  protected function prepareForValidation(): void
  {
    $page = $this->route('page');
    $page = $page instanceof Page ? $page : null;
    $title = (string) $this->input('title');
    $slug = (string) $this->input('slug');
    $slug = Str::slug($slug !== '' ? $slug : $title);
    $submittedSiteId = $this->input('site_id');
    $translation = $page?->defaultTranslation();

    $this->merge([
      'site_id' => filled($submittedSiteId) ? $submittedSiteId : ($page?->site_id ?? Site::primary()?->id),
      'slug' => $slug,
      'path' => $translation?->slug === $slug && filled($translation->path)
        ? $translation->path
        : PageTranslation::pathFromSlug($slug),
    ]);
  }

  public function rules(): array
  {
    $page = $this->route('page');
    $page = $page instanceof Page ? $page : null;
    $siteId = (int) $this->input('site_id');
    $allowedLayoutHandles = app(PageLayoutManager::class)->handlesForPageSettings($page);
    $defaultLocaleId = (int) Page::defaultLocaleId();
    $translation = $page?->defaultTranslation();
    $identityRules = app(PageTranslationPayload::class)->identityRules($siteId, $defaultLocaleId, $translation?->id);
    $pathIsUnchanged = $translation?->path === $this->input('path') && $page?->site_id === $siteId;

    return [
      'site_id' => ['required', 'integer', 'exists:wbcms_sites,id', ...($page?->isSystemPage() ? [Rule::in([$page->site_id])] : [])],
      'title' => $identityRules['name'],
      'slug' => $identityRules['slug'],
      'path' => $pathIsUnchanged ? ['required', 'string'] : $identityRules['path'],
      'public_shell' => ['nullable', Rule::in($allowedLayoutHandles)],
      'column_sidebars_submitted' => ['sometimes', 'boolean'],
      'column_sidebars' => ['sometimes', 'array', 'list', 'max:2'],
      'column_sidebars.*' => ['distinct', Rule::in(PageLayoutCatalog::COLUMN_SIDEBARS)],
      'blocks' => ['nullable', 'array'],
      'blocks.*.id' => ['nullable', 'integer', 'exists:wbcms_blocks,id'],
      'blocks.*.block_type_id' => ['required', 'integer', 'exists:wbcms_block_types,id'],
      'blocks.*.slot_type_id' => ['nullable', 'integer', 'exists:wbcms_slot_types,id'],
      'blocks.*.sort_order' => ['nullable', 'integer', 'min:0'],
      'blocks.*.title' => ['nullable', 'string', 'max:255'],
      'blocks.*.subtitle' => ['nullable', 'string', 'max:255'],
      'blocks.*.content' => ['nullable', 'string'],
      'blocks.*.url' => ['nullable', 'string', 'max:2048'],
      'blocks.*.media_id' => ['nullable', 'integer', 'exists:wbcms_media,id'],
      'blocks.*.asset_id' => ['nullable', 'integer', 'exists:wbcms_media,id'],
      'blocks.*.gallery_media_ids' => ['nullable', 'array'],
      'blocks.*.gallery_media_ids.*' => ['integer', 'exists:wbcms_media,id'],
      'blocks.*.gallery_asset_ids' => ['nullable', 'array'],
      'blocks.*.gallery_asset_ids.*' => ['integer', 'exists:wbcms_media,id'],
      'blocks.*.gallery_items' => ['nullable', 'array'],
      'blocks.*.gallery_items.*.media_id' => ['required_with:blocks.*.gallery_items', 'integer', 'exists:wbcms_media,id'],
      'blocks.*.gallery_items.*.sort_order' => ['nullable', 'integer', 'min:0'],
      'blocks.*.gallery_items.*.alt_text' => ['nullable', 'string', 'max:255'],
      'blocks.*.gallery_items.*.caption' => ['nullable', 'string', 'max:255'],
      'blocks.*.gallery_items.*.overlay_title' => ['nullable', 'string', 'max:255'],
      'blocks.*.gallery_items.*.overlay_text' => ['nullable', 'string'],
      'blocks.*.gallery_variant' => ['nullable', Rule::in([...GalleryLayout::VARIANTS, 'masonary'])],
      'blocks.*.gallery_unit' => ['nullable', Rule::in(array_keys(GalleryLayout::UNITS))],
      'blocks.*.gallery_vertical_alignment' => ['nullable', Rule::in(GalleryLayout::VERTICAL_ALIGNMENTS)],
      'blocks.*.gallery_items.*.physical_width_um' => ['nullable', 'required_if:blocks.*.gallery_variant,physical-scale', 'integer', 'min:1', 'max:'.GalleryLayout::MAX_DIMENSION],
      'blocks.*.gallery_items.*.physical_height_um' => ['nullable', 'required_if:blocks.*.gallery_variant,physical-scale', 'integer', 'min:1', 'max:'.GalleryLayout::MAX_DIMENSION],
      'blocks.*.gallery_columns' => ['nullable', Rule::in(['2', '3', '4', '5'])],
      'blocks.*.gallery_weights' => ['nullable', 'array', 'list', 'max:5'],
      'blocks.*.gallery_weights.*' => ['required', 'numeric', 'between:'.GalleryLayout::MIN_WEIGHT.','.GalleryLayout::MAX_WEIGHT],
      'blocks.*.gallery_gap' => ['nullable', Rule::in(['none', 'sm', 'md', 'lg'])],
      'blocks.*.gallery_aspect_ratio' => ['nullable', Rule::in(['auto', 'square', '4:3', '16:9', 'portrait'])],
      'blocks.*.gallery_captions_mode' => ['nullable', Rule::in(['hidden', 'below', 'overlay', 'on-hover'])],
      'blocks.*.gallery_overlay_mode' => ['nullable', Rule::in(['none', 'gradient', 'solid'])],
      'blocks.*.gallery_lightbox_enabled' => ['nullable', 'boolean'],
      'blocks.*.gallery_viewer_title' => ['nullable', 'string', 'max:255'],
      'blocks.*.image_usage' => ['nullable', Rule::in(['content', 'logo', 'decorative'])],
      'blocks.*.image_viewer_enabled' => ['nullable', 'boolean'],
      'blocks.*.image_viewer_group' => ['nullable', 'string', 'max:64', 'regex:/^[a-z0-9][a-z0-9_-]*$/'],
      'blocks.*.page_list_scope' => ['nullable', Rule::in(PageListSettings::scopes())],
      'blocks.*.page_list_page_type' => ['nullable', 'string', 'max:255'],
      'blocks.*.page_list_path_prefix' => ['nullable', 'string', 'max:2048'],
      'blocks.*.page_list_sort' => ['nullable', Rule::in(PageListSettings::sorts())],
      'blocks.*.page_list_limit' => [
        'nullable',
        'integer',
        'min:'.PageListSettings::LIMIT_MIN,
        'max:'.PageListSettings::LIMIT_MAX,
      ],
      'blocks.*.page_list_layout' => ['nullable', Rule::in(PageListSettings::layouts())],
      'blocks.*.page_list_columns' => ['nullable', Rule::in(PageListSettings::columnOptions())],
      'blocks.*.page_list_show_thumbnail' => ['nullable', 'boolean'],
      'blocks.*.page_list_show_description' => ['nullable', 'boolean'],
      'blocks.*.page_list_exclude_current' => ['nullable', 'boolean'],
      'blocks.*.page_list_clickable_card' => ['nullable', 'boolean'],
      'blocks.*.application_handle' => ['nullable', 'string', 'max:64'],
      'blocks.*.application_settings' => ['nullable', 'array'],
      'blocks.*.application_width' => ['nullable', Rule::in(['content', 'wide', 'full'])],
      'blocks.*.application_loading' => ['nullable', Rule::in(['lazy', 'eager'])],
      'blocks.*.application_aspect_ratio' => ['nullable', Rule::in(['auto', '16/9', '4/3', '1/1'])],
      'blocks.*.application_min_height' => ['nullable', 'integer', 'min:0', 'max:2000'],
      'blocks.*.application_show_loading_state' => ['nullable', 'boolean'],
      'blocks.*.application_show_failure_state' => ['nullable', 'boolean'],
      'blocks.*.attachment_media_id' => ['nullable', 'integer', 'exists:wbcms_media,id'],
      'blocks.*.attachment_asset_id' => ['nullable', 'integer', 'exists:wbcms_media,id'],
      'blocks.*.variant' => ['nullable', 'string', 'max:255'],
      'blocks.*.meta' => ['nullable', 'string'],
      'blocks.*.settings' => ['nullable', 'string'],
      'blocks.*.status' => ['required', Rule::in(['draft', 'published'])],
      'blocks.*.is_system' => ['nullable', 'boolean'],
      'blocks.*._delete' => ['nullable', 'boolean'],
    ];
  }

  public function messages(): array
  {
    return app(PageTranslationPayload::class)->messages();
  }

  public function validatedData(): array
  {
    /** @var AdminAuthorization $authorization */
    $authorization = app(AdminAuthorization::class);
    $data = $this->validated();
    $page = $this->route('page');
    $page = $page instanceof Page ? $page : null;
    $data['page_type'] = $page?->isSystemPage() ? Page::TYPE_SYSTEM : Page::TYPE_DEFAULT;
    $data['status'] = $page instanceof Page ? $page->status : Page::STATUS_DRAFT;
    $existingSettings = $page?->settings;
    $existingSettings = is_array($existingSettings) ? $existingSettings : [];

    if (Page::supportsSettingsColumn()) {
      $data['settings'] = app(PageLayoutManager::class)->layoutSettings($data['public_shell'] ?? ($existingSettings['public_shell'] ?? 'default'));
    } else {
      unset($data['settings']);
    }

    $data['translation'] = [
      'name' => $data['title'],
      'slug' => $data['slug'],
      'path' => $data['path'],
    ];

    $data['blocks'] = collect($data['blocks'] ?? [])
      ->map(function (array $block, int $index) use ($authorization) {
        $blockType = ! empty($block['block_type_id'])
          ? BlockType::query()->find($block['block_type_id'])
          : null;
        $submittedGalleryItems = collect($block['gallery_items'] ?? [])
          ->map(function (array $item, int $galleryIndex): array {
            return [
              'media_id' => (int) ($item['media_id'] ?? 0),
              'sort_order' => (int) ($item['sort_order'] ?? $galleryIndex),
              'alt_text' => trim((string) ($item['alt_text'] ?? '')) ?: null,
              'caption' => trim((string) ($item['caption'] ?? '')) ?: null,
              'overlay_title' => trim((string) ($item['overlay_title'] ?? '')) ?: null,
              'overlay_text' => trim((string) ($item['overlay_text'] ?? '')) ?: null,
              ...GalleryLayout::dimensions($item),
            ];
          })
          ->sortBy('sort_order')
          ->values();
        $galleryAssetIds = $authorization->filterAllowedMediaIds(
          $this->user(),
          $submittedGalleryItems->isNotEmpty()
            ? $submittedGalleryItems->pluck('media_id')->all()
            : ($block['gallery_media_ids'] ?? $block['gallery_asset_ids'] ?? []),
        );
        $attachmentAssetId = $authorization->normalizeAllowedMediaId($this->user(), ! empty($block['attachment_media_id']) ? (int) $block['attachment_media_id'] : (! empty($block['attachment_asset_id']) ? (int) $block['attachment_asset_id'] : null));

        $block['settings'] = trim((string) ($block['settings'] ?? '')) ?: null;
        $decodedSettings = [];

        if ($block['settings']) {
          $parsedSettings = json_decode((string) $block['settings'], true);
          $decodedSettings = is_array($parsedSettings) ? $parsedSettings : [];
        }

        $block['settings'] = $decodedSettings === []
          ? null
          : json_encode($decodedSettings, JSON_UNESCAPED_SLASHES);

        $block['meta'] = trim((string) ($block['meta'] ?? '')) ?: null;
        $block['media_id'] = $authorization->normalizeAllowedMediaId($this->user(), ! empty($block['media_id']) ? (int) $block['media_id'] : (! empty($block['asset_id']) ? (int) $block['asset_id'] : null));
        $block['is_system'] = (bool) ($blockType?->is_system ?? false);
        $block['_delete'] = (bool) ($block['_delete'] ?? false);
        $block['sort_order'] = $index;
        $block['_block_media'] = [
          'gallery_item' => $galleryAssetIds,
          'attachment' => $attachmentAssetId ? [$attachmentAssetId] : [],
        ];
        $block['_gallery_items'] = $submittedGalleryItems
          ->filter(fn (array $item) => in_array($item['media_id'], $galleryAssetIds, true))
          ->values()
          ->all();

        if (($blockType?->slug ?? null) === 'image') {
          $settings = $decodedSettings;
          if (array_key_exists('image_usage', $block)) {
            $settings['image_usage'] = $block['image_usage'];
          }
          $settings['viewer_enabled'] = array_key_exists('image_viewer_enabled', $block)
            ? (bool) $block['image_viewer_enabled']
            : (bool) ($settings['viewer_enabled'] ?? false);
          $settings['viewer_group'] = trim((string) ($block['image_viewer_group'] ?? ($settings['viewer_group'] ?? ''))) ?: null;

          if ($settings['viewer_enabled'] !== true) {
            unset($settings['viewer_enabled'], $settings['viewer_group']);
          }

          $block['settings'] = $settings === []
            ? null
            : json_encode($settings, JSON_UNESCAPED_SLASHES);
        }

        if (($blockType?->slug ?? null) === 'gallery') {
          $settings = $decodedSettings;
          unset($settings['gallery_vertical_alignment']);
          $submittedVariant = trim((string) ($block['gallery_variant'] ?? ($settings['variant'] ?? 'grid')));
          $settings['variant'] = GalleryLayout::variant($submittedVariant);
          if (isset($block['gallery_unit'])) {
            $settings['gallery_unit'] = $block['gallery_unit'];
          }
          if ($settings['variant'] === 'physical-scale' && isset($block['gallery_vertical_alignment'])) {
            $settings['gallery_vertical_alignment'] = $block['gallery_vertical_alignment'];
          }
          if (isset($block['gallery_weights'])) {
            $settings['gallery_weights'] = array_map(floatval(...), $block['gallery_weights']);
          }
          $settings['columns'] = in_array(trim((string) ($block['gallery_columns'] ?? ($settings['columns'] ?? '3'))), ['2', '3', '4', '5'], true)
            ? trim((string) ($block['gallery_columns'] ?? ($settings['columns'] ?? '3')))
            : '3';
          $settings['gap'] = in_array(trim((string) ($block['gallery_gap'] ?? ($settings['gap'] ?? 'md'))), ['none', 'sm', 'md', 'lg'], true)
            ? trim((string) ($block['gallery_gap'] ?? ($settings['gap'] ?? 'md')))
            : 'md';
          $settings['aspect_ratio'] = in_array(trim((string) ($block['gallery_aspect_ratio'] ?? ($settings['aspect_ratio'] ?? 'auto'))), ['auto', 'square', '4:3', '16:9', 'portrait'], true)
            ? trim((string) ($block['gallery_aspect_ratio'] ?? ($settings['aspect_ratio'] ?? 'auto')))
            : 'auto';
          $settings['captions_mode'] = in_array(trim((string) ($block['gallery_captions_mode'] ?? ($settings['captions_mode'] ?? 'below'))), ['hidden', 'below', 'overlay', 'on-hover'], true)
            ? trim((string) ($block['gallery_captions_mode'] ?? ($settings['captions_mode'] ?? 'below')))
            : 'below';
          $settings['overlay_mode'] = in_array(trim((string) ($block['gallery_overlay_mode'] ?? ($settings['overlay_mode'] ?? 'gradient'))), ['none', 'gradient', 'solid'], true)
            ? trim((string) ($block['gallery_overlay_mode'] ?? ($settings['overlay_mode'] ?? 'gradient')))
            : 'gradient';
          $settings['lightbox_enabled'] = array_key_exists('gallery_lightbox_enabled', $block)
            ? (bool) $block['gallery_lightbox_enabled']
            : (bool) ($settings['lightbox_enabled'] ?? true);
          $settings['viewer_title'] = trim((string) ($block['gallery_viewer_title'] ?? ($settings['viewer_title'] ?? ''))) ?: null;
          $block['settings'] = json_encode(array_filter($settings, fn ($value) => $value !== null && $value !== '' && $value !== []), JSON_UNESCAPED_SLASHES);
          $block['title'] = null;
          $block['subtitle'] = null;
          $block['content'] = null;
          $block['url'] = null;
          $block['variant'] = null;
          $block['meta'] = null;
        }

        if (($blockType?->slug ?? null) === 'page-list') {
          /*
           * Same normalization the single-block editor applies in
           * BlockRequest, so the inline builder and the block form cannot
           * write two different settings shapes for the same block.
           */
          $block['settings'] = json_encode(PageListSettings::fromArray([
            'scope' => $block['page_list_scope'] ?? ($decodedSettings['scope'] ?? null),
            'page_type' => $block['page_list_page_type'] ?? ($decodedSettings['page_type'] ?? null),
            'path_prefix' => $block['page_list_path_prefix'] ?? ($decodedSettings['path_prefix'] ?? null),
            'sort' => $block['page_list_sort'] ?? ($decodedSettings['sort'] ?? null),
            'limit' => $block['page_list_limit'] ?? ($decodedSettings['limit'] ?? null),
            'layout' => $block['page_list_layout'] ?? ($decodedSettings['layout'] ?? null),
            'columns' => $block['page_list_columns'] ?? ($decodedSettings['columns'] ?? null),
            'show_thumbnail' => $block['page_list_show_thumbnail'] ?? ($decodedSettings['show_thumbnail'] ?? null),
            'show_description' => $block['page_list_show_description'] ?? ($decodedSettings['show_description'] ?? null),
            'exclude_current' => $block['page_list_exclude_current'] ?? ($decodedSettings['exclude_current'] ?? null),
            'clickable_card' => $block['page_list_clickable_card'] ?? ($decodedSettings['clickable_card'] ?? null),
          ])->toArray(), JSON_UNESCAPED_SLASHES);
          $block['title'] = null;
          $block['subtitle'] = null;
          $block['content'] = null;
          $block['url'] = null;
          $block['variant'] = null;
          $block['meta'] = null;
        }

        if (($blockType?->slug ?? null) === 'application') {
          $definition = app(ApplicationRegistry::class)->ready(trim((string) ($block['application_handle'] ?? ($decodedSettings['application_handle'] ?? ''))));
          $applicationErrors = [];
          $applicationSettings = $definition
            ? app(ApplicationSettingsValidator::class)->normalize(
              $definition,
              $block['application_settings'] ?? ($decodedSettings['application_settings'] ?? []),
              'blocks.'.$index.'.application_settings',
              $applicationErrors,
            )
            : [];

          $block['settings'] = json_encode([
            'application_handle' => $definition?->handle,
            'application_settings' => $applicationSettings,
            'width' => $block['application_width'] ?? ($decodedSettings['width'] ?? 'content'),
            'loading' => $block['application_loading'] ?? ($decodedSettings['loading'] ?? 'lazy'),
            'aspect_ratio' => $block['application_aspect_ratio'] ?? ($decodedSettings['aspect_ratio'] ?? 'auto'),
            'min_height' => (int) ($block['application_min_height'] ?? ($decodedSettings['min_height'] ?? 0)),
            'show_loading_state' => (bool) ($block['application_show_loading_state'] ?? ($decodedSettings['show_loading_state'] ?? true)),
            'show_failure_state' => (bool) ($block['application_show_failure_state'] ?? ($decodedSettings['show_failure_state'] ?? false)),
          ], JSON_UNESCAPED_SLASHES);
          $block['title'] = null;
          $block['subtitle'] = null;
          $block['content'] = null;
          $block['url'] = null;
          $block['variant'] = null;
          $block['meta'] = null;
        }

        unset(
          $block['asset_id'],
          $block['gallery_asset_ids'],
          $block['gallery_media_ids'],
          $block['gallery_items'],
          $block['attachment_asset_id'],
          $block['attachment_media_id'],
          $block['page_list_scope'],
          $block['page_list_page_type'],
          $block['page_list_path_prefix'],
          $block['page_list_sort'],
          $block['page_list_limit'],
          $block['page_list_layout'],
          $block['page_list_columns'],
          $block['page_list_show_thumbnail'],
          $block['page_list_show_description'],
          $block['page_list_exclude_current'],
          $block['page_list_clickable_card'],
          $block['application_handle'],
          $block['application_settings'],
          $block['image_usage'],
          $block['image_viewer_enabled'],
          $block['image_viewer_group'],
          $block['application_width'],
          $block['application_loading'],
          $block['application_aspect_ratio'],
          $block['application_min_height'],
          $block['application_show_loading_state'],
          $block['application_show_failure_state'],
        );

        return $block;
      })
      ->values()
      ->all();

    unset($data['public_shell'], $data['path'], $data['column_sidebars'], $data['column_sidebars_submitted']);

    return $data;
  }

  public function after(): array
  {
    return [function (Validator $validator): void {
      $siteId = (int) $this->input('site_id');
      $page = $this->route('page');
      $page = $page instanceof Page ? $page->loadMissing('translations') : null;

      foreach ($this->input('blocks', []) as $index => $block) {
        $blockType = ! empty($block['block_type_id']) ? BlockType::query()->find((int) $block['block_type_id']) : null;

        if ($blockType?->slug !== 'application') {
          continue;
        }

        $handle = trim((string) ($block['application_handle'] ?? ''));
        $definition = app(ApplicationRegistry::class)->find($handle);

        if (! $definition) {
          $validator->errors()->add("blocks.{$index}.application_handle", __('webblocks-cms::admin-feedback.validation.application_select'));

          continue;
        }

        if (! $definition->isReady()) {
          $validator->errors()->add("blocks.{$index}.application_handle", __('webblocks-cms::admin-feedback.validation.application_not_ready'));

          continue;
        }

        $applicationErrors = [];
        app(ApplicationSettingsValidator::class)->normalize(
          $definition,
          $block['application_settings'] ?? [],
          "blocks.{$index}.application_settings",
          $applicationErrors,
        );

        foreach ($applicationErrors as $error) {
          $validator->errors()->add($error['path'], $error['message']);
        }
      }

      if (! $page || $siteId <= 0) {
        return;
      }

      if ($page->site_id !== $siteId) {
        $validator->errors()->add('site_id', __('webblocks-cms::admin-feedback.validation.page_edit_site_change'));

        return;
      }

      if ($page->site_id === $siteId) {
        return;
      }
    }];
  }
}
