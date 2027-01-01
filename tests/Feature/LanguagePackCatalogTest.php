<?php

namespace WebBlocks\Cms\Tests\Feature;

use App\Models\User;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;
use WebBlocks\Cms\Http\Middleware\EnsureInstalled;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Support\InternalApiTokens\CmsApiTokenIssuer;
use WebBlocks\Cms\Support\Mail\VerificationEmailTemplates;
use WebBlocks\Cms\Support\PublicRendering\RequestMemo;
use WebBlocks\Cms\Support\System\SystemSettings;
use WebBlocks\Cms\Support\Translations\CmsTranslator;
use WebBlocks\Cms\Support\Translations\LanguagePackCatalog;
use WebBlocks\Cms\Support\Translations\NativeLanguageArchive;
use WebBlocks\Cms\Support\Translations\NativeLanguagePacks;
use WebBlocks\Cms\Support\Translations\NativeLanguageSource;
use WebBlocks\Cms\Support\WebBlocks;
use WebBlocks\Cms\Tests\Support\MaintenanceTestUser;
use WebBlocks\Cms\Tests\TestCase;
use ZipArchive;

final class LanguagePackCatalogTest extends TestCase
{
  private const CATALOG = 'https://catalog.example.test';

  protected function defineEnvironment($app): void
  {
    parent::defineEnvironment($app);
    $app['config']->set('webblocks-cms.routes.admin', true);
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
    config(['webblocks-plugins.catalog.extensions_base_url' => self::CATALOG]);
    Http::preventStrayRequests();
  }

  public function test_only_super_admins_can_browse_and_download_the_catalog(): void
  {
    Http::fake();
    $this->actingAs($this->actor('editor'));
    $this->get($this->browseUrl())->assertForbidden();
    $this->post($this->browseUrl())->assertForbidden();

    $this->actingAs($this->actor());
    $this->get(route('admin.system.panel-languages.index'))->assertOk()->assertSee('Browse language packs');
    Http::assertNothingSent();
  }

  public function test_panel_only_catalog_releases_are_hidden_and_rejected(): void
  {
    $this->actingAs($this->actor());
    $release = $this->release('panel', '{}');
    $this->serve($release, '{}');

    $this->get($this->browseUrl())->assertOk()->assertSee('No language packs are available in the catalog.')
      ->assertDontSee('Русский')->assertDontSee('Download for review');
    Http::assertSent(fn ($request) => $request['cms'] === WebBlocks::VERSION && $request['compatibility'] === 'source-v1'
      && $request['source_catalog_sha256'] === app(NativeLanguageSource::class)->fingerprint());
    $this->from($this->browseUrl())->post($this->browseUrl(), $this->selection($release))
      ->assertRedirect($this->browseUrl())->assertSessionHasErrors('format');
    Http::assertNotSent(fn ($request) => str_contains($request->url(), '/download'));
    $this->assertDatabaseCount('wbcms_native_language_packs', 0);
  }

  public function test_catalog_uses_each_language_cover_without_requiring_a_detail_link(): void
  {
    $this->actingAs($this->actor());
    $rows = [];
    foreach (['ar' => 'العربية', 'pt-br' => 'Português (Brasil)', 'ru' => 'Русский'] as $code => $name) {
      $rows[] = array_replace($this->release('native', 'test archive'), [
        'code' => $code, 'name' => $name,
        'artwork' => ['card_url' => self::CATALOG.'/storage/'.$code.'.webp', 'alt' => $code.' language illustration'],
      ]);
    }
    Http::fake([self::CATALOG.'/api/language-packs?*' => Http::response(['data' => $rows])]);
    $response = $this->get($this->browseUrl())->assertOk()->assertDontSee('wb-cms-catalog-cover', false);
    foreach ($rows as $row) {
      $response->assertSee('src="'.$row['artwork']['card_url'].'"', false)
        ->assertSee('alt="'.$row['artwork']['alt'].'"', false)
        ->assertSee('aria-label="Install · '.$row['name'].'"', false);
    }
    $this->assertSame(3, substr_count($response->getContent(), 'referrerpolicy="no-referrer"'));
    Http::assertSentCount(1);
  }

