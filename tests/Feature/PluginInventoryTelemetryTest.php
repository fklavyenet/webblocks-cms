<?php

namespace WebBlocks\Cms\Tests\Feature;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Mockery;
use RuntimeException;
use WebBlocks\Cms\Actions\Installation\AdoptInstallationIdentity;
use WebBlocks\Cms\Actions\Installation\ReportInstallation;
use WebBlocks\Cms\Models\PluginLifecycle;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Support\Installation\InstallationIdentityRepository;
use WebBlocks\Cms\Support\Plugins\InstalledPluginRepository;
use WebBlocks\Cms\Support\System\InstalledVersionStore;
use WebBlocks\Cms\Support\System\Updates\InventoryReportingUpdateClient;
use WebBlocks\Cms\Support\System\Updates\PluginInventoryTelemetry;
use WebBlocks\Cms\Support\System\Updates\UpdateServerClient;
use WebBlocks\Cms\Support\Updates\Client\Support\Version\VersionResolver;
use WebBlocks\Cms\Support\Updates\Client\Updates\UpdateServerClient as EmbeddedClient;
use WebBlocks\Cms\Tests\TestCase;

class PluginInventoryTelemetryTest extends TestCase
{
  private string $root;

  protected function defineDatabaseMigrations(): void
  {
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
  }

  protected function setUp(): void
  {
    parent::setUp();
    $this->root = sys_get_temp_dir().'/cms-inventory-'.bin2hex(random_bytes(6));
    File::ensureDirectoryExists($this->root.'/plugins');
    $this->app['env'] = 'production';
    config([
      'app.key' => 'base64:'.base64_encode(random_bytes(32)),
      'webblocks-plugins.install.root' => $this->root.'/plugins',
      'publisher-client.apply.workspace_root' => $this->root.'/identity',
      'webblocks-updates.telemetry.enabled' => true,
      'publisher-client.telemetry.enabled' => true,
      'webblocks-updates.enabled' => true,
      'publisher-client.enabled' => true,
    ]);
    // storage_path() prefixes the identity workspace, so use a relative path.
    config(['publisher-client.apply.workspace_root' => 'app/inventory-test-'.basename($this->root)]);
    // Baseline reporting tests use a fresh sender; upgrade continuity has its own suite.
    app(AdoptInstallationIdentity::class)->execute(true);
    $this->fake();
  }

  protected function tearDown(): void
  {
    File::deleteDirectory($this->root);
    File::deleteDirectory(storage_path(config('publisher-client.apply.workspace_root')));
    parent::tearDown();
  }

  public function test_both_checks_report_separately_with_one_multisite_identity(): void
  {
    Site::query()->create(['name' => 'Second site', 'handle' => 'second-site', 'domain' => 'second.example.test']);
    $this->plugin('example-plugin', '1.0.0', true);
    $this->plugin('example-plugin', '2.0.0', false);
    $this->check();
    $this->assertInstanceOf(InventoryReportingUpdateClient::class, app(EmbeddedClient::class));
    $this->check(true);
    $records = Http::recorded();
    $this->assertSame(['GET', 'POST', 'GET', 'POST'], $records->map(fn ($pair) => $pair[0]->method())->all());
    $ids = [];
    foreach ([0, 2] as $index) {
      $request = $records[$index][0];
      $body = $records[$index + 1][0]->data();
      $this->assertFalse($request->hasHeader('X-WebBlocks-Telemetry'));
      $this->assertSame(3, $body['schema_version']);
      $this->assertTrue(Str::isUuid($body['installation_id']));
      $this->assertSame([['handle' => 'example-plugin', 'version' => '1.0.0', 'enabled' => true]], $body['plugins']);
      $this->assertSame((int) ($index / 2) + 1, $body['sequence']);
      $this->assertMatchesRegularExpression('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z\z/', $body['generated_at']);
      $this->assertSame('webblocks-cms', $body['product_key']);
      $this->assertSame('production', $body['environment']);
      $ids[] = $body['installation_id'];
    }
    $this->assertSame($ids[0], $ids[1]);
  }

