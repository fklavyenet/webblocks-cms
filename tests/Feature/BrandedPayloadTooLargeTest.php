<?php

namespace WebBlocks\Cms\Tests\Feature;

use Illuminate\Support\Facades\File;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Tests\TestCase;

class BrandedPayloadTooLargeTest extends TestCase
{
  protected function defineDatabaseMigrations(): void
  {
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
  }

  protected function defineEnvironment($app): void
  {
    parent::defineEnvironment($app);
    $app['config']->set('webblocks-cms.routes.admin', true);
    $app['config']->set('webblocks-cms.routes.public', true);
    $app['config']->set('webblocks-cms.public.mount', 'site');
  }

  protected function defineRoutes($router): void
  {
    $router->post('host-import', fn () => abort(413));
    $router->post('webadmin/test-size', fn () => abort(413, 'private details', ['Retry-After' => '60']))->name('admin.test-size');
  }

  public function test_media_body_rejected_before_routing_has_a_localized_safe_return_path(): void
  {
    config(['app.locale' => 'tr']);
    $this->withHeader('Referer', 'https://example.org/private')->call('POST', '/webadmin/media', [], [], [], ['CONTENT_LENGTH' => PHP_INT_MAX])
      ->assertStatus(413)->assertHeader('X-Robots-Tag', 'noindex, nofollow')
      ->assertHeader('Cache-Control', 'no-store, private')
      ->assertSee('wb-error-shell')->assertSee('error-413.webp')->assertDontSee('error-404.webp')
      ->assertSee('lang="tr"', false)->assertSee('Boyut sınırı aşıldı - WebBlocks CMS')
      ->assertSee('Başka bir dosya seç')->assertSee(route('admin.media.index', ['modal' => 'upload-asset']))
      ->assertDontSee('example.org')->assertDontSee('<form', false);
  }

  public function test_public_submission_uses_the_mounted_localized_site_and_home(): void
  {
    $site = Site::query()->create(['name' => 'Studio', 'handle' => 'studio', 'is_primary' => true]);
    foreach (['en', 'tr'] as $code) {
      $locale = Locale::query()->firstOrCreate(['code' => $code], ['name' => $code, 'is_default' => $code === 'en', 'is_enabled' => true]);
      $site->locales()->syncWithoutDetaching([$locale->id => ['is_enabled' => true]]);
    }
    $this->call('POST', '/site/tr/privacy-consent/preferences', [], [], [], ['CONTENT_LENGTH' => PHP_INT_MAX])
      ->assertStatus(413)->assertSee('error-413.webp')->assertSee('Boyut sınırı aşıldı · Studio')
      ->assertSee('href="/site/tr"', false)->assertDontSee('webadmin')->assertDontSee('WebBlocks CMS');
  }

  public function test_panel_exception_headers_survive_and_non_panel_responses_are_not_replaced(): void
  {
    $this->post('/webadmin/test-size')->assertStatus(413)->assertHeader('Retry-After', '60')
      ->assertSee('error-413.webp')->assertSee(route('admin.dashboard'))->assertDontSee('private details');
    $this->postJson('/webadmin/test-size')->assertStatus(413)->assertJsonStructure(['message'])->assertDontSee('wb-error-shell');
    $this->post('/host-import')->assertStatus(413)->assertDontSee('wb-error-shell');
    $this->call('POST', '/webadmin/api/media', [], [], [], ['CONTENT_LENGTH' => PHP_INT_MAX])
      ->assertStatus(413)->assertDontSee('wb-error-shell');
  }

  public function test_host_template_takes_precedence(): void
  {
    $path = resource_path('views/errors/413.blade.php');
    File::ensureDirectoryExists(dirname($path));
    $this->assertFileDoesNotExist($path);
    File::put($path, 'Host upload error');
    try {
      $this->post('/webadmin/test-size')->assertStatus(413)->assertSee('Host upload error')->assertDontSee('wb-error-shell');
    } finally {
      File::delete($path);
    }
  }
}