  public function test_invalid_optional_covers_keep_the_pack_available_and_use_the_icon(): void
  {
    $this->actingAs($this->actor());
    foreach ([null, 'broken', [], ['card_url' => 'javascript:alert(1)'], ['card_url' => '//example.test/a.webp'],
      ['card_url' => 'http://example.test/a.webp'], ['card_url' => 'https://user:secret@example.test/a.webp'],
      ['card_url' => "https://example.test/a\n.webp"], ['card_url' => ['invalid']]] as $artwork) {
      $release = $this->release('native', 'archive') + ['artwork' => $artwork];
      $this->serve($release, 'archive');
      $this->get($this->browseUrl())->assertOk()->assertSee('wb-icon-languages', false)
        ->assertSee('aria-label="Install · Русский"', false)->assertDontSee('<img src=', false);
    }
  }

  public function test_cover_alt_defaults_to_the_language_name_and_is_escaped(): void
  {
    $this->actingAs($this->actor());
    foreach ([null, '', '<script>bad</script>', str_repeat('a', 501), []] as $alt) {
      $release = $this->release('native', 'archive') + ['artwork' => ['card_url' => self::CATALOG.'/ru.webp', 'alt' => $alt]];
      $this->serve($release, 'archive');
      $this->get($this->browseUrl())->assertOk()->assertSee('alt="Русский"', false)->assertDontSee('wb-cms-catalog-cover', false);
    }
    $release['artwork']['alt'] = 'English & Russian "language" illustration';
    $this->serve($release, 'archive');
    $this->get($this->browseUrl())->assertOk()->assertSee('alt="English &amp; Russian &quot;language&quot; illustration"', false);
  }