  public function test_disabled_updated_and_removed_packages_produce_distinct_complete_snapshots(): void
  {
    $this->plugin('example-plugin', '1.0.0', true);
    $this->check();
    app(InstalledPluginRepository::class)->disable('example-plugin', force: true);
    $this->check();
    $this->plugin('example-plugin', '2.0.0', false);
    $this->check();
    File::deleteDirectory($this->root.'/plugins/example-plugin');
    $this->check();
    $bodies = $this->bodies();
    $this->assertTrue($bodies[0]['plugins'][0]['enabled']);
    $this->assertFalse($bodies[1]['plugins'][0]['enabled']);
    $this->assertSame('2.0.0', $bodies[2]['plugins'][0]['version']);
    $this->assertSame([], $bodies[3]['plugins']);
    $this->assertSame([1, 2, 3, 4], array_column($bodies, 'sequence'));
  }

  public function test_malformed_missing_manifest_and_missing_enabled_code_report_core_without_an_empty_inventory(): void
  {
    $this->plugin('example-plugin', '1.0.0', true);
    $path = $this->root.'/plugins/example-plugin/1.0.0/manifest.json';
    File::put($path, '{invalid');
    $this->check();
    File::delete($path);
    $this->check();
    File::deleteDirectory($this->root.'/plugins/example-plugin');
    $this->check();
    $this->assertNotEmpty($this->bodies());
    foreach ($this->bodies() as $body) {
    $this->assertArrayNotHasKey('plugins', $body);
    }
  }

  public function test_reading_failure_does_not_prevent_the_normal_update_result(): void
  {
    $this->app['events']->listen(QueryExecuted::class, function ($query): void {
      if (str_contains($query->sql, 'wbcms_plugin_lifecycles')) {
        throw new RuntimeException('Synthetic SQL outage');
      }
    });
    $this->assertSame('up_to_date', $this->check()->state);
    $this->assertNotEmpty($this->bodies());
    foreach ($this->bodies() as $body) {
    $this->assertArrayNotHasKey('plugins', $body);
    }
  }

  public function test_plugin_limit_omits_inventory_without_truncating_the_core_report(): void
  {
    for ($index = 0; $index < 257; $index++) {
      $this->plugin('example-'.$index, '1.0.0', false);
    }
    $this->check();
    $this->assertNotEmpty($this->bodies());
    foreach ($this->bodies() as $body) {
    $this->assertArrayNotHasKey('plugins', $body);
    }
  }

  public function test_maximum_coordinates_fit_the_body_bound_without_truncation(): void
  {
    for ($index = 0; $index < 256; $index++) {
      $this->plugin(str_pad('p'.$index, 100, 'a'), '1.'.str_repeat('2', 60), false);
    }
    $this->check();
    $this->assertCount(256, $this->bodies()[0]['plugins']);
    $this->assertLessThanOrEqual(65536, strlen(json_encode($this->bodies()[0])));
  }

  public function test_production_and_opt_out_guards_suppress_inventory_without_a_counter(): void
  {
    foreach (['local', 'testing', 'test', 'staging'] as $environment) {
      $this->app['env'] = $environment;
      $this->check();
    }
    $this->app['env'] = 'production';
    foreach (['webblocks-updates.telemetry.enabled', 'publisher-client.telemetry.enabled'] as $key) {
      config([$key => false]);
      $this->check();
      config([$key => true]);
    }
    $this->assertSame([], $this->bodies());
    $this->assertNull($this->counter());
  }

  public function test_busy_reporter_and_invalid_counter_never_send_or_reset_state(): void
  {
    $lock = Cache::lock('webblocks-cms:canonical-installation-report', 30);
    $this->assertTrue($lock->get());
    $this->check();
    $this->assertSame([], $this->bodies());
    $this->assertNull($this->counter());
    $lock->release();
    Cache::put($this->reportKey(), ['sequence' => -1], now()->addDay());
    $this->check();
    $this->assertSame([], $this->bodies());
    $this->assertSame('-1', $this->counter());
  }

  public function test_public_requests_never_send_inventory_even_if_a_check_is_called(): void
  {
    (new \ReflectionProperty($this->app, 'isRunningInConsole'))->setValue($this->app, false);
    $this->app->instance('request', Request::create('/public-page'));
    $this->check();
    $this->assertSame([], $this->bodies());
    $this->assertNull($this->counter());
  }

