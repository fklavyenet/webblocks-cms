<?php

namespace WebBlocks\Cms\Tests\Feature;

use DOMDocument;
use DOMXPath;
use Mockery;
use WebBlocks\Cms\Support\Translations\AdminLocaleResolver;
use WebBlocks\Cms\Support\Translations\CmsTranslator;
use WebBlocks\Cms\Tests\TestCase;

class AdminScriptTranslationsTest extends TestCase
{
  protected function setUp(): void
  {
    parent::setUp();
    $this->app->usePublicPath(dirname(__DIR__, 2).'/public');
  }

  public function test_script_labels_follow_the_active_panel_locale_and_stay_scoped_to_the_module(): void
  {
    foreach (AdminLocaleResolver::SUPPORTED_LOCALES as $locale) {
      $resolver = Mockery::mock(AdminLocaleResolver::class);
      $resolver->shouldReceive('locale')->andReturn($locale);
      $this->app->instance(AdminLocaleResolver::class, $resolver);
      $catalogue = require dirname(__DIR__, 2).'/resources/lang/'.$locale.'/admin.php';

      foreach ([
        'asset-picker' => ['selected_asset', 'heading_text'],
        'inline-block-builder' => ['heading_text', 'selected_asset'],
        'builder-items' => ['new_item', 'selected_asset'],
        'gallery-items' => ['no_caption', 'heading_text'],
        'slot-block-tree' => ['collapse_children', 'selected_asset'],
      ] as $module => [$present, $absent]) {
        $xpath = $this->scriptXPath($module);
        $attribute = 'data-wb-i18n-'.str_replace('_', '-', $present);
        $this->assertSame($catalogue['javascript'][$present], $xpath->evaluate('string(//script/@'.$attribute.')'), $locale.': '.$module);
        $this->assertSame(0.0, $xpath->evaluate('count(//script/@data-wb-i18n-'.str_replace('_', '-', $absent).')'));
      }
    }
    $this->assertSame(0.0, $this->scriptXPath('table-editor')->evaluate('count(//script/@*[starts-with(name(), "data-wb-i18n-")])'));
  }

  public function test_translated_labels_are_escaped_as_attribute_values(): void
  {
    $resolver = Mockery::mock(AdminLocaleResolver::class);
    $resolver->shouldReceive('locale')->andReturn('en');
    $this->app->instance(AdminLocaleResolver::class, $resolver);
    $text = 'Select "image" & <asset> </script><img src=x onerror="invalid">';
    $translator = Mockery::mock(CmsTranslator::class);
    $translator->shouldReceive('admin')->andReturn($text);
    $this->app->instance(CmsTranslator::class, $translator);

    $xpath = $this->scriptXPath('asset-picker');
    $this->assertSame($text, $xpath->evaluate('string(//script/@data-wb-i18n-selected-asset)'));
    $this->assertSame(1.0, $xpath->evaluate('count(//script)'));
    $this->assertSame(0.0, $xpath->evaluate('count(//img)'));
  }

  private function scriptXPath(string $module): DOMXPath
  {
    $html = view('webblocks-cms::admin.partials.admin-script', ['path' => 'cms/js/admin/'.$module.'.js'])->render();
    $dom = new DOMDocument;
    @$dom->loadHTML('<meta charset="utf-8">'.$html, LIBXML_NONET);

    return new DOMXPath($dom);
  }
}
