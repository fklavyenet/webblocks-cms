<?php

namespace WebBlocks\Cms\Tests\Feature;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;
use WebBlocks\Cms\Actions\Sites\SaveSiteBlockStyles;
use WebBlocks\Cms\Http\Middleware\EnsureInstalled;
use WebBlocks\Cms\Models\BlockType;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Support\Appearance\AppearanceSchema;
use WebBlocks\Cms\Support\Appearance\BlockStyleCatalog;
use WebBlocks\Cms\Support\Appearance\BlockStylePreviewBuilder;
use WebBlocks\Cms\Support\Appearance\BlockStyles;
use WebBlocks\Cms\Support\Appearance\SiteAppearanceStylesheet;
use WebBlocks\Cms\Support\Blocks\CoreBlockTypeCatalogSyncer;
use WebBlocks\Cms\Support\PublicRendering\RequestMemo;
use WebBlocks\Cms\Support\Theme\BrandPaletteRenderer;
use WebBlocks\Cms\Tests\TestCase;

class AppearanceStylesheetTest extends TestCase
{
  private string $originalStorage;

  protected string $scratch;

  protected function setUp(): void
  {
    parent::setUp();
    $this->originalStorage = storage_path();
    $this->scratch = sys_get_temp_dir().'/cms-appearance-css-'.bin2hex(random_bytes(6));
    $this->app->useStoragePath($this->scratch);
    $this->withoutMiddleware(EnsureInstalled::class);
    Locale::query()->firstOrCreate(['code' => 'en'], ['name' => 'English', 'is_enabled' => true, 'is_default' => true]);
    app(CoreBlockTypeCatalogSyncer::class)->sync();
    AppearanceSchema::ensure();
  }

  protected function tearDown(): void
  {
    $this->app->useStoragePath($this->originalStorage);
    File::deleteDirectory($this->scratch);
    parent::tearDown();
  }

  protected function defineEnvironment($app): void
  {
    parent::defineEnvironment($app);
    $app['config']->set('webblocks-cms.routes.public', true);
  }

  protected function defineDatabaseMigrations(): void
  {
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
  }

  public function test_saved_css_is_site_scoped_immutable_cacheable_and_repaired_after_loss(): void
  {
    $site = Site::query()->create(['name' => 'Studio', 'handle' => 'studio', 'brand_accent' => '#123456']);
    $other = Site::query()->create(['name' => 'Other', 'handle' => 'other']);
    $files = app(SiteAppearanceStylesheet::class);
    $css = app(BrandPaletteRenderer::class)->render($site);
    $url = $files->url($site, $css);
    $hash = hash('sha256', $css);
    $this->get($url)->assertOk()->assertHeader('Content-Type', 'text/css; charset=UTF-8')
      ->assertHeader('Cache-Control', 'immutable, max-age=31536000, public')->assertHeader('X-Content-Type-Options', 'nosniff')->assertContent($css);
    $this->get($url, ['If-None-Match' => '"'.$hash.'"'])->assertStatus(304);
    $this->get(str_replace('/'.$site->id.'/', '/'.$other->id.'/', $url))->assertNotFound();
    $this->get(str_replace($hash, str_repeat('0', 64), $url))->assertNotFound();
    $site->brand_accent = '#abcdef';
    $nextCss = app(BrandPaletteRenderer::class)->render($site);
    $next = $files->url($site, $nextCss);
    $this->assertNotSame($url, $next);
    $this->get($url)->assertOk()->assertContent($css);
    $this->get($next)->assertOk()->assertContent($nextCss);
    File::put($this->scratch.'/app/cms/appearance/'.$site->id.'/'.$hash.'/appearance.css', 'damaged');
    $this->get($url)->assertNotFound();
    $this->assertSame($url, $files->url($site, $css));
    $this->get($url)->assertOk()->assertContent($css);
    File::deleteDirectory($this->scratch.'/app/cms/appearance');
    $this->assertSame($next, $files->url($site, $nextCss));
    $this->get($next)->assertOk()->assertContent($nextCss);
    $this->assertNull($files->url($other, ''));
  }

