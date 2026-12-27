<?php

namespace WebBlocks\Cms\Support\InternalContentApi;

use WebBlocks\Cms\Support\Blocks\CardMedia;
use WebBlocks\Cms\Support\Blocks\FeedbackControls;
use WebBlocks\Cms\Support\Blocks\MobileContentOrder;
use WebBlocks\Cms\Support\Media\GalleryLayout;
use WebBlocks\Cms\Support\Pages\PagePath;

/**
 * Stable PATCH field rules and deliberate exclusions shared by the authoring
 * schema. BlockSettingsSchema adds the remaining creation/admin presentation
 * rules; BlockSettingsValidator validates changed values before domain helpers.
 */
final class BlockSettingsPatchPolicy
{
  /**
   * Reason codes for a contract field that PATCH refuses.
   */
  public const CLOSED_DELIBERATE = 'deliberate';

  public const CLOSED_PENDING = 'pending';

  /**
   * Contract-declared settings fields that PATCH refuses, mapped to why.
   *
   * `deliberate` means the field must stay closed: writing it through an API
   * token changes where data is delivered or retained, which is an operator
   * decision rather than a content one.
   *
   * `pending` means the field is only refused because no sanitizer exists yet.
   * These are safe to open once each has a value rule; they are listed so the
   * gap stays visible and reviewable rather than being rediscovered from a 422.
   *
   * @var array<string, array<string, string>>
   */
  public const CLOSED = [
    'contact_form' => [
      'recipient_email' => self::CLOSED_DELIBERATE,
      'send_email_notification' => self::CLOSED_DELIBERATE,
      'store_submissions' => self::CLOSED_DELIBERATE,
      // Turning the consent requirement off through a token would remove a
      // legal notice from a live form, which is the operator's decision.
      'consent_required' => self::CLOSED_DELIBERATE,
    ],
    'comments' => [
      // Whether commenter names are shown publicly is a privacy decision about
      // other people's data, not a presentation one, so it stays with the admin.
      'show_author_name' => self::CLOSED_DELIBERATE,
    ],
    'rating' => [
      // The admin form hard-codes scale to 5 and offers no control. Opening it
      // here would let the API store a scale the admin cannot produce or show.
      'scale' => self::CLOSED_PENDING,
    ],
  ];