  public function test_native_archive_installs_and_updates_the_full_locale_from_sql(): void
  {
    $this->actingAs($this->actor());
    $publicLocales = Locale::query()->pluck('code')->all();
    $publicDefault = app(SystemSettings::class)->get(SystemSettings::DEFAULT_LOCALE);
    $directory = sys_get_temp_dir().'/webblocks-catalog-lang-'.bin2hex(random_bytes(8));
    File::makeDirectory($directory);

    try {
      (new Process([PHP_BINARY, 'scripts/check-language-pack.php', '--build', $directory], dirname(__DIR__, 2)))->mustRun();
      $path = $directory.'/webblocks-cms-ru-'.WebBlocks::VERSION.'.zip';
      $archive = File::get($path);
      $release = $this->release('native', $archive);
      $this->serve($release, $archive);

      $this->get($this->browseUrl())->assertOk()->assertSee('Language pack catalog')
        ->assertSee('wb-cms-catalog-card', false)->assertSee('wb-icon-languages', false)
        ->assertSeeInOrder(['Русский', 'Latest release: 1.0.0', 'aria-label="Install · Русский"'], false);
      $this->post($this->browseUrl(), $this->selection($release))
        ->assertRedirect(route('admin.system.panel-languages.index'));
      $this->get(route('admin.system.panel-languages.index'))
        ->assertOk()->assertSee('Language pack installed.')->assertSee('Русский');
      $this->assertFileDoesNotExist(lang_path('vendor/webblocks-cms/ru/admin.php'));
      $this->assertDatabaseHas('wbcms_native_language_packs', ['code' => 'ru', 'release_version' => '1.0.0']);
      $installedAt = DB::table('wbcms_native_language_packs')->where('code', 'ru')->value('installed_at');
      $this->assertNotNull($installedAt);
      $this->get(route('admin.system.panel-languages.index'))->assertOk()->assertSee('Installed on');
      $this->assertDatabaseCount('wbcms_native_language_packs', 1);
      $this->assertGreaterThan(7000, DB::table('wbcms_native_language_lines')->count());
      $this->assertSame($publicLocales, Locale::query()->pluck('code')->all());
      $this->assertSame($publicDefault, app(SystemSettings::class)->get(SystemSettings::DEFAULT_LOCALE));
      $this->assertSame('Поиск', app(CmsTranslator::class)->public('search.title', 'ru'));
      $this->assertSame('Проверить обновления', trans('publisher-client::updates.check_button', [], 'ru'));
      $this->assertSame('Восстановить установку', trans('webblocks-cms::update_schema.repair', [], 'ru'));
      $this->assertSame('{code} — ваш код подтверждения для CMS', app(VerificationEmailTemplates::class)->defaults('ru')['subject']);
      $this->assertSame('21 непрочитанное сообщение', trans_choice('webblocks-cms::notifications.panel_new_messages', 21, [], 'ru'));
      $token = app(CmsApiTokenIssuer::class)->issue('Manage language packs', auth()->user(), ['panel-languages.manage'])->plainToken;
      $this->withToken($token)->putJson(route('internal-content-api.system.panel-languages.default'), ['code' => 'ru'])
        ->assertOk()->assertJsonPath('ok', true);
      $this->withoutHeader('Authorization');
      $this->get(route('admin.profile.edit'))->assertOk()->assertSee('lang="ru"', false)->assertSee('Язык интерфейса');

      $zip = new ZipArchive;
      $this->assertTrue($zip->open($path));
      $entry = 'lang/vendor/webblocks-cms/ru/admin.php';
      $translatedFile = str_replace('Язык интерфейса', 'Язык панели', $zip->getFromName($entry));
      $zip->addFromString($entry, $translatedFile."\nreturn array();\n");
      $zip->close();
      $unsupported = File::get($path);
      $release = $this->release('native', $unsupported, '1.1.0');
      $this->serve($release, $unsupported);
      $this->post($this->browseUrl(), $this->selection($release))
        ->assertRedirect($this->browseUrl())->assertSessionHasErrors('catalog');
      $this->get(route('admin.profile.edit'))->assertOk()->assertSee('Язык интерфейса');
      $this->assertDatabaseHas('wbcms_native_language_packs', ['code' => 'ru', 'release_version' => '1.0.0']);

      $this->assertTrue($zip->open($path));
      $zip->addFromString($entry, $translatedFile);
      $zip->close();
      $updated = File::get($path);
      $release = $this->release('native', $updated, '1.1.0');
      $this->serve($release, $updated);
      $this->get($this->browseUrl())->assertOk()->assertSee('Обновить');
      $this->post($this->browseUrl(), $this->selection($release))->assertRedirect();
      $this->get(route('admin.profile.edit'))->assertOk()->assertSee('Язык панели');
      $this->assertDatabaseHas('wbcms_native_language_packs', ['code' => 'ru', 'release_version' => '1.1.0']);
      $this->assertDatabaseHas('wbcms_ext_installs', ['kind' => 'language', 'handle' => 'ru', 'version' => '1.1.0', 'status' => 'installed']);
      $this->assertDatabaseHas('wbcms_ext_resources', ['kind' => 'language', 'locator' => 'ru', 'verification' => 'native']);
      $this->assertSame($installedAt, DB::table('wbcms_native_language_packs')->where('code', 'ru')->value('installed_at'));
      DB::table('wbcms_native_language_packs')->where('code', 'ru')->update(['installed_at' => null]);
      app(RequestMemo::class)->clear();
      app(NativeLanguagePacks::class)->installArchive($path, releaseVersion: '1.2.0');
      $this->assertNull(DB::table('wbcms_native_language_packs')->where('code', 'ru')->value('installed_at'));

      $staleKey = 'search.title';
      DB::table('wbcms_native_language_lines')->where(['language_code' => 'ru', 'catalog_group' => 'webblocks-cms::public', 'translation_key' => $staleKey])
        ->update(['source_hash' => str_repeat('0', 64)]);
      app('translator')->setLoaded([]);
      config(['app.fallback_locale' => 'en']);
      $this->assertSame('Search', app(CmsTranslator::class)->public('search.title', 'ru'));
    } finally {
      File::deleteDirectory($directory);
    }
  }

  public function test_release_identity_download_integrity_and_archive_format_are_checked_before_install(): void
  {
    $this->actingAs($this->actor());
    $release = $this->release('native', 'not a zip');
    $this->serve($release, 'not a zip');
    $this->post($this->browseUrl(), ['checksum' => str_repeat('0', 64)] + $this->selection($release))
      ->assertRedirect($this->browseUrl())->assertSessionHasErrors('catalog');
    Http::assertNotSent(fn ($request) => str_contains($request->url(), '/download'));
    $this->post($this->browseUrl(), $this->selection($release))
      ->assertRedirect($this->browseUrl())->assertSessionHasErrors('catalog');
    $this->assertStringContainsString('Upload a valid Full CMS language pack ZIP compatible with the current CMS source texts.', session('errors')->first('catalog'));
    $this->assertStringContainsString('Русский · ru · 1.0.0 · CMS '.WebBlocks::VERSION, session('errors')->first('catalog'));
    $this->assertStringContainsString('Diagnostic reference', session('errors')->first('catalog'));

    $this->serve($release, 'other zip');
    $this->post($this->browseUrl(), $this->selection($release))
      ->assertRedirect($this->browseUrl())->assertSessionHasErrors('catalog');
    $this->assertStringContainsString('The download failed or could not be verified.', session('errors')->first('catalog'));
    $this->assertStringContainsString('Русский · ru · 1.0.0 · CMS '.WebBlocks::VERSION, session('errors')->first('catalog'));
    $this->assertStringContainsString('Diagnostic reference', session('errors')->first('catalog'));
    $this->assertDatabaseCount('wbcms_native_language_packs', 0);
    $this->assertDatabaseCount('wbcms_native_language_lines', 0);
  }