  public function test_stale_sequence_retries_once_and_next_check_reads_new_content(): void
  {
    $this->fake(fn () => Http::response(['data' => ['code' => 'sequence_conflict', 'current_sequence' => 80, 'next_sequence' => 81]], 409));
    $this->plugin('example-plugin', '1.0.0', false);
    $this->check();
    $this->assertCount(2, $this->bodies());
    $this->assertSame('81', $this->counter());
    File::deleteDirectory($this->root.'/plugins/example-plugin');
    $this->check();
    $bodies = $this->bodies();
    $this->assertSame([1, 81, 82], array_column($bodies, 'sequence'));
    $this->assertSame([], $bodies[2]['plugins']);
  }

  public function test_exhaustion_stops_future_posts_without_resetting_identity(): void
  {
    $this->fake(fn () => Http::response(['data' => ['code' => 'sequence_exhausted', 'current_sequence' => PluginInventoryTelemetry::MAX_SEQUENCE, 'next_sequence' => null]], 409));
    $this->check();
    $this->check();
    $this->assertCount(1, $this->bodies());
    $this->assertSame((string) PluginInventoryTelemetry::MAX_SEQUENCE, $this->counter());
  }

  public function test_receiver_failures_and_redirects_never_replace_the_update_result_or_retry(): void
  {
    foreach ([404, 422, 429, 503, 302] as $status) {
      $this->fake(fn () => Http::response([], $status, ['Location' => 'https://other.example.test']));
      $this->assertSame('up_to_date', $this->check()->state);
      Http::assertSentCount(2);
    }
    $this->fake(fn () => throw new ConnectionException('Synthetic timeout'));
    $this->assertSame('up_to_date', $this->check()->state);
  }

  public function test_unsuccessful_update_or_non_publisher_origin_never_posts_inventory(): void
  {
    Http::swap(new Factory);
    Http::fake(['*' => Http::response([], 503)]);
    $this->check();
    $this->assertSame([], $this->bodies());
    $this->fake();
    config(['publisher-client.server_url' => 'http://publisher.example.test']);
    $this->check(true);
    $this->assertSame([], $this->bodies());
  }

  public function test_acknowledgement_is_exactly_the_validated_publisher_receipt(): void
  {
    foreach (['accepted', 'duplicate'] as $state) {
      $this->fake(fn ($request) => Http::response(['status' => 'ok', 'data' => [
        'schema_version' => 3, 'result' => $state, 'sequence' => $request['sequence'],
        'accepted_at' => '2026-12-06T14:00:00Z', 'installation_id' => 'must-not-be-exposed',
        'plugins' => [['handle' => 'private-example']],
      ]]));
      $client = app(EmbeddedClient::class);
      $client->check();
      $this->assertSame(['state' => $state, 'sequence' => (int) $this->counter(), 'accepted_at' => '2026-12-06T14:00:00Z'], $client->inventoryReport());
    }
  }

  public function test_invalid_acknowledgements_never_confirm_acceptance(): void
  {
    foreach ([
      ['schema_version' => '3'], ['result' => 'unknown'], ['sequence' => -1],
      ['accepted_at' => '2026-02-31T14:00:00Z'], ['accepted_at' => '2026-12-06 14:00:00'],
      ['accepted_at' => null],
    ] as $invalid) {
      $this->fake(fn ($request) => Http::response(['status' => 'ok', 'data' => array_merge([
        'schema_version' => 3, 'result' => 'accepted', 'sequence' => $request['sequence'], 'accepted_at' => '2026-12-06T14:00:00Z',
      ], $invalid)]));
      $client = app(EmbeddedClient::class);
      $client->check();
      $this->assertSame(['state' => 'unconfirmed', 'http_status' => 200, 'reason' => 'invalid_acknowledgement'], $client->inventoryReport());
    }
  }

