<?php

namespace WebBlocks\Cms\Support\Blocks;

use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Support\Contact\ContactFormFields;
use WebBlocks\Cms\Support\Plugins\PluginBlockCatalog;

class BlockTranslationRegistry
{
  /**
   * The family a plugin-declared block belongs to.
   *
   * Core families are tables of columns, because core knows every field before the
   * migration is written. A plugin's block is declared at install time by a package
   * core has never seen, so it gets one family backed by rows instead — the fields
   * are data, and which fields exist is the plugin's answer rather than this file's.
   */
  public const PLUGIN_FAMILY = 'plugin';

  public const IMAGE_BLOCK_FIELDS = ['caption' => 'title', 'alt_text' => 'subtitle'];

  public const TEXT_FIELDS = ['title', 'eyebrow', 'subtitle', 'content', 'meta'];

  public const CONTACT_FORM_FALLBACK_FIELDS = ['submit_label', 'success_message'];

  public const CONTACT_FORM_NOTICE_FIELD = 'consent_label';

  public const CONTACT_FORM_COPY_FIELDS = [...self::CONTACT_FORM_FALLBACK_FIELDS, self::CONTACT_FORM_NOTICE_FIELD, ...ContactFormFields::LABELS];

  private const CORE_FAMILY_FIELDS = [
    'text' => self::TEXT_FIELDS,
    'button' => ['title'],
    'image' => self::IMAGE_BLOCK_FIELDS,
    'contact_form' => ['title', 'content', ...self::CONTACT_FORM_COPY_FIELDS],
  ];

  public static function validTocTitle(mixed $title): bool
  {
    return $title === null || $title === false || (is_string($title) && mb_strlen($title) <= 255);
  }

  public function familyFor(Block|string|null $block): ?string
  {
    $slug = $block instanceof Block ? $block->typeSlug() : $block;

    if ($slug !== null && $this->pluginFieldsFor($slug) !== []) {
      return self::PLUGIN_FAMILY;
    }

    return match ($slug) {
      'accordion', 'accordion-item' => 'text',
      'header', 'plain_text', 'rich-text', 'code', 'table', 'quote', 'html', 'content_header', 'hero', 'columns', 'column_item', 'feature-grid', 'feature-item', 'button_link', 'stat-card', 'gallery', 'download', 'file', 'external-content', 'video', 'audio', 'alert', 'cta', 'link-list', 'link-list-item', 'navbar-brand', 'sidebar-brand', 'sidebar-navigation', 'sidebar-nav-item', 'sidebar-nav-group', 'sidebar-footer', 'search-form', 'rating', 'toc' => 'text',
      'button' => 'button',
      'image', 'card_media' => 'image',
      'contact_form' => 'contact_form',
      default => null,
    };
  }

  public function supportedTypes(): array
  {
    return [
      'accordion',
      'accordion-item',
      'header',
      'plain_text',
      'rich-text',
      'code',
      'table',
      'quote',
      'html',
      'content_header',
      'hero',
      'columns',
      'column_item',
      'feature-grid',
      'feature-item',
      'button_link',
      'stat-card',
      'gallery',
      'download',
      'file',
      'external-content',
      'video',
      'audio',
      'alert',
      'cta',
      'link-list',
      'link-list-item',
      'sidebar-brand',
      'sidebar-navigation',
      'sidebar-nav-item',
      'sidebar-nav-group',
      'sidebar-footer',
      'search-form',
      'navbar-brand',
      'rating',
      'toc',
      'button',
      'image',
      'card_media',
      'contact_form',
    ];
  }

  public function isTranslatable(Block|string|null $block): bool
  {
    return $this->familyFor($block) !== null || $this->supportsImageTranslations($block);
  }

  /**
   * The translated field names for one block, whichever family it belongs to.
   *
   * `translatedFieldMap()` answers per family, which is enough while every family is
   * a fixed set. The plugin family is not: two plugin blocks in the same family have
   * different fields, so anything that needs the actual list has to ask about the
   * block rather than about the family.
   *
   * @return list<string>
   */
  public function translatedFieldsFor(Block|string|null $block): array
  {
    $slug = $block instanceof Block ? $block->typeSlug() : $block;
    if ($slug === 'toc') {
      return ['title'];
    }

    if (in_array($slug, ['accordion', 'accordion-item'], true)) {
      return $slug === 'accordion' ? ['title', 'content'] : ['title'];
    }

    $family = $this->familyFor($block);

    if ($family === null) {
      return [];
    }

    if ($family !== self::PLUGIN_FAMILY) {
      return $this->translatedFieldMap($family);
    }

    return $this->pluginFieldsFor($slug);
  }

  /**
   * What a plugin declared as translatable for this catalog slug.
   *
   * Only enabled plugins answer. A disabled plugin contributes nothing anywhere else
   * either, and a block whose plugin is off must not start reporting a family whose
   * storage nothing will read.
   *
   * @return list<string>
   */
  public function pluginFieldsFor(?string $slug): array
  {
    if ($slug === null || $slug === '') {
      return [];
    }

    $catalog = app(PluginBlockCatalog::class);

    if (! $catalog->isPluginCatalogSlug($slug)) {
      return [];
    }

    return $catalog->enabledDefinitionForCatalogSlug($slug)?->translatedFieldNames() ?? [];
  }

  public function supportsTextTranslations(Block|string|null $block): bool
  {
    return $this->familyFor($block) === 'text';
  }

  public function supportsImageTranslations(Block|string|null $block): bool
  {
    $slug = $block instanceof Block ? $block->typeSlug() : $block;

    return in_array($slug, ['image', 'card_media'], true);
  }

  public function translatedFieldMap(string $family): array
  {
    return $family === 'image' ? array_keys(self::IMAGE_BLOCK_FIELDS) : (self::CORE_FAMILY_FIELDS[$family] ?? []);
  }

  public static function coreFamilies(): array
  {
    return array_keys(self::CORE_FAMILY_FIELDS);
  }

  public static function coreFields(): array
  {
    $families = self::CORE_FAMILY_FIELDS;
    $families['image'] = array_keys(self::IMAGE_BLOCK_FIELDS);

    return array_values(array_unique(array_merge(...array_values($families))));
  }

  public function blockFieldsForFamily(string $family): array
  {
    if ($family === 'image') {
      return self::IMAGE_BLOCK_FIELDS + array_combine(self::IMAGE_BLOCK_FIELDS, self::IMAGE_BLOCK_FIELDS);
    }

    $fields = $this->translatedFieldMap($family);

    return array_combine($fields, $fields);
  }
}
