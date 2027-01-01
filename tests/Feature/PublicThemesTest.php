<?php

namespace WebBlocks\Cms\Tests\Feature;

use App\Models\User;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use WebBlocks\Cms\Actions\Sites\SaveSiteBlockStyles;
use WebBlocks\Cms\Http\Middleware\EnsureInstalled;
use WebBlocks\Cms\Models\BlockType;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Support\Appearance\AppearanceSchema;
use WebBlocks\Cms\Support\Appearance\BlockStyleCatalog;
use WebBlocks\Cms\Support\Appearance\BlockStyles;
use WebBlocks\Cms\Support\Blocks\CoreBlockTypeCatalogSyncer;
use WebBlocks\Cms\Support\InternalApiTokens\CmsApiTokenIssuer;
use WebBlocks\Cms\Support\PublicRendering\RequestMemo;
use WebBlocks\Cms\Support\Theme\PublicThemes;
use WebBlocks\Cms\Tests\Support\MaintenanceTestUser;
use WebBlocks\Cms\Tests\TestCase;
use ZipArchive;

final class PublicThemesTest extends TestCase
{
  private const PACKAGES = '/webadmin/api/system/themes';

  protected function defineEnvironment($app): void
  {
    parent::defineEnvironment($app);
    $app['config']->set('webblocks-cms.routes.admin', true);
    $app['config']->set('webblocks-cms.routes.public', true);
    $app['config']->set('auth.providers.users.model', User::class);
  }

  protected function defineDatabaseMigrations(): void
  {
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
  }

  protected function setUp(): void
  {
    parent::setUp();
    if (! class_exists(User::class)) {
      class_alias(MaintenanceTestUser::class, User::class);
    }
    $this->withoutMiddleware(EnsureInstalled::class);
    Locale::query()->firstOrCreate(['code' => 'en'], ['name' => 'English', 'is_enabled' => true, 'is_default' => true]);
  }

