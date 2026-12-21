<?php

namespace WebBlocks\Cms\Tests\Feature;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use WebBlocks\Cms\Actions\Installation\AdoptInstallationIdentity;
use WebBlocks\Cms\Actions\Installation\ReportInstallation;
use WebBlocks\Cms\Actions\Installation\ResolveInstallationEnvironment;
use WebBlocks\Cms\Support\Installation\InstallationIdentityRepository;
use WebBlocks\Cms\Support\Updates\ReleaseDefaults;
use WebBlocks\Cms\Tests\TestCase;

class AutomaticInstallationContinuityTest extends TestCase
{
  private string $workspace;

  private string $uuid;

  private string $clientUuid;

  protected function defineDatabaseMigrations(): void
  {
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
  }

  protected function setUp(): void
  {
    parent::setUp();
    $this->app['env'] = 'production';
    $this->workspace = 'app/automatic-continuity-'.bin2hex(random_bytes(6));
    config(['webblocks-updates.installer.workspace_root' => $this->workspace,
      'webblocks-updates.telemetry.enabled' => true, 'publisher-client.telemetry.enabled' => true]);
    File::ensureDirectoryExists(storage_path($this->workspace));
    $this->uuid = (string) Str::uuid();
    $this->clientUuid = (string) Str::uuid();
    DB::table('wbcms_system_settings')->insert(['key' => 'telemetry.installation_id', 'value' => $this->uuid]);
    File::put(storage_path($this->workspace.'/installation-id'), $this->clientUuid);
    File::put(storage_path($this->workspace.'/production-identity-'.hash('sha256', 'webblocks-cms')), str_repeat('a', 64));
    app(AdoptInstallationIdentity::class)->execute();
  }

  protected function tearDown(): void
  {
    File::deleteDirectory(storage_path($this->workspace));
    parent::tearDown();
  }

  private function eligibleCheck(): object
  {
    return (object) ['product' => 'webblocks-cms', 'serverUrl' => ReleaseDefaults::SERVER_URL,
      'state' => 'up_to_date', 'serverReachable' => true, 'channel' => 'stable', 'installedVersion' => '1.168.1'];
  }

  private function acknowledgement($request, array $overrides = []): array
  {
    return array_replace(['schema_version' => 3, 'result' => 'accepted', 'sequence' => $request['sequence'],
      'accepted_at' => now('UTC')->format('Y-m-d\TH:i:s\Z'), 'continuity' => ['state' => 'linked', 'production_id' => 1042,
        'matched_alias_digests' => [hash('sha256', 'production_v2|'.str_repeat('a', 64)),
          hash('sha256', 'legacy_uuid|'.$this->uuid), hash('sha256', 'legacy_uuid|'.$this->clientUuid)]]], $overrides);
  }

  public function test_update_automatically_sends_saved_continuity_and_accepts_only_the_matching_receipt(): void
  {
    Http::fake(fn ($request) => Http::response(['status' => 'ok', 'data' => $this->acknowledgement($request)]));
    $result = app(ReportInstallation::class)->afterCheck($this->eligibleCheck());
    $this->assertSame('accepted', $result['state']);
    Http::assertSentCount(1);
    $request = Http::recorded()->first()[0];
    $this->assertSame($this->uuid, $request['installation_id']);
    $this->assertSame(['production_id' => str_repeat('a', 64), 'legacy_uuids' => [$this->uuid, $this->clientUuid]], $request['continuity']);
    $this->assertSame(3, DB::table('wbcms_installation_aliases')->where('state', 'matched')->count());
    $this->assertSame('accepted', DB::table('wbcms_installation_deliveries')->where('stream', 'history-migration')->value('state'));
    $this->assertSame($this->uuid, app(InstallationIdentityRepository::class)->id());
    $this->assertFileExists(storage_path($this->workspace.'/installation-id'));
    $this->assertFalse($request->hasHeader('Authorization'));
    $this->assertStringNotContainsString(str_repeat('a', 64), $request->url());
    $this->assertStringNotContainsString($this->uuid, $request->url());
    $this->assertStringNotContainsString(config('app.key'), $request->body());
    $this->assertSame('recently_accepted', app(ReportInstallation::class)->afterCheck($this->eligibleCheck())['reason']);
    Http::assertSentCount(1);
  }

