<?php

namespace WebBlocks\Cms\Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpKernel\Exception\HttpException;
use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Models\CmsApiToken;
use WebBlocks\Cms\Support\Admin\AdminPagination;
use WebBlocks\Cms\Support\Extensions\Ownership\OwnershipLedger;
use WebBlocks\Cms\Support\Extensions\Ownership\ResidualInventory;
use WebBlocks\Cms\Support\InternalApiTokens\CmsApiTokenAuthenticator;
use WebBlocks\Cms\Support\InternalApiTokens\CmsApiTokenCapabilities as Caps;
use WebBlocks\Cms\Support\Translations\NativeLanguageSource;
use WebBlocks\Cms\Tests\Support\MaintenanceTestUser;
use WebBlocks\Cms\Tests\TestCase;

class ExtensionResidualTest extends TestCase
{
  protected function defineEnvironment($app): void
  {
    parent::defineEnvironment($app);
    $app['config']->set('webblocks-cms.routes.admin', true);
    $app['config']->set('webblocks-cms.routes.public', true);
  }

  protected function defineDatabaseMigrations(): void
  {
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
  }

  protected function setUp(): void
  {
    if (! class_exists('App\\Models\\User')) {
    class_alias(MaintenanceTestUser::class, 'App\\Models\\User');
    }
    parent::setUp();
  }

  private function token(array $caps, array $overrides = [], string $role = 'super_admin', bool $active = true): CmsApiToken
  {
    $actor = $this->cmsActor((new User)->forceFill(['role' => $role, 'is_active' => $active]), []);
    $token = CmsApiToken::query()->create(array_replace([
      'name' => 'Synthetic management', 'token_hash' => hash('sha256', random_bytes(20)), 'token_preview' => 'synthetic',
      'token_type' => 'system', 'created_by_user_id' => $actor->id, 'capabilities' => $caps, 'allowed_site_ids' => null,
    ], $overrides));
    $token->setRelation('creator', $actor);
    $this->withoutMiddleware('install.required');
    $this->mock(CmsApiTokenAuthenticator::class)->shouldReceive('authenticate')->andReturn($token);

    return $token;
  }

  private function sample(): int
  {
    Schema::create('sample_records', fn ($table) => $table->string('body'));
    DB::table('sample_records')->insert(['body' => 'private-body@example.test']);
    $first = OwnershipLedger::begin('plugin', 'sample', '1.0.0', hash('sha256', 'archive'), 'install');
    OwnershipLedger::observe($first, ['id' => 'records', 'type' => 'table', 'sharing' => 'exclusive'], 'sample_records', 'created', ['expected_column' => 'body']);
    OwnershipLedger::observe($first, ['id' => 'file', 'type' => 'file'], '/private/path/customer.pdf', 'candidate', ['site' => '17', 'producer' => 'secret-link']);
    OwnershipLedger::observe($first, ['id' => 'notify', 'type' => 'external', 'scope' => 'external'], 'sample:webhook',
      'manual', ['check' => 'review_endpoints', 'responsible' => 'operator', 'secret' => 'secret-value']);
    OwnershipLedger::finish($first);
    $second = OwnershipLedger::begin('plugin', 'sample', '2.0.0', hash('sha256', 'next'), 'update');
    OwnershipLedger::finish($second);
    OwnershipLedger::transition('plugin', 'sample', '2.0.0', 'removed');

    return $second->id;
  }