  public function test_receipt_cannot_survive_a_later_skipped_or_failed_check_on_the_same_client(): void
  {
    $this->fake(fn ($request) => Http::response(['status' => 'ok', 'data' => [
      'schema_version' => 3, 'result' => 'accepted', 'sequence' => $request['sequence'], 'accepted_at' => '2026-12-06T14:00:00Z',
    ]]));
    $client = app(EmbeddedClient::class);
    $client->check();
    $this->assertSame('accepted', $client->inventoryReport()['state']);
    config(['webblocks-updates.telemetry.enabled' => false]);
    $client->check();
    $this->assertSame(['state' => 'not_sent', 'reason' => 'check_not_eligible'], $client->inventoryReport());
    config(['webblocks-updates.telemetry.enabled' => true]);
    $this->fake(fn () => throw new ConnectionException('Synthetic timeout'));
    $this->assertSame('local_newer', $client->check()->state);
    $this->assertSame(['state' => 'unconfirmed', 'reason' => 'report_unavailable'], $client->inventoryReport());
  }

  public function test_transport_failure_records_unconfirmed_instead_of_leaving_sending_state(): void
  {
    $this->fake(fn () => throw new ConnectionException('Synthetic outage'));
    $this->assertSame('up_to_date', $this->check()->state);
    $this->assertSame('unconfirmed', app(ReportInstallation::class)->afterCheck($this->check())['state']);
  }

  public function test_successful_report_is_daily_but_version_change_reports_immediately(): void
  {
    $this->fake(fn ($request) => Http::response(['status' => 'ok', 'data' => [
      'schema_version' => 3, 'result' => 'accepted', 'sequence' => $request['sequence'],
      'accepted_at' => now('UTC')->format('Y-m-d\TH:i:s\Z'),
    ]]));
    $this->check();
    $this->check(true);
    $this->assertCount(1, $this->bodies());
    app(EmbeddedClient::class)->checkForVersion('1.0.1');
    $this->assertCount(2, $this->bodies());
    $this->travel(25)->hours();
    app(EmbeddedClient::class)->checkForVersion('1.0.1');
    $this->assertCount(3, $this->bodies());
  }

  private function fake(?callable $post = null): void
  {
    Http::swap(new Factory);
    Http::fake(function ($request, $options) use ($post) {
      $this->assertFalse($options['allow_redirects']);
      $this->assertStringNotContainsString('installation_id', $request->url());
      if ($request->method() === 'POST') {
        $this->assertSame('https://publisher.webblocksui.com/api/telemetry/installations', $request->url());
        $this->assertFalse($request->hasHeader('Authorization'));
        $this->assertSame(2, $options['timeout']);

        return $post ? $post($request) : Http::response(['status' => 'ok'], 200);
      }

      return Http::response(['status' => 'ok', 'data' => ['product' => 'webblocks-cms', 'channel' => 'stable', 'version' => '1.0.0', 'artifact_url' => 'https://publisher.example.test/cms.zip']]);
    });
  }

  private function check(bool $embedded = false): object
  {
    if ($embedded) {
      $versions = Mockery::mock(VersionResolver::class);
      $versions->shouldReceive('current')->andReturn('1.0.0');
      $this->app->instance(VersionResolver::class, $versions);

      return app(EmbeddedClient::class)->check();
    }
    $store = Mockery::mock(InstalledVersionStore::class);
    $store->shouldReceive('currentVersion')->andReturn('1.0.0');
    $this->app->instance(InstalledVersionStore::class, $store);

    return app(UpdateServerClient::class)->check();
  }

  private function plugin(string $handle, string $version, bool $enabled): void
  {
    $directory = $this->root.'/plugins/'.$handle.'/'.$version;
    File::ensureDirectoryExists($directory);
    File::put($directory.'/manifest.json', json_encode(compact('handle', 'version')));
    if ($enabled) {
      PluginLifecycle::query()->create(['root_hash' => hash('sha256', realpath($this->root.'/plugins')), 'handle' => $handle, 'version' => '', 'enabled_version' => $version]);
    }
  }

  private function bodies(): array
  {
    return Http::recorded(fn ($request) => $request->method() === 'POST')->map(fn ($pair) => $pair[0]->data())->values()->all();
  }

  private function reportKey(): string
  {
    return 'webblocks-cms:installation-report:'.app(InstallationIdentityRepository::class)->id();
  }

  private function counter(): ?string
  {
    $value = Cache::get($this->reportKey(), [])['sequence'] ?? null;

    return $value === null ? null : (string) $value;
  }
}