  public function test_panel_installs_passively_compares_and_restores_with_no_content_changes(): void
  {
    $this->actingAs($this->actor());
    [$site, $page] = $this->sitePage('one', true);
    [$other, $otherPage] = $this->sitePage('two');
    $content = DB::table('wbcms_page_translations')->orderBy('id')->get()->toArray();
    $packages = route('admin.system.themes.index');
    $this->get($packages)->assertOk()->assertSeeInOrder(['data-admin-listing-filters', 'Installed themes', 'data-wb-target="#theme-install"', '<dialog class="wb-modal" id="theme-install"', 'Manual theme install'], false)
      ->assertSee('data-wb-busy', false)->assertSee('id="theme-package"', false)->assertDontSee('id="upload-theme"', false);
    $this->from($packages)->post(route('admin.system.themes.store'), ['theme_operation' => 'upload'])
      ->assertRedirect($packages)->assertSessionHasErrors('package');
    $this->get($packages)->assertSeeInOrder(['id="theme-install" aria-labelledby="theme-install-title"', 'data-wb-admin-autoload-overlay', 'id="theme-package-error"'], false)->assertSee('aria-invalid="true"', false);
    $this->post(route('admin.system.themes.store'), ['package' => $this->archive()])->assertRedirect();
    $version = DB::table('wbcms_theme_versions')->value('id');
    $checksum = DB::table('wbcms_theme_versions')->value('checksum');
    $overview = route('admin.sites.themes.index', $site);

    $this->get(route('admin.sites.edit', [$site, 'tab' => 'theme']))->assertRedirect(route('admin.appearance.index', ['site' => $site->id]));
    $this->get(route('admin.appearance.index', ['site' => $site->id]))->assertOk()->assertSee($overview);
    $this->assertDatabaseCount('wbcms_site_theme_changes', 0);
    $comparison = route('admin.sites.themes.comparison', [$site, $version]);
    $this->get($overview)->assertOk()->assertSee('Site theme: one')->assertSee('Status on this site')
      ->assertSee('<span class="wb-badge">Available</span>', false)
      ->assertSee('wb-icon-eye')->assertSee($comparison)->assertDontSee('<iframe', false);
    $docs = Page::query()->create(['site_id' => $other->id, 'title' => 'Docs', 'slug' => 'docs', 'settings' => ['public_shell' => 'docs']]);
    $this->get(route('admin.sites.themes.index', $other))->assertOk()
      ->assertSee('Unsupported site layouts: docs.')->assertSee('wb-icon-eye')
      ->assertDontSee('<span class="wb-badge">Available</span>', false);
    $docs->delete();
    $this->get(route('admin.sites.themes.index', [$site, 'version' => $version]))->assertRedirect($comparison);
    $workspace = $this->get(route('admin.sites.themes.comparison', [$site, $version, 'page' => $page->id, 'button_corners' => 'soft']))
      ->assertOk()->assertSee('Theme preview: one — Editorial 1.0.0')->assertSee('Apply')
      ->assertSee('Current appearance')->assertSee('Candidate appearance')->assertSee('Activate on this site');
    $this->get($packages.'?search=1.0.0')->assertOk()->assertSee('data-wb-target="#theme-details-'.$version.'"', false)
      ->assertSee('aria-labelledby="theme-details-'.$version.'-title"', false)
      ->assertSee('1.0.0')->assertSee('Installed on')->assertSee('Reset')
      ->assertSee('wb-icon-trash')->assertSee('aria-label="Delete Editorial 1.0.0"', false)->assertDontSee('<details class="wb-collapse-panel"', false);
    $this->get($packages.'?search=unmatched')->assertOk()->assertSee('No installed items match your search.')
      ->assertDontSee('Editorial · 1.0.0');
    preg_match('/name="confirmation" value="([^"]+)"/', $workspace->getContent(), $matches);
    $preview = route('admin.sites.themes.preview', [$site, 'version' => $version, 'page' => $page->id, 'mode' => 'dark']);
    $this->get($preview)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')
      ->assertSee('data-mode="dark"', false)->assertSee('data-wb-theme-package="editorial"', false)->assertSee('Title for one');
    $this->assertDatabaseCount('wbcms_site_theme_changes', 0);

    $activate = route('admin.sites.themes.activate', $site);
    $this->post($activate, ['confirmation' => $matches[1]])->assertRedirect($overview);
    $this->get($overview)->assertOk()->assertSee('<span class="wb-badge wb-badge-success">Active</span>', false);
    $this->get('/one')->assertOk()->assertSee('data-wb-theme-corners="soft"', false)->assertSee('Title for one');
    $this->get(route('admin.pages.preview', $otherPage))->assertOk()->assertDontSee('data-wb-theme-package=', false);
    $assetUrl = route('public-theme-assets.show', [$version, $checksum, 'theme.css'], false);
    $this->get($assetUrl)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff')->assertSee('@scope', false);
    $this->get(route('public-theme-assets.show', [$version, $checksum, 'assets/dot.png'], false))->assertOk()->assertHeader('Content-Type', 'image/png');
    $this->assertDatabaseMissing('wbcms_site_theme_changes', ['site_id' => $other->id]);
    $this->assertDatabaseHas('wbcms_ext_resources', ['kind' => 'theme', 'locator' => (string) $version, 'verification' => 'native']);
    $this->assertDatabaseHas('wbcms_ext_bindings', ['kind' => 'site', 'reference' => (string) $site->id]);

    $this->from($overview)->post($activate, ['confirmation' => $matches[1]])->assertSessionHasErrors('confirmation');
    $revision = DB::table('wbcms_site_theme_changes')->where('site_id', $site->id)->value('id');
    $this->from($overview)->delete(route('admin.system.themes.destroy', $version))->assertSessionHasErrors('package');
    $this->post(route('admin.sites.themes.restore', $site), ['expected' => $revision])->assertRedirect($overview);
    $this->get('/one')->assertOk()->assertDontSee('data-wb-theme-package=', false)->assertSee('data-wb-public-theme="atlas"', false);
    $this->assertEquals($content, DB::table('wbcms_page_translations')->orderBy('id')->get()->toArray());
  }