  public function test_catalog_unavailable_and_incompatible_cms_version_are_handled(): void
  {
    $this->actingAs($this->actor());
    $this->serve(['cms' => '1.0.0'] + $this->release('native', '{}'), '{}');
    $this->get($this->browseUrl())->assertOk()->assertSee('Translation update required')->assertSee('Русский');
    Http::assertNotSent(fn ($request) => str_contains($request->url(), '/download'));
  }

  public function test_update_migration_preserves_legacy_data_without_loading_panel_only_languages(): void
  {
    $migration = require dirname(__DIR__, 2).'/database/migrations/updates/2026_11_20_180000_create_native_language_packs.php';
    $migration->down();
    $this->assertFalse(Schema::hasTable('wbcms_native_language_packs'));
    DB::table('wbcms_panel_languages')->insert(['code' => 'ru']);
    $id = DB::table('wbcms_panel_language_catalogs')->insertGetId([
      'language_code' => 'ru',
      'name' => 'Русский',
      'source_version' => WebBlocks::VERSION,
      'created_at' => now(),
    ]);
    DB::table('wbcms_panel_languages')->where('code', 'ru')->update(['active_catalog_id' => $id]);
    app(SystemSettings::class)->save([SystemSettings::ADMIN_LOCALE => 'ru']);
    $this->actingAs($this->actor());
    $url = route('admin.system.panel-languages.index');
    $this->get($url)->assertOk()->assertDontSee('Browse language packs');

    $migration->up();
    $this->assertTrue(Schema::hasTable('wbcms_native_language_packs'));
    $this->get($url)->assertOk()->assertSee('Browse language packs')->assertDontSee('Русский');
    $this->get(route('admin.profile.edit'))->assertOk()->assertSee('lang="en"', false);
    $this->assertDatabaseHas('wbcms_panel_languages', ['code' => 'ru', 'active_catalog_id' => $id]);
    $this->assertSame('ru', app(SystemSettings::class)->get(SystemSettings::ADMIN_LOCALE));
  }

  public function test_catalog_api_checks_scope_installs_updates_and_preserves_default_language(): void
  {
    $actor = $this->actor();
    $token = app(CmsApiTokenIssuer::class)->issue('Language catalog', $actor, ['panel-languages.manage'])->plainToken;
    $readonly = app(CmsApiTokenIssuer::class)->issue('Read content', $actor, ['content.read'])->plainToken;
    $default = app(SystemSettings::class)->get(SystemSettings::DEFAULT_LOCALE);
    $directory = sys_get_temp_dir().'/webblocks-api-lang-'.bin2hex(random_bytes(8));
    File::makeDirectory($directory);
    try {
      (new Process([PHP_BINARY, 'scripts/check-language-pack.php', '--build', $directory], dirname(__DIR__, 2)))->mustRun();
      $bytes = File::get($directory.'/webblocks-cms-ru-'.WebBlocks::VERSION.'.zip');
      $release = $this->release('native', $bytes);
      $this->serve($release, $bytes);
      $url = '/webadmin/api/language-packs/catalog/ru';
      $this->withToken($readonly)->getJson('/webadmin/api/language-packs/catalog')->assertForbidden();
      $this->withToken($token)->getJson('/webadmin/api/language-packs/catalog')->assertOk()->assertJsonPath('data.0.code', 'ru');
      $this->assertDatabaseCount('wbcms_native_language_packs', 0);
      $this->withToken($token)->postJson($url.'/install', ['version' => $release['version'], 'checksum' => str_repeat('0', 64)])->assertUnprocessable();
      $this->withToken($token)->postJson($url.'/install', ['version' => $release['version'], 'checksum' => $release['sha256']])->assertCreated()->assertJsonPath('installed.default_language_changed', false);
      $this->withToken($token)->postJson($url.'/install', ['version' => $release['version'], 'checksum' => $release['sha256']])->assertConflict();
      $this->assertDatabaseHas('wbcms_native_language_packs', ['code' => 'ru', 'release_version' => '1.0.0']);
      $release = $this->release('native', $bytes, '1.1.0');
      $this->serve($release, $bytes);
      $this->withToken($token)->postJson($url.'/update', ['version' => $release['version'], 'checksum' => $release['sha256']])->assertOk()->assertJsonPath('updated.version', '1.1.0');
      $this->assertDatabaseHas('wbcms_native_language_packs', ['code' => 'ru', 'release_version' => '1.1.0']);
      $this->assertSame($default, app(SystemSettings::class)->get(SystemSettings::DEFAULT_LOCALE));
      $this->withToken($token)->postJson($url.'/update', ['version' => '1.0.0', 'checksum' => $release['sha256']])->assertConflict();
      // Recheck under the installer's SQL row lock as well: an older operation
      // can reach this stage after another request has installed a newer pack.
      $this->expectException(ValidationException::class);
      app(NativeLanguagePacks::class)->installArchive(
        $directory.'/webblocks-cms-ru-'.WebBlocks::VERSION.'.zip', null, 'ru', '1.0.0',
      );
    } finally {
      File::deleteDirectory($directory);
    }
  }

