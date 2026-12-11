<?php

namespace WebBlocks\Cms\Tests\Support;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Models\SystemSetting;
use WebBlocks\Cms\Support\InternalApiTokens\CmsApiTokenIssuer;
use WebBlocks\Cms\Support\Locales\LocaleOptionCatalog;
use WebBlocks\Cms\Support\Plugins\Catalog\CatalogPlugin;
use WebBlocks\Cms\Support\Plugins\Catalog\CatalogPluginInstallBridge;
use WebBlocks\Cms\Support\Plugins\Catalog\PluginCatalogClient;
use WebBlocks\Cms\Support\Plugins\Catalog\PluginCatalogDetailResult;
use WebBlocks\Cms\Support\Plugins\PluginDefinition;
use WebBlocks\Cms\Support\Plugins\PluginRegistry;
use WebBlocks\Cms\Support\Plugins\PluginRuntimeRefresher;
use WebBlocks\Cms\Support\Sites\SitePublicDirectoryManager;
use WebBlocks\Cms\Support\System\SystemSettings;
use WebBlocks\Cms\Support\WebBlocks;

/** Real session and bearer requests reuse RemoteMcpTest's authenticated fixtures. */
trait ManagementChannelChecks
{
  public function test_management_locale_selection_retains_explicit_custom_form_and_api_option_intent(): void
  {
    $this->pageFixture();
    $actor = $this->operator();
    $this->actingAs($actor)->post('/webadmin/locales', ['locale_mode' => 'custom', 'locale_option' => 'de', 'code' => 'de-at', 'name' => 'Custom Austrian'])
      ->assertRedirect()->assertSessionHasNoErrors();
    $this->assertSame('Custom Austrian', Locale::where('code', 'de-at')->sole()->name);
    $this->postJson('/webadmin/api/locales', ['locale_option' => 'de', 'code' => 'de-ch', 'name' => 'Ignored'], $this->managementBearer($actor, ['site-settings.write']))->assertCreated();
    $this->assertSame(app(LocaleOptionCatalog::class)->find('de')['name'], Locale::where('code', 'de')->sole()->name);
    $this->assertFalse(Locale::where('code', 'de-ch')->exists());
  }

  private function managementBearer($actor, array $caps, ?int $site = null): array
  {
    $token = app(CmsApiTokenIssuer::class)->issue('Management comparison', $actor, $caps, $site ? 'personal' : 'system', $site ? [$site] : null)->plainToken;

    return ['Authorization' => 'Bearer '.$token];
  }

  public static function managementChannels(): array
  {
    return [['panel'], ['api']];
  }

  #[DataProvider('managementChannels')]
  public function test_management_site_disabled_locale_retention_remains_an_explicit_policy(string $channel): void
  {
    [$page] = $this->pageFixture();
    $actor = $this->operator();
    $turkish = Locale::where('code', 'tr')->sole();
    $turkish->update(['is_enabled' => false]);
    $ids = $page->site->locales->pluck('id')->all();
    if ($channel === 'panel') {
      $this->actingAs($actor)->put('/webadmin/sites/'.$page->site_id, $this->managementSiteForm($page->site, $ids))->assertRedirect()->assertSessionHasNoErrors();
    } else {
      $this->putJson('/webadmin/api/sites/'.$page->site_id.'/locales', ['locale_ids' => $ids], $this->managementBearer($actor, ['site-settings.write'], $page->site_id))->assertUnprocessable();
    }
    $this->assertSame(['en', 'tr'], $page->site->fresh()->locales->pluck('code')->sort()->values()->all());
    $french = Locale::create(['code' => 'fr', 'name' => 'French', 'is_enabled' => false]);
    if ($channel === 'panel') {
      $this->actingAs($actor)->put('/webadmin/sites/'.$page->site_id, $this->managementSiteForm($page->site, [...$ids, $french->id]))
        ->assertRedirect(route('admin.sites.edit', ['site' => $page->site_id, 'tab' => 'site']))->assertSessionHasErrors('locale_ids');
    } else {
      $this->putJson('/webadmin/api/sites/'.$page->site_id.'/locales', ['locale_ids' => [...$ids, $french->id]], $this->managementBearer($actor, ['site-settings.write'], $page->site_id))->assertUnprocessable();
    }
    $this->assertFalse($page->site->locales()->whereKey($french->id)->exists());
  }