  public function test_api_checks_scope_archives_layouts_and_version_changes(): void
  {
    $issuer = app(CmsApiTokenIssuer::class);
    $root = $this->actor();
    [$site, $page] = $this->sitePage('primary', true);
    [$other, $otherPage] = $this->sitePage('secondary');
    $ordinary = $issuer->issue('Site settings', $root, allowedSiteIds: [$site->id])->plainToken;
    $system = $issuer->issue('Theme packages', $root, ['themes.manage'])->plainToken;
    $this->withToken($ordinary)->getJson(self::PACKAGES)->assertForbidden();
    $this->withToken($ordinary)->getJson('/webadmin/api/sites/'.$other->id.'/themes')->assertForbidden();

    $this->withToken($system)->withHeader('Accept', 'application/json')
      ->post(self::PACKAGES, ['package' => $this->archive(css: '} body { color: red; } {')])
      ->assertUnprocessable()->assertJsonValidationErrors('package');
    $this->post(self::PACKAGES, ['package' => $this->archive(css: ':scope { background: url(https://example.com/image.png); }')])
      ->assertUnprocessable()->assertJsonValidationErrors('package');
    $this->assertDatabaseCount('wbcms_theme_versions', 0);
    $v1 = $this->post(self::PACKAGES, ['package' => $this->archive()])->assertCreated()->json('version.id');
    $this->post(self::PACKAGES, ['package' => $this->archive(css: ':scope { color: red; }')])
      ->assertUnprocessable()->assertJsonValidationErrors('package');

    $endpoint = '/webadmin/api/sites/'.$site->id.'/themes';
    $this->withToken($ordinary)->getJson($endpoint)->assertOk()->assertJsonPath('current', null);
    $this->get($endpoint.'/preview?version='.$v1.'&page='.$otherPage->id)->assertNotFound();
    $confirmation = $this->get($endpoint.'/preview?version='.$v1.'&page='.$page->id)->assertOk()->headers->get('X-WebBlocks-Theme-Confirmation');
    $this->assertNotNull($confirmation);
    $docs = Page::query()->create(['site_id' => $site->id, 'title' => 'Docs', 'slug' => 'docs', 'settings' => ['public_shell' => 'docs']]);
    $this->postJson($endpoint.'/activate', ['confirmation' => $confirmation])->assertUnprocessable()->assertJsonValidationErrors('version');
    $this->assertNull($this->get($endpoint.'/preview?version='.$v1.'&page='.$page->id)->assertOk()->headers->get('X-WebBlocks-Theme-Confirmation'));
    $docs->delete();

    $first = $this->postJson($endpoint.'/activate', ['confirmation' => $confirmation])->assertOk()->json('revision');
    $this->withToken($system)->post(self::PACKAGES, ['package' => $this->archive('1.1.0')])->assertCreated();
    $v2 = DB::table('wbcms_theme_versions')->where('version', '1.1.0')->value('id');
    $this->withToken($ordinary)->getJson($endpoint)->assertOk()->assertJsonPath('current.theme_version_id', $v1);
    $secondConfirmation = $this->get($endpoint.'/preview?version='.$v2.'&button_corners=sharp')->assertOk()->headers->get('X-WebBlocks-Theme-Confirmation');
    $second = $this->postJson($endpoint.'/activate', ['confirmation' => $secondConfirmation])->assertOk()->json('revision');
    $this->postJson($endpoint.'/restore', ['expected' => $second, 'revision' => $first])->assertOk();
    $this->getJson($endpoint)->assertJsonPath('current.theme_version_id', $v1)->assertJsonPath('current.button_corners', 'default');

    $this->withToken($system)->deleteJson(self::PACKAGES.'/'.$v2)->assertUnprocessable();
    $unused = $this->post(self::PACKAGES, ['package' => $this->archive('1.2.0')])->assertCreated()->json('version.id');
    $this->deleteJson(self::PACKAGES.'/'.$unused)->assertOk();
    $this->assertDatabaseMissing('wbcms_theme_assets', ['theme_version_id' => $unused]);
  }

