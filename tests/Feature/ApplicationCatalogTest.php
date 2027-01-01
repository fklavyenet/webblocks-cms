<?php

namespace WebBlocks\Cms\Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use WebBlocks\Cms\Actions\Installation\AdoptInstallationIdentity;
use WebBlocks\Cms\Http\Middleware\EnsureInstalled;
use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Models\BlockType;
use WebBlocks\Cms\Models\EmbeddedApplication;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Support\Applications\ApplicationArchive;
use WebBlocks\Cms\Support\Applications\ApplicationCatalog;
use WebBlocks\Cms\Support\Applications\ApplicationReleaseSchema;
use WebBlocks\Cms\Support\InternalApiTokens\CmsApiTokenIssuer;
use WebBlocks\Cms\Support\Plugins\Catalog\PrivateCatalogConnection;
use WebBlocks\Cms\Support\Plugins\Catalog\PrivateCatalogException;
use WebBlocks\Cms\Support\WebBlocks;
use WebBlocks\Cms\Tests\Support\MaintenanceTestUser;
use WebBlocks\Cms\Tests\TestCase;
use ZipArchive;

class ApplicationCatalogTest extends TestCase
{
  private string $root;

  private string $url;

  private Site $site;

  private array $versions = [];

  private array $archives = [];

  private array $extraApps = [];

  private int $downloadStatus = 200;

  private int $catalogStatus = 200;

  private const ENDPOINT = 'http://127.0.0.1:9881/api/private/catalog/embedded-apps';

  protected function defineEnvironment($app): void
  {
    parent::defineEnvironment($app);
    $app['config']->set([
      'webblocks-cms.routes.admin' => true, 'webblocks-cms.routes.public' => true,
      'app.url' => 'https://cms.example.test', 'cms.embedded_apps_pilot' => true,
      'cms.multisite.unknown_host_fallback' => true, 'webblocks-plugins.catalog.private_development_origin' => 'http://127.0.0.1:9881',
    ]);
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
    $this->root = sys_get_temp_dir().'/cms-app-catalog-'.bin2hex(random_bytes(6));
    File::ensureDirectoryExists($this->root.'/public/cms/js/public');
    $this->app->useStoragePath($this->root.'/storage');
    $this->app->usePublicPath($this->root.'/public');
    copy(dirname(__DIR__, 2).'/public/cms/js/public/application-host.js', public_path('cms/js/public/application-host.js'));
    $this->withoutMiddleware(EnsureInstalled::class);
    $this->site = Site::create(['name' => 'Fixture', 'handle' => 'fixture', 'is_primary' => true]);
    $this->url = '/webadmin/api/sites/'.$this->site->id.'/application-catalog';
    app(AdoptInstallationIdentity::class)->execute();
    $connection = app(PrivateCatalogConnection::class);
    $credential = bin2hex(random_bytes(32));
    $connection->write(['credential' => Crypt::encryptString($credential), 'status' => 'connected', 'expires_at' => now()->addDay()->toIso8601String()]);
    $this->token(['applications.read', 'applications.write']);
    Http::preventStrayRequests();
    Http::fake([self::ENDPOINT.'*' => function ($request) use ($credential, $connection) {
      if (! $request->hasHeader('Authorization', 'Bearer '.$credential) || ! $request->hasHeader('X-WebBlocks-Installation', $connection->installationId())) {
        return Http::response([], 401);
      }
      $path = explode('?', $request->url())[0];
      if (str_ends_with($path, '/download')) {
        return Http::response($this->archives[basename(dirname($path))], $this->downloadStatus);
      }
      $app = ['name' => 'Color step', 'handle' => 'color-step', 'releases' => array_values($this->versions)];

      return Http::response(['data' => $path === self::ENDPOINT ? ['embedded_apps' => [$app, ...$this->extraApps]] : $app], $this->catalogStatus);
    }]);
  }

  protected function tearDown(): void
  {
    File::deleteDirectory($this->root);
    parent::tearDown();
  }