  #[DataProvider('managementChannels')]
  public function test_management_site_settings_writes_match_and_keep_unrelated_context(string $channel): void
  {
    [$page] = $this->pageFixture();
    $actor = $this->operator();
    $site = $page->site;
    $site->update(['seo_keywords' => 'Keep keywords']);
    $values = ['seo_title' => 'Studio', 'seo_description' => 'A studio', 'timezone' => 'Europe/Berlin', 'contact_recipient_email' => 'hello@example.test', 'custom_head_html' => '<meta name="test" content="synthetic">', 'display_name' => 'Studio'];
    if ($channel === 'panel') {
      $this->actingAs($actor)->put('/webadmin/sites/'.$site->id, $this->managementSiteForm($site, $site->locales->pluck('id')->all(), $values))->assertRedirect()->assertSessionHasNoErrors();
    } else {
      $auth = $this->managementBearer($actor, ['site-settings.write'], $site->id);
      foreach (['seo' => ['seo_title', 'seo_description'], 'timezone' => ['timezone'], 'contact-recipient' => ['contact_recipient_email'], 'head' => ['custom_head_html'], 'branding' => ['display_name']] as $path => $fields) {
        $this->patchJson('/webadmin/api/sites/'.$site->id.'/'.$path, array_intersect_key($values, array_flip($fields)), $auth)->assertOk();
      }
    }
    $this->assertSame($values, $site->fresh()->only(array_keys($values)));
    $this->assertSame('Keep keywords', $site->fresh()->seo_keywords);
    $this->assertSame('test', $site->fresh()->handle);
    $this->assertTrue($site->fresh()->is_primary);
    $this->assertSame(['en', 'tr'], $site->fresh()->locales->pluck('code')->sort()->values()->all());
  }

  public function test_management_personal_tokens_cannot_mutate_global_locales(): void
  {
    [$page] = $this->pageFixture();
    $actor = $this->operator();
    $auth = $this->managementBearer($actor, ['site-settings.write'], $page->site_id);
    $this->postJson('/webadmin/api/locales', ['code' => 'de', 'name' => 'German'], $auth)->assertForbidden()->assertJsonPath('code', 'delegated_operation_denied');
    $locale = Locale::where('code', 'en')->sole();
    $this->patchJson('/webadmin/api/locales/'.$locale->id, ['name' => 'Changed'], $auth)->assertForbidden();
    $this->assertSame('English', $locale->fresh()->name);
    $this->assertFalse(Locale::where('code', 'de')->exists());
  }

  private function managementSiteForm(Site $site, array $ids, array $changes = []): array
  {
    // Filesystem relocation belongs to the panel adapter; these comparisons
    // exercise real SQL writes without modifying a host's public directory.
    $this->mock(SitePublicDirectoryManager::class)->shouldReceive('relocateAssetDirectory', 'ensureAssetDirectories')->andReturn([]);

    return array_replace($site->only(['name', 'handle', 'domain', 'is_primary', 'display_name', 'tagline', 'timezone', 'seo_title', 'seo_description', 'seo_keywords', 'contact_recipient_email', 'public_theme_preset', 'custom_head_html']), ['locale_ids' => $ids], $changes);
  }