  public function test_a_source_matched_archive_installs_across_cms_versions_and_retains_its_provenance(): void
  {
    $this->actingAs($this->actor());
    $this->withArchive(function (string $path): void {
      $this->manifest($path, ['source_version' => '1.148.4']);
      $bytes = File::get($path);
      $release = $this->sourceRelease($bytes, cms: '1.148.4');
      $this->serve($release, $bytes);
      $this->get($this->browseUrl())->assertOk()->assertSee('aria-label="Install · Русский"', false);
      $this->post($this->browseUrl(), $this->selection($release))->assertRedirect(route('admin.system.panel-languages.index'));
      $this->assertDatabaseHas('wbcms_native_language_packs', ['code' => 'ru', 'source_version' => '1.148.4', 'release_version' => '1.0.0']);
      $packs = app(NativeLanguagePacks::class);
      $this->assertTrue($packs->sourceMatches('ru'));
      $this->assertSame('Поиск', trans('webblocks-cms::public.search.title', [], 'ru'));
      $before = DB::table('wbcms_native_language_lines')->where('language_code', 'ru')->first();
      $this->get($this->browseUrl())->assertOk()->assertSee('Installed')->assertDontSee('aria-label="Update · Русский"', false);
      $this->get(route('admin.system.panel-languages.index'))->assertOk()->assertDontSee('Translation update required')->assertDontSee('Different CMS version');

      // Reusing the exact same archive under a newer catalog release refreshes
      // release metadata without rewriting translations or claiming a new source.
      $release['version'] = '1.1.0';
      $this->serve($release, $bytes);
      $this->get($this->browseUrl())->assertOk()->assertSee('aria-label="Update · Русский"', false);
      $this->post($this->browseUrl(), $this->selection($release))->assertRedirect();
      $this->assertDatabaseHas('wbcms_native_language_packs', ['code' => 'ru', 'source_version' => '1.148.4', 'release_version' => '1.1.0']);
      $this->assertEquals($before, DB::table('wbcms_native_language_lines')->where('language_code', 'ru')->first());
      $this->get($this->browseUrl())->assertOk()->assertDontSee('aria-label="Update · Русский"', false);
    });
  }

  public function test_wrong_source_hash_on_an_exact_cms_release_stays_visible_but_cannot_be_installed(): void
  {
    $actor = $this->actor();
    $this->actingAs($actor);
    $release = $this->sourceRelease('not downloaded');
    $release['source_catalog_sha256'] = str_repeat('0', 64);
    // The local check must reject even an optimistic or stale server status.
    $release['artwork'] = ['card_url' => self::CATALOG.'/ru.webp'];
    $this->serve($release, 'not downloaded');
    $response = $this->get($this->browseUrl())->assertOk()->assertSee('Русский')
      ->assertSee('Translation update required')->assertSee('disabled', false)
      ->assertSee('src="'.self::CATALOG.'/ru.webp"', false)
      ->assertDontSee('aria-label="Install · Русский"', false);
    $html = new \DOMDocument;
    @$html->loadHTML('<?xml encoding="utf-8" ?>'.$response->getContent());
    $xpath = new \DOMXPath($html);
    $titles = $xpath->query('//h2[contains(concat(" ",normalize-space(@class)," ")," wb-card-title ")]');
    $this->assertCount(1, $titles);
    $this->assertSame('Русский', trim($titles->item(0)->textContent));
    $this->assertSame('RU', trim($xpath->query('//span[@class="wb-badge"]')->item(0)->textContent));

    $token = app(CmsApiTokenIssuer::class)->issue('Language source compatibility', $actor, ['panel-languages.manage'])->plainToken;
    $this->withToken($token)->getJson('/webadmin/api/language-packs/catalog')->assertOk()
      ->assertJsonPath('data.0.compatibility.status', 'translation_update_required')
      ->assertJsonPath('data.0.compatibility.reason', 'source_changed');
    $this->postJson('/webadmin/api/language-packs/catalog/ru/install', ['version' => $release['version'], 'checksum' => $release['sha256']])
      ->assertUnprocessable();
    $this->withoutHeader('Authorization');
    $this->from($this->browseUrl())->post($this->browseUrl(), $this->selection($release))
      ->assertRedirect($this->browseUrl())->assertSessionHasErrors('catalog');
    Http::assertNotSent(fn ($request) => str_contains($request->url(), '/download'));
    $this->assertDatabaseCount('wbcms_native_language_packs', 0);
  }