  public function test_catalog_verifies_download_and_installs_update_without_switching_the_site(): void
  {
    $this->actingAs($this->actor());
    [$site, $page] = $this->sitePage('catalog-site', true);
    $packages = route('admin.system.themes.index');
    $catalog = route('admin.system.themes.catalog.index');
    $secondPage = route('admin.system.themes.catalog.index', ['page' => 2]);
    $install = route('admin.system.themes.catalog.store', ['page' => 2]);
    config(['webblocks-plugins.catalog.extensions_base_url' => '']);
    $this->get($catalog)->assertNotFound();
    $this->post(route('admin.system.themes.store'), ['package' => $this->archive()])->assertRedirect();
    $v1 = DB::table('wbcms_theme_versions')->value('id');
    $comparison = $this->get(route('admin.sites.themes.comparison', [$site, $v1, 'page' => $page->id]))->assertOk();
    preg_match('/name="confirmation" value="([^"]+)"/', $comparison->getContent(), $matches);
    $this->post(route('admin.sites.themes.activate', $site), ['confirmation' => $matches[1]])->assertRedirect();

    $origin = 'https://extensions.webblocksui.com';
    config([
      'webblocks-plugins.catalog.base_url' => null,
      'webblocks-plugins.catalog.extensions_base_url' => null,
    ]);
    $archive = $this->archive('1.1.0');
    $file = file_get_contents($archive->getPathname());
    $release = [
      'handle' => 'editorial', 'version' => '1.1.0', 'sha256' => hash('sha256', $file),
      'size' => strlen($file), 'layouts' => ['default'], 'download_url' => 'https://other.test/archive',
    ];
    $bytes = str_repeat('x', strlen($file));
    $download = $origin.'/themes/editorial/releases/1.1.0/download';
    Http::preventStrayRequests();
    Http::fake([
      $origin.'/api/themes?*' => fn ($request) => Http::response([
        'data' => [['handle' => 'editorial', 'name' => 'Editorial', 'release' => $release]],
        'next_page' => str_contains($request->url(), 'page=1') ? 2 : null,
      ]),
      $origin.'/api/themes/editorial/releases/1.1.0' => Http::response(['data' => $release]),
      $download => function () use (&$bytes) {
        return Http::response($bytes);
      },
    ]);

    $this->get($packages)->assertOk()->assertSee('Browse themes');
    Http::assertNothingSent();
    $this->get($catalog)->assertOk()->assertSee('Editorial')->assertSee('Update available')->assertSee('Install update')
      ->assertSee('wb-pagination wb-border-0', false)->assertSee($secondPage);
    $this->get($secondPage)->assertOk()->assertSee('aria-current="page">2', false)->assertSee($install)
      ->assertSeeInOrder(['wb-nav-group-label">System', 'wb-nav-group-label">Extensions', 'wb-nav-group-label">Maintenance'], false)
      ->assertSeeInOrder(['wb-breadcrumb-current">Extensions', 'wb-breadcrumb-link" href="'.$packages.'">Public themes', 'aria-current="page">Theme catalog'], false);
    $params = ['handle' => 'editorial', 'version' => '1.1.0'];
    $this->post($install, $params)->assertRedirect($secondPage)->assertSessionHasErrors('catalog');
    $this->assertStringContainsString('(update) (editorial · 1.1.0)', session('errors')->first('catalog'));
    $this->assertStringContainsString('Diagnostic reference', session('errors')->first('catalog'));
    $this->assertDatabaseCount('wbcms_theme_versions', 1);

    $bytes = $file;
    $this->post($install, $params)->assertRedirect($secondPage);
    $this->assertDatabaseHas('wbcms_theme_versions', ['handle' => 'editorial', 'version' => '1.1.0', 'checksum' => $release['sha256']]);
    $this->assertDatabaseHas('wbcms_site_theme_changes', ['site_id' => $site->id, 'theme_version_id' => $v1]);
    $this->assertDatabaseCount('wbcms_site_theme_changes', 1);
    $this->get($secondPage)->assertOk()->assertSee('Theme version installed.')->assertSee('Installed')->assertDontSee('Install update');
  }

