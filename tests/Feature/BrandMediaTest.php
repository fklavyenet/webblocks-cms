<?php

namespace WebBlocks\Cms\Tests\Feature;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use WebBlocks\Cms\Actions\Blocks\UpdateBlockContent;
use WebBlocks\Cms\Actions\Sites\SaveSite;
use WebBlocks\Cms\Http\Controllers\InternalContentApi\InternalPageRenderController;
use WebBlocks\Cms\Http\Controllers\Public\PageController;
use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Models\CmsRole;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Media;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Models\SlotType;
use WebBlocks\Cms\Support\BlockTypes\BlockSettingsValidator;
use WebBlocks\Cms\Support\InternalApiTokens\CmsApiTokenIssuer;
use WebBlocks\Cms\Support\Media\BrandMedia;
use WebBlocks\Cms\Support\Media\MediaTransformResult;
use WebBlocks\Cms\Support\Media\MediaTransformService;
use WebBlocks\Cms\Support\Sites\SiteResolver;
use WebBlocks\Cms\Tests\Support\MaintenanceTestUser;
use WebBlocks\Cms\Tests\TestCase;
use WebBlocks\Cms\WebBlocksCmsServiceProvider;

class BrandMediaTest extends TestCase
{
  protected function defineDatabaseMigrations(): void
  {
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
  }

  protected function defineEnvironment($app): void
  {
    parent::defineEnvironment($app);
    $app['config']->set('webblocks-cms.routes.admin', true);
  }

  public function test_square_icons_preserve_complete_logo_alpha_and_original_and_reuse_outputs(): void
  {
    $media = $this->image(400, 200);
    $original = Storage::disk('public')->get($media->path);
    $result = app(BrandMedia::class)->prepare($media, 'favicon');
    $this->assertSame([16, 32, 48, 180], array_column($result['outputs'], 'width'));
    foreach ($result['outputs'] as $output) {
      $size = $output['width'];
      $this->assertSame($size, $output['height']);
      $this->assertSame('image/png', $output['type']);
      $bytes = Storage::disk('public')->get($this->path($output['url']));
      $this->assertSame($output['size'], strlen($bytes));
      $image = imagecreatefromstring($bytes);
      $this->assertSame(127, imagecolorsforindex($image, imagecolorat($image, 0, 0))['alpha']);
      // Both colored edges survive; fitting never crops to the centre square.
      $this->assertGreaterThan(200, imagecolorsforindex($image, imagecolorat($image, 0, (int) ($size / 2)))['red']);
      $this->assertGreaterThan(200, imagecolorsforindex($image, imagecolorat($image, $size - 1, (int) ($size / 2)))['blue']);
      imagedestroy($image);
      $this->assertSame('reused', app(MediaTransformService::class)->result($media, $output['name'])->status);
    }
    $this->assertSame($original, Storage::disk('public')->get($media->path));
    $html = view('webblocks-cms::partials.site-favicons', ['faviconMedia' => $media, 'faviconUrl' => $media->url()])->render();
    $this->assertStringContainsString('sizes="16x16"', $html);
    $this->assertStringContainsString('rel="apple-touch-icon" type="image/png" sizes="180x180"', $html);
    $this->assertStringNotContainsString('href="'.$media->url().'"', $html);
  }

  public function test_small_source_is_centred_without_enlarging_and_large_logo_is_bounded(): void
  {
    $media = $this->image(8, 4);
    $result = app(BrandMedia::class)->prepare($media, 'favicon');
    $this->assertTrue($result['small']);
    $image = imagecreatefromstring(Storage::disk('public')->get($this->path($result['outputs'][0]['url'])));
    $pixels = 0;
    for ($y = 0; $y < 16; $y++) {
    for ($x = 0; $x < 16; $x++) {
      if (imagecolorsforindex($image, imagecolorat($image, $x, $y))['alpha'] < 127) {
      $pixels++;
      }
    }
    }
    $this->assertSame(32, $pixels);
    imagedestroy($image);
    $media = $this->image(1881, 1737);
    $result = app(BrandMedia::class)->prepare($media, 'logo-large');
    $this->assertSame(320, $result['outputs'][0]['height']);
    $this->assertEqualsWithDelta(1881 / 1737, $result['outputs'][0]['width'] / 320, 0.01);
    $this->assertTrue($result['outputs'][0]['size'] < $media->size || $media->size < 10000);
  }

