<?php

namespace WebBlocks\Cms\Tests\Feature;

use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\ViewErrorBag;
use WebBlocks\Cms\Http\Controllers\Admin\SystemPluginController;
use WebBlocks\Cms\Support\ExtensionsCatalog;
use WebBlocks\Cms\Support\Plugins\PluginDefinition;
use WebBlocks\Cms\Support\Plugins\PluginRegistry;
use WebBlocks\Cms\Support\Plugins\PluginSettingsDefinition;
use WebBlocks\Cms\Support\WebBlocks;
use WebBlocks\Cms\Tests\Support\MaintenanceTestUser;
use WebBlocks\Cms\Tests\TestCase;

class PluginDetailExperienceTest extends TestCase
{
  protected function defineEnvironment($app): void
  {
    parent::defineEnvironment($app);
    $app['config']->set('webblocks-cms.routes.admin', true);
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
    $this->withoutMiddleware();
    view()->share('errors', new ViewErrorBag);
    Http::preventStrayRequests();
  }

  public function test_optional_integration_is_informational_and_technical_details_are_disclosed(): void
  {
    $this->register(['optional' => ['memberships' => '^1.0']]);
    $html = $this->get('/webadmin/system/plugins/detail-example')->assertOk()->getContent();
    $xpath = $this->xpath($html);

    $this->assertSame(1, $xpath->query('//main//section[contains(@class,"wb-card")]')->length);
    $this->assertSame(1, $xpath->query('//details[@id="plugin-technical-details"][not(@open)]/summary')->length);
    $this->assertSame(1, $xpath->query('//details[@id="plugin-management"][not(@open)]/summary')->length);
    $this->assertSame(1, $xpath->query('//*[@id="plugin-optional-integrations-heading"][not(ancestor::details)]')->length);
    $this->assertSame(0, $xpath->query('//main//*[contains(@class,"wb-alert-warning") or contains(@class,"wb-alert-danger")]')->length);
    $this->assertSame(1, $xpath->query('//details[@id="plugin-technical-details"]//code[text()="detail-example"]')->length);
    $this->assertSame(0, $xpath->query('//*[@id="plugin-dependencies-required"]')->length);
    $this->assertSame(1, $xpath->query('//details[@id="plugin-management"]//button[@data-wb-target="#plugin-uninstall-detail-example"][@disabled]')->length);
    $this->assertSame(1, $xpath->query('//*[@id="wb-overlay-root"]//*[@id="plugin-uninstall-detail-example"]')->length);
    $this->assertStringContainsString('Their absence does not prevent this plugin from running.', $html);
    $this->assertSame(1, $xpath->query('//button[@type="button"][@data-wb-target="#plugin-disable-detail-example"]')->length);
    $this->assertSame(1, $xpath->query('//dialog[@id="plugin-disable-detail-example"]//form[@method="POST"]//input[@name="_token"]')->length);
    $this->assertSame(1, $xpath->query('//dialog[@id="plugin-disable-detail-example"]//button[@type="submit"][contains(@class,"wb-btn--warning")]')->length);
    $this->assertStringNotContainsString('settings.edit</td>', $html);
    Http::assertNothingSent();
  }

  public function test_required_dependency_problems_are_visible_without_opening_details(): void
  {
    $this->register(['required' => ['accounts' => '^1.0']]);
    $html = $this->get('/webadmin/system/plugins/detail-example')->assertOk()->getContent();
    $xpath = $this->xpath($html);

    $this->assertSame(1, $xpath->query('//main//*[contains(@class,"wb-alert-warning")][contains(.,"accounts")][not(ancestor::details)]')->length);
    $this->assertSame(0, $xpath->query('//*[@id="plugin-optional-integrations-heading"]')->length);
    $this->assertSame(0, $xpath->query('//*[@id="plugin-dependencies-optional"]')->length);
    Http::assertNothingSent();
  }

  public function test_only_pending_migrations_get_an_action_and_failure_remains_visible(): void
  {
    $this->register();
    $view = app(SystemPluginController::class)->show('detail-example');
    $plugin = $view->getData()['plugin'];
    $html = $view->with('plugin', array_merge($plugin, ['can_setup' => true, 'migrations_pending' => false]))->render();
    $xpath = $this->xpath($html);
    $this->assertSame(0, $xpath->query('//button[@id="plugin-database-update"]')->length);
    $this->assertStringContainsString('Migrations up to date', $html);

    $view = app(SystemPluginController::class)->show('detail-example');
    $html = $view->with('plugin', array_merge($plugin, ['can_setup' => true, 'migrations_pending' => true]))->render();
    $xpath = $this->xpath($html);
    $this->assertSame(1, $xpath->query('//button[@id="plugin-database-update"][not(@disabled)][not(ancestor::details)]')->length);
    $this->assertStringNotContainsString('Migrations up to date', $html);

    $view = app(SystemPluginController::class)->show('detail-example');
    $html = $view->with('plugin', array_merge($plugin, ['enabled' => false, 'database_setup_failed' => true, 'can_enable' => true]))->render();
    $xpath = $this->xpath($html);
    $this->assertSame(1, $xpath->query('//main//*[contains(@class,"wb-alert-danger")][not(ancestor::details)]')->length);
    $this->assertStringContainsString('Retry database update', $html);
    Http::assertNothingSent();
  }

  public function test_detail_update_uses_saved_catalog_result_and_shared_safe_confirmation(): void
  {
    $this->register();
    $this->actingAs($this->cmsActor((new User)->forceFill(['name' => 'Administrator', 'role' => 'super_admin'])));
    Cache::forever('webblocks-cms:plugin-catalog-updates:'.hash('sha256', ExtensionsCatalog::pluginBaseUrl()), [
      'cms_version' => WebBlocks::version(),
      'checked_at' => now()->subHours(2)->getTimestamp(),
      'updates' => ['detail-example' => ['version' => '1.0.1', 'summary' => 'Fix booking confirmation', 'note_items' => ['<script>unsafe</script>'], 'details_url' => null]],
    ]);
    $html = $this->get('/webadmin/system/plugins/detail-example')->assertOk()->getContent();
    $xpath = $this->xpath($html);
    $this->assertStringContainsString('Update available: 1.0.1', $html);
    $this->assertStringContainsString('&lt;script&gt;unsafe&lt;/script&gt;', $html);
    $this->assertSame(1, $xpath->query('//*[@id="wb-overlay-root"]//*[@id="plugin-update-detail-example"]//form[@method="POST"][@data-wb-action-progress="false"]')->length);
    $this->assertSame(0, $xpath->query('//script[text()="unsafe"]')->length);
    Http::assertNothingSent();

    $this->actingAs($this->cmsActor((new User)->forceFill(['name' => 'Editor', 'role' => 'editor'])));
    $this->get('/webadmin/system/plugins/detail-example')->assertOk()->assertDontSee('id="plugin-update-detail-example"', false);
    Http::assertNothingSent();
  }

  private function register(array $dependencies = []): void
  {
    $registry = new PluginRegistry(['detail-example' => true]);
    $registry->register(PluginDefinition::make('detail-example')->label('Synthetic plugin')->description('Synthetic plugin description.')
      ->version('1.0.0')->source(PluginDefinition::MANUAL_UPLOAD_SOURCE)->installPath(base_path())
      ->settings(PluginSettingsDefinition::make()->description('Confirmation mode and booking horizon.'))
      ->dependencies($dependencies));
    $this->app->instance(PluginRegistry::class, $registry);
  }

  private function xpath(string $html): DOMXPath
  {
    $document = new DOMDocument;
    @$document->loadHTML($html);

    return new DOMXPath($document);
  }
}