  public function test_incompatible_updates_preserve_the_installed_language_and_per_line_source_fallback(): void
  {
    $actor = $this->actor();
    $this->actingAs($actor);
    $this->withArchive(function (string $path) use ($actor): void {
      $bytes = File::get($path);
      $release = $this->sourceRelease($bytes);
      $this->serve($release, $bytes);
      $this->post($this->browseUrl(), $this->selection($release))->assertRedirect();
      $count = DB::table('wbcms_native_language_lines')->count();
      $release['version'] = '1.1.0';
      $release['source_catalog_sha256'] = str_repeat('0', 64);
      $this->serve($release, $bytes);
      $token = app(CmsApiTokenIssuer::class)->issue('Preserve language', $actor, ['panel-languages.manage'])->plainToken;
      $this->withToken($token)->postJson('/webadmin/api/language-packs/catalog/ru/update', ['version' => $release['version'], 'checksum' => $release['sha256']])
        ->assertUnprocessable();
      $this->withoutHeader('Authorization');
      Http::assertNotSent(fn ($request) => str_contains($request->url(), '/download'));
      $this->assertDatabaseHas('wbcms_native_language_packs', ['code' => 'ru', 'release_version' => '1.0.0', 'checksum' => hash('sha256', $bytes)]);
      $this->assertDatabaseCount('wbcms_native_language_lines', $count);
      $this->assertSame('Поиск', trans('webblocks-cms::public.search.title', [], 'ru'));

      DB::table('wbcms_native_language_lines')->where(['language_code' => 'ru', 'catalog_group' => 'webblocks-cms::public', 'translation_key' => 'search.title'])
        ->update(['source_hash' => str_repeat('0', 64)]);
      app(RequestMemo::class)->clear();
      app('translator')->setLoaded([]);
      config(['app.fallback_locale' => 'en']);
      $this->assertFalse(app(NativeLanguagePacks::class)->sourceMatches('ru'));
      $this->assertSame('Search', trans('webblocks-cms::public.search.title', [], 'ru'));
      $this->get(route('admin.system.panel-languages.index'))->assertOk()->assertSee('Translation update required');
    });
  }

  public function test_source_metadata_never_falls_back_to_exact_version_for_an_invalid_archive(): void
  {
    $this->withArchive(function (string $path): void {
      $original = $this->manifest($path);
      $archive = app(NativeLanguageArchive::class);
      foreach ([
        ['source_catalog_format' => null], ['source_catalog_sha256' => null],
        ['source_catalog_format' => null, 'source_catalog_sha256' => null],
        ['source_catalog_format' => 'sha256-v2'], ['source_catalog_sha256' => str_repeat('0', 64)],
        ['source_catalog_sha256' => strtoupper($original['source_catalog_sha256'])],
        ['source_catalog_sha256' => ['invalid']],
      ] as $invalid) {
        $this->manifest($path, $invalid + $original);
        try {
          $archive->read($path);
          $this->fail('Invalid fingerprint metadata was accepted.');
        } catch (ValidationException) {
          $this->assertDatabaseCount('wbcms_native_language_packs', 0);
        }
      }
      foreach (['source_catalog_format', 'source_catalog_sha256'] as $missing) {
        $meta = $original;
        unset($meta[$missing]);
        $this->writeManifest($path, $meta);
        try {
          $archive->read($path);
          $this->fail('Incomplete fingerprint metadata was accepted.');
        } catch (ValidationException) {
          $this->assertDatabaseCount('wbcms_native_language_lines', 0);
        }
      }
    });
  }