  public function test_failed_favicon_preparation_preserves_saved_site_and_unrelated_legacy_edits(): void
  {
    $media = $this->image(400, 200);
    $site = Site::create(['name' => 'Synthetic studio', 'handle' => 'synthetic', 'favicon_media_id' => $media->id]);
    $bad = $media->replicate();
    $bad->path = 'media/broken.png';
    $bad->save();
    Storage::disk('public')->put($bad->path, 'not an image');
    try {
      app(SaveSite::class)->execute(['name' => 'Must roll back', 'favicon_media_id' => $bad->id], $site);
      $this->fail('Invalid image accepted.');
    } catch (ValidationException $error) {
      $this->assertArrayHasKey('favicon_media_id', $error->errors());
    }
    $this->assertSame($media->id, $site->fresh()->favicon_media_id);
    $this->assertSame('Synthetic studio', $site->fresh()->name);
    Storage::disk('public')->delete($media->path);
    app(SaveSite::class)->execute(['name' => 'Unrelated edit', 'favicon_media_id' => $media->id], $site);
    $this->assertSame('Unrelated edit', $site->fresh()->name);
    $html = view('webblocks-cms::partials.site-favicons', ['faviconMedia' => $media, 'faviconUrl' => $media->url()])->render();
    $this->assertStringContainsString('href="'.$media->url().'"', $html);
  }

  public function test_prepare_endpoint_is_authorized_validates_purpose_and_returns_honest_errors(): void
  {
    $media = $this->image(400, 200);
    $url = route('admin.media.prepare-branding', $media);
    $this->postJson($url, ['purpose' => 'favicon'])->assertUnauthorized();
    if (! class_exists(User::class)) {
    class_alias(MaintenanceTestUser::class, User::class);
    }
    $this->actingAs($this->cmsActor(new User(['role' => 'super_admin'])));
    $this->postJson($url, ['purpose' => 'anything'])->assertUnprocessable()->assertJsonValidationErrors('purpose');
    $this->postJson($url, ['purpose' => 'favicon'])->assertOk()->assertJsonPath('preparation.outputs.0.width', 16);
    $media->update(['visibility' => 'private']);
    $this->postJson($url, ['purpose' => 'favicon'])->assertUnprocessable()->assertJsonPath('code', 'brand_media_unavailable');
    $this->postJson(route('admin.media.store'), ['file' => UploadedFile::fake()->createWithContent('readme.txt', 'synthetic text'), 'picker_kind' => 'image'])->assertUnprocessable()->assertJsonValidationErrors('file');
  }

  public function test_logo_role_round_trips_in_typed_settings_and_renders_small_copy_with_original_viewer(): void
  {
    $media = $this->image(1881, 1737);
    $site = Site::create(['name' => 'Synthetic', 'handle' => 'synthetic']);
    $page = Page::create(['site_id' => $site->id, 'title' => 'Synthetic', 'slug' => 'synthetic']);
    $slot = SlotType::firstOrCreate(['slug' => 'main'], ['name' => 'Main']);
    $block = Block::create(['page_id' => $page->id, 'slot_type_id' => $slot->id, 'type' => 'image', 'media_id' => $media->id, 'settings' => ['image_usage' => 'logo', 'viewer_enabled' => true]]);
    $block = $block->fresh();
    $this->assertSame('logo', $block->setting('image_usage'));
    $html = view('webblocks-cms::pages.partials.blocks.image', ['block' => $block])->render();
    $this->assertStringContainsString('/logo-large.png', $html);
    $this->assertStringNotContainsString('/content.png', $html);
    $this->assertStringContainsString('href="'.$media->url().'"', $html);
  }

  public function test_api_preparation_requires_media_capability_and_does_not_change_media_binding(): void
  {
    $media = $this->image(400, 200);
    $url = route('internal-content-api.media.prepare-branding', $media);
    $token = app(CmsApiTokenIssuer::class)->issue('Synthetic content reader', capabilities: ['content.read'])->plainToken;
    $this->withToken($token)->postJson($url, ['purpose' => 'favicon'])->assertForbidden();
    $token = app(CmsApiTokenIssuer::class)->issue('Synthetic media reader', capabilities: ['media.read'])->plainToken;
    $this->withToken($token)->postJson($url, ['purpose' => 'favicon'])->assertOk()->assertJsonPath('preparation.outputs.0.width', 16);
    $this->assertSame('media/synthetic-400.png', $media->fresh()->path);
    Storage::disk('public')->delete($media->path);
    $this->withToken($token)->postJson($url, ['purpose' => 'favicon'])->assertUnprocessable()->assertJsonPath('code', 'brand_media_unavailable');
  }

