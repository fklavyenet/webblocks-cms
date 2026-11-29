<?php

namespace WebBlocks\Cms\Support\Translations;

final class AdminScriptTranslations
{
  /** @return list<string> */
  public static function keys(string $path): array
  {
    return match ($path) {
      'cms/js/admin/inline-block-builder.js' => [
        'new_block', 'block', 'block_type', 'inline_block_editor', 'slot_type_id',
        'status', 'kind', 'system_block', 'content_block', 'no_blocks_yet',
        'add_first_block', 'heading_text', 'heading_level', 'section_title',
        'section_variant', 'section_intro', 'cta_title', 'tone', 'cta_content',
        'content', 'button_label', 'download_label', 'document_asset_id',
        'published', 'draft',
      ],
      'cms/js/admin/slot-block-tree.js' => ['collapse_children', 'expand_children'],
      'cms/js/admin/builder-items.js' => [
        'no_items_yet', 'add_first_item', 'new_item', 'collapse_item', 'expand_item',
      ],
      'cms/js/admin/asset-picker.js' => [
        'selected', 'select', 'selected_asset', 'choose_file_before_upload', 'select_file_to_upload',
      ],
      'cms/js/admin/gallery-items.js' => [
        'no_overlay_title', 'no_alt_text', 'no_caption', 'selected_image', 'item', 'items',
      ],
      default => [],
    };
  }
}