  #[Test]
  public function api_is_opt_in_redacted_and_read_only_even_after_uninstall(): void
  {
    $this->token([Caps::EXTENSION_RESIDUALS_READ]);
    $id = $this->sample();
    $before = DB::table('wbcms_ext_operations')->count();
    $this->getJson('/webadmin/api/extensions/residuals?version=1.0.0&site=17&removed=yes&kind=plugin&blocker=manual')
      ->assertOk()->assertJsonPath('data.0.id', $id)->assertJsonPath('data.0.resource_count', 3)
      ->assertJsonPath('data.0.estimated_bytes', null)->assertJsonPath('total', 1)->assertJsonPath('executable', false);
    $route = "/webadmin/api/extensions/$id/removal-plans";
    $response = $this->postJson($route, ['measure' => true])->assertOk()
      ->assertJsonPath('executable', false)->assertJsonPath('groups.delete', [])
      ->assertJsonPath('groups.keep.0.rows.value', 1)->assertJsonPath('groups.keep.0.rows.exact', true)
      ->assertJsonPath('groups.blocked.0.kind', 'file')->assertJsonPath('groups.external.0.check', 'review_endpoints');
    foreach (['private-body', 'secret-link', 'secret-value', 'customer.pdf', 'sample_records', 'identity_hash', 'zip_sha256'] as $value) {
      $response->assertDontSee($value);
    }
    $this->postJson($route, ['scope' => 'external'])->assertOk()->assertJsonPath('groups.keep', [])
      ->assertJsonPath('groups.blocked', [])->assertJsonCount(1, 'groups.external');
    $this->postJson($route, ['execute' => true])->assertUnprocessable();
    $this->postJson($route, ['scope' => 'bogus'])->assertUnprocessable();
    $this->assertSame($before, DB::table('wbcms_ext_operations')->count());
    $this->assertDatabaseCount('sample_records', 1);
    $this->postJson('/webadmin/api/extension-removal-plans/'.$id)->assertForbidden();
    $this->postJson('/webadmin/api/extension-removal-plans/'.$id.'/execute', [], ['X-WebBlocks-Confirm' => '1'])->assertForbidden();
  }

  #[Test]
  public function pilot_is_off_by_default_and_requires_fresh_confirmation(): void
  {
    $id = $this->sample();
    $this->token([Caps::EXTENSION_RESIDUALS_READ, 'extensions.residuals.erase']);
    $path = '/webadmin/api/extension-removal-plans/'.$id;
    $this->postJson($path)->assertForbidden();
    config(['webblocks-plugins.removal_pilot' => true]);
    $this->postJson($path)->assertOk()->assertJsonPath('executable', false)->assertJsonPath('blocked.0', 'maintenance');
    $this->postJson($path.'/execute')->assertUnprocessable();
    $this->postJson($path.'/execute', ['action' => 'execute'], ['X-WebBlocks-Confirm' => '1'])->assertUnprocessable();
    $this->assertDatabaseCount('sample_records', 1);
    $this->artisan('cms:extension-removal plan '.$id)->assertFailed();
    $this->assertDatabaseMissing('wbcms_ext_operations', ['action' => 'erase']);
  }

  #[Test]
  public function confirmation_screen_lists_scope_without_a_prefilled_confirmation(): void
  {
    $this->withoutMiddleware('install.required');
    $this->actingAs($this->cmsActor((new User)->forceFill(['role' => 'super_admin', 'is_active' => true]), []));
    $result = ['id' => 42, 'package' => 'webblocks-forms', 'executable' => true, 'site_ids' => [1, 2],
      'tables' => ['webblocks_forms_files' => 3], 'files' => 3, 'migrations' => ['sample'],
      'actions' => ['resume', 'restore'], 'expires_at' => now()->toIso8601String(), 'plan' => 'opaque',
      'idempotency_key' => 'uuid', 'status' => 'partial', 'operation' => (string) Str::uuid(),
      'last_stage' => 'hold', 'removed' => [], 'remaining' => ['backup'], 'blocked' => ['storage'], 'unverified' => ['files']];
    $this->view('webblocks-cms::admin.system.residuals.removal', compact('result'))
      ->assertSee('1, 2')->assertSee('webblocks_forms_files')->assertSee('value="restore"', false)
      ->assertSee('value="resume"', false)->assertDontSee('value="execute"', false)->assertDontSee('value="webblocks-forms"', false);
  }

  #[Test]
  public function existing_plugin_permissions_do_not_grant_access(): void
  {
    $this->token([Caps::PLUGINS_READ, Caps::PLUGINS_UNINSTALL]);
    $this->getJson('/webadmin/api/extensions/residuals')->assertForbidden();
    $this->postJson('/webadmin/api/extensions/1/removal-plans')->assertForbidden();
  }

  #[Test]
  public function site_tokens_are_denied_even_with_the_capability(): void
  {
    $this->token([Caps::EXTENSION_RESIDUALS_READ], ['allowed_site_ids' => [1]]);
    $this->getJson('/webadmin/api/extensions/residuals')->assertForbidden();
  }

