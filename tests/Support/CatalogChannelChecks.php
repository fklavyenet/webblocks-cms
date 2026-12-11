<?php

namespace WebBlocks\Cms\Tests\Support;

use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Support\InternalApiTokens\CmsApiTokenIssuer;
use WebBlocks\Cms\Support\System\SystemSettings;
use WebBlocks\Cms\Support\Theme\PublicThemes;
use WebBlocks\Cms\Support\Translations\NativeLanguagePacks;
use ZipArchive;

/** Real panel/catalog, installed-list and bearer API requests share package fixtures. */
trait CatalogChannelChecks
{
  public static function catalogChannels(): array
  {
    $cases = [];
    foreach (['theme', 'language_pack'] as $type) {
      foreach (['catalog', 'list', 'api'] as $channel) {
        $cases[$type.' '.$channel] = [$type, $channel];
      }
    }

    return $cases;
  }

  #[DataProvider('catalogChannels')]
  public function test_catalog_channels_update_without_changing_activation_or_language_choices(string $type, string $channel): void
  {
    $this->withCatalogPackage($type, function (array $release, string $bytes) use ($type, $channel): void {
      $before = $this->catalogInstalledState($type);
      $this->fakeCatalogPackage($type, $release, $bytes);
      $response = $this->catalogRequest($channel, $type, $release);
      $this->assertCatalogResponse($response, $channel, true);
      if ($channel === 'api') {
        $response->assertJsonPath('updated.version', '1.1.0')->assertJsonPath('updated.sha256', $release['sha256'])
          ->assertJsonPath('updated.'.($type === 'theme' ? 'activation_changed' : 'default_language_changed'), false);
      }
      $after = $this->catalogInstalledState($type);
      $this->assertSame('1.1.0', $after['version']);
      $this->assertSame($release['sha256'], $after['checksum']);
      $this->assertSame($before['selections'], $after['selections']);
      $this->assertSame($before['history'], $after['history']);
      if ($type === 'theme') {
        $this->assertDatabaseCount('wbcms_theme_versions', 2);
      } else {
        $this->assertTrue(app(NativeLanguagePacks::class)->sourceMatches('ru'));
        $this->assertDatabaseCount('wbcms_native_language_packs', 1);
      }

      // Native catalog reinstallation stays idempotent. Explicit API update
      // and the installed-list update refuse an already-current selection.
      $this->fakeCatalogPackage($type, $release, $bytes);
      $again = $this->catalogRequest($channel, $type, $release);
      if ($channel === 'api') {
        $again->assertConflict()->assertJsonPath('code', 'catalog_state_conflict');
      } else {
        $this->assertCatalogResponse($again, $channel, $channel === 'catalog');
      }
      $this->assertEquals($after, $this->catalogInstalledState($type));
    });
  }

  #[DataProvider('catalogChannels')]
  public function test_catalog_channels_preserve_installed_content_when_download_integrity_fails(string $type, string $channel): void
  {
    $this->withCatalogPackage($type, function (array $release, string $bytes) use ($type, $channel): void {
      $before = $this->catalogInstalledState($type);
      $this->fakeCatalogPackage($type, $release, str_repeat('x', strlen($bytes)));
      $response = $this->catalogRequest($channel, $type, $release);
      $this->assertCatalogResponse($response, $channel, false);
      if ($channel === 'api') {
        $response->assertJsonPath('code', 'catalog_update_failed')->assertJsonPath('operation.identifier', $type === 'theme' ? 'editorial' : 'ru');
      } else {
        $this->assertMatchesRegularExpression('/[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}/', session('errors')->first());
      }
      $this->assertEquals($before, $this->catalogInstalledState($type));
      Http::assertSent(fn ($request) => str_ends_with($request->url(), '/download'));
    });
  }

  #[DataProvider('catalogChannels')]
  public function test_theme_version_selection_remains_explicit_while_the_installed_list_requires_its_current_candidate(string $type, string $channel): void
  {
    if ($type !== 'theme') {
      // Language catalogs select one source-compatible release per language;
      // unlike themes, a different catalog release cannot be fetched by pin.
      $this->withCatalogPackage($type, function (array $release, string $bytes) use ($type, $channel): void {
        $before = $this->catalogInstalledState($type);
        $this->fakeCatalogPackage($type, array_replace($release, ['version' => '1.2.0']), $bytes);
        $this->assertCatalogResponse($this->catalogRequest($channel, $type, $release), $channel, false);
        $this->assertEquals($before, $this->catalogInstalledState($type));
        Http::assertNotSent(fn ($request) => str_ends_with($request->url(), '/download'));
      });

      return;
    }

    $this->withCatalogPackage($type, function (array $release, string $bytes) use ($type, $channel): void {
      $before = $this->catalogInstalledState($type);
      $this->fakeCatalogPackage($type, $release, $bytes, array_replace($release, ['version' => '1.2.0']));
      $this->assertCatalogResponse($this->catalogRequest($channel, $type, $release), $channel, $channel !== 'list');
      if ($channel === 'list') {
        $this->assertEquals($before, $this->catalogInstalledState($type));
        Http::assertNotSent(fn ($request) => str_ends_with($request->url(), '/download'));
      } else {
        $this->assertSame('1.1.0', $this->catalogInstalledState($type)['version']);
        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/latest'));
      }
    });
  }