  public function test_catalog_distinguishes_exact_installations_from_same_version_package_conflicts(): void
  {
    $this->actingAs($this->actor());
    $catalog = route('admin.system.themes.catalog.index');
    $install = route('admin.system.themes.catalog.store');
    $local = $this->archive();
    $catalogArchive = $this->archive(layouts: ['default', 'columns']);
    $bytes = file_get_contents($catalogArchive->getPathname());
    $release = [
      'handle' => 'editorial', 'version' => '1.0.0', 'sha256' => hash('sha256', $bytes),
      'size' => strlen($bytes), 'layouts' => ['columns', 'default'],
    ];
    $origin = 'https://extensions.webblocksui.com';
    config(['webblocks-plugins.catalog.extensions_base_url' => $origin]);
    Http::preventStrayRequests();
    Http::fake([
      $origin.'/api/themes?*' => function () use (&$release) {
        return Http::response(['data' => [['handle' => 'editorial', 'name' => 'Editorial', 'release' => $release]], 'next_page' => null]);
      },
      $origin.'/api/themes/editorial/releases/1.0.0' => function () use (&$release) {
        return Http::response(['data' => $release]);
      },
      $origin.'/themes/editorial/releases/1.0.0/download' => fn () => Http::response($bytes),
    ]);

    $release['layouts'] = ['default'];
    $params = ['handle' => 'editorial', 'version' => '1.0.0'];
    $this->post($install, $params)->assertRedirect($catalog)->assertSessionHasErrors('catalog');
    $this->assertDatabaseCount('wbcms_theme_versions', 0);
    $release['layouts'] = ['columns', 'default'];

    $this->post(route('admin.system.themes.store'), ['package' => $local])->assertRedirect();
    $localChecksum = hash_file('sha256', $local->getPathname());
    $this->get($catalog)->assertOk()->assertSee('wb-cms-catalog-card', false)->assertSee('wb-icon-palette', false)
      ->assertSee('aria-label="Catalog layouts"', false)->assertSee('>columns</span>', false)->assertSee('>default</span>', false)
      ->assertSee('Different package installed')->assertDontSee('>Installed</span>', false)
      ->assertDontSee('aria-label="Install Editorial"', false);

    $this->post($install, $params)->assertRedirect($catalog)->assertSessionHasErrors('package');
    $this->assertDatabaseCount('wbcms_theme_versions', 1);
    $this->assertDatabaseHas('wbcms_theme_versions', ['version' => '1.0.0', 'checksum' => $localChecksum]);

    $release['sha256'] = $localChecksum;
    $release['layouts'] = ['default'];
    $this->get($catalog)->assertOk()->assertSee('>Installed</span>', false)->assertDontSee('Different package installed');

    $release['version'] = '0.9.0';
    $this->get($catalog)->assertOk()->assertSee('Newer version installed')->assertDontSee('>Installed</span>', false)
      ->assertDontSee('aria-label="Install Editorial"', false);
  }

  public function test_catalog_api_installs_and_updates_checksum_pinned_packages_without_activation(): void
  {
    $user = $this->actor();
    $token = app(CmsApiTokenIssuer::class)->issue('Theme catalog', $user, ['themes.manage'])->plainToken;
    $readonly = app(CmsApiTokenIssuer::class)->issue('Read content', $user, ['content.read'])->plainToken;
    $origin = 'https://catalog.example.test';
    config(['webblocks-plugins.catalog.extensions_base_url' => $origin]);
    Http::preventStrayRequests();
    $file = $this->archive();
    $bytes = file_get_contents($file->getPathname());
    $release = ['handle' => 'editorial', 'version' => '1.0.0', 'sha256' => hash('sha256', $bytes), 'size' => strlen($bytes), 'layouts' => ['default']];
    Http::fake([
      $origin.'/api/themes?*' => Http::response(['data' => [['handle' => 'editorial', 'name' => 'Editorial', 'release' => $release]], 'next_page' => null]),
      $origin.'/api/themes/editorial/releases/*' => fn () => Http::response(['data' => $release]),
      $origin.'/themes/editorial/releases/*/download' => fn () => Http::response($bytes),
    ]);
    $url = '/webadmin/api/themes/catalog/editorial';
    $this->withToken($readonly)->getJson('/webadmin/api/themes/catalog')->assertForbidden();
    $this->withToken($token)->getJson('/webadmin/api/themes/catalog')->assertOk()->assertJsonPath('data.0.state', 'install');
    $this->assertDatabaseCount('wbcms_theme_versions', 0);
    $this->withToken($token)->postJson($url.'/install', ['version' => '1.0.0', 'checksum' => str_repeat('0', 64)])->assertUnprocessable();
    $this->assertDatabaseCount('wbcms_theme_versions', 0);
    $this->withToken($token)->postJson($url.'/install', ['version' => '1.0.0', 'checksum' => $release['sha256']])->assertCreated()->assertJsonPath('installed.activation_changed', false);
    $this->assertDatabaseCount('wbcms_theme_versions', 1);
    $this->withToken($token)->postJson($url.'/install', ['version' => '1.0.0', 'checksum' => $release['sha256']])->assertConflict();
    $file = $this->archive('1.1.0');
    $bytes = file_get_contents($file->getPathname());
    $release = ['handle' => 'editorial', 'version' => '1.1.0', 'sha256' => hash('sha256', $bytes), 'size' => strlen($bytes), 'layouts' => ['default']];
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake([
      $origin.'/api/themes/editorial/releases/*' => Http::response(['data' => $release]),
      $origin.'/themes/editorial/releases/*/download' => Http::response($bytes),
    ]);
    $this->withToken($token)->postJson($url.'/update', ['version' => '1.1.0', 'checksum' => $release['sha256']])->assertOk()->assertJsonPath('updated.version', '1.1.0');
    $this->assertDatabaseCount('wbcms_theme_versions', 2);
    $this->assertDatabaseCount('wbcms_site_theme_changes', 0);
    $this->withToken($token)->postJson($url.'/update', ['version' => '1.0.0', 'checksum' => $release['sha256']])->assertConflict();
  }

