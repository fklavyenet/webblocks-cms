<?php

namespace WebBlocks\Cms\Tests\Feature;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use WebBlocks\Cms\Actions\Installation\AdoptInstallationIdentity;
use WebBlocks\Cms\Actions\Installation\ReportInstallation;
use WebBlocks\Cms\Support\Installation\InstallationIdentityRepository;
use WebBlocks\Cms\Support\Updates\ReleaseDefaults;
use WebBlocks\Cms\Tests\TestCase;

class InstallationReportingTest extends TestCase
{
  private string $uuid;

  protected function defineDatabaseMigrations(): void
  {
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
  }

  protected function setUp(): void
  {
    parent::setUp();
    $this->app['env'] = 'production';
    config(['webblocks-updates.telemetry.enabled' => true, 'publisher-client.telemetry.enabled' => true,
      'webblocks-updates.installer.workspace_root' => 'app/no-legacy-report-source']);
    $this->uuid = app(AdoptInstallationIdentity::class)->execute();
  }

  private function check(): object
  {
    return (object) ['product' => 'webblocks-cms', 'serverUrl' => ReleaseDefaults::SERVER_URL,
      'state' => 'up_to_date', 'serverReachable' => true, 'channel' => 'stable', 'installedVersion' => '1.168.3'];
  }

  private function receipt($request, array $overrides = []): array
  {
    return ['status' => 'ok', 'data' => array_replace(['schema_version' => 3, 'result' => 'accepted',
      'sequence' => $request['sequence'], 'accepted_at' => now('UTC')->format('Y-m-d\TH:i:s\Z')], $overrides)];
  }

  public function test_report_uses_the_single_uuid_without_aliases_or_delivery_tables(): void
  {
    Http::fake(fn ($request) => Http::response($this->receipt($request)));
    $this->assertSame('accepted', app(ReportInstallation::class)->afterCheck($this->check())['state']);
    $this->assertSame('recently_accepted', app(ReportInstallation::class)->afterCheck($this->check())['reason']);
    Http::assertSentCount(1);
    $request = Http::recorded()->first()[0];
    $this->assertSame($this->uuid, $request['installation_id']);
    $this->assertArrayNotHasKey('continuity', $request->data());
    $this->assertStringNotContainsString($this->uuid, $request->url());
    $this->assertFalse($request->hasHeader('Authorization'));
  }

  public function test_cache_loss_recovers_publisher_sequence_with_one_bounded_retry(): void
  {
    Cache::flush();
    Http::fake(fn ($request) => $request['sequence'] === 1
      ? Http::response(['status' => 'error', 'data' => ['code' => 'sequence_conflict', 'next_sequence' => 102]], 409)
      : Http::response($this->receipt($request)));
    $result = app(ReportInstallation::class)->afterCheck($this->check());
    $this->assertSame('accepted', $result['state']);
    $this->assertSame(102, $result['sequence']);
    Http::assertSentCount(2);
    $this->assertSame($this->uuid, app(InstallationIdentityRepository::class)->id());
  }

  public function test_lost_receipt_can_retry_without_changing_uuid(): void
  {
    Http::fake(fn () => throw new ConnectionException('Synthetic lost acknowledgement'));
    $this->assertSame('unconfirmed', app(ReportInstallation::class)->afterCheck($this->check())['state']);
    Http::swap(new Factory);
    Http::fake(fn ($request) => Http::response($this->receipt($request)));
    $result = app(ReportInstallation::class)->afterCheck($this->check());
    $this->assertSame('accepted', $result['state']);
    $this->assertSame(2, $result['sequence']);
    $this->assertSame($this->uuid, app(InstallationIdentityRepository::class)->id());
  }

  public function test_invalid_acknowledgements_are_not_cached_as_success(): void
  {
    Http::fake(fn ($request) => Http::response($this->receipt($request, ['sequence' => -1])));
    $this->assertSame('unconfirmed', app(ReportInstallation::class)->afterCheck($this->check())['state']);
    $this->assertSame('unconfirmed', app(ReportInstallation::class)->afterCheck($this->check())['state']);
    Http::assertSentCount(2);
  }

  public function test_invalid_conflict_does_not_trigger_retry(): void
  {
    Http::fake(fn () => Http::response(['status' => 'error', 'data' => ['code' => 'sequence_conflict', 'next_sequence' => '102']], 409));
    $this->assertSame('unconfirmed', app(ReportInstallation::class)->afterCheck($this->check())['state']);
    Http::assertSentCount(1);
  }

  public function test_exhausted_sequence_does_not_generate_a_new_uuid(): void
  {
    Http::fake(fn () => Http::response(['status' => 'error', 'data' => ['code' => 'sequence_exhausted', 'current_sequence' => 9007199254740991]], 409));
    $this->assertSame('unconfirmed', app(ReportInstallation::class)->afterCheck($this->check())['state']);
    $this->assertSame('sequence_exhausted', app(ReportInstallation::class)->afterCheck($this->check())['reason']);
    Http::assertSentCount(1);
    $this->assertSame($this->uuid, app(InstallationIdentityRepository::class)->id());
  }

  public function test_identity_changed_during_delivery_cannot_acknowledge_old_uuid(): void
  {
    Http::fake(function ($request) {
      DB::table('wbcms_system_settings')->where('key', InstallationIdentityRepository::KEY)->update(['value' => (string) Str::uuid()]);

      return Http::response($this->receipt($request));
    });
    $this->assertSame('identity_changed_during_report', app(ReportInstallation::class)->afterCheck($this->check())['reason']);
  }

  public function test_opt_out_sends_nothing(): void
  {
    Http::fake();
    config(['webblocks-updates.telemetry.enabled' => false]);
    $this->assertSame('not_sent', app(ReportInstallation::class)->afterCheck($this->check())['state']);
    Http::assertNothingSent();
  }
}