  #[DataProvider('managementChannels')]
  public function test_management_global_locale_selection_and_default_promotion_match(string $channel): void
  {
    [$page] = $this->pageFixture();
    $actor = $this->operator();
    $auth = $this->managementBearer($actor, ['site-settings.write']);
    if ($channel === 'panel') {
      $this->actingAs($actor)->post('/webadmin/locales', ['locale_mode' => 'standard', 'locale_option' => 'de'])->assertRedirect()->assertSessionHasNoErrors();
    } else {
      $this->postJson('/webadmin/api/locales', ['locale_option' => 'de'], $auth)->assertCreated();
    }
    $locale = Locale::where('code', 'de')->sole();
    $this->assertSame(app(LocaleOptionCatalog::class)->find('de')['name'], $locale->name);
    $this->assertTrue($locale->is_enabled);
    $this->assertFalse($locale->is_default);
    if ($channel === 'panel') {
      $this->actingAs($actor)->put('/webadmin/locales/'.$locale->id, ['locale_mode' => 'custom', 'code' => 'de', 'name' => 'German', 'is_default' => true])->assertRedirect()->assertSessionHasNoErrors();
    } else {
      $this->patchJson('/webadmin/api/locales/'.$locale->id, ['name' => 'German', 'is_default' => true], $auth)->assertOk();
    }
    $this->assertTrue($locale->fresh()->is_default);
    $this->assertSame(1, Locale::where('is_default', true)->count());
    $this->assertSame('de', app(SystemSettings::class)->get(SystemSettings::DEFAULT_LOCALE));
    $this->assertTrue($page->site->fresh()->locales()->whereKey($locale->id)->exists());
  }

  #[DataProvider('managementChannels')]
  public function test_management_global_default_change_rolls_back_all_invariants_on_failure(string $channel): void
  {
    [$page] = $this->pageFixture();
    $actor = $this->operator();
    $locale = Locale::create(['code' => 'de', 'name' => 'German', 'is_enabled' => true]);
    SystemSetting::saving(function ($setting): void {
      if ($setting->key === SystemSettings::DEFAULT_LOCALE) {
        throw new RuntimeException('Synthetic setting failure');
      }
    });
    if ($channel === 'panel') {
      $this->actingAs($actor)->put('/webadmin/locales/'.$locale->id, ['locale_mode' => 'custom', 'code' => 'de', 'name' => 'German', 'is_default' => true])->assertStatus(500);
    } else {
      $this->patchJson('/webadmin/api/locales/'.$locale->id, ['is_default' => true], $this->managementBearer($actor, ['site-settings.write']))->assertStatus(500);
    }
    $this->assertSame('en', Locale::where('is_default', true)->sole()->code);
    $this->assertFalse($locale->fresh()->is_default);
    $this->assertSame('en', SystemSetting::where('key', SystemSettings::DEFAULT_LOCALE)->value('value'));
    $this->assertFalse($page->site->locales()->whereKey($locale->id)->exists());
  }

  #[DataProvider('managementChannels')]
  public function test_management_site_locale_assignment_keeps_the_default_and_existing_translations(string $channel): void
  {
    [$page] = $this->pageFixture();
    $actor = $this->operator();
    $german = Locale::create(['code' => 'de', 'name' => 'German', 'is_enabled' => true]);
    $ids = [Locale::where('code', 'tr')->value('id'), $german->id];
    if ($channel === 'panel') {
      $this->actingAs($actor)->put('/webadmin/sites/'.$page->site_id, $this->managementSiteForm($page->site, $ids))->assertRedirect()->assertSessionHasNoErrors();
    } else {
      $this->putJson('/webadmin/api/sites/'.$page->site_id.'/locales', ['locale_ids' => $ids], $this->managementBearer($actor, ['site-settings.write'], $page->site_id))->assertOk();
    }
    $this->assertSame(['de', 'en', 'tr'], $page->site->fresh()->locales->pluck('code')->sort()->values()->all());
    $this->assertSame(2, $page->translations()->count());
  }

