<?php

namespace WebBlocks\Cms\Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use WebBlocks\Cms\Actions\Sites\SaveSiteBlockStyles;
use WebBlocks\Cms\Http\Middleware\EnsureInstalled;
use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Models\BlockType;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Media;
use WebBlocks\Cms\Models\NavigationItem;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\PageSlot;
use WebBlocks\Cms\Models\SharedSlot;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Models\SlotType;
use WebBlocks\Cms\Support\Appearance\AppearanceSchema;
use WebBlocks\Cms\Support\Appearance\BlockStyleCatalog;
use WebBlocks\Cms\Support\Appearance\BlockStylePreviewBuilder;
use WebBlocks\Cms\Support\Appearance\BlockStyles;
use WebBlocks\Cms\Support\Blocks\CoreBlockTypeCatalogSyncer;
use WebBlocks\Cms\Support\Blocks\NavbarLogo;
use WebBlocks\Cms\Support\Blocks\NavbarLogoSchema;
use WebBlocks\Cms\Support\InternalApiTokens\CmsApiTokenIssuer;
use WebBlocks\Cms\Support\Pages\PageRevisionManager;
use WebBlocks\Cms\Support\Pages\PublicPagePresenter;
use WebBlocks\Cms\Support\PublicRendering\RequestMemo;
use WebBlocks\Cms\Support\SharedSlots\SharedSlotSourcePageManager;
use WebBlocks\Cms\Tests\Support\MaintenanceTestUser;
use WebBlocks\Cms\Tests\TestCase;

class NavbarLogoTest extends TestCase
{
  private Site $site;

  private Page $page;

  private Block $brand;

  protected function defineDatabaseMigrations(): void
  {
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
  }

  protected function setUp(): void
  {
    parent::setUp();
    $this->withoutMiddleware(EnsureInstalled::class);
    Locale::firstOrCreate(['code' => 'en'], ['name' => 'English', 'is_enabled' => true, 'is_default' => true]);
    app(CoreBlockTypeCatalogSyncer::class)->sync();
    AppearanceSchema::ensure();
    $this->site = Site::create(['name' => 'Northstar Studio', 'handle' => 'studio']);
    $this->site->locales()->syncWithoutDetaching([Locale::where('code', 'en')->value('id') => ['is_enabled' => true]]);
    $this->page = Page::create(['site_id' => $this->site->id, 'slug' => 'studio', 'title' => 'Studio', 'status' => 'draft']);
    $slot = SlotType::firstOrCreate(['slug' => 'header'], ['name' => 'Header', 'status' => 'published']);
    PageSlot::create(['page_id' => $this->page->id, 'slot_type_id' => $slot->id]);
    $navbar = $this->block('sticky-navbar');
    $media = Media::create(['disk' => 'public', 'path' => 'synthetic/logo.svg', 'filename' => 'logo.svg', 'mime_type' => 'image/svg+xml', 'kind' => 'image', 'visibility' => 'public', 'width' => 465, 'height' => 217]);
    $this->brand = $this->block('navbar-brand', $navbar, ['media_id' => $media->id, 'title' => 'Northstar Studio']);
    $this->block('navbar-navigation', $navbar);
    $this->block('header-actions', $navbar);
  }