  #[Test]
  public function a_non_administrator_cannot_review_the_installation(): void
  {
    $actor = $this->token([Caps::EXTENSION_RESIDUALS_READ], role: 'editor')->creator;
    $this->getJson('/webadmin/api/extensions/residuals')->assertForbidden();
    $this->actingAs($actor)->get('/webadmin/system/extensions/residuals')->assertForbidden();
  }

  #[Test]
  public function personal_tokens_are_denied_even_with_the_capability(): void
  {
    $this->token([Caps::EXTENSION_RESIDUALS_READ], ['token_type' => 'personal']);
    $this->postJson('/webadmin/api/extensions/1/removal-plans')->assertForbidden();
  }

  #[Test]
  public function list_and_preview_use_native_panel_permissions(): void
  {
    $this->withoutMiddleware('install.required');
    $this->actingAs($this->cmsActor((new User)->forceFill(['role' => 'super_admin', 'is_active' => true]), []));
    $url = '/webadmin/system/extensions/residuals';
    $this->get($url)->assertOk()->assertSee(__('webblocks-cms::residuals.empty'));
    $id = $this->sample();
    $this->get($url.'?package=sample')->assertOk()->assertSee('sample')->assertSee('2.0.0')->assertSee('1.0.0');
    $this->get($url.'?site=8')->assertOk()->assertSee(__('webblocks-cms::residuals.filtered'));
    $this->post($url.'/'.$id, ['measure' => '1'])->assertOk()->assertSee('sample')
      ->assertSee(__('webblocks-cms::residuals.group_external'))->assertSee(route('admin.system.backups.index'))
      ->assertDontSee('secret-value')->assertDontSee('private-body');
  }

  #[Test]
  public function pagination_and_locale_controls_keep_active_filters(): void
  {
    $this->withoutMiddleware('install.required');
    $this->actingAs($this->cmsActor((new User)->forceFill(['role' => 'super_admin', 'is_active' => true, 'admin_locale' => 'tr']), []));
    $url = '/webadmin/system/extensions/residuals';
    $this->sample();
    $perPage = AdminPagination::perPage();
    for ($i = 1; $i <= $perPage * 2; $i++) {
      $item = OwnershipLedger::begin('plugin', 'sample-'.$i, '1.0.0', null, 'install');
      OwnershipLedger::finish($item);
    }
    $base = $url.'?package=sample';
    $this->get($base)->assertOk()->assertSee('Saklanan veriler')->assertSee('aria-current="page">1', false)
      ->assertSee('data-admin-pagination-summary', false)->assertDontSee('rel="prev"', false)
      ->assertSee('package=sample&amp;page=2', false);
    $this->get($base.'&page=2')->assertOk()->assertSee('aria-current="page">2', false)
      ->assertSee('rel="prev"', false)->assertSee('rel="next"', false)->assertSee('package=sample&amp;page=3', false);
    $this->get($base.'&page=3')->assertOk()->assertSee('aria-current="page">3', false)
      ->assertSee('rel="prev"', false)->assertDontSee('rel="next"', false);
    $this->get($base.'&page=4')->assertRedirect($base.'&page=3');
    $this->get($url.'?removed=yes')->assertOk()->assertDontSee('data-admin-pagination-summary', false);
  }

