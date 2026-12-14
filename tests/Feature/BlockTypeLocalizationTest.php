<?php

namespace WebBlocks\Cms\Tests\Feature;

use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Models\BlockType;
use WebBlocks\Cms\Support\Blocks\BlockAdminSummary;
use WebBlocks\Cms\Support\Blocks\CoreBlockTypeCatalogSyncer;
use WebBlocks\Cms\Support\InternalContentApi\InternalContentApiPresenter;
use WebBlocks\Cms\Support\Translations\AdminLocaleResolver;
use WebBlocks\Cms\Support\Translations\CmsTranslator;
use WebBlocks\Cms\Tests\TestCase;

class BlockTypeLocalizationTest extends TestCase
{
  public function test_every_core_type_has_a_name_in_every_packaged_language(): void
  {
    foreach (AdminLocaleResolver::SUPPORTED_LOCALES as $locale) {
      $names = require dirname(__DIR__, 2).'/resources/lang/'.$locale.'/block-types.php';
      foreach (app(CoreBlockTypeCatalogSyncer::class)->definitions() as $definition) {
        $type = new BlockType($definition);
        $this->assertNotEmpty($names[$type->slug], $locale.': '.$type->slug);
        $this->assertSame($names[$type->slug], $type->displayName($locale));
        $this->assertSame($definition['name'], $type->name);
        $this->assertSame($definition['slug'], $type->slug);
      }
    }
  }

  public function test_admin_labels_follow_the_panel_locale_independently_of_content_and_framework_locale(): void
  {
    $this->app->setLocale('en');
    $this->app['config']->set('app.locale', 'de');
    $type = new BlockType(['slug' => 'section', 'name' => 'Section']);
    $block = new Block(['type' => 'section']);
    $block->setAttribute('resolved_locale_code', 'en');
    $block->setRelation('blockType', $type);
    $block->setRelation('children', collect());

    $this->assertSame('Abschnitt', $block->adminTypeName());
    $this->assertSame('Abschnitt', $block->editorLabel());
    $this->assertSame('Abschnitt', app(BlockAdminSummary::class)->label($block));
    $this->assertSame('Section', $block->typeName(), 'Public and protocol names remain canonical.');
    $this->assertSame('section', $block->typeSlug());
    $this->assertSame('Section', app(InternalContentApiPresenter::class)->blockType($type)['name']);
    $this->assertSame('Bölüm', $block->adminTypeName('tr'));
    $this->assertSame('Abschnitt', $block->adminTypeName('de-at'));
  }

  public function test_unknown_types_and_renamed_core_rows_keep_their_authored_names(): void
  {
    foreach ([
      ['slug' => 'custom-hero', 'name' => 'Our campaign'],
      ['slug' => 'section', 'name' => 'Editorial region'],
      ['slug' => 'plugin-promo', 'name' => 'Plugin promotion'],
    ] as $attributes) {
      $type = new BlockType($attributes);
      $this->assertSame($attributes['name'], $type->displayName('de'));
    }

    $block = new Block(['type' => 'legacy-widget']);
    $block->setRelation('blockType', null);
    $this->assertSame('Legacy Widget', $block->adminTypeName('de'));
  }

  public function test_native_pack_names_use_the_normal_translator_and_fallback(): void
  {
    $type = new BlockType(['slug' => 'image', 'name' => 'Image']);
    $this->app['translator']->addLines(['block-types.image' => 'Изображение'], 'ru', 'webblocks-cms');

    $this->assertSame('Изображение', $type->displayName('ru'));
    $this->assertSame('Image', $type->displayName('zz'));
    $this->assertSame('Bild', app(CmsTranslator::class)->get('block-types.image', 'de'));
  }
}
