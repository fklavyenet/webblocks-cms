<?php

namespace WebBlocks\Cms\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WebBlocks\Cms\Models\BlockType;
use WebBlocks\Cms\Support\Blocks\BlockPreviewScenes;
use WebBlocks\Cms\Support\Blocks\BlockTypePreviews;
use WebBlocks\Cms\Support\Blocks\CoreBlockTypeCatalogSyncer;
use WebBlocks\Cms\Tests\Support\BrowserFixtureServer;

class BlockTypePreviewsTest extends TestCase
{
  public function test_every_core_type_has_a_distinct_bounded_scene_with_a_cache_version(): void
  {
    $catalog = new CoreBlockTypeCatalogSyncer;
    $previews = new BlockTypePreviews($catalog);
    $frames = [];
    $sheets = [];
    $css = file_get_contents(dirname(__DIR__, 2).'/public/cms/css/admin.css');

    $this->assertEqualsCanonicalizing(array_values(array_diff($catalog->slugs(), ['accordion', 'accordion-item'])), array_keys(BlockPreviewScenes::FRAMES));
    foreach ($catalog->definitions() as $definition) {
      $type = new BlockType($definition);
      if (in_array($type->slug, ['accordion', 'accordion-item'], true)) {
        $this->assertSame('webblocks-cms::admin.blocks.partials.accordion-preview', $previews->nativeView($type));
        $this->assertSame($type->slug, $previews->key($type));

        continue;
      }
      [$board, $key, $x, $y, $width, $height] = BlockPreviewScenes::FRAMES[$type->slug];
      $url = $previews->url($type);
      $this->assertSame($key, $previews->key($type));
      $this->assertStringContainsString('[data-block-preview="'.$key.'"]', $css);
      $this->assertStringContainsString('--wb-block-preview-ratio: '.$width.' / '.$height, $css);
      $this->assertGreaterThanOrEqual(0, $x);
      $this->assertGreaterThanOrEqual(0, $y);
      $this->assertGreaterThan(0, $width);
      $this->assertGreaterThan(0, $height);
      $this->assertLessThanOrEqual(1448, $x + $width);
      $this->assertLessThanOrEqual(1086, $y + $height);
      $this->assertStringStartsWith('/cms/block-previews/scenes/'.$board.'.webp?v=', $url);
      $path = dirname(__DIR__, 2).'/public'.parse_url($url, PHP_URL_PATH);
      $this->assertFileExists($path);
      $this->assertLessThan(260000, filesize($path));
      $size = getimagesize($path);
      $this->assertSame([1448, 1086, IMAGETYPE_WEBP], array_slice($size, 0, 3));
      $this->assertStringEndsWith('?v='.substr(hash_file('sha256', $path), 0, 12), $url);
      $frames[] = implode(':', [$board, $x, $y, $width, $height]);
      $sheets[$board] = filesize($path);
    }
    $this->assertCount(65, array_unique($frames));
    $this->assertCount(17, $sheets);
    $this->assertLessThan(4000000, array_sum($sheets));
  }

  public function test_custom_and_plugin_types_use_only_bundled_category_fallbacks(): void
  {
    $previews = new BlockTypePreviews(new CoreBlockTypeCatalogSyncer);
    foreach (['layout' => 'container', 'content' => 'plain-text', 'navigation' => 'navbar-navigation', 'system' => 'application', 'advanced' => 'html', 'form' => 'contact-form', '../../secret' => 'plain-text', 'https://example.test' => 'plain-text'] as $category => $key) {
      $type = new BlockType(['slug' => 'synthetic-plugin::custom-block', 'category' => $category]);
      $this->assertSame($key, $previews->key($type));
      $this->assertStringStartsWith('/cms/block-previews/scenes/', $previews->url($type));
    }
    $type = new BlockType(['slug' => '../../outside', 'category' => 'layout', 'is_system' => true]);
    $this->assertSame('application', $previews->key($type));
  }

  public function test_the_browser_fixture_serves_only_bundled_webp_scenes(): void
  {
    $path = '/cms/block-previews/scenes/01-basics.webp';
    $response = BrowserFixtureServer::response('system-picker', 'GET', $path);
    $this->assertSame(200, $response->getStatusCode());
    $this->assertSame('image/webp', $response->headers->get('Content-Type'));
    foreach (['/cms/block-previews/scenes/missing.webp', '/cms/block-previews/scenes/../../composer.json', $path.'/extra'] as $missing) {
      $this->assertSame(404, BrowserFixtureServer::response('system-picker', 'GET', $missing)->getStatusCode());
    }
    $this->assertSame(405, BrowserFixtureServer::response('system-picker', 'POST', $path)->getStatusCode());
  }
}