  public function test_lost_receipt_retries_the_same_predecessor_without_changing_the_uuid(): void
  {
    Http::fake(fn () => throw new ConnectionException('Synthetic lost acknowledgement'));
    $this->assertSame('unconfirmed', app(ReportInstallation::class)->afterCheck($this->eligibleCheck())['state']);
    $this->assertSame(3, DB::table('wbcms_installation_aliases')->where('state', 'pending')->count());
    Http::swap(new Factory);
    Http::fake(fn ($request) => Http::response(['status' => 'ok', 'data' => $this->acknowledgement($request)]));
    $this->assertSame('accepted', app(ReportInstallation::class)->afterCheck($this->eligibleCheck())['state']);
    $request = Http::recorded()->first()[0];
    $this->assertSame(2, $request['sequence']);
    $this->assertSame(str_repeat('a', 64), $request['continuity']['production_id']);
    $this->assertSame($this->uuid, $request['installation_id']);
    $this->assertSame(0, DB::table('wbcms_installation_aliases')->where('state', 'pending')->count());
  }

  public function test_missing_or_invalid_continuity_receipts_never_mark_history_matched(): void
  {
    foreach ([null, ['state' => 'linked', 'production_id' => '1042', 'matched_alias_digests' => []],
      ['state' => 'linked', 'production_id' => 1042, 'matched_alias_digests' => [str_repeat('b', 64)]],
      ['state' => 'unmatched', 'production_id' => 1042, 'matched_alias_digests' => [hash('sha256', 'production_v2|'.str_repeat('a', 64))]]] as $invalid) {
      Http::swap(new Factory);
      Http::fake(fn ($request) => Http::response(['status' => 'ok', 'data' => $this->acknowledgement($request, ['continuity' => $invalid])]));
      $this->assertSame('unconfirmed', app(ReportInstallation::class)->afterCheck($this->eligibleCheck(), true)['state']);
      $this->assertSame(3, DB::table('wbcms_installation_aliases')->where('state', 'pending')->count());
      $this->assertFalse(DB::table('wbcms_installation_deliveries')->where('stream', 'history-migration')->exists());
    }
  }

  public function test_an_old_publisher_rejection_does_not_fall_back_to_a_duplicate_creating_report(): void
  {
    Http::fake(fn () => Http::response(['status' => 'error'], 422));
    $this->assertSame('unconfirmed', app(ReportInstallation::class)->afterCheck($this->eligibleCheck())['state']);
    Http::assertSentCount(1);
    $this->assertSame(3, DB::table('wbcms_installation_aliases')->where('state', 'pending')->count());
  }

  public function test_an_unknown_predecessor_keeps_candidates_pending_for_a_later_exact_match(): void
  {
    Http::fake(fn ($request) => Http::response(['status' => 'ok', 'data' => $this->acknowledgement($request,
      ['continuity' => ['state' => 'unmatched', 'production_id' => 1042, 'matched_alias_digests' => []]])]));
    $this->assertSame('accepted', app(ReportInstallation::class)->afterCheck($this->eligibleCheck())['state']);
    $this->assertSame(3, DB::table('wbcms_installation_aliases')->where('state', 'pending')->count());
    $this->assertFalse(DB::table('wbcms_installation_deliveries')->where('stream', 'history-migration')->exists());
  }

  public function test_an_independent_copy_never_sends_inherited_predecessor_evidence(): void
  {
    $copy = app(ResolveInstallationEnvironment::class)->execute('fork', $this->uuid, (string) Str::uuid());
    Http::fake(fn ($request) => Http::response(['status' => 'ok', 'data' => array_diff_key($this->acknowledgement($request), ['continuity' => true])]));
    $this->assertSame('accepted', app(ReportInstallation::class)->afterCheck($this->eligibleCheck())['state']);
    Http::assertSent(fn ($request) => $request['installation_id'] === $copy && ! isset($request['continuity']));
    $this->assertSame(3, DB::table('wbcms_installation_aliases')->where('state', 'inherited')->count());
  }

  public function test_an_environment_change_sends_neither_identity_nor_continuity(): void
  {
    DB::table('wbcms_installation_bindings')->update(['root_digest' => str_repeat('f', 64)]);
    Http::fake();
    $this->assertSame('environment_changed', app(ReportInstallation::class)->afterCheck($this->eligibleCheck())['reason']);
    Http::assertNothingSent();
  }

  public function test_an_identity_change_during_delivery_cannot_acknowledge_the_sources_copy(): void
  {
    Http::fake(function ($request) {
      $ack = $this->acknowledgement($request);
      app(ResolveInstallationEnvironment::class)->execute('fork', $this->uuid, (string) Str::uuid());

      return Http::response(['status' => 'ok', 'data' => $ack]);
    });
    $this->assertSame('unconfirmed', app(ReportInstallation::class)->afterCheck($this->eligibleCheck())['state']);
    $this->assertSame(3, DB::table('wbcms_installation_aliases')->where('state', 'inherited')->count());
    $this->assertFalse(DB::table('wbcms_installation_deliveries')->where('state', 'accepted')->exists());
  }
}
