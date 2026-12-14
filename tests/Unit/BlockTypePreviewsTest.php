<?php

namespace WebBlocks\Cms\Tests\Unit;

use DOMDocument;
use DOMXPath;
use PHPUnit\Framework\TestCase;
use WebBlocks\Cms\Models\BlockType;
use WebBlocks\Cms\Support\Blocks\BlockTypePreviews;
use WebBlocks\Cms\Support\Blocks\CoreBlockTypeCatalogSyncer;
use WebBlocks\Cms\Tests\Support\BrowserFixtureServer;

class BlockTypePreviewsTest extends TestCase
{
  public function test_every_core_type_has_a_distinct_text_free_theme_inheriting_svg(): void
  {
    $catalog = new CoreBlockTypeCatalogSyncer;
    $previews = new BlockTypePreviews($catalog);
    $hashes = [];

    foreach ($catalog->definitions() as $definition) {
      $url = $previews->url(new BlockType($definition));
      $name = str_replace('_', '-', $definition['slug']);
      $this->assertStringStartsWith('/cms/block-previews/'.$name.'.svg?v=', $url);
      $this->assertStringEndsWith('#preview', $url);
      $hashes[] = $this->assertSafePreview($url);
    }

    $this->assertSame(count($hashes), count(array_unique($hashes)), 'Core types must have individually authored diagrams.');
  }

  public function test_custom_and_plugin_types_use_only_bundled_category_fallbacks(): void
  {
    $previews = new BlockTypePreviews(new CoreBlockTypeCatalogSyncer);

    foreach (['layout', 'content', 'navigation', 'system', 'advanced', 'form', '../../secret', 'https://example.test'] as $category) {
      $type = new BlockType(['slug' => 'synthetic-plugin::custom-block', 'category' => $category]);
      $url = $previews->url($type);
      $expected = in_array($category, ['layout', 'content', 'navigation', 'system', 'advanced', 'form'], true) ? $category : 'content';
      $this->assertStringStartsWith('/cms/block-previews/fallback-'.$expected.'.svg?', $url);
      $this->assertSafePreview($url);
    }

    $type = new BlockType(['slug' => '../../outside', 'category' => 'layout', 'is_system' => true]);
    $this->assertStringContainsString('/fallback-system.svg?', $previews->url($type));
  }

  public function test_the_browser_fixture_serves_svg_references_on_the_same_origin(): void
  {
    $response = BrowserFixtureServer::response('system-picker', 'GET', '/cms/block-previews/image.svg');
    $this->assertSame(200, $response->getStatusCode());
    $this->assertSame('image/svg+xml', $response->headers->get('Content-Type'));
    foreach (['/cms/block-previews/missing.svg', '/cms/block-previews/../../composer.json', '/cms/block-previews/image.svg/extra'] as $path) {
      $this->assertSame(404, BrowserFixtureServer::response('system-picker', 'GET', $path)->getStatusCode());
    }
    $this->assertSame(405, BrowserFixtureServer::response('system-picker', 'POST', '/cms/block-previews/image.svg')->getStatusCode());
  }

  private function assertSafePreview(string $url): string
  {
    $path = dirname(__DIR__, 2).'/public'.parse_url($url, PHP_URL_PATH);
    $this->assertFileExists($path);
    $this->assertLessThan(6000, filesize($path));
    $xml = file_get_contents($path);
    $document = new DOMDocument;
    $this->assertTrue($document->loadXML($xml, LIBXML_NONET));
    $xpath = new DOMXPath($document);
    $xpath->registerNamespace('svg', 'http://www.w3.org/2000/svg');
    $this->assertSame('0 0 240 120', $document->documentElement->getAttribute('viewBox'));
    $this->assertSame(1, $xpath->query('//svg:g[@id="preview" and @stroke="currentColor"]')->length);
    $this->assertSame(0, $xpath->query('//svg:script | //svg:style | //svg:image | //svg:foreignObject | //svg:text | //@href | //@style')->length);
    $this->assertDoesNotMatchRegularExpression('/\bon[a-z]+\s*=/i', $xml);
    $hash = hash('sha256', $xml);
    $this->assertStringContainsString('?v='.substr($hash, 0, 12).'#preview', $url);

    return $hash;
  }
}