  #[Test]
  public function generation_filters_privacy_and_preview_binding(): void
  {
    $this->freezeTime();
    $id = $this->sample();
    $service = app(ResidualInventory::class);
    $before = $service->preview($id, 'panel:1', []);
    $this->assertSame(now()->addMinutes(5)->toIso8601String(), $before['expires_at']);
    $this->assertNotSame($before['preview_id'], $service->preview($id, 'panel:2', [])['preview_id']);
    $this->assertNotSame($before['preview_id'], $service->preview($id, 'panel:1', ['scope' => 'site'])['preview_id']);
    $this->assertSame(1, $service->listing(['verification' => 'verified', 'size' => 'unknown', 'since' => today()->toDateString()])->total());
    $this->assertSame(0, $service->listing(['since' => today()->addDay()->toDateString()])->total());
    $this->assertSame(0, $service->listing(['kind' => 'theme'])->total());
    $this->assertSame(0, $service->listing(['blocker' => 'none'])->total());
    DB::table('wbcms_ext_bindings')->where('kind', 'site')->update(['reference' => '31']);
    $this->assertNotSame($before['preview_id'], $service->preview($id, 'panel:1', [])['preview_id']);
    $other = OwnershipLedger::begin('plugin', 'sample', '2.0.0', null, 'install');
    OwnershipLedger::finish($other);
    $this->assertSame(2, $service->listing([])->total());
    DB::table('wbcms_ext_installs')->where('id', $other->id)->update(['root_hash' => hash('sha256', 'other-host')]);
    $this->assertSame(1, $service->listing([])->total());
    $this->expectException(HttpException::class);
    $service->preview($other->id, 'panel:1', []);
  }

  #[Test]
  public function measurements_skip_ambiguous_and_changed_tables_and_stop_at_five(): void
  {
    $install = OwnershipLedger::begin('plugin', 'bounded', '1.0.0', null, 'install');
    for ($i = 1; $i <= 8; $i++) {
      $name = 'bounded_'.$i;
      Schema::create($name, fn ($t) => $t->id());
      OwnershipLedger::observe($install, ['type' => 'table', 'id' => $name, 'sharing' => $i === 8 ? 'shared' : 'exclusive'],
        $name, 'created', ['expected_column' => $i === 7 ? 'other' : 'id']);
    }
    OwnershipLedger::finish($install);
    $service = app(ResidualInventory::class);
    DB::enableQueryLog();
    $service->listing([]);
    $this->assertStringNotContainsString('bounded_rows', json_encode(DB::getQueryLog()));
    $report = $service->preview($install->id, 'panel:1', ['measure' => true]);
    $this->assertSame(5, $report['measured_tables']);
    $this->assertSame(['shared', 'unverified'], array_column($report['groups']['blocked'], 'verification'));
    $this->assertSame([null, null], array_column($report['groups']['blocked'], 'rows'));
    $this->assertSame(['value' => 0, 'exact' => true], $report['groups']['keep'][0]['rows']);
    $this->assertNull($report['groups']['keep'][5]['rows']);
    DB::disableQueryLog();
  }

  #[Test]
  public function missing_native_packages_keep_metadata_and_cross_product_rows_are_hidden(): void
  {
    OwnershipLedger::native('theme', 'fixture', '1.0.0', hash('sha256', 'theme'), '451');
    OwnershipLedger::bindTheme(451, 91);
    OwnershipLedger::native('language', 'pt-br', '2.0.0', hash('sha256', 'language'), 'pt-br');
    $service = app(ResidualInventory::class);
    $this->assertSame(1, $service->listing(['kind' => 'theme', 'site' => 91, 'verification' => 'missing'])->total());
    $this->assertSame(1, $service->listing(['kind' => 'language', 'size' => 'unknown'])->total());
    DB::table('wbcms_ext_installs')->where('kind', 'theme')->update(['product' => 'herne']);
    $this->assertSame(1, $service->listing([])->total());
  }

  #[Test]
  public function all_panel_locales_include_review_labels_and_discovery_separates_execution(): void
  {
    $source = require dirname(__DIR__, 2).'/resources/lang/en/residuals.php';
    foreach (['en', 'tr', 'de', 'fr', 'es', 'it'] as $locale) {
      $messages = require dirname(__DIR__, 2).'/resources/lang/'.$locale.'/residuals.php';
      $this->assertSame(array_keys($source), array_keys($messages));
      foreach ($messages as $key => $message) {
        $this->assertTrue(app(NativeLanguageSource::class)
          ->validTranslation('webblocks-cms::residuals', $source[$key], $message));
      }
    }
    $this->token([Caps::CONTENT_READ]);
    $paths = $this->getJson('/webadmin/api/openapi.json')->assertOk()->json('paths');
    $this->assertSame(Caps::EXTENSION_RESIDUALS_READ, $paths['/extensions/residuals']['get']['x-required-capability']);
    $this->assertSame(Caps::EXTENSION_RESIDUALS_READ, $paths['/extensions/{id}/removal-plans']['post']['x-required-capability']);
    $execution = $paths['/extension-removal-plans/{id}/execute']['post'];
    $this->assertSame('extensions.residuals.erase', $execution['x-required-capability']);
    $this->assertSame(['extensions.residuals.read'], $execution['x-additional-capabilities']);
    $this->assertContains('X-WebBlocks-Confirm', array_column($execution['parameters'], 'name'));
    $this->assertContains('extensions.residuals.erase', Caps::DESTRUCTIVE);
    $this->assertNotContains('extensions.residuals.erase', Caps::DEFAULT);
  }