  private function token(array $capabilities, ?array $sites = null): void
  {
    $this->withToken(app(CmsApiTokenIssuer::class)->issue('Fixture', capabilities: $capabilities, allowedSiteIds: $sites)->plainToken);
  }

  private function fixture(string $version, array $files = [], array $fields = []): array
  {
    $path = $this->root.'/fixture.zip';
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    foreach ($files ?: ['index.html' => '<script src="./assets/test.js"></script>', 'assets/test.js' => '// '.$version, 'LICENSE.md' => 'MIT', 'TRANSLATIONS.md' => 'Fixture'] as $name => $contents) {
      $zip->addFromString($name, $contents);
    }
    $zip->close();
    $bytes = $this->archives[$version] = file_get_contents($path);
    $sha = hash('sha256', $bytes);
    $this->versions[$version] = $fields + [
      'schemaVersion' => 1, 'type' => 'embedded-app', 'handle' => 'color-step', 'name' => 'Color step',
      'version' => $version, 'entry' => 'index.html', 'renderMode' => 'iframe', 'testedCms' => [WebBlocks::version()],
      'host' => ['required' => ['locale.v1'], 'optional' => ['other.v1']], 'visibility' => 'private', 'status' => 'published',
      'releaseNotes' => 'Fixture release '.$version, 'license' => 'MIT', 'distributionRights' => true,
      'size_bytes' => strlen($bytes), 'sha256' => $sha, 'compatible' => true,
      'download_url' => self::ENDPOINT.'/color-step/releases/'.$version.'/download?cms_version='.WebBlocks::version(),
    ];

    return ['operation' => 'install', 'handle' => 'color-step', 'version' => $version, 'sha256' => $sha];
  }

  public function test_install_activate_upgrade_and_offline_rollback_keep_identity_and_files(): void
  {
    $one = $this->fixture('1.0.0');
    $two = $this->fixture('1.1.0');
    $this->getJson($this->url)->assertOk()->assertJsonPath('catalog_error', null)->assertJsonCount(2, 'applications.0.releases')->assertDontSee('download_url');
    $this->postJson($this->url, $one)->assertOk()->assertJsonPath('release.entry_url', null)->assertJsonPath('release.enabled', false);
    $this->postJson($this->url, $one)->assertOk();
    $this->assertSame(1, DB::table(ApplicationReleaseSchema::TABLE)->count());
    $app = EmbeddedApplication::sole();
    $activate = ['operation' => 'activate', 'enable' => true, 'application_id' => $app->id];
    $entry = '/webblocks-applications/color-step/1.0.0/index.html';
    $this->get($entry)->assertNotFound();
    $this->postJson($this->url, $activate + $one)->assertOk()->assertJsonPath('release.entry_url', $entry);
    $this->get($entry)->assertOk()->assertSee('./assets/test.js')->assertHeader('Access-Control-Allow-Origin', '*');
    $this->get(dirname($entry).'/assets/test.js')->assertOk()->assertSee('1.0.0');
    $this->downloadStatus = 403;
    $this->postJson($this->url, $two)->assertUnprocessable();
    $this->downloadStatus = 200;
    $this->postJson($this->url, $two)->assertOk()->assertJsonPath('release.entry_url', $entry);
    $this->get(str_replace('1.0.0', '1.1.0', $entry))->assertNotFound();
    $this->postJson($this->url, $activate + $two)->assertOk();
    $this->assertSame('1.1.0', $app->fresh()->version);
    $this->get($entry)->assertNotFound();
    $this->catalogStatus = 401;
    $this->getJson($this->url)->assertOk()->assertJsonPath('catalog_error', 'unauthorized')->assertJsonCount(2, 'applications.0.installed');
    $this->postJson($this->url, $activate + $one)->assertOk()->assertJsonPath('release.entry_url', $entry);
    $this->assertSame($app->id, EmbeddedApplication::sole()->id);
    file_put_contents(app(ApplicationArchive::class)->path($two['sha256']), 'corrupt');
    $this->postJson($this->url, $activate + $two)->assertUnprocessable()->assertJsonPath('code', 'invalid_archive');
    $this->get($entry)->assertOk();
  }