  public function test_explicit_api_update_requires_an_existing_package_before_fetching_catalog_metadata(): void
  {
    foreach (['theme' => 'editorial', 'language_pack' => 'ru'] as $type => $identifier) {
      $this->catalogRequest('api', $type, ['version' => '1.1.0', 'sha256' => str_repeat('a', 64)])
        ->assertConflict()->assertJsonPath('code', 'catalog_state_conflict');
    }
    Http::assertNothingSent();
  }

  private function withCatalogPackage(string $type, callable $check): void
  {
    if ($type === 'theme') {
      $id = $this->theme('1.0.0');
      $themes = app(PublicThemes::class);
      $site = Site::create(['name' => 'Synthetic catalog site', 'handle' => 'catalog-check']);
      Page::create(['site_id' => $site->id, 'title' => 'Home', 'slug' => 'home']);
      $themes->activate($site, $themes->confirmation($site, $themes->describe($themes->version($id)), 'default', 0));
      $zip = $this->archive('1.1.0');
      $check($this->themeRelease($zip), file_get_contents($zip->getPathname()));
    } else {
      $this->withLanguage(function (string $zip) use ($check): void {
        app(NativeLanguagePacks::class)->installArchive($zip, code: 'ru', releaseVersion: '1.0.0');
        app(SystemSettings::class)->save([SystemSettings::ADMIN_LOCALE => 'ru']);
        $archive = new ZipArchive;
        $archive->open($zip);
        $archive->addFromString('README.md', 'Synthetic catalog update.');
        $archive->close();
        $bytes = file_get_contents($zip);
        $check($this->languageRelease($bytes), $bytes);
      });
    }
  }

  private function fakeCatalogPackage(string $type, array $release, string $bytes, ?array $latest = null): void
  {
    Http::swap(new Factory);
    Http::preventStrayRequests();
    $latest ??= $release;
    Http::fake($type === 'theme' ? [
      self::CATALOG.'/api/themes/editorial/latest?*' => Http::response(['data' => $latest]),
      self::CATALOG.'/api/themes/editorial/releases/'.$release['version'] => Http::response(['data' => $release]),
      self::CATALOG.'/themes/editorial/releases/'.$release['version'].'/download' => Http::response($bytes),
    ] : [
      self::CATALOG.'/api/language-packs?*' => Http::response(['data' => [$release]]),
      self::CATALOG.'/language-packs/ru/releases/'.$release['version'].'/native/download' => Http::response($bytes),
    ]);
  }

  private function catalogRequest(string $channel, string $type, array $release): TestResponse
  {
    $identifier = $type === 'theme' ? 'editorial' : 'ru';
    if ($channel === 'api') {
      $token = app(CmsApiTokenIssuer::class)->issue('Catalog comparison', $this->actor(), [$type === 'theme' ? 'themes.manage' : 'panel-languages.manage'])->plainToken;

      return $this->postJson('/webadmin/api/'.($type === 'theme' ? 'themes' : 'language-packs').'/catalog/'.$identifier.'/update',
        ['version' => $release['version'], 'checksum' => $release['sha256']], ['Authorization' => 'Bearer '.$token]);
    }

    $this->actingAs($this->actor());
    if ($channel === 'list') {
      return $this->post(route($type === 'theme' ? 'admin.system.themes.update-from-catalog' : 'admin.system.panel-languages.update-from-catalog'), $this->selection($identifier, $release));
    }

    return $type === 'theme'
      ? $this->post(route('admin.system.themes.catalog.store'), ['handle' => $identifier, 'version' => $release['version']])
      : $this->post(route('admin.system.panel-languages.extensions.store'), ['code' => $identifier, 'version' => $release['version'], 'checksum' => $release['sha256'], 'format' => 'native']);
  }

  private function assertCatalogResponse(TestResponse $response, string $channel, bool $success): void
  {
    if ($channel === 'api') {
      $response->assertStatus($success ? 200 : 422);
    } elseif ($success) {
      $response->assertRedirect()->assertSessionHasNoErrors();
    } else {
      $response->assertRedirect()->assertSessionHasErrors();
    }
  }

  private function catalogInstalledState(string $type): array
  {
    $settings = app(SystemSettings::class);
    if ($type === 'theme') {
      $versions = app(PublicThemes::class)->installedCatalogChecksums(['editorial'])['editorial'];
      uksort($versions, 'version_compare');

      return ['version' => array_key_last($versions), 'checksum' => end($versions), 'versions' => $versions,
        'assets' => hash('sha256', json_encode(DB::table('wbcms_theme_assets')->orderBy('id')->get()->toArray())),
        'selections' => Site::query()->orderBy('id')->get()->map(fn ($site) => ['site_id' => $site->id, 'theme_version_id' => app(PublicThemes::class)->current($site)?->theme_version_id, 'settings' => $site->settings])->all(),
        'history' => DB::table('wbcms_site_theme_changes')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all()];
    }

    $pack = app(NativeLanguagePacks::class)->installed()->get('ru');

    return ['version' => $pack->release_version, 'checksum' => $pack->checksum,
      'lines' => hash('sha256', json_encode(DB::table('wbcms_native_language_lines')->orderBy('id')->get()->toArray())),
      'selections' => [$settings->get(SystemSettings::ADMIN_LOCALE), $settings->get(SystemSettings::DEFAULT_LOCALE)], 'history' => []];
  }
}