  public function test_custom_media_reader_can_prepare_only_accessible_media_without_editorial_write_rights(): void
  {
    if (! class_exists(User::class)) {
    class_alias(MaintenanceTestUser::class, User::class);
    }
    $actor = User::forceCreate(['name' => 'Synthetic reader', 'email' => 'reader@example.test', 'password' => 'unused', 'role' => 'editor', 'is_active' => true]);
    $site = Site::create(['name' => 'Synthetic', 'handle' => 'synthetic']);
    $role = CmsRole::create(['name' => 'Synthetic media reader', 'handle' => 'synthetic-reader']);
    foreach (['cms.panel.access', 'cms.media.read'] as $permission) {
    DB::table('wbcms_acl_role_permissions')->insert(['role_id' => $role->id, 'permission' => $permission]);
    }
    $actor->sites()->attach($site, ['role_id' => $role->id]);
    $media = $this->image(400, 200);
    $media->update(['uploaded_by' => $actor->id]);
    $this->actingAs($actor)->postJson(route('admin.media.prepare-branding', $media), ['purpose' => 'favicon'])->assertOk();
    $media->update(['uploaded_by' => null]);
    $this->postJson(route('admin.media.prepare-branding', $media), ['purpose' => 'favicon'])->assertForbidden();
  }

  public function test_changed_logo_role_prepares_before_commit_and_failures_roll_back_content(): void
  {
    Locale::firstOrCreate(['code' => 'en'], ['name' => 'English', 'is_default' => true, 'is_enabled' => true]);
    $site = Site::create(['name' => 'Synthetic', 'handle' => 'synthetic']);
    $page = Page::create(['site_id' => $site->id, 'title' => 'Synthetic', 'slug' => 'synthetic']);
    $slot = SlotType::firstOrCreate(['slug' => 'main'], ['name' => 'Main']);
    $media = $this->image(400, 200);
    $block = Block::create(['page_id' => $page->id, 'slot_type_id' => $slot->id, 'type' => 'image', 'media_id' => $media->id]);
    $errors = [];
    $settings = app(BlockSettingsValidator::class)->normalize('image', ['image_usage' => 'logo'], 'settings', $errors, 'patch');
    $this->assertSame([], $errors);
    Storage::disk('public')->put($media->path, 'broken raster');
    try {
      app(UpdateBlockContent::class)->execute($block, $page, function ($locked) use ($settings) {
      $locked->settings = $settings;
      $locked->save();
      });
      $this->fail('Broken image must not change purpose.');
    } catch (ValidationException) {
    }
    $this->assertSame('content', $block->fresh()->setting('image_usage', 'content'));
    $this->assertSame($media->id, $block->fresh()->media_id);
  }

  public function test_old_published_variant_map_receives_new_defaults_without_overwriting_existing_entries(): void
  {
    config(['media_transforms.variants' => ['logo' => ['width' => 900, 'height' => 120, 'fit' => 'contain']]]);
    $provider = new WebBlocksCmsServiceProvider($this->app);
    $method = new \ReflectionMethod($provider, 'registerConfig');
    $method->invoke($provider);
    $this->assertSame(900, config('media_transforms.variants.logo.width'));
    $this->assertSame('pad', config('media_transforms.variants.favicon-16.fit'));
    $this->assertSame(320, config('media_transforms.variants.logo-large.height'));
  }