  public function test_private_previews_never_publish_candidate_css_or_change_live_assets(): void
  {
    $site = Site::query()->create(['name' => 'Preview', 'handle' => 'preview', 'brand_text' => '#123456']);
    $type = BlockType::query()->where('slug', 'content_header')->firstOrFail();
    $styles = app(BlockStyles::class);
    $field = app(BlockStyleCatalog::class)->fields($type->id)->first(fn ($r) => $r->property_key === 'title.text' && $r->mode === 'all' && $r->state === 'normal');
    $this->assertNotNull($field);
    app(SaveSiteBlockStyles::class)->execute($site, $type, [$field->context_id => '#b8390f'], 0, $styles->dependencies($site), null);
    $html = $this->publicHtml($site);
    $this->assertStringNotContainsString('<style id="wb-public-', $html);
    preg_match('/href="([^"]+)" data-wb-appearance-stylesheet/', $html, $match);
    $url = html_entity_decode($match[1]);
    $css = $this->get($url)->assertOk()->getContent();
    $this->assertStringContainsString('--wb-public-text:#123456;', $css);
    $this->assertStringContainsString('[data-wb-style="content_header.title"]{color:#b8390f;}', $css);
    $before = count(File::allFiles($this->scratch.'/app/cms/appearance'));
    $candidate = [$field->context_id => $styles->typed($site, $field, '#00ff00')];
    $preview = app(BlockStylePreviewBuilder::class)->render($site, $type, $candidate, 'light', 'default');
    preg_match('/href="data:text\/css;base64,([^"]+)"/', $preview, $encoded);
    $privateCss = base64_decode($encoded[1], true);
    $this->assertStringContainsString('color:#00ff00;', $privateCss);
    $this->assertStringNotContainsString('<style', $preview);
    $this->assertSame($before, count(File::allFiles($this->scratch.'/app/cms/appearance')));
    $this->get($url)->assertOk()->assertContent($css);
    $this->assertDatabaseHas('wbcms_site_style_values', ['site_id' => $site->id, 'context_id' => $field->context_id, 'colour_value' => '#b8390f']);
    $this->assertDatabaseCount('wbcms_site_style_events', 1);
    $this->assertDatabaseCount('wbcms_blocks', 0);
    $candidateSite = clone $site;
    $candidateSite->brand_text = '#ff00ff';
    $themePreview = view('webblocks-cms::layouts.public', ['site' => $candidateSite, 'title' => 'Preview',
      'themePreview' => ['theme' => null, 'mode' => 'dark']])->render();
    preg_match('/href="data:text\/css;base64,([^"]+)"/', $themePreview, $themeCss);
    $this->assertStringContainsString('--wb-public-text:#ff00ff;', base64_decode($themeCss[1], true));
    $this->assertSame($before, count(File::allFiles($this->scratch.'/app/cms/appearance')));
    $this->get($url)->assertOk()->assertContent($css);
    app(SaveSiteBlockStyles::class)->execute($site, $type, [$field->context_id => '#00ff00'], 1, $styles->dependencies($site), null);
    preg_match('/href="([^"]+)" data-wb-appearance-stylesheet/', $this->publicHtml($site), $saved);
    $nextUrl = html_entity_decode($saved[1]);
    $this->assertNotSame($url, $nextUrl);
    $this->get($nextUrl)->assertOk()->assertSee('color:#00ff00;', false);
    $this->get($url)->assertOk()->assertContent($css);
    app(SaveSiteBlockStyles::class)->execute($site, $type, [$field->context_id => null], 2, $styles->dependencies($site), null);
    preg_match('/href="([^"]+)" data-wb-appearance-stylesheet/', $this->publicHtml($site), $reset);
    $this->get(html_entity_decode($reset[1]))->assertOk()->assertDontSee('content_header.title', false);
  }

  protected function publicHtml(Site $site): string
  {
    return view('webblocks-cms::layouts.public', ['site' => $site, 'title' => 'Sample'])->render();
  }

  public function test_native_title_properties_share_a_rule_without_losing_context_or_explicit_guards(): void
  {
    $site = Site::query()->create(['name' => 'Grouped', 'handle' => 'grouped']);
    $type = BlockType::query()->where('slug', 'content_header')->firstOrFail();
    $catalog = app(BlockStyleCatalog::class);
    $styles = app(BlockStyles::class);
    $values = [];
    foreach (['all' => ['title.text' => '#4cdc83', 'title.font' => 'ui-monospace, SFMono-Regular, Menlo, monospace', 'title.font_size' => '36'], 'dark' => ['title.text' => '#ffffff', 'title.font_size' => '42']] as $mode => $settings) {
      foreach ($settings as $key => $value) {
        $field = $catalog->fields($type->id)->first(fn ($f) => $f->property_key === $key && $f->mode === $mode && $f->state === 'normal');
        $values[$field->context_id] = $value;
      }
    }
    $alignment = $catalog->fields($type->id)->first(fn ($f) => $f->property_key === 'title.alignment' && $f->mode === 'all' && $f->state === 'normal');
    $values[$alignment->context_id] = 'end';
    app(SaveSiteBlockStyles::class)->execute($site, $type, $values, 0, $styles->dependencies($site), null);
    $css = $styles->css($site);
    $this->assertStringContainsString('[data-wb-style="content_header.title"]{color:#4cdc83;font-family:ui-monospace, SFMono-Regular, Menlo, monospace;font-size:36px;}', $css);
    $this->assertStringContainsString(':where(html[data-mode="dark"]) .wb-public-body [data-wb-style="content_header.title"]{color:#ffffff;font-size:42px;}', $css);
    $this->assertStringContainsString('@media(prefers-color-scheme:dark){:where(html[data-mode="auto"]) .wb-public-body [data-wb-style="content_header.title"]{color:#ffffff;font-size:42px;}}', $css);
    $this->assertStringContainsString(':not([data-wb-style-explicit~="alignment"]){text-align:end;}', $css);
    $block = app(BlockStylePreviewBuilder::class)->block($site, $type);
    $block->sampleSettings['alignment'] = 'center';
    $this->assertContains('alignment', explode(' ', $block->publicStyleAttributeMap('title')['data-wb-style-explicit']));

    $custom = $this->scratch.'/views/pages/partials/blocks';
    File::ensureDirectoryExists($custom);
    File::put($custom.'/content_header.blade.php', '<h1>Custom renderer</h1>');
    View::prependNamespace('webblocks-cms', $this->scratch.'/views');
    View::getFinder()->flush();
    app(RequestMemo::class)->clear();
    $customCss = $styles->css($site);
    $this->assertStringContainsString(':not([data-wb-style-explicit~="text"]){color:#4cdc83;}', $customCss);
    $this->assertStringContainsString(':not([data-wb-style-explicit~="font_size"]){font-size:36px;}', $customCss);
  }
}