  #[Test]
  public function current_page_consumers_survive_provider_removal_without_loading_plugin_code(): void
  {
    $install = OwnershipLedger::begin('plugin', 'catalog', '1.0.0', hash('sha256', 'fixture'), 'install');
    foreach (['system_page' => 'catalog:account', 'content_source' => 'catalog::details'] as $kind => $key) {
      OwnershipLedger::observe($install, ['type' => $kind, 'id' => $kind], $key, 'provider');
    }
    OwnershipLedger::finish($install);
    OwnershipLedger::transition('plugin', 'catalog', null, 'removed');
    $site = DB::table('wbcms_sites')->insertGetId(['name' => 'Lab', 'handle' => 'lab']);
    $page = DB::table('wbcms_pages')->insertGetId(['site_id' => $site]);
    DB::table('wbcms_system_pages')->insert(['site_id' => $site, 'key' => 'catalog:account', 'page_id' => $page]);
    $block = Block::create(['page_id' => $page, 'type' => 'rich-text']);
    $block->update(['settings' => json_encode(['content_bindings' => ['title' => [
      'source' => 'catalog::details', 'record' => 'private', 'field' => 'title',
    ]]], JSON_THROW_ON_ERROR)]);
    $report = app(ResidualInventory::class)->preview($install->id, 'cli:test', []);
    $this->assertSame([$site], $report['summary']['site_ids']);
    $this->assertSame(['dependency', 'dependency'], array_column($report['groups']['blocked'], 'blocker'));
    $this->assertStringNotContainsString('private', json_encode($report));
    $block->update(['settings' => null]);
    DB::table('wbcms_system_pages')->where('page_id', $page)->delete();
    $this->assertSame([], app(ResidualInventory::class)->preview($install->id, 'cli:test', [])['summary']['site_ids']);

    $second = DB::table('wbcms_sites')->insertGetId(['name' => 'Second', 'handle' => 'second']);
    $slot = DB::table('wbcms_shared_slots')->insertGetId([
      'site_id' => $second, 'name' => 'Header', 'handle' => 'header', 'slot_name' => 'header',
    ]);
    $slotPage = DB::table('wbcms_pages')->insertGetId(['site_id' => $second]);
    $shared = Block::create(['page_id' => $slotPage, 'type' => 'grid']);
    DB::table('wbcms_shared_slot_blocks')->insert(['shared_slot_id' => $slot, 'block_id' => $shared->id]);
    $shared->update(['settings' => json_encode(['content_collection' => [
      'source' => 'catalog::details', 'limit' => 3,
    ]], JSON_THROW_ON_ERROR)]);
    $this->assertSame([$second], app(ResidualInventory::class)->preview($install->id, 'cli:test', [])['summary']['site_ids']);
  }

  #[Test]
  public function cli_only_measures_on_request_and_bounds_reads(): void
  {
    $id = $this->sample();
    $this->artisan('cms:extension-residuals --json')->expectsOutputToContain('"package":"sample"')->assertSuccessful();
    $this->artisan("cms:extension-residuals --json --preview=$id")->expectsOutputToContain('"measured_tables":0')->assertSuccessful();
    for ($i = 0; $i < 10; $i++) {
      DB::table('sample_records')->insert(array_fill(0, 100, ['body' => 'sensitive']));
    }
    $this->artisan("cms:extension-residuals --json --preview=$id --measure")->expectsOutputToContain('"value":1000,"exact":false')->assertSuccessful();
    $this->artisan('cms:extension-residuals --measure')->assertExitCode(2);
    $this->assertDatabaseCount('sample_records', 1001);
  }
}