  public function test_adoption_is_explicit_and_multi_site_activation_is_blocked(): void
  {
    $app = EmbeddedApplication::create(['name' => 'Local title', 'handle' => 'color-step', 'version' => '0.5.0', 'entry_url' => '/old', 'render_mode' => 'iframe', 'is_enabled' => true]);
    $one = $this->fixture('1.0.0');
    $this->postJson($this->url, $one)->assertUnprocessable();
    Http::assertNothingSent();
    $this->postJson($this->url, $one + ['adopt_application_id' => $app->id])->assertOk();
    $this->assertSame('/old', $app->fresh()->entry_url);
    $this->assertSame('Local title', $app->fresh()->name);
    $replacement = $this->fixture('1.0.0', ['index.html' => 'changed']);
    $this->postJson($this->url, $replacement)->assertUnprocessable()->assertJsonPath('code', 'conflict');
    Site::create(['name' => 'Other', 'handle' => 'other']);
    $this->postJson($this->url, ['operation' => 'activate', 'application_id' => $app->id] + $one)->assertUnprocessable()->assertJsonPath('code', 'single_site');
    $this->assertSame('/old', $app->fresh()->entry_url);
  }

  public function test_active_frame_uses_only_declared_features_and_preserves_search_and_page_state(): void
  {
    $one = $this->fixture('1.0.0');
    $this->postJson($this->url, $one)->assertOk();
    $app = EmbeddedApplication::sole();
    $page = Page::create(['site_id' => $this->site->id, 'title' => 'Demo', 'slug' => 'demo', 'status' => 'draft']);
    $block = Block::create(['page_id' => $page->id, 'type' => 'application', 'settings' => ['application_handle' => $app->handle]]);
    $block->setRelation('blockType', new BlockType(['slug' => 'application', 'name' => 'Application']));
    $block->setRelation('renderPage', $page);
    $this->postJson($this->url, ['operation' => 'activate', 'enable' => true, 'application_id' => $app->id] + $one)->assertOk();
    $this->getJson('/webadmin/api/applications?search=COLOR&render_mode=iframe')->assertOk()->assertJsonPath('count', 1);
    $this->getJson('/webadmin/api/applications?search=absent')->assertOk()->assertJsonPath('count', 0);
    $this->getJson($this->url)->assertOk()->assertJsonPath('applications.0.site_count', 1);
    $this->assertSame('draft', $page->fresh()->status);
    $html = view('webblocks-cms::pages.partials.blocks.application', compact('block'))->render();
    $this->assertStringContainsString('sandbox="allow-scripts"', $html);
    $this->assertStringContainsString('index.html#wbHost=', $html);
    $this->assertStringContainsString('locale.v1', $html);
    $this->assertStringNotContainsString('other.v1', $html);
    $this->assertStringNotContainsString('guest-progress.v1', $html);
  }

  public function test_missing_host_script_prevents_required_but_not_optional_features(): void
  {
    File::delete(public_path('cms/js/public/application-host.js'));
    $one = $this->fixture('1.0.0');
    $this->getJson($this->url)->assertOk()->assertJsonPath('host', [])->assertJsonPath('applications.0.releases', fn ($list) => ! $list['1.0.0']['compatible']);
    $this->postJson($this->url, $one)->assertUnprocessable();
    $two = $this->fixture('1.1.0', fields: ['host' => ['required' => [], 'optional' => ['guest-progress.v1']]]);
    $this->postJson($this->url, $two)->assertOk();
  }

  public function test_other_panel_users_cannot_access_the_catalog_or_change_the_registry(): void
  {
    $this->actingAs(User::forceCreate(['name' => 'Reader', 'email' => 'reader@example.test', 'role' => 'editor', 'password' => 'unused', 'is_active' => true]));
    $this->get(route('admin.embedded-applications.index'))->assertForbidden();
    $this->get(route('admin.embedded-applications.catalog.index'))->assertForbidden();
    $this->post(route('admin.embedded-applications.catalog.store', $this->site), $this->fixture('1.0.0'))->assertForbidden();
    Http::assertNothingSent();
  }