  private function darkImage(): Media
  {
    $disk = Storage::fake('public');
    $disk->put('synthetic/dark.svg', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 42 21"></svg>');

    return Media::create(['disk' => 'public', 'path' => 'synthetic/dark.svg', 'filename' => 'dark.svg', 'extension' => 'svg',
      'mime_type' => 'image/svg+xml', 'kind' => 'image', 'visibility' => 'public', 'width' => 42, 'height' => 21]);
  }

  public function test_dark_logo_is_a_shared_media_reference_and_single_image_falls_back(): void
  {
    $dark = $this->darkImage();
    $token = app(CmsApiTokenIssuer::class)->issue('Logo settings', $this->actor(), ['content.apply'], allowedSiteIds: [$this->site->id])->plainToken;
    $this->withToken($token);
    $url = '/webadmin/api/blocks/'.$this->brand->id;
    $this->patchJson($url, ['dark_logo_media_id' => $dark->id])->assertOk()->assertJsonPath('block.dark_logo_media_id', $dark->id);
    $this->patchJson($url, ['settings' => ['logo_width' => 192]])->assertOk();
    $html = $this->publicHtml();
    $this->assertStringContainsString('data-wb-brand-mode="dark"', $html);
    $this->assertStringContainsString('data-wb-brand-mode="light"', $html);
    $this->assertStringContainsString($dark->url(), $html);
    $this->assertStringContainsString('width="42"', $html);
    $this->assertSame($dark->id, $this->brand->fresh()->darkLogoMedia()?->id);
    $this->patchJson('/webadmin/api/blocks/'.$this->brand->parent_id, ['dark_logo_media_id' => $dark->id])->assertUnprocessable();
    $this->patchJson($url, ['media_id' => null])->assertOk();
    $this->assertStringContainsString($dark->url(), $this->publicHtml());
    $this->assertStringNotContainsString('data-wb-brand-mode=', $this->publicHtml());
    $this->patchJson($url, ['dark_logo_media_id' => null])->assertOk();
    $this->assertNull($this->brand->fresh()->darkLogoMedia());
    $dark->update(['visibility' => 'private']);
    $this->patchJson($url, ['dark_logo_media_id' => $dark->id])->assertUnprocessable();
  }

  public function test_sidebar_brand_renders_both_images_and_keeps_single_logo_markup_on_clear(): void
  {
    $dark = $this->darkImage();
    $sidebar = $this->block('sidebar-brand', null, ['media_id' => $this->brand->media_id]);
    $token = app(CmsApiTokenIssuer::class)->issue('Sidebar logos', $this->actor(), ['content.apply'], allowedSiteIds: [$this->site->id])->plainToken;
    $this->withToken($token);
    $url = '/webadmin/api/blocks/'.$sidebar->id;
    $this->patchJson($url, ['dark_logo_media_id' => $dark->id])->assertOk();
    $render = fn () => view('webblocks-cms::pages.partials.blocks.sidebar-brand', ['block' => $sidebar->fresh()])->render();
    $html = $render();
    $this->assertStringContainsString('data-wb-brand-mode="light"', $html);
    $this->assertStringContainsString('data-wb-brand-mode="dark"', $html);
    $this->assertStringContainsString($dark->url(), $html);
    $this->patchJson($url, ['dark_logo_media_id' => null])->assertOk();
    $this->assertStringNotContainsString('<picture', $render());
    $this->assertStringContainsString($this->brand->asset->url(), $render());
  }

  public function test_dark_favicon_is_independent_and_survives_unrelated_branding_edits(): void
  {
    $dark = $this->darkImage();
    $token = app(CmsApiTokenIssuer::class)->issue('Favicon settings', $this->actor(), ['site-settings.write'], allowedSiteIds: [$this->site->id])->plainToken;
    $this->withToken($token);
    $url = '/webadmin/api/sites/'.$this->site->id.'/branding';
    $this->patchJson($url, ['dark_favicon_media_id' => $dark->id])->assertOk()->assertJsonPath('site.dark_favicon_media_id', $dark->id);
    $this->patchJson($url, ['tagline' => 'Synthetic'])->assertOk();
    $this->assertTrue($this->site->fresh()->darkFaviconMedia->is($dark));
    $this->assertStringContainsString($dark->url(), $this->publicHtml());
    $this->patchJson($url, ['dark_favicon_media_id' => null])->assertOk();
    $this->assertNull($this->site->fresh()->darkFaviconMedia);
    $dark->update(['visibility' => 'private']);
    $this->patchJson($url, ['dark_favicon_media_id' => $dark->id])->assertUnprocessable();
  }

  private function block(string $slug, ?Block $parent = null, array $extra = []): Block
  {
    $type = BlockType::where('slug', $slug)->firstOrFail();

    return Block::create($extra + ['page_id' => $this->page->id, 'slot_type_id' => SlotType::where('slug', 'header')->value('id'), 'parent_id' => $parent?->id, 'type' => $slug, 'block_type_id' => $type->id, 'status' => 'published']);
  }

  private function actor(): User
  {
    if (! class_exists(User::class)) {
      class_alias(MaintenanceTestUser::class, User::class);
    }

    return $this->cmsActor((new User)->forceFill(['role' => 'super_admin', 'name' => 'Fixture operator', 'is_active' => true]));
  }

  private function field(string $key): object
  {
    return app(BlockStyleCatalog::class)->fields($this->brand->block_type_id)->where('mode', 'all')->where('state', 'normal')->firstWhere('binding_key', $key);
  }

  private function saveAppearance(array $input): void
  {
    $styles = app(BlockStyles::class);
    $values = [];
    foreach ($input as $key => $value) {
      $values[$this->field($key)->context_id] = $value;
    }
    app(SaveSiteBlockStyles::class)->execute($this->site, $this->brand->blockType, $values, $styles->revision($this->site), $styles->dependencies($this->site), null);
  }

  private function publicHtml(): string
  {
    app(RequestMemo::class)->clear();

    $page = $this->page->fresh();
    app(PublicPagePresenter::class)->loadPreviewRelations($page);

    return view('webblocks-cms::public.pages.show', app(PublicPagePresenter::class)->present($page, preview: true, locale: 'en') + ['appearancePreview' => true])->render();
  }

  private function css(string $html): string
  {
    preg_match('/href="data:text\/css;base64,([^" ]+)"/', $html, $match);

    return isset($match[1]) ? base64_decode($match[1]) : '';
  }

  public function test_unset_dimensions_and_position_preserve_the_existing_navbar_composition(): void
  {
    $html = $this->publicHtml();
    $this->assertStringNotContainsString('data-wb-cms-logo-sized', $html);
    $this->assertStringNotContainsString('data-wb-logo-position=', $html);
    $this->assertSame('', app(NavbarLogo::class)->css([['blocks' => collect([$this->brand])]]));
    $this->assertStringContainsString('data-wb-style="navbar-brand.logo"', $html);
    $this->assertSame('existing', app(NavbarLogo::class)->position($this->brand));
  }

  public function test_appearance_has_independent_device_widths_and_static_position_with_private_candidate_rendering(): void
  {
    $fields = app(BlockStyleCatalog::class)->fields($this->brand->block_type_id)->where('binding_key', 'logo_position');
    $this->assertCount(1, $fields);
    $this->saveAppearance(['logo_width' => 610, 'logo_mobile_width' => 140, 'logo_position' => 'right']);
    $html = $this->publicHtml();
    $css = $this->css($html);
    $this->assertStringContainsString('@media(min-width:768px)', $css);
    $this->assertStringContainsString('@media(max-width:767px)', $css);
    $this->assertStringContainsString('width:610px;height:auto;max-height:none;max-width:100%;object-fit:contain;', $css);
    $this->assertStringContainsString('width:140px;', $css);
    $this->assertStringContainsString('data-wb-logo-position="right"', $html);
    $before = DB::table('wbcms_site_style_values')->get()->toArray();
    $styles = app(BlockStyles::class);
    $candidate = [$this->field('logo_position')->context_id => $styles->typed($this->site, $this->field('logo_position'), 'center')];
    $preview = app(BlockStylePreviewBuilder::class)->render($this->site, $this->brand->blockType, $candidate, 'dark', 'default');
    $this->assertStringContainsString('data-wb-logo-position="center"', $preview);
    $this->assertStringNotContainsString('<script', $preview);
    $this->assertEquals($before, DB::table('wbcms_site_style_values')->get()->toArray());
    $this->saveAppearance(['logo_width' => null, 'logo_mobile_width' => null, 'logo_position' => null]);
    $this->assertStringNotContainsString('data-wb-logo-position=', $this->publicHtml());
  }

  public function test_preset_defaults_and_mode_widths_share_the_same_inheritance_and_reset_rules(): void
  {
    $styles = app(BlockStyles::class);
    $profile = DB::table('wbcms_style_profiles')->where('preset', $this->site->resolvedPublicThemePreset())->value('id');
    foreach (['logo_width' => 480, 'logo_position' => 'center'] as $key => $value) {
      $field = $this->field($key);
      DB::table('wbcms_style_defaults')->insert(['profile_id' => $profile, 'context_id' => $field->context_id] + $styles->typed($this->site, $field, $value));
    }
    $html = $this->publicHtml();
    $this->assertStringContainsString('data-wb-cms-logo-sized', $html);
    $this->assertStringContainsString('data-wb-logo-position="center"', $html);
    $this->assertStringContainsString('width:480px;', $this->css($html));
    $this->saveAppearance(['logo_width' => 610, 'logo_position' => 'right']);
    $this->assertStringContainsString('data-wb-logo-position="right"', $this->publicHtml());
    $this->saveAppearance(['logo_width' => null, 'logo_position' => null]);
    $this->assertStringContainsString('data-wb-logo-position="center"', $this->publicHtml());
    $dark = app(BlockStyleCatalog::class)->fields($this->brand->block_type_id)->where('mode', 'dark')->firstWhere('binding_key', 'logo_mobile_width');
    app(SaveSiteBlockStyles::class)->execute($this->site, $this->brand->blockType, [$dark->context_id => 120], $styles->revision($this->site), $styles->dependencies($this->site), null);
    $css = $this->css($this->publicHtml());
    $this->assertStringContainsString('@media(max-width:767px){:where(html[data-mode="dark"])', $css);
    $this->assertStringContainsString('@media(max-width:767px){@media(prefers-color-scheme:dark)', $css);
    $this->assertStringContainsString('width:120px;', $css);
  }

  public function test_api_validates_persists_and_resets_typed_logo_values_without_changing_content(): void
  {
    $token = app(CmsApiTokenIssuer::class)->issue('Logo settings', $this->actor(), ['content.apply'], allowedSiteIds: [$this->site->id])->plainToken;
    $this->withToken($token);
    $url = '/webadmin/api/blocks/'.$this->brand->id;
    $this->patchJson($url, ['settings' => ['logo_width' => 610, 'logo_mobile_width' => 140, 'logo_position' => 'center']])->assertOk();
    $this->assertSame(610, $this->brand->fresh()->setting('logo_width'));
    $this->assertSame(140, $this->brand->fresh()->setting('logo_mobile_width'));
    $this->assertSame('center', $this->brand->fresh()->setting('logo_position'));
    $this->assertDatabaseHas('wbcms_block_navigation_settings', ['logo_width' => 610, 'logo_width_kind' => 'integer', 'logo_position' => 'center']);
    foreach ([['logo_width' => 31], ['logo_width' => 1601], ['logo_mobile_width' => 601], ['logo_position' => 'absolute'], ['logo_width' => '610px']] as $invalid) {
      $this->patchJson($url, ['settings' => $invalid])->assertUnprocessable();
    }
    $this->assertSame('Northstar Studio', $this->brand->fresh()->title);
    $this->patchJson($url, ['settings' => ['logo_width' => null, 'logo_mobile_width' => null, 'logo_position' => null]])->assertOk();
    $this->assertNull($this->brand->fresh()->setting('logo_width'));
    $this->assertSame('existing', app(NavbarLogo::class)->position($this->brand->fresh()));
  }

  public function test_block_values_override_only_the_selected_dimensions_and_position(): void
  {
    $this->saveAppearance(['logo_width' => 610, 'logo_mobile_width' => 140, 'logo_position' => 'right']);
    $this->brand->settings = ['logo_width' => 420, 'logo_position' => 'existing'];
    $this->brand->save();
    $html = $this->publicHtml();
    $this->assertStringContainsString('data-wb-style-explicit="logo_position logo_width"', $html);
    $this->assertStringContainsString('[data-wb-cms-logo="'.$this->brand->id.'"] img{width:420px;', $this->css($html));
    $this->assertStringContainsString('width:140px;', $this->css($html));
    $this->assertStringNotContainsString('data-wb-logo-position=', $html);
  }

  public function test_logo_settings_survive_independent_page_revision_restoration(): void
  {
    $this->brand->settings = ['logo_width' => 610, 'logo_mobile_width' => 140, 'logo_position' => 'left'];
    $this->brand->save();
    $actor = $this->actor();
    $revisions = app(PageRevisionManager::class);
    $revision = $revisions->capture($this->page, $actor, 'Logo baseline', force: true);
    $this->brand->settings = ['logo_width' => 320, 'logo_position' => 'right'];
    $this->brand->save();
    $revisions->restore($this->page, $revision, $actor);
    $restored = Block::where('type', 'navbar-brand')->sole();
    $this->assertSame(610, $restored->setting('logo_width'));
    $this->assertSame(140, $restored->setting('logo_mobile_width'));
    $this->assertSame('left', $restored->setting('logo_position'));
  }

  public function test_shared_promoted_and_nested_navbars_keep_their_bindings_with_positioned_brand(): void
  {
    $slot = $this->page->slots()->firstOrFail();
    $shared = SharedSlot::create(['site_id' => $this->site->id, 'name' => 'Shared header', 'handle' => 'header', 'slot_name' => 'header', 'is_active' => true]);
    $source = app(SharedSlotSourcePageManager::class)->ensureFor($shared);
    $navbar = $this->brand->parent;
    $navbar->update(['page_id' => $source->id]);
    $parentAssignment = $shared->slotBlocks()->create(['block_id' => $navbar->id, 'sort_order' => 0]);
    foreach ($navbar->children as $child) {
      $child->update(['page_id' => $source->id]);
      $shared->slotBlocks()->create(['block_id' => $child->id, 'parent_id' => $parentAssignment->id, 'sort_order' => $child->id]);
    }
    $slot->update(['source_type' => 'shared_slot', 'shared_slot_id' => $shared->id]);
    $this->brand->refresh();
    $this->brand->settings = ['logo_width' => 610, 'logo_mobile_width' => 140, 'logo_position' => 'left'];
    $this->brand->save();
    $before = DB::table('wbcms_page_slots')->get()->toArray();
    $this->assertStringContainsString('data-wb-logo-position="left"', $this->publicHtml());
    $this->assertEquals($before, DB::table('wbcms_page_slots')->get()->toArray());
    $this->assertDatabaseHas('wbcms_page_slots', ['page_id' => $this->page->id, 'source_type' => 'shared_slot', 'shared_slot_id' => $shared->id]);
  }

  public function test_nested_logo_measurements_are_emitted_and_multiple_brands_preserve_the_authored_composition(): void
  {
    $navbar = $this->brand->parent;
    $cluster = $this->block('cluster', $navbar);
    Block::where('parent_id', $navbar->id)->where('id', '!=', $cluster->id)->update(['parent_id' => $cluster->id]);
    $this->brand->refresh();
    $this->brand->settings = ['logo_width' => 610, 'logo_mobile_width' => 140, 'logo_position' => 'right'];
    $this->brand->save();
    $html = $this->publicHtml();
    $this->assertStringContainsString('[data-wb-cms-logo="'.$this->brand->id.'"] img{width:610px;', $this->css($html));
    $this->assertStringContainsString('data-wb-logo-position="right"', $html);
    $this->block('navbar-brand', $cluster, ['title' => 'Secondary identity']);
    $this->assertStringNotContainsString('data-wb-logo-position=', $this->publicHtml());
  }

  public function test_schema_retries_missing_live_and_snapshot_columns_without_touching_data(): void
  {
    $this->brand->settings = ['logo_width' => 610];
    $this->brand->save();
    Schema::table('wbcms_snapshot_block_navigation_settings', fn ($table) => $table->dropColumn(['logo_position_kind', 'logo_position_text']));
    NavbarLogoSchema::ensure();
    NavbarLogoSchema::ensure();
    $this->assertTrue(Schema::hasColumns('wbcms_snapshot_block_navigation_settings', ['logo_position_kind', 'logo_position_text']));
    $this->assertSame(610, $this->brand->fresh()->setting('logo_width'));
  }

  public function test_editor_saves_shared_logo_settings_and_translation_only_edits_preserve_them(): void
  {
    $dark = $this->darkImage();
    $this->actingAs($this->actor());
    $this->get(route('admin.pages.slots.blocks', ['page' => $this->page, 'slot' => $this->page->slots()->first(), 'edit' => $this->brand->id]))
      ->assertOk()->assertSee('name="logo_width"', false)->assertSee('name="dark_logo_media_id"', false)->assertSee('name="logo_position"', false);
    $base = ['page_id' => $this->page->id, 'slot_type_id' => $this->brand->slot_type_id, 'block_type_id' => $this->brand->block_type_id,
      'parent_id' => $this->brand->parent_id, 'status' => 'published', 'sort_order' => 0, 'asset_id' => $this->brand->media_id];
    $this->put(route('admin.blocks.update', $this->brand), $base + ['dark_logo_media_id' => $dark->id, 'locale' => 'en', 'title' => 'Studio identity', 'logo_width' => 610, 'logo_mobile_width' => 140, 'logo_position' => 'right'])->assertSessionHasNoErrors();
    $this->assertSame(610, $this->brand->fresh()->setting('logo_width'));
    $this->assertSame('right', $this->brand->fresh()->setting('logo_position'));
    $this->put(route('admin.blocks.update', $this->brand), $base + ['locale' => 'en', 'title' => 'Updated identity'])->assertSessionHasNoErrors();
    $this->assertSame(140, $this->brand->fresh()->setting('logo_mobile_width'));
    $this->put(route('admin.blocks.update', $this->brand), $base + ['locale' => 'en', 'title' => 'Updated identity', 'logo_width' => '', 'logo_position' => ''])->assertSessionHasNoErrors();
    $this->assertSame($dark->id, $this->brand->fresh()->darkLogoMedia()?->id);
    $this->assertNull($this->brand->fresh()->setting('logo_width'));
    $this->assertSame('existing', app(NavbarLogo::class)->position($this->brand->fresh()));
  }

  public function test_unsaved_editor_logo_values_render_without_saving_settings_or_recovery_data(): void
  {
    $this->actingAs($this->actor());
    $this->page->translations()->updateOrCreate(['locale_id' => Locale::where('code', 'en')->value('id')], ['name' => 'Studio', 'slug' => 'studio', 'path' => '/studio']);
    $entries = collect(['title' => 'Studio identity', 'asset_id' => $this->brand->media_id, 'logo_width' => 610, 'logo_mobile_width' => 140, 'logo_position' => 'right'])
      ->map(fn ($value, $name) => ['name' => $name, 'present' => true, 'value' => base64_encode((string) $value)])->values()->all();
    $before = DB::table('wbcms_block_navigation_settings')->get()->toArray();
    $files = static fn () => is_dir(storage_path('app/cms/appearance'))
      ? collect(File::allFiles(storage_path('app/cms/appearance')))->mapWithKeys(fn ($file) => [$file->getPathname() => hash_file('sha256', $file->getPathname())])->all() : [];
    $beforeFiles = $files();
    $response = $this->postJson(route('admin.pages.editor.preview', $this->page), ['locale' => 'en', 'form_locale' => 'en', 'block_id' => $this->brand->id, 'entries' => $entries])->assertOk();
    $this->assertStringContainsString('data-wb-logo-position="right"', $response->json('html'));
    $this->assertStringContainsString('width:610px;', $this->css($response->json('html')));
    $this->assertSame($beforeFiles, $files(), 'Unsaved logo CSS must stay in the private preview.');
    $this->assertEquals($before, DB::table('wbcms_block_navigation_settings')->get()->toArray());
  }

  public function test_browser_fixture_exports_the_actual_public_renderer_and_editor(): void
  {
    if (! ($path = getenv('WEBBLOCKS_LOGO_BROWSER_FIXTURE'))) {
      $this->assertTrue(true);

      return;
    }
    $this->app->usePublicPath(dirname(__DIR__, 2).'/public');
    $position = getenv('WEBBLOCKS_LOGO_POSITION') ?: 'left';
    $this->assertContains($position, NavbarLogo::POSITIONS);
    $settings = ['logo_width' => 610, 'logo_mobile_width' => 140, 'logo_position' => $position];
    $this->saveAppearance($settings);
    $this->brand->settings = getenv('WEBBLOCKS_LOGO_SOURCE') === 'appearance' ? [] : $settings;
    $this->brand->save();
    if (getenv('WEBBLOCKS_LOGO_STRUCTURE') === 'nested') {
      $cluster = $this->block('cluster', $this->brand->parent);
      Block::where('parent_id', $this->brand->parent_id)->where('id', '!=', $cluster->id)->update(['parent_id' => $cluster->id]);
    }
    foreach (['Home' => '/', 'Work' => '/work', 'Studio' => '/studio', 'Journal' => '/journal', 'Contact' => '/contact'] as $label => $url) {
      NavigationItem::create(['site_id' => $this->site->id, 'menu_key' => 'primary', 'title' => $label, 'url' => $url, 'link_type' => 'custom_url', 'visibility' => 'visible']);
    }
    app(RequestMemo::class)->clear();
    $screen = getenv('WEBBLOCKS_LOGO_SCREEN') ?: 'public';
    if ($screen === 'editor') {
      $this->actingAs($this->actor());
      $html = $this->get(route('admin.pages.slots.blocks', ['page' => $this->page, 'slot' => $this->page->slots()->first(), 'edit' => $this->brand->id]))->assertOk()->getContent();
    } elseif ($screen === 'preview') {
      $this->actingAs($this->actor());
      $input = json_decode(getenv('WEBBLOCKS_LOGO_PREVIEW_INPUT'), true, flags: JSON_THROW_ON_ERROR);
      $before = DB::table('wbcms_site_style_values')->get()->toArray();
      $response = $this->postJson(route('admin.appearance.types.preview', [$this->site, $this->brand->blockType]), $input);
      $this->assertContains($response->status(), [200, 409, 422]);
      $this->assertEquals($before, DB::table('wbcms_site_style_values')->get()->toArray());
      file_put_contents($path, json_encode(['status' => $response->status(), 'data' => $response->json()], JSON_THROW_ON_ERROR));

      return;
    } elseif ($screen === 'appearance') {
      $this->actingAs($this->actor());
      $html = $this->get(route('admin.appearance.index', ['site' => $this->site, 'block_type_id' => $this->brand->block_type_id]))->assertOk()->getContent();
    } else {
      $page = $this->page->fresh();
      app(PublicPagePresenter::class)->loadPreviewRelations($page);
      $html = view('webblocks-cms::public.pages.show', app(PublicPagePresenter::class)->present($page, preview: true, locale: 'en'))->render();
      $html = preg_replace_callback('~href="([^"]+)" data-wb-appearance-stylesheet~', fn ($match) => 'href="data:text/css;base64,'.base64_encode($this->get($match[1])->assertOk()->getContent()).'" data-wb-appearance-stylesheet', $html);
    }
    file_put_contents($path, str_replace('http://localhost/', '/', $html));
  }
}