  public function test_unsupported_oversized_and_unwritable_rasters_fail_while_existing_svg_stays_vector(): void
  {
    $media = $this->image(400, 200);
    foreach ([['extension' => 'gif'], ['visibility' => 'private'], ['width' => 10000, 'height' => 10000]] as $changes) {
      $candidate = clone $media;
      $candidate->fill($changes);
      try {
      app(BrandMedia::class)->prepare($candidate, 'favicon');
      $this->fail('Invalid media accepted.');
      } catch (ValidationException) {
      $this->assertSame([], app(BrandMedia::class)->icons($candidate));
      }
    }
    $transforms = $this->createStub(MediaTransformService::class);
    $transforms->method('fingerprint')->willReturn(str_repeat('a', 64));
    $transforms->method('result')->willReturn(new MediaTransformResult($media->url(), 400, 200, false, 'fallback'));
    try {
    (new BrandMedia($transforms))->validateSelection($media, 'favicon', 'favicon_media_id');
    $this->fail('Failed write accepted.');
    } catch (ValidationException $error) {
    $this->assertArrayHasKey('favicon_media_id', $error->errors());
    }
    $media->extension = 'svg';
    $media->path = 'media/existing.svg';
    Storage::disk('public')->put($media->path, '<svg xmlns="http://www.w3.org/2000/svg"/>');
    $vector = app(BrandMedia::class)->prepare($media, 'favicon');
    $this->assertTrue($vector['vector']);
    $this->assertSame('image/svg+xml', $vector['outputs'][0]['type']);
    $this->assertSame('original', $vector['outputs'][0]['name']);
  }

  public function test_public_404_keeps_its_fallback_when_the_site_favicon_relationship_cannot_be_read(): void
  {
    $site = new class extends Site
    {
      public function getFaviconAssetAttribute($value): never
      {
        throw new \RuntimeException('Synthetic inaccessible media relation.');
      }
    };
    $site->fill(['name' => 'Synthetic studio', 'handle' => 'synthetic']);
    $this->mock(SiteResolver::class)->shouldReceive('current')->andReturn($site);
    $html = view('webblocks-cms::errors.404')->render();
    $this->assertStringContainsString('404', $html);
    $this->assertStringContainsString('rel="icon"', $html);
    $this->assertStringNotContainsString('Synthetic inaccessible', $html);
  }

  public function test_picker_exports_brand_role_metadata_and_localized_feedback(): void
  {
    $media = $this->image(400, 200);
    $this->app->usePublicPath(dirname(__DIR__, 2).'/public');
    $html = Blade::render(<<<'BLADE'
<!doctype html><html lang="en" data-mode="light"><body><form id="branding-form"><input name="site_name" value="Unsaved synthetic studio">
@include('webblocks-cms::admin.media.asset-picker-panel', ['name' => 'favicon', 'inputId' => 'favicon', 'purpose' => 'favicon', 'accept' => 'image', 'selectedAsset' => $media, 'panelMode' => 'overlay'])
</form>@stack('overlays')@stack('admin-scripts')</body></html>
BLADE, ['media' => $media, 'assetPickerAssets' => collect([$media])]);
    $this->assertStringContainsString('data-wb-brand-purpose="favicon"', $html);
    $this->assertStringContainsString('data-wb-brand-panel-feedback', $html);
    $this->assertStringContainsString('accept="image/*"', $html);
    $this->assertStringContainsString('400', $html);
    if ($fixture = getenv('WEBBLOCKS_BRAND_MEDIA_FIXTURE')) {
    file_put_contents($fixture, $html);
    }
  }