  public function test_production_keeps_registry_access_but_never_enables_the_pilot(): void
  {
    $this->app['env'] = 'production';
    $this->assertSame([], ApplicationCatalog::capabilities());
    $this->getJson($this->url)->assertForbidden();
    $this->postJson($this->url, $this->fixture('1.0.0'))->assertForbidden();
    $this->actingAs(User::forceCreate(['name' => 'Fixture', 'email' => 'fixture@example.test', 'role' => 'super_admin', 'password' => 'unused', 'is_active' => true]));
    $this->get(route('admin.embedded-applications.index'))->assertOk()->assertDontSee(route('admin.embedded-applications.catalog.index'));
    $this->get(route('admin.embedded-applications.catalog.index'))->assertForbidden();
    Http::assertNothingSent();
  }

  public function test_permissions_expiry_and_pilot_gate_precede_download(): void
  {
    $one = $this->fixture('1.0.0');
    $this->token(['applications.read']);
    $this->postJson($this->url, $one)->assertForbidden();
    $this->token(['plugins.manage']);
    $this->getJson($this->url)->assertForbidden();
    $this->token(['applications.write'], [$this->site->id]);
    $this->postJson($this->url, $one)->assertForbidden();
    $this->token(['applications.write']);
    app(PrivateCatalogConnection::class)->write(['expires_at' => now()->subDay()->toIso8601String()]);
    $this->postJson($this->url, $one)->assertUnprocessable()->assertJsonPath('code', 'disconnected');
    config(['cms.embedded_apps_pilot' => false]);
    $this->postJson($this->url, $one)->assertForbidden();
    Http::assertNothingSent();
  }

  public function test_rejects_bad_metadata_incompatible_and_corrupt_releases(): void
  {
    foreach ([['testedCms' => ['0.0.1']], ['host' => ['required' => ['unknown.v1'], 'optional' => []]],
      ['download_url' => 'https://other.invalid/file'], ['status' => 'draft'], ['distributionRights' => false],
      ['size_bytes' => ApplicationCatalog::MAX_BYTES + 1], ['size_bytes' => 1]] as $fields) {
      $input = $this->fixture('1.0.0', fields: $fields);
      $this->postJson($this->url, $input)->assertUnprocessable();
    }
    $input = $this->fixture('1.0.0');
    $this->archives['1.0.0'][10] = 'x';
    $this->postJson($this->url, $input)->assertUnprocessable()->assertJsonPath('code', 'invalid_archive');
    $this->assertSame(0, EmbeddedApplication::count());
  }

  public function test_static_archive_guards(): void
  {
    foreach ([['missing.html' => 'x'], ['INDEX.html' => 'x'], ['index.html' => ''], ['../x.js' => 'x'], ['file.php.js' => 'x'], ['other.md' => 'x'], ['LICENSE.md' => "\0"], ['TRANSLATIONS.md' => "\xff"],
      ['x.js' => '1', 'X.js' => '2'], ['x.js' => '1', 'x.js/n.js' => '2'], ['a\\b.js' => 'x'], ['dir/' => ''],
      ['index.html' => '   '], ['index.html' => "a\0b"], ['index.html' => "\xff"], ['index.html' => '<base href="/">'],
      ['index.html' => '<script src="./missing.js"></script>'], ['index.html' => '<link href="missing.css">'],
      ['index.html' => '<video poster="missing.jpg"></video>'], ['index.html' => '<object data="missing.svg"></object>'],
      ['index.html' => '<img src="Box.jpg">', 'box.jpg' => 'x']] as $i => $files) {
      if ($i > 2 && ! isset($files['index.html'])) {
        $files['index.html'] = 'ok';
      }
      $input = $this->fixture('1.0.0', $files);
      $file = $this->root.'/fixture.zip';
      try {
        app(ApplicationArchive::class)->validate($file, $input['sha256'], strlen($this->archives['1.0.0']));
        $this->fail('Invalid archive accepted at '.$i);
      } catch (PrivateCatalogException $exception) {
        $this->assertSame('invalid_archive', $exception->reason);
      }
    }
  }