  public function test_format_two_defaults_follow_the_active_theme_and_reset_restores_inheritance(): void
  {
    $this->actingAs($this->actor());
    [$site] = $this->sitePage('styled', true);
    app(CoreBlockTypeCatalogSyncer::class)->sync();
    AppearanceSchema::ensure();
    $type = BlockType::query()->where('slug', 'card')->firstOrFail();
    $catalog = app(BlockStyleCatalog::class);
    $field = $catalog->fields($type->id)->first(fn ($r) => $r->property_key === 'root.background' && $r->mode === 'all' && $r->state === 'normal');
    $themes = app(PublicThemes::class);
    $file = $this->archive(styleDefaults: [['type' => 'card', 'property' => 'root.background', 'value' => '#aabbcc']]);
    $version = $themes->install($file->getRealPath());
    $this->assertDatabaseHas('wbcms_style_defaults', ['context_id' => $field->context_id, 'colour_value' => '#aabbcc']);
    DB::table('wbcms_site_theme_changes')->insert(['site_id' => $site->id, 'theme_version_id' => $version->id, 'button_corners' => 'default', 'created_at' => now()]);
    app(RequestMemo::class)->clear();
    $styles = app(BlockStyles::class);
    $appearance = $themes->appearance($version, 'default');
    $this->assertStringContainsString('background-color:#aabbcc', $styles->css($site, theme: $appearance));
    $save = app(SaveSiteBlockStyles::class);
    $save->execute($site, $type, [$field->context_id => '#112233'], 0, $styles->dependencies($site), null);
    $css = $styles->css($site, theme: $appearance);
    $this->assertTrue(strpos($css, '#aabbcc') < strpos($css, '#112233'));
    $save->execute($site, $type, [], 1, $styles->dependencies($site), null, resetType: true);
    $this->assertStringContainsString('background-color:#aabbcc', $styles->css($site, theme: $appearance));
    $this->assertStringNotContainsString('#112233', $styles->css($site, theme: $appearance));
    $this->post(route('admin.system.themes.store'), ['package' => $this->archive('1.1.0', styleDefaults: [['type' => 'card', 'property' => 'root.background', 'value' => 'red;display:none']])])->assertSessionHasErrors('package');
    $this->assertDatabaseCount('wbcms_theme_versions', 1);
  }

  private function actor(): User
  {
    return User::query()->findOrFail($this->cmsActor((new User)->forceFill(['role' => 'super_admin']))->id);
  }

  private function sitePage(string $handle, bool $primary = false): array
  {
    $site = Site::query()->create(['name' => $handle, 'handle' => $handle, 'is_primary' => $primary, 'public_theme_preset' => 'atlas']);
    $page = Page::query()->create([
      'site_id' => $site->id, 'title' => 'Title for '.$handle, 'slug' => $handle, 'status' => Page::STATUS_PUBLISHED,
    ]);

    return [$site, $page];
  }

  private function archive(string $version = '1.0.0', string $css = ':scope { background-image: url(assets/dot.png); }', array $layouts = ['default'], ?array $styleDefaults = null): UploadedFile
  {
    $path = tempnam(sys_get_temp_dir(), 'wbcms-test-theme-');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::OVERWRITE);
    $zip->addFromString('webblocks-theme.json', json_encode([
      'format_version' => $styleDefaults === null ? 1 : 2, 'name' => 'Editorial', 'handle' => 'editorial', 'version' => $version,
      'license' => 'MIT', 'cms' => '^1.131.1', 'ui' => '^2.35.1', 'layouts' => $layouts, 'button_corners' => true,
      ...($styleDefaults === null ? [] : ['style_defaults' => $styleDefaults]),
    ], JSON_THROW_ON_ERROR));
    $zip->addFromString('theme.css', $css);
    $zip->addFromString('assets/dot.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a6O0AAAAASUVORK5CYII='));
    $zip->close();
    $file = UploadedFile::fake()->createWithContent('editorial.zip', file_get_contents($path));
    unlink($path);

    return $file;
  }
}
