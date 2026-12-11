<?php

namespace WebBlocks\Cms\Tests\Feature;

use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Process\Process;
use WebBlocks\Cms\Http\Middleware\EnsureInstalled;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Support\Extensions\PackageCatalogUpdates;
use WebBlocks\Cms\Support\System\SystemSettings;
use WebBlocks\Cms\Support\Theme\PublicThemes;
use WebBlocks\Cms\Support\Translations\AdminLocaleResolver;
use WebBlocks\Cms\Support\Translations\NativeLanguagePacks;
use WebBlocks\Cms\Support\Translations\NativeLanguageSource;
use WebBlocks\Cms\Support\WebBlocks;
use WebBlocks\Cms\Tests\Support\CatalogChannelChecks;
use WebBlocks\Cms\Tests\Support\MaintenanceTestUser;
use WebBlocks\Cms\Tests\TestCase;
use ZipArchive;

final class PackageCatalogUpdatesTest extends TestCase
{
  use CatalogChannelChecks;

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
    $this->actingAs($this->actor());
  }

  public function test_theme_list_checks_only_installed_handles_and_renders_the_pinned_native_confirmation(): void
  {
    $this->theme('1.0.0');
    $release = $this->themeRelease($this->archive('1.1.0'));
    $release['details_url'] = 'javascript:alert(1)';
    $release['note_items'] = [['unexpected' => 'object']];
    $this->serveTheme($release);
    $url = route('admin.system.themes.index');
    $response = $this->get($url.'?search=Editorial')->assertOk()
      ->assertSee('Update available: 1.1.0')->assertSee('Check for updates')
      ->assertSee('wb-action-icon wb-cursor-pointer', false)
      ->assertSee('data-wb-target="#catalog-update-theme-editorial"', false)
      ->assertSee('Preview and activate the new theme version separately for each site.')
      ->assertSee('name="checksum" value="'.$release['sha256'].'"', false)
      ->assertSee('name="search" value="Editorial"', false)
      ->assertSee('&lt;script&gt;catalog&lt;/script&gt;', false)
      ->assertSee('data-wb-action-progress="false"', false)->assertDontSee('javascript:alert(1)', false);
    $xpath = $this->document($response->getContent());
    $this->assertSame(1, $xpath->query('//*[@id="wb-overlay-root"]/dialog[@id="catalog-update-theme-editorial"]')->length);
    $this->assertSame(1, $xpath->query('//td[contains(@class,"wb-table-actions")]//button[@aria-label="Update from catalog · Editorial"]')->length);
    $this->get($url)->assertOk();
    Http::assertSentCount(1);
    Http::assertSent(fn ($request) => str_contains($request->url(), '/api/themes/editorial/latest')
      && $request['cms'] === WebBlocks::VERSION && $request['ui'] === ltrim(WebBlocks::UI_VERSION, 'v'));
    $this->export('WEBBLOCKS_THEME_UPDATE_FIXTURE', $response->getContent());
  }

  public function test_theme_update_installs_a_separate_version_and_preserves_the_active_site_and_history(): void
  {
    $old = $this->theme('1.0.0');
    $themes = app(PublicThemes::class);
    $site = Site::query()->create(['name' => 'Northstar Studio', 'handle' => 'northstar', 'public_theme_preset' => 'atlas']);
    Page::query()->create(['site_id' => $site->id, 'title' => 'Home', 'slug' => 'home']);
    $confirmation = $themes->confirmation($site, $themes->describe($themes->version($old)), 'default', 0);
    $themes->activate($site, $confirmation);
    $history = DB::table('wbcms_site_theme_changes')->get()->toArray();
    $zip = $this->archive('1.1.0');
    $release = $this->themeRelease($zip);
    $this->serveTheme($release, $zip);
    $this->post(route('admin.system.themes.update-from-catalog'), $this->selection('editorial', $release) + ['search' => 'Editorial'])
      ->assertRedirect(route('admin.system.themes.index', ['search' => 'Editorial']))
      ->assertSessionHas('package_catalog_updated', true);
    $this->assertDatabaseCount('wbcms_theme_versions', 2);
    $this->assertSame($old, (int) $themes->current($site)->theme_version_id);
    $this->assertEquals($history, DB::table('wbcms_site_theme_changes')->get()->toArray());
    $this->get(route('admin.system.themes.index'))->assertOk()->assertDontSee('data-wb-target="#catalog-update-theme-editorial"', false);
    $this->assertSame([], app(PackageCatalogUpdates::class)->snapshot('theme')['updates']);
  }

  public function test_check_failure_keeps_the_last_success_and_backs_off_before_retrying(): void
  {
    $this->theme('1.0.0');
    $release = $this->themeRelease($this->archive('1.1.0'));
    $failing = false;
    Http::fake([self::CATALOG.'/api/themes/editorial/latest?*' => function () use (&$failing, $release) {
    return $failing ? Http::response([], 503) : Http::response(['data' => $release]);
    }]);
    $this->get(route('admin.system.themes.index'))->assertOk();
    $checked = app(PackageCatalogUpdates::class)->snapshot('theme')['checked_at'];
    $failing = true;
    $this->post(route('admin.system.themes.check-catalog-updates', ['search' => 'Editorial']))
      ->assertRedirect(route('admin.system.themes.index', ['search' => 'Editorial']))->assertSessionHas('package_catalog_check_result', 'unavailable');
    $this->get(route('admin.system.themes.index'))->assertOk()->assertSee('The catalog could not be checked.')
      ->assertSee('Update available: 1.1.0');
    Http::assertSentCount(2);
    $this->assertSame($checked, app(PackageCatalogUpdates::class)->snapshot('theme')['checked_at']);
    $failing = false;
    $this->travel(6)->minutes();
    $this->get(route('admin.system.themes.index'))->assertOk();
    Http::assertSentCount(3);
    $this->assertFalse(app(PackageCatalogUpdates::class)->snapshot('theme')['retry_pending']);
    $this->travelBack();
  }

  public function test_refresh_lock_prevents_a_second_check(): void
  {
    $this->theme('1.0.0');
    $release = $this->themeRelease($this->archive('1.1.0'));
    $nested = null;
    Http::fake([self::CATALOG.'/api/themes/editorial/latest?*' => function () use (&$nested, $release) {
      $nested = app(PackageCatalogUpdates::class)->checkNow('theme');

      return Http::response(['data' => $release]);
    }]);
    $this->assertSame('checked', app(PackageCatalogUpdates::class)->checkNow('theme'));
    $this->assertSame('in_progress', $nested);
    Http::assertSentCount(1);
  }

  public function test_changed_release_checksum_and_downgrades_cannot_be_applied_from_the_list(): void
  {
    $this->theme('1.0.0');
    $release = $this->themeRelease($this->archive('1.1.0'));
    $this->serveTheme($release);
    $this->get(route('admin.system.themes.index'))->assertOk();
    foreach ([$this->selection('editorial', $release), array_replace($this->selection('editorial', $release), ['version' => '0.9.0'])] as $selection) {
      $selection['checksum'] = str_repeat('b', 64);
      $this->post(route('admin.system.themes.update-from-catalog'), $selection)->assertSessionHasErrors('catalog');
    }
    $this->assertDatabaseCount('wbcms_theme_versions', 1);
    Http::assertNotSent(fn ($request) => str_ends_with($request->url(), '/download'));
  }

  public function test_missing_uninstalled_and_incompatible_theme_releases_are_not_update_actions(): void
  {
    $this->theme('1.0.0');
    Http::fake([self::CATALOG.'/api/themes/editorial/latest?*' => Http::response([], 404)]);
    $this->get(route('admin.system.themes.index'))->assertOk()->assertDontSee('catalog-update-theme-editorial');
    $release = $this->themeRelease($this->archive('1.1.0'));
    $release['cms'] = '^99.0';
    $this->serveTheme($release);
    $this->post(route('admin.system.themes.check-catalog-updates'))->assertSessionHas('package_catalog_check_result', 'checked');
    $this->assertSame([], app(PackageCatalogUpdates::class)->snapshot('theme')['updates']);
    $this->post(route('admin.system.themes.update-from-catalog'), $this->selection('not-installed', $release))->assertSessionHasErrors('catalog');
    Http::assertNotSent(fn ($request) => str_ends_with($request->url(), '/download'));
  }

  public function test_older_rows_and_newer_installed_versions_do_not_offer_an_update(): void
  {
    $this->theme('1.0.0');
    $this->theme('1.2.0');
    $release = $this->themeRelease($this->archive('1.1.0'));
    $this->serveTheme($release);
    $this->get(route('admin.system.themes.index'))->assertOk()->assertDontSee('catalog-update-theme-editorial');
    Http::assertSentCount(1);
    $this->post(route('admin.system.themes.update-from-catalog'), $this->selection('editorial', $release))->assertSessionHasErrors('catalog');
    $this->assertDatabaseCount('wbcms_theme_versions', 2);
    Http::assertNotSent(fn ($request) => str_ends_with($request->url(), '/download'));
  }

  public function test_theme_integrity_is_rechecked_when_release_metadata_changes_after_selection(): void
  {
    $this->theme('1.0.0');
    $release = $this->themeRelease($this->archive('1.1.0'));
    Http::fake([
      self::CATALOG.'/api/themes/editorial/latest?*' => Http::response(['data' => $release]),
      self::CATALOG.'/api/themes/editorial/releases/1.1.0' => Http::response(['data' => array_replace($release, ['sha256' => str_repeat('b', 64)])]),
    ]);
    $this->post(route('admin.system.themes.update-from-catalog'), $this->selection('editorial', $release))->assertSessionHasErrors('catalog');
    $this->assertDatabaseCount('wbcms_theme_versions', 1);
    Http::assertNotSent(fn ($request) => str_ends_with($request->url(), '/download'));
  }

  public function test_both_list_mutations_keep_existing_management_permissions(): void
  {
    Http::fake();
    $this->actingAs($this->actor('editor'));
    foreach (['themes', 'panel-languages'] as $name) {
      $this->post(route('admin.system.'.$name.'.check-catalog-updates'))->assertForbidden();
      $this->post(route('admin.system.'.$name.'.update-from-catalog'))->assertForbidden();
    }
    Http::assertNothingSent();
  }

  public function test_language_list_actions_retain_the_parent_system_access_gate(): void
  {
    Http::fake();
    Gate::define('access-system', fn () => false);
    $this->get(route('admin.system.panel-languages.index'))->assertForbidden();
    $this->post(route('admin.system.panel-languages.check-catalog-updates'))->assertForbidden();
    $this->post(route('admin.system.panel-languages.update-from-catalog'))->assertForbidden();
    Http::assertNothingSent();
  }

  public function test_language_list_checks_source_compatibility_and_renders_the_shared_confirmation(): void
  {
    $this->withLanguage(function (string $zip): void {
      app(NativeLanguagePacks::class)->installArchive($zip, code: 'ru', releaseVersion: '1.0.0');
      $release = $this->languageRelease('new language package');
      Http::fake([self::CATALOG.'/api/language-packs?*' => Http::response(['data' => [$release]])]);
      $this->assertArrayHasKey('ru', app(PackageCatalogUpdates::class)->refreshIfDue('language_pack')['updates']);
      $response = $this->get(route('admin.system.panel-languages.index'))->assertOk()
        ->assertSee('Update available: 1.1.0')->assertSee('Check for updates')
        ->assertSee('data-wb-target="#catalog-update-language_pack-ru"', false)
        ->assertSee('The selected panel language is preserved.')
        ->assertSee('name="checksum" value="'.$release['sha256'].'"', false);
      $this->assertSame(1, $this->document($response->getContent())->query('//*[@id="wb-overlay-root"]/dialog[@id="catalog-update-language_pack-ru"]')->length);
      $this->get(route('admin.system.panel-languages.index'))->assertOk();
      Http::assertSentCount(1);
      Http::assertSent(fn ($request) => $request['source_catalog_sha256'] === app(NativeLanguageSource::class)->fingerprint());
      $this->export('WEBBLOCKS_LANGUAGE_UPDATE_FIXTURE', $response->getContent());
    });
  }

  public function test_language_update_replaces_translations_and_preserves_the_selected_language(): void
  {
    $this->withLanguage(function (string $zip): void {
      $packs = app(NativeLanguagePacks::class);
      $packs->installArchive($zip, code: 'ru', releaseVersion: '1.0.0');
      app(SystemSettings::class)->save([SystemSettings::ADMIN_LOCALE => 'ru']);
      $archive = new ZipArchive;
      $archive->open($zip);
      $archive->addFromString('README.md', 'Updated synthetic package.');
      $archive->close();
      $bytes = file_get_contents($zip);
      $release = $this->languageRelease($bytes);
      Http::fake([
        self::CATALOG.'/api/language-packs?*' => Http::response(['data' => [$release]]),
        self::CATALOG.'/language-packs/ru/releases/1.1.0/native/download' => Http::response($bytes),
      ]);
      $this->post(route('admin.system.panel-languages.update-from-catalog'), $this->selection('ru', $release))
        ->assertRedirect(route('admin.system.panel-languages.index'))->assertSessionHas('package_catalog_updated', true);
      $this->assertSame('1.1.0', $packs->installed()->get('ru')->release_version);
      $this->assertSame($release['sha256'], $packs->installed()->get('ru')->checksum);
      $this->assertTrue($packs->sourceMatches('ru'));
      $this->assertSame('ru', app(SystemSettings::class)->get(SystemSettings::ADMIN_LOCALE));
      $this->assertSame([], app(PackageCatalogUpdates::class)->snapshot('language_pack')['updates']);
    });
  }

  public function test_a_newer_language_release_can_advance_the_version_without_changing_archive_bytes(): void
  {
    $this->withLanguage(function (string $zip): void {
      $packs = app(NativeLanguagePacks::class);
      $packs->installArchive($zip, code: 'ru', releaseVersion: '1.0.0');
      $bytes = file_get_contents($zip);
      $release = $this->languageRelease($bytes);
      Http::fake([
        self::CATALOG.'/api/language-packs?*' => Http::response(['data' => [$release]]),
        self::CATALOG.'/language-packs/ru/releases/1.1.0/native/download' => Http::response($bytes),
      ]);
      $this->get(route('admin.system.panel-languages.index'))->assertOk()->assertSee('Update available: 1.1.0');
      $this->post(route('admin.system.panel-languages.update-from-catalog'), $this->selection('ru', $release))->assertSessionHas('package_catalog_updated', true);
      $this->assertSame('1.1.0', $packs->installed()->get('ru')->release_version);
      $this->assertSame($release['sha256'], $packs->installed()->get('ru')->checksum);
      $this->assertTrue($packs->sourceMatches('ru'));
      $this->get(route('admin.system.panel-languages.index'))->assertOk()->assertDontSee('catalog-update-language_pack-ru');
    });
  }

  public function test_incompatible_source_is_not_offered_even_with_a_higher_language_version(): void
  {
    $this->withLanguage(function (string $zip): void {
      app(NativeLanguagePacks::class)->installArchive($zip, code: 'ru', releaseVersion: '1.0.0');
      $release = $this->languageRelease('not compatible');
      $release['source_catalog_sha256'] = str_repeat('a', 64);
      $release['version'] = '99.0.0';
      Http::fake([self::CATALOG.'/api/language-packs?*' => Http::response(['data' => [$release]])]);
      $this->get(route('admin.system.panel-languages.index'))->assertOk()->assertDontSee('catalog-update-language_pack-ru');
      $this->post(route('admin.system.panel-languages.update-from-catalog'), $this->selection('ru', $release))->assertSessionHasErrors('catalog');
      $this->assertSame('1.0.0', app(NativeLanguagePacks::class)->installed()->get('ru')->release_version);
      Http::assertNotSent(fn ($request) => str_ends_with($request->url(), '/download'));
    });
  }

  public function test_invalid_selection_returns_to_the_installed_list_and_does_not_download(): void
  {
    Http::fake();
    $this->from(route('admin.system.themes.index'))->post(route('admin.system.themes.update-from-catalog'), ['checksum' => 'wrong'])
      ->assertRedirect(route('admin.system.themes.index'))->assertSessionHasErrors(['identifier', 'version', 'checksum']);
    Http::assertNothingSent();
  }

  public function test_plugins_use_the_same_native_confirmation_and_release_notes(): void
  {
    $this->get(route('admin.system.themes.index'))->assertOk();
    $markup = Blade::render("@include('webblocks-cms::admin.system.plugins.partials.update-confirmation')<div id=\"wb-overlay-root\">@stack('overlays')</div>", [
      'updateModalId' => 'plugin-update-synthetic',
      'systemPluginsIndexText' => static fn ($key, $replace = []) => __('webblocks-cms::admin.system_plugins_index.'.$key, $replace),
      'plugin' => ['handle' => 'synthetic', 'label' => 'Synthetic plugin', 'version' => '1.0.0', 'can_setup' => false,
        'catalog_update' => ['version' => '1.1.0', 'summary' => 'Synthetic fixes', 'note_items' => ['Retain the installed configuration.']]],
    ]);
    $xpath = $this->document($markup);
    $this->assertSame(1, $xpath->query('//dialog[@id="plugin-update-synthetic"]')->length);
    $this->assertStringContainsString('Update Synthetic plugin', $markup);
    $this->assertStringContainsString('Synthetic fixes', $markup);
    $this->assertStringContainsString('Retain the installed configuration.', $markup);
    $this->assertStringContainsString(route('admin.system.plugins.update-from-catalog', 'synthetic'), $markup);
  }

  public function test_current_theme_rows_keep_update_and_removal_icons_including_retained_versions(): void
  {
    $old = $this->theme('1.0.0');
    $this->theme('1.1.0');
    $site = Site::query()->create(['name' => 'Northstar Studio', 'handle' => 'northstar', 'public_theme_preset' => 'atlas']);
    Page::query()->create(['site_id' => $site->id, 'title' => 'Home', 'slug' => 'home']);
    $themes = app(PublicThemes::class);
    $themes->activate($site, $themes->confirmation($site, $themes->describe($themes->version($old)), 'default', 0));
    $this->serveTheme($this->themeRelease($this->archive('1.1.0')));
    $response = $this->get(route('admin.system.themes.index'))->assertOk()
      ->assertSee('No compatible newer release is available.')->assertSee('Kept for site history');
    $xpath = $this->document($response->getContent());
    $this->assertSame(2, $xpath->query('//td[contains(@class,"wb-table-actions")]//span[@aria-disabled="true"][i[contains(@class,"wb-icon-download")]]')->length);
    $this->assertSame(1, $xpath->query('//td[contains(@class,"wb-table-actions")]//span[@aria-disabled="true"][i[contains(@class,"wb-icon-trash")]]')->length);
    $this->assertSame(1, $xpath->query('//td[contains(@class,"wb-table-actions")]//button[i[contains(@class,"wb-icon-trash")]]')->length);
    $this->export('WEBBLOCKS_THEME_ACTIONS_FIXTURE', $response->getContent());
  }

  public function test_current_language_pack_has_a_disabled_update_icon_and_a_native_remove_confirmation(): void
  {
    $this->withLanguage(function (string $zip): void {
      $packs = app(NativeLanguagePacks::class);
      $packs->installArchive($zip, code: 'ru', releaseVersion: '1.1.0');
      $release = $this->languageRelease(file_get_contents($zip));
      Http::fake([self::CATALOG.'/api/language-packs?*' => Http::response(['data' => [$release]])]);
      $response = $this->get(route('admin.system.panel-languages.index'))->assertOk()
        ->assertSee('No compatible newer release is available.')->assertSee('data-wb-target="#remove-language-ru"', false);
      $xpath = $this->document($response->getContent());
      $this->assertSame(1, $xpath->query('//td[contains(@class,"wb-table-actions")]//span[@aria-disabled="true"][i[contains(@class,"wb-icon-download")]]')->length);
      $this->assertSame(1, $xpath->query('//*[@id="wb-overlay-root"]/dialog[@id="remove-language-ru"]')->length);
      $this->assertSame(1, $xpath->query('//dialog[@id="remove-language-ru"]//input[@name="checksum"]')->length);
      $this->export('WEBBLOCKS_LANGUAGE_ACTIONS_FIXTURE', $response->getContent());
    });
  }

  public function test_language_removal_rechecks_the_checksum_preserves_other_data_and_can_be_reinstalled(): void
  {
    $this->withLanguage(function (string $zip): void {
      $packs = app(NativeLanguagePacks::class);
      $packs->installArchive($zip, code: 'ru', releaseVersion: '1.1.0');
      $checksum = $packs->installed()->get('ru')->checksum;
      DB::table('wbcms_native_language_packs')->insert(['code' => 'pt-br', 'name' => 'Português (Brasil)', 'source_version' => WebBlocks::VERSION, 'release_version' => '1.0.0', 'checksum' => str_repeat('a', 64)]);
      $otherLine = (array) DB::table('wbcms_native_language_lines')->first();
      unset($otherLine['id']);
      $otherLine['language_code'] = 'pt-br';
      DB::table('wbcms_native_language_lines')->insert($otherLine);
      $count = DB::table('wbcms_native_language_lines')->count();
      $this->delete(route('admin.system.panel-languages.destroy', ['code' => 'ru']), ['release_version' => '1.1.0', 'checksum' => str_repeat('0', 64)])
        ->assertRedirect(route('admin.system.panel-languages.index'))->assertSessionHasErrors('package_remove');
      $this->assertSame($count, DB::table('wbcms_native_language_lines')->count());
      $packs->installArchive($zip, code: 'ru', releaseVersion: '1.2.0');
      $this->delete(route('admin.system.panel-languages.destroy', ['code' => 'ru']), ['release_version' => '1.1.0', 'checksum' => $checksum])->assertSessionHasErrors('package_remove');
      $this->assertSame('1.2.0', $packs->installed()->get('ru')->release_version);
      $this->delete(route('admin.system.panel-languages.destroy', ['code' => 'ru']), ['release_version' => '1.2.0', 'checksum' => $checksum, 'search' => 'Russian'])
        ->assertRedirect(route('admin.system.panel-languages.index', ['search' => 'Russian']))->assertSessionHas('package_catalog_removed', true);
      $this->assertFalse($packs->installed()->has('ru'));
      $this->assertSame(1, DB::table('wbcms_native_language_lines')->count());
      $this->assertTrue($packs->installed()->has('pt-br'));
      $this->assertTrue(Locale::query()->where('code', 'en')->exists());
      $this->assertSame('en', app(AdminLocaleResolver::class)->defaultLocale());
      $packs->installArchive($zip, code: 'ru', releaseVersion: '1.1.0');
      $this->assertSame($count, DB::table('wbcms_native_language_lines')->count());
    });
  }

  public function test_language_removal_blocks_defaults_user_preferences_and_enabled_content_languages(): void
  {
    $this->withLanguage(function (string $zip): void {
      $packs = app(NativeLanguagePacks::class);
      $packs->installArchive($zip, code: 'ru', releaseVersion: '1.1.0');
      $checksum = $packs->installed()->get('ru')->checksum;
      $this->get(route('admin.system.panel-languages.index'))->assertOk()->assertSee('data-wb-target="#remove-language-ru"', false);
      $settings = app(SystemSettings::class);
      $settings->save([SystemSettings::ADMIN_LOCALE => 'ru']);
      $this->delete(route('admin.system.panel-languages.destroy', ['code' => 'ru']), ['release_version' => '1.1.0', 'checksum' => $checksum])->assertSessionHasErrors('package_remove');
      $settings->save([SystemSettings::ADMIN_LOCALE => 'en']);
      $actor = auth()->user();
      $actor->forceFill(['admin_locale' => 'ru'])->save();
      $this->delete(route('admin.system.panel-languages.destroy', ['code' => 'ru']), ['release_version' => '1.1.0', 'checksum' => $checksum])->assertSessionHasErrors('package_remove');
      $actor->forceFill(['admin_locale' => 'en'])->save();
      Locale::query()->create(['code' => 'ru', 'name' => 'Русский', 'is_enabled' => true, 'is_default' => false]);
      $this->delete(route('admin.system.panel-languages.destroy', ['code' => 'ru']), ['release_version' => '1.1.0', 'checksum' => $checksum])->assertSessionHasErrors('package_remove');
      $this->assertSame($checksum, $packs->installed()->get('ru')->checksum);
      $response = $this->get(route('admin.system.panel-languages.index'))->assertOk()->assertDontSee('data-wb-target="#remove-language-ru"', false);
      $xpath = $this->document($response->getContent());
      $this->assertSame(1, $xpath->query('//td[contains(@class,"wb-table-actions")]//span[@aria-disabled="true"][i[contains(@class,"wb-icon-trash")]]')->length);
    });
  }

  public function test_language_removal_is_denied_without_the_existing_management_and_system_gates(): void
  {
    $url = route('admin.system.panel-languages.destroy', ['code' => 'ru']);
    $this->actingAs($this->actor('editor'));
    $this->delete($url, ['release_version' => '1.1.0', 'checksum' => str_repeat('a', 64)])->assertForbidden();
    $this->actingAs($this->actor());
    Gate::define('access-system', fn () => false);
    $this->delete($url, ['release_version' => '1.1.0', 'checksum' => str_repeat('a', 64)])->assertForbidden();
    Http::assertNothingSent();
  }

  private function actor(string $role = 'super_admin'): User
  {
    return User::query()->findOrFail($this->cmsActor((new User)->forceFill(['role' => $role]))->id);
  }

  private function theme(string $version): int
  {
    $file = $this->archive($version);

    return app(PublicThemes::class)->install($file->getPathname())->id;
  }

  private function archive(string $version): UploadedFile
  {
    $path = tempnam(sys_get_temp_dir(), 'cms-update-theme-');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::OVERWRITE);
    $zip->addFromString('webblocks-theme.json', json_encode([
      'format_version' => 1, 'handle' => 'editorial', 'name' => 'Editorial', 'version' => $version,
      'license' => 'MIT', 'cms' => '^1.148.6', 'ui' => '^2.42.3', 'layouts' => ['default'], 'button_corners' => true,
    ]));
    $zip->addFromString('theme.css', ':scope { color: red; }');
    $zip->close();
    $file = UploadedFile::fake()->createWithContent('editorial.zip', file_get_contents($path));
    unlink($path);

    return $file;
  }

  private function themeRelease(UploadedFile $zip): array
  {
    return ['handle' => 'editorial', 'name' => 'Editorial', 'version' => '1.1.0', 'sha256' => hash_file('sha256', $zip->getPathname()),
      'size' => $zip->getSize(), 'cms' => '^1.148.6', 'ui' => '^2.42.3', 'layouts' => ['default'], 'notes' => '<script>catalog</script>'];
  }

  private function serveTheme(array $release, ?UploadedFile $zip = null): void
  {
    Http::fake([
      self::CATALOG.'/api/themes/editorial/latest?*' => Http::response(['data' => $release]),
      self::CATALOG.'/api/themes/editorial/releases/1.1.0' => Http::response(['data' => $release]),
      self::CATALOG.'/themes/editorial/releases/1.1.0/download' => Http::response($zip ? file_get_contents($zip->getPathname()) : ''),
    ]);
  }

  private function selection(string $identifier, array $release): array
  {
    return ['identifier' => $identifier, 'version' => $release['version'], 'checksum' => $release['sha256']];
  }

  private function languageRelease(string $bytes): array
  {
    return ['code' => 'ru', 'name' => 'Русский', 'format' => 'native', 'version' => '1.1.0', 'cms' => WebBlocks::VERSION,
      'sha256' => hash('sha256', $bytes), 'size' => strlen($bytes), 'source_catalog_format' => NativeLanguageSource::CATALOG_FORMAT,
      'source_catalog_sha256' => app(NativeLanguageSource::class)->fingerprint()];
  }

  private function withLanguage(callable $callback): void
  {
    $directory = sys_get_temp_dir().'/cms-update-language-'.bin2hex(random_bytes(5));
    File::makeDirectory($directory);
    try {
      (new Process([PHP_BINARY, 'scripts/check-language-pack.php', '--build', $directory], dirname(__DIR__, 2)))->mustRun();
      $callback($directory.'/webblocks-cms-ru-'.WebBlocks::VERSION.'.zip');
    } finally {
      File::deleteDirectory($directory);
    }
  }

  private function document(string $html): DOMXPath
  {
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$html);

    return new DOMXPath($dom);
  }

  private function export(string $environment, string $html): void
  {
    if ($path = getenv($environment)) {
      file_put_contents($path, str_replace('http://localhost', '', $html));
    }
  }
}