  public function test_archive_rejects_links_encryption_excessive_count_and_oversized_members(): void
  {
    $file = $this->root.'/fixture.zip';
    foreach (['link', 'encrypted', 'count', 'large'] as $case) {
      $zip = new ZipArchive;
      $zip->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE);
      $zip->addFromString('index.html', 'ok');
      if ($case === 'link') {
        $zip->setExternalAttributesName('index.html', ZipArchive::OPSYS_UNIX, 0120777 << 16);
      } elseif ($case === 'encrypted') {
        $zip->setEncryptionName('index.html', ZipArchive::EM_AES_256, bin2hex(random_bytes(5)));
      } elseif ($case === 'count') {
        for ($i = 0; $i < 2000; $i++) {
          $zip->addFromString($i.'.js', '');
        }
      } else {
        $zip->addFromString('large.txt', str_repeat('a', 25 * 1024 * 1024 + 1));
      }
      $zip->close();
      clearstatcache(true, $file);
      try {
        app(ApplicationArchive::class)->validate($file, hash_file('sha256', $file), filesize($file));
        $this->fail('Unexpected acceptance of '.$case);
      } catch (PrivateCatalogException $exception) {
        $this->assertSame('invalid_archive', $exception->reason);
      }
    }
  }

  public function test_paged_catalog_preserves_release_rows_and_panel_actions(): void
  {
    $this->fixture('1.0.0');
    $this->actingAs(User::forceCreate(['name' => 'Fixture', 'email' => 'pages@example.test', 'role' => 'super_admin', 'password' => 'unused', 'is_active' => true]));
    $url = route('admin.embedded-applications.catalog.index');
    for ($i = 1; $i <= 42; $i++) {
      $row = ['handle' => 'example-'.$i, 'name' => 'Example #'.$i, 'download_url' => null] + $this->versions['1.0.0'];
      $this->extraApps[] = ['handle' => $row['handle'], 'name' => $row['name'], 'releases' => [$row]];
    }
    $this->get($url)->assertOk()->assertSee('Showing 1-20 of 43')->assertSee('?page=2')->assertDontSee('Example #20');
    $this->get($url.'?page=2')->assertOk()->assertSee('Showing 21-40 of 43')->assertSee('?page=1')->assertSee('?page=3')->assertSee('Example #20');
    $this->get($url.'?page=3')->assertOk()->assertSee('Showing 41-43 of 43')->assertSee('Example #42')->assertDontSee('?page=4');
  }

  public function test_panel_uses_same_install_and_activation_service(): void
  {
    $one = $this->fixture('1.0.0');
    $this->actingAs(User::forceCreate(['name' => 'Fixture', 'email' => 'fixture@example.test', 'role' => 'super_admin', 'password' => 'unused', 'is_active' => true]));
    $url = route('admin.embedded-applications.catalog.index');
    $post = route('admin.embedded-applications.catalog.store', $this->site);
    $this->get($url)->assertOk()->assertSee('Fixture release 1.0.0')->assertSee('Private application catalog');
    $this->from($url)->post($post, $one)->assertRedirect($url)->assertSessionHasNoErrors();
    $app = EmbeddedApplication::sole();
    $this->get($url)->assertOk()->assertSee('Select version');
    $this->from($url)->post($post, ['operation' => 'activate', 'application_id' => $app->id] + $one)->assertRedirect($url)->assertSessionHasNoErrors();
    $this->assertSame('/webblocks-applications/color-step/1.0.0/index.html', $app->fresh()->entry_url);
    $this->assertFalse($app->fresh()->is_enabled);
  }
}