  #[DataProvider('managementChannels')]
  public function test_management_site_assignment_failure_rolls_back_partial_pivot_and_site_writes(string $channel): void
  {
    [$page] = $this->pageFixture();
    $actor = $this->operator();
    $german = Locale::create(['code' => 'de', 'name' => 'German', 'is_enabled' => true]);
    $ids = [Locale::where('code', 'tr')->value('id'), $german->id];
    DB::listen(function ($query) use ($german): void {
      if (preg_match('/insert into ["`]?wbcms_site_locales/i', $query->sql) && in_array($german->id, $query->bindings, true)) {
        throw new RuntimeException('Synthetic assignment failure');
      }
    });
    $before = $page->site->fresh()->name;
    if ($channel === 'panel') {
      $this->actingAs($actor)->put('/webadmin/sites/'.$page->site_id, $this->managementSiteForm($page->site, $ids, ['name' => 'Must roll back']))->assertStatus(500);
    } else {
      $this->putJson('/webadmin/api/sites/'.$page->site_id.'/locales', ['locale_ids' => $ids], $this->managementBearer($actor, ['site-settings.write'], $page->site_id))->assertStatus(500);
    }
    $this->assertSame($before, $page->site->fresh()->name);
    $this->assertSame(['en', 'tr'], $page->site->fresh()->locales->pluck('code')->sort()->values()->all());
  }

  #[DataProvider('managementChannels')]
  public function test_management_site_locale_removal_preserves_the_intentional_channel_policy(string $channel): void
  {
    [$page] = $this->pageFixture();
    $actor = $this->operator();
    $english = Locale::where('code', 'en')->value('id');
    if ($channel === 'panel') {
      $this->actingAs($actor)->put('/webadmin/sites/'.$page->site_id, $this->managementSiteForm($page->site, [$english]))->assertRedirect()->assertSessionHasNoErrors();
    } else {
      $this->putJson('/webadmin/api/sites/'.$page->site_id.'/locales', ['locale_ids' => [$english]], $this->managementBearer($actor, ['site-settings.write'], $page->site_id))->assertUnprocessable();
    }
    $this->assertSame($channel === 'panel' ? ['en'] : ['en', 'tr'], $page->site->fresh()->locales->pluck('code')->sort()->values()->all());
    $this->assertSame(2, $page->translations()->count());
  }

  public function test_management_locale_adapters_retain_enabled_default_and_partial_update_rules(): void
  {
    [$page] = $this->pageFixture();
    $actor = $this->operator();
    $locale = Locale::create(['code' => 'de', 'name' => 'German', 'is_enabled' => false]);
    $auth = $this->managementBearer($actor, ['site-settings.write']);
    $this->patchJson('/webadmin/api/locales/'.$locale->id, ['is_default' => true], $auth)->assertUnprocessable();
    $this->assertFalse($locale->fresh()->is_default);
    $this->actingAs($actor)->put('/webadmin/locales/'.$locale->id, ['locale_mode' => 'custom', 'code' => 'de', 'name' => 'German', 'is_default' => true])->assertRedirect()->assertSessionHasNoErrors();
    $this->assertTrue($locale->fresh()->is_default);
    $this->assertTrue($locale->fresh()->is_enabled);
    $this->patchJson('/webadmin/api/locales/'.$locale->id, ['name' => 'Renamed German'], $auth)->assertOk();
    $this->assertSame('de', $locale->fresh()->code);
    $this->assertTrue($locale->fresh()->is_default);
    $this->post('/webadmin/locales/'.$locale->id.'/disable')->assertRedirect()->assertSessionHasErrors('locale_lifecycle');
    $this->patchJson('/webadmin/api/locales/'.$locale->id, ['is_enabled' => false], $auth)->assertUnprocessable();
    $this->assertTrue($locale->fresh()->is_enabled);
  }

  public static function pluginManagementCases(): array
  {
    $cases = [];
    foreach (['panel', 'api'] as $channel) {
      foreach (['install', 'update'] as $operation) {
        foreach (['success', 'missing', 'unavailable', 'installer-failure'] as $result) {
          $cases[] = [$channel, $operation, $result];
        }
      }
    }

    return $cases;
  }