  public function test_legacy_archives_still_require_the_exact_cms_version(): void
  {
    $this->withArchive(function (string $path): void {
      $meta = $this->manifest($path);
      unset($meta['source_catalog_format'], $meta['source_catalog_sha256']);
      $this->writeManifest($path, $meta);
      $this->assertSame('ru', app(NativeLanguageArchive::class)->read($path)['code']);
      $this->manifest($path, ['source_version' => '1.0.0']);
      $this->expectException(ValidationException::class);
      app(NativeLanguageArchive::class)->read($path);
    });
  }

  public function test_a_matching_manifest_does_not_bypass_full_coverage_or_markup_checks(): void
  {
    $this->withArchive(function (string $path): void {
      $zip = new ZipArchive;
      $this->assertTrue($zip->open($path));
      $entry = 'lang/vendor/webblocks-cms/ru/public.php';
      $contents = $zip->getFromName($entry);
      $this->assertNotSame($contents, str_replace("'Поиск'", "'<strong>Поиск</strong>'", $contents));
      $zip->addFromString($entry, str_replace("'Поиск'", "'<strong>Поиск</strong>'", $contents));
      $zip->close();
      try {
        app(NativeLanguageArchive::class)->read($path);
        $this->fail('Source fingerprint bypassed markup checks.');
      } catch (ValidationException) {
        $this->assertDatabaseCount('wbcms_native_language_packs', 0);
      }
      $this->assertTrue($zip->open($path));
      $zip->deleteName($entry);
      $zip->close();
      $this->expectException(ValidationException::class);
      app(NativeLanguageArchive::class)->read($path);
    });
  }

  public function test_a_legacy_catalog_can_reject_the_new_query_and_receive_one_exact_version_retry(): void
  {
    $this->actingAs($this->actor());
    $release = $this->release('native', 'archive');
    Http::fake([self::CATALOG.'/api/language-packs?*' => fn ($request) => isset($request['compatibility'])
      ? Http::response(['message' => 'Unsupported query'], 422) : Http::response(['data' => [$release]])]);
    $this->get($this->browseUrl())->assertOk()->assertSee('aria-label="Install · Русский"', false);
    Http::assertSentCount(2);
    Http::assertSent(fn ($request) => $request->url() === self::CATALOG.'/api/language-packs?cms='.WebBlocks::VERSION);
  }

  public function test_server_errors_and_invalid_protocol_rows_do_not_downgrade_the_query(): void
  {
    $this->actingAs($this->actor());
    $valid = $this->sourceRelease('archive');
    foreach ([
      ['response' => [], 'status' => 503],
      ['response' => 'not JSON', 'status' => 200],
      ['response' => ['data' => [['source_catalog_sha256' => null] + $this->release('native', 'archive')]], 'status' => 200],
      ['response' => ['data' => [['source_catalog_sha256' => 'bad'] + $valid]], 'status' => 200],
      ['response' => ['data' => [['compatibility' => null] + $valid]], 'status' => 200],
      ['response' => ['data' => [['compatibility' => ['status' => 'compatible', 'reason' => 'unknown']] + $valid]], 'status' => 200],
    ] as $case) {
      Http::swap(new Factory);
      Http::preventStrayRequests();
      Http::fake([self::CATALOG.'/api/language-packs?*' => Http::response($case['response'], $case['status'])]);
      $this->get($this->browseUrl())->assertOk()->assertSee('The Extensions language catalog is temporarily unavailable.');
      Http::assertSentCount(1);
    }
  }

  public function test_matching_source_takes_priority_over_newer_legacy_and_incompatible_releases(): void
  {
    $matching = $this->sourceRelease('matching');
    $legacy = $this->release('native', 'legacy', '2.0.0');
    $incompatible = $this->sourceRelease('incompatible', '3.0.0');
    $incompatible['source_catalog_sha256'] = str_repeat('0', 64);
    Http::fake([self::CATALOG.'/api/language-packs?*' => Http::response(['data' => [$incompatible, $legacy, $matching]])]);
    $this->assertSame('1.0.0', app(LanguagePackCatalog::class)->browse()['ru']['version']);
  }