  public function test_public_page_and_api_preview_use_the_owning_sites_favicon_pair(): void
  {
    $light = $this->image(512, 512);
    $dark = $light->replicate();
    $dark->path = 'media/dark.png';
    Storage::disk('public')->copy($light->path, $dark->path);
    $dark->save();

    $en = Locale::create(['code' => 'en', 'name' => 'English', 'is_default' => true, 'is_enabled' => true]);
    $tr = Locale::create(['code' => 'tr', 'name' => 'Türkçe', 'is_enabled' => true]);
    $site = Site::create(['name' => 'Studio', 'handle' => 'studio', 'domain' => 'studio.example.test', 'is_primary' => true,
      'favicon_media_id' => $light->id, 'dark_favicon_media_id' => $dark->id]);
    $site->locales()->sync([$en->id => ['is_enabled' => true], $tr->id => ['is_enabled' => true]]);
    $page = Page::create(['site_id' => $site->id, 'title' => 'Page', 'slug' => 'page', 'status' => 'published', 'published_at' => now()]);
    $page->translations()->create(['locale_id' => $tr->id, 'name' => 'Sayfa', 'slug' => 'sayfa', 'path' => '/sayfa']);

    $request = Request::create('https://studio.example.test/tr/sayfa');
    $route = new Route('GET', '{locale}/{path}', []);
    $route->bind($request)->setParameter('locale', 'tr');
    $request->setRouteResolver(fn () => $route);
    app()->instance('request', $request);
    $public = app(PageController::class)->show($request, 'tr', 'sayfa')->render();
    $preview = app(InternalPageRenderController::class)->show(Request::create('/webadmin/api/pages/'.$page->id.'/render', 'GET', ['locale' => 'tr']), $page->fresh())->getData(true);
    $head = view('webblocks-cms::partials.head-meta', [
      'hreflangPage' => $page, 'hreflangSite' => $site, 'faviconUrl' => $light->url(),
    ])->render();

    foreach (['public' => $public, 'preview' => $preview['html'], 'head' => $head] as $context => $html) {
      $this->assertSame(6, substr_count($html, 'rel="icon"'), $context);
      $this->assertSame(1, substr_count($html, 'rel="apple-touch-icon"'), $context);
      foreach (['light' => $light, 'dark' => $dark] as $mode => $media) {
        foreach ([16, 32, 48] as $size) {
          $this->assertMatchesRegularExpression('~<link rel="icon"[^>]+sizes="'.$size.'x'.$size.'"[^>]+/transforms/'.$media->id.'/[^>]+media="\(prefers-color-scheme: '.$mode.'\)"~', $html);
        }
      }
    }

    $other = Site::create(['name' => 'Other', 'handle' => 'other', 'favicon_media_id' => $light->id]);
    $single = view('webblocks-cms::partials.head-meta', ['faviconSite' => $other, 'darkFaviconMedia' => $dark])->render();
    $this->assertSame(3, substr_count($single, 'rel="icon"'));
    $this->assertStringNotContainsString('prefers-color-scheme', $single);
    $this->assertStringNotContainsString('/transforms/'.$dark->id.'/', $single);

    $admin = view('webblocks-cms::partials.head-meta', ['page' => $page, 'site' => $site])->render();
    $this->assertStringNotContainsString('/transforms/', $admin);
  }

  public function test_site_icons_follow_browser_theme_with_a_single_touch_icon(): void
  {
    $light = $this->image(400, 200);
    $dark = $light->replicate();
    $dark->path = 'media/dark.png';
    Storage::disk('public')->copy($light->path, $dark->path);
    $dark->save();
    $html = view('webblocks-cms::partials.site-favicons', ['faviconMedia' => $light, 'darkFaviconMedia' => $dark])->render();
    $this->assertSame(3, substr_count($html, 'media="(prefers-color-scheme: dark)"'));
    $this->assertSame(3, substr_count($html, 'media="(prefers-color-scheme: light)"'));
    $this->assertSame(1, substr_count($html, 'rel="apple-touch-icon"'));
    $this->assertStringContainsString('/transforms/'.$dark->id.'/', $html);
    $dark->update(['visibility' => 'private']);
    $html = view('webblocks-cms::partials.site-favicons', ['faviconMedia' => $light, 'darkFaviconMedia' => $dark])->render();
    $this->assertStringNotContainsString('prefers-color-scheme', $html);
    $this->assertSame(3, substr_count($html, 'rel="icon"'));
  }

  private function image(int $width, int $height): Media
  {
    if (! function_exists('imagecreatetruecolor')) {
    $this->markTestSkipped('GD is optional.');
    }
    Storage::fake('public');
    $image = imagecreatetruecolor($width, $height);
    imagefill($image, 0, 0, imagecolorallocate($image, 255, 0, 0));
    imagefilledrectangle($image, (int) ($width / 2), 0, $width - 1, $height - 1, imagecolorallocate($image, 0, 0, 255));
    ob_start();
    imagepng($image);
    $bytes = ob_get_clean();
    imagedestroy($image);
    $path = 'media/synthetic-'.$width.'.png';
    Storage::disk('public')->put($path, $bytes);

    return Media::create(['disk' => 'public', 'path' => $path, 'filename' => basename($path), 'extension' => 'png', 'mime_type' => 'image/png', 'kind' => 'image', 'visibility' => 'public', 'width' => $width, 'height' => $height, 'size' => strlen($bytes)]);
  }

  private function path(string $url): string
  {
    return substr($url, strlen(Storage::disk('public')->url('')));
  }
}