  #[DataProvider('pluginManagementCases')]
  public function test_management_plugin_catalog_channels_share_selection_installation_and_runtime(string $channel, string $operation, string $result): void
  {
    $actor = $this->operator();
    $handle = 'compatibility-example';
    $definition = PluginDefinition::make($handle)->label('Compatibility example')->version('1.0.0')->installPath(sys_get_temp_dir().'/catalog-comparison');
    $registry = $this->mock(PluginRegistry::class);
    $registry->shouldReceive('get')->with($handle)->andReturn($definition);
    $registry->shouldReceive('all', 'summaries', 'permissions')->andReturn([]);
    $registry->shouldReceive('isConfiguredEnabled')->andReturn(false);
    $this->app->bind(PluginRegistry::class, fn () => $registry);
    $catalog = CatalogPlugin::fromArray(['handle' => $handle, 'compatibility_status' => 'compatible', 'latest_compatible_release' => ['version' => '2.0.0', 'status' => 'published']]);
    $available = ! in_array($result, ['missing', 'unavailable'], true);
    $this->mock(PluginCatalogClient::class)->shouldReceive('show')->once()->with($handle)->andReturn(new PluginCatalogDetailResult($available, $available ? $catalog : null, 'https://catalog.example.test', WebBlocks::version(), $result === 'missing' ? 'Not found' : null));
    $installer = $this->mock(CatalogPluginInstallBridge::class);
    $runtime = $this->mock(PluginRuntimeRefresher::class);
    $installed = ['handle' => $handle, 'version' => '2.0.0', 'path' => sys_get_temp_dir().'/catalog-comparison', 'database_setup' => ['status' => 'completed']];
    if ($available) {
      $expectation = $installer->shouldReceive($operation)->once()->withArgs(fn (...$args) => $args[0] === $catalog && ($operation === 'install' || $args[1] === '1.0.0'));
      $result === 'installer-failure' ? $expectation->andThrow(new RuntimeException('Synthetic integrity failure')) : $expectation->andReturn($installed);
    } else {
      $installer->shouldNotReceive('install', 'update');
    }
    if ($result === 'success' && $operation === 'install') {
      $runtime->shouldReceive('refresh')->once()->with(false, $channel === 'api')->andReturn([]);
      $runtime->shouldNotReceive('refreshInstalledPackageAssets', 'clearCompiledViews');
    } elseif ($result === 'success') {
      $runtime->shouldReceive('refreshInstalledPackageAssets')->once()->with($handle, '2.0.0', $installed['path'])->andReturn(null);
      $runtime->shouldReceive('clearCompiledViews')->once()->andReturn(true);
      $runtime->shouldNotReceive('refresh');
    } else {
      $runtime->shouldNotReceive('refresh', 'refreshInstalledPackageAssets', 'clearCompiledViews');
    }
    if ($channel === 'panel') {
      $path = $operation === 'install' ? route('admin.plugins.catalog.install', $handle) : '/webadmin/system/plugins/'.$handle.'/update-from-catalog';
      $response = $this->actingAs($actor)->post($path)->assertRedirect();
      $result === 'success' ? $response->assertSessionHasNoErrors() : $response->assertSessionHasErrors();
    } else {
      $status = match ($result) {
      'success' => $operation === 'install' ? 201 : 200, 'missing' => 404, 'unavailable' => 503, default => 422
      };
      $response = $this->postJson('/webadmin/api/plugins/catalog/'.$handle.'/'.$operation, [], $this->managementBearer($actor, ['plugins.install']))->assertStatus($status);
      if ($result === 'success') {
        $response->assertJsonPath(($operation === 'install' ? 'installed' : 'updated').'.version', '2.0.0');
      }
    }
  }
}