  public function test_source_version_changes_cannot_bypass_catalog_or_locked_installer_downgrade_protection(): void
  {
    $actor = $this->actor();
    $this->actingAs($actor);
    $this->withArchive(function (string $path) use ($actor): void {
      $this->manifest($path, ['source_version' => '1.148.4']);
      $packs = app(NativeLanguagePacks::class);
      $packs->installArchive($path, null, 'ru', '2.0.0');
      $checksum = hash_file('sha256', $path);
      $this->manifest($path, ['source_version' => WebBlocks::VERSION]);
      $bytes = File::get($path);
      $release = $this->sourceRelease($bytes);
      $this->serve($release, $bytes);
      $this->get($this->browseUrl())->assertOk()->assertDontSee('aria-label="Update · Русский"', false);
      $token = app(CmsApiTokenIssuer::class)->issue('Prevent downgrade', $actor, ['panel-languages.manage'])->plainToken;
      $this->withToken($token)->postJson('/webadmin/api/language-packs/catalog/ru/update', ['version' => $release['version'], 'checksum' => $release['sha256']])
        ->assertConflict();
      $this->withoutHeader('Authorization');
      $this->from($this->browseUrl())->post($this->browseUrl(), $this->selection($release))->assertRedirect($this->browseUrl())->assertSessionHasErrors('catalog');
      Http::assertNotSent(fn ($request) => str_contains($request->url(), '/download'));
      try {
        $packs->installArchive($path, null, 'ru', '1.0.0');
        $this->fail('Source version bypassed the SQL-locked release check.');
      } catch (ValidationException) {
        $this->assertDatabaseHas('wbcms_native_language_packs', ['code' => 'ru', 'source_version' => '1.148.4', 'release_version' => '2.0.0', 'checksum' => $checksum]);
        $this->assertTrue($packs->sourceMatches('ru'));
      }
    });
  }

  private function withArchive(callable $callback): void
  {
    $directory = sys_get_temp_dir().'/webblocks-source-language-'.bin2hex(random_bytes(8));
    File::makeDirectory($directory);
    try {
      (new Process([PHP_BINARY, 'scripts/check-language-pack.php', '--build', $directory], dirname(__DIR__, 2)))->mustRun();
      $callback($directory.'/webblocks-cms-ru-'.WebBlocks::VERSION.'.zip');
    } finally {
      File::deleteDirectory($directory);
    }
  }

  private function manifest(string $path, array $replace = []): array
  {
    $zip = new ZipArchive;
    $this->assertTrue($zip->open($path));
    $meta = json_decode($zip->getFromName('webblocks-language.json'), true, flags: JSON_THROW_ON_ERROR);
    $zip->close();
    if ($replace !== []) {
      $meta = array_replace($meta, $replace);
      $this->writeManifest($path, $meta);
    }

    return $meta;
  }

  private function writeManifest(string $path, array $meta): void
  {
    $zip = new ZipArchive;
    $this->assertTrue($zip->open($path));
    $zip->addFromString('webblocks-language.json', json_encode($meta, JSON_THROW_ON_ERROR));
    $zip->close();
  }

  private function sourceRelease(string $bytes, string $version = '1.0.0', ?string $cms = null): array
  {
    return array_replace($this->release('native', $bytes, $version), [
      'cms' => $cms ?? WebBlocks::VERSION,
      'source_catalog_format' => NativeLanguageSource::CATALOG_FORMAT,
      'source_catalog_sha256' => app(NativeLanguageSource::class)->fingerprint(),
      'compatibility' => ['status' => 'compatible', 'reason' => 'source_match'],
    ]);
  }

  private function actor(string $role = 'super_admin'): User
  {
    $user = $this->cmsActor((new User)->forceFill(['role' => $role]));

    return User::query()->findOrFail($user->id);
  }

  private function browseUrl(): string
  {
    return route('admin.system.panel-languages.extensions.index');
  }

  private function release(string $format, string $artifact, string $version = '1.0.0'): array
  {
    return [
      'code' => 'ru',
      'name' => 'Русский',
      'version' => $version,
      'cms' => WebBlocks::VERSION,
      'format' => $format,
      'sha256' => hash('sha256', $artifact),
      'size' => strlen($artifact),
    ];
  }

  private function serve(array $release, string $artifact): void
  {
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake([
      self::CATALOG.'/api/language-packs?*' => Http::response(['data' => [$release]]),
      self::CATALOG.'/language-packs/ru/releases/'.$release['version'].'/'.$release['format'].'/download' => fn () => Http::response($artifact),
    ]);
  }

  private function selection(array $release): array
  {
    return ['code' => 'ru', 'version' => $release['version'], 'format' => $release['format'], 'checksum' => $release['sha256']];
  }
}