  /**
   * Value rules for the settings fields PATCH accepts, mapped from block type to
   * field to rule. This is the gate and the sanitizer at once: a field absent
   * here is refused, and a field present here is written only if its value
   * satisfies the rule, otherwise the request is rejected by BlockSettingsValidator.
   *
   * Rules mirror what the admin form already allows, because a value the admin
   * cannot produce is one no renderer reads.
   *
   *   ['enum', [...]]  one of the listed values, invalid values are rejected
   *   ['bool']         truthy/falsy, unparseable values are rejected
   *   ['text', max]    trimmed free text bounded by max, empty clears
   *   ['int', min, max] integer in range, invalid values are rejected
   *   ['menu_key']     one of the navigation menu keys
   *   ['anchor']       same-page anchor ID, admin's format
   *   ['viewer_group'] lowercase page-local Gallery Viewer group key
   *
   * icon_slug, icon_tone, icon_size, and badge_tone are deliberately absent: they are
   * handled by the normalizers InternalContentApiOperations already owns.
   *
   * @var array<string, array<string, array{0: string, 1?: mixed}>>
   */
  public const PATCHABLE = [
    'accordion' => ['single_open' => ['bool']],
    'video' => ['caption_tracks' => ['video_captions']],
    'application' => [
      'application_handle' => ['text', 64],
      'application_settings' => ['application_settings'],
      'width' => ['enum', ['content', 'wide', 'full']],
      'loading' => ['enum', ['lazy', 'eager']],
      'aspect_ratio' => ['enum', ['auto', '16/9', '4/3', '1/1']],
      'min_height' => ['int', 0, 2000],
      'show_loading_state' => ['bool'],
      'show_failure_state' => ['bool'],
    ],
    'alert' => ['variant' => ['enum', ['info', 'success', 'warning', 'danger']], 'visual_variant' => ['enum', ['soft']], 'icon' => ['enum', FeedbackControls::ALERT_ICONS]],
    'button_link' => ['visual_variant' => ['enum', FeedbackControls::APPEARANCES]],
    'breadcrumb' => [
      'home_label' => ['text', 255],
      'include_current' => ['bool'],
    ],
    'card' => [
      'card_media_legacy_copy' => ['bool'],
      'layout_name' => ['text', 255],
      'url' => ['text', 2048],
      'target' => ['enum', ['_self', '_blank']],
    ],
    'card_body' => ['layout_name' => ['text', 255]],
    'card_footer' => ['layout_name' => ['text', 255]],
    'card_header' => ['layout_name' => ['text', 255]],
    'cluster' => [
      'layout_name' => ['text', 255],
      'gap' => ['enum', ['none', 'xs', 'sm', 'md', 'lg']],
      'alignment' => ['enum', ['start', 'center', 'end', 'between']],
      'items_alignment' => ['enum', ['start', 'center', 'end', 'stretch']],
      'wrap' => ['enum', ['wrap', 'nowrap']],
      'width' => ['enum', ['auto', 'full']],
    ],
    'code' => ['language' => ['text', 255]],
    'comments' => [
      'data_scope' => ['enum', ['block', 'page']],
      'form_enabled' => ['bool'],
      'show_approved' => ['bool'],
      'sort_order' => ['enum', ['newest', 'oldest']],
    ],
    'contact_form' => ['privacy_notice_url' => ['web_url'], 'show_name' => ['bool'], 'show_subject' => ['bool']],
    'container' => [
      'layout_name' => ['text', 255],
      'width' => ['enum', ['sm', 'md', 'lg', 'xl', 'full']],
      'flow' => ['enum', ['none', 'stack']],
    ],
    'content_header' => ['alignment' => ['enum', ['left', 'center', 'right']]],
    'gallery' => [
      'gallery_vertical_alignment' => ['enum', GalleryLayout::VERTICAL_ALIGNMENTS],
    ],
    'grid' => [
      'mobile_order' => ['enum', MobileContentOrder::OPTIONS],
      'layout_name' => ['text', 255],
      'columns' => ['enum', ['2', '3', '4']],
      'ratio' => ['enum', ['equal', 'lead-left', 'lead-right']],
      'gap' => ['enum', ['3', '4', '6']],
      'alternate_media_text_sections' => ['bool'],
      'alternate_start' => ['enum', ['media_left', 'text_left']],
    ],
    'header' => [
      'alignment' => ['enum', ['left', 'center', 'right']],
      'anchor' => ['anchor'],
      'include_in_toc' => ['bool'],
    ],
    'toc' => ['toc_position' => ['enum', ['left', 'right']]],
    'hero' => [
      'mobile_order' => ['enum', MobileContentOrder::OPTIONS],
      'layout' => ['enum', ['left', 'centered', 'split', 'full-bleed']],
      'title_tag' => ['enum', ['h1', 'h2', 'h3']],
    ],
    'card_media' => [],
    'image' => [
      'image_usage' => ['enum', ['content', 'logo', 'decorative']],
      'viewer_enabled' => ['bool'],
      'viewer_group' => ['viewer_group'],
    ],
    'link-list' => [
      'row_layout' => ['enum', ['stacked']],
      'list_frame' => ['enum', ['cards']],
      'thumb_size' => ['enum', ['wide']],
    ],
    'navbar-brand' => ['logo_position' => ['enum', ['existing', 'left', 'center', 'right']], 'logo_width' => ['int', 32, 1600], 'logo_mobile_width' => ['int', 32, 600]],
    'navbar-navigation' => [
      'menu_key' => ['menu_key'],
      'active_indicator' => ['enum', ['underline', 'pill', 'dot', 'background', 'none']],
      'active_matching' => ['enum', ['path', 'section', 'current-page', 'exact', 'off']],
    ],
    'navigation-auto' => ['menu_key' => ['menu_key']],
    'page-list' => [
      'scope' => ['enum', ['page_type', 'path_prefix', 'subtree_of_current']],
      'page_type' => ['text', 255],
      'path_prefix' => ['text', 2048],
      'sort' => ['enum', ['published_desc', 'published_asc', 'title_asc', 'path_asc']],
      'limit' => ['int', 1, 48],
      'layout' => ['enum', ['cards', 'links']],
      'columns' => ['enum', ['2', '3', '4']],
      'show_thumbnail' => ['bool'],
      'show_description' => ['bool'],
      'exclude_current' => ['bool'],
      'clickable_card' => ['bool'],
    ],
    'plain_text' => ['alignment' => ['enum', ['left', 'center', 'right']]],
    'rating' => [
      'data_scope' => ['enum', ['block', 'page']],
      'allow_change' => ['bool'],
      'show_summary' => ['bool'],
    ],
    'search-form' => [
      'show_button' => ['bool'],
      'path_prefix' => ['pattern', PagePath::SECTION_PREFIX_PATTERN],
    ],
    'section' => [
      'layout_name' => ['text', 255],
      'spacing' => ['enum', ['sm', 'lg']],
      'flow' => ['enum', ['normal', 'offset-up', 'overlap-previous']],
    ],
    'split' => [
      'mobile_order' => ['enum', MobileContentOrder::OPTIONS],
      'layout_name' => ['text', 255],
      'gap' => ['enum', ['0', '1', '2', '3', '4', '6', '8']],
      'items_alignment' => ['enum', ['start', 'center', 'end', 'stretch']],
      'width' => ['enum', ['auto', 'full']],
      'responsive' => ['enum', ['stack', 'preserve']],
    ],
    'stack' => [
      'layout_name' => ['text', 255],
      'spacing' => ['enum', ['1', '2', '3', '4', '6', '8']],
    ],
    'sidebar-footer' => ['variant' => ['enum', ['info', 'success', 'warning', 'danger']]],
    'sidebar-nav-group' => [
      'layout_name' => ['text', 255],
      'icon' => ['text', 255],
      'initially_open' => ['bool'],
    ],
    'sidebar-nav-item' => [
      'icon' => ['text', 255],
      'active_mode' => ['enum', ['exact', 'path', 'current-page', 'manual']],
      'manual_active' => ['bool'],
    ],
    'sidebar-navigation' => [
      'layout_name' => ['text', 255],
      'menu_key' => ['menu_key'],
      'show_icons' => ['bool'],
      'active_matching' => ['enum', ['path', 'current-page', 'exact']],
    ],
    'slide' => ['layout_name' => ['text', 255]],
    'slider' => ['layout_name' => ['text', 255]],
    'sticky-navbar' => [
      'layout_name' => ['text', 255],
      'sticky_mode' => ['enum', ['sticky', 'fixed', 'static']],
    ],
  ];

  /**
   * @return array<string, string>
   */
  public static function closedFor(string $type): array
  {
    return self::CLOSED[$type] ?? [];
  }

  public static function isClosed(string $type, string $field): bool
  {
    return array_key_exists($field, self::closedFor($type));
  }

  /**
   * @return array<string, array{0: string, 1?: mixed}>
   */
  public static function rulesFor(string $type): array
  {
    return $type === 'card_media' ? CardMedia::rules() : (self::PATCHABLE[$type] ?? []);
  }
}
