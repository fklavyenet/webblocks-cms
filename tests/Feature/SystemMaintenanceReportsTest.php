<?php

namespace WebBlocks\Cms\Tests\Feature;

use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use WebBlocks\Cms\Http\Middleware\RedirectIfNotInstalled;
use WebBlocks\Cms\Models\JobRun;
use WebBlocks\Cms\Models\Media;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\SharedSlot;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Models\SystemBackup;
use WebBlocks\Cms\Queries\SystemHealthQuery;
use WebBlocks\Cms\Queries\SystemHealthSiteQuery;
use WebBlocks\Cms\Support\Jobs\JobRegistry;
use WebBlocks\Cms\Support\Jobs\JobRunner;
use WebBlocks\Cms\Support\Jobs\ReportRefreshRecovery;
use WebBlocks\Cms\Support\System\AdminBackupLauncher;
use WebBlocks\Cms\Support\System\BackupArchiveValidation;
use WebBlocks\Cms\Support\System\BackupRestoreArchiveInspector;
use WebBlocks\Cms\Support\System\BackupRetentionPlan;
use WebBlocks\Cms\Support\System\MaintenanceCleanup;
use WebBlocks\Cms\Support\System\MaintenanceCleanupResult;
use WebBlocks\Cms\Support\System\SystemBackupCleanup;
use WebBlocks\Cms\Support\System\SystemMaintenanceReports;
use WebBlocks\Cms\Support\System\SystemSettings;
use WebBlocks\Cms\Support\System\UploadedSystemBackupManager;
use WebBlocks\Cms\Support\Translations\AdminLocaleResolver;
use WebBlocks\Cms\Tests\Support\MaintenanceTestUser;
use WebBlocks\Cms\Tests\TestCase;
use ZipArchive;

class SystemMaintenanceReportsTest extends TestCase
{
  protected function defineDatabaseMigrations(): void
  {
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
  }

  protected function defineEnvironment($app): void
  {
    parent::defineEnvironment($app);
    $app['config']->set('webblocks-cms.routes.admin', true);
  }

  protected function setUp(): void
  {
    parent::setUp();
    if (! class_exists('App\\Models\\User')) {
      class_alias(MaintenanceTestUser::class, 'App\\Models\\User');
    }
    $this->withoutMiddleware(RedirectIfNotInstalled::class);
    $this->actingAs($this->cmsActor(User::forceCreate(['name' => 'Synthetic operator', 'email' => 'operator@example.test', 'password' => 'unused', 'role' => 'super_admin', 'is_active' => true])));
    Storage::fake('backups');
    Storage::fake('public');
    config()->set('filesystems.disks.backups', ['driver' => 'local', 'root' => Storage::disk('backups')->path('')]);
  }

  private function archive(int $days = 40): SystemBackup
  {
    $name = bin2hex(random_bytes(8)).'.zip';
    $zip = new ZipArchive;
    $zip->open(Storage::disk('backups')->path($name), ZipArchive::CREATE);
    $zip->addFromString('manifest.json', '{"backup_id":1}');
    $zip->addFromString('database/database.sql', 'CREATE TABLE synthetic (id INTEGER);');
    $zip->close();
    $backup = SystemBackup::create(['type' => 'manual', 'status' => 'completed', 'includes_database' => true, 'includes_uploads' => false, 'archive_disk' => 'backups', 'archive_path' => $name, 'archive_filename' => $name, 'finished_at' => now()->subDays($days)]);
    $backup->forceFill(['created_at' => now()->subDays($days)])->save();

    return $backup;
  }

  private function forbidExpensiveReads(): void
  {
    $this->app->instance(BackupRestoreArchiveInspector::class, Mockery::mock(BackupRestoreArchiveInspector::class)->shouldNotReceive('inspect')->getMock());
    $this->app->instance(MaintenanceCleanup::class, Mockery::mock(MaintenanceCleanup::class)->shouldNotReceive('overview')->getMock());
    $this->app->instance(SystemHealthSiteQuery::class, Mockery::mock(SystemHealthSiteQuery::class)->shouldNotReceive('rows')->getMock());
  }

  public static function reportStores(): array
  {
    return ['array' => [false], 'restricted database' => [true]];
  }

  public static function completedReports(): array
  {
    return ['first report' => [false], 'previous report' => [true]];
  }

  private function useRestrictedDatabaseCache(): void
  {
    Schema::create('report_cache', function ($table): void {
      $table->string('key')->primary();
      $table->text('value');
      $table->integer('expiration');
    });
    Schema::create('report_cache_locks', function ($table): void {
      $table->string('key')->primary();
      $table->string('owner');
      $table->integer('expiration');
    });
    config()->set('cache.serializable_classes', false);
    config()->set('cache.stores.report-database', [
      'driver' => 'database', 'connection' => config('database.default'),
      'table' => 'report_cache', 'lock_table' => 'report_cache_locks',
      'lock_lottery' => [0, 100], 'prefix' => '',
    ]);
    Cache::setDefaultDriver('report-database');
  }

  #[Test]
  public function restricted_database_cache_round_trips_reports_without_objects(): void
  {
    $this->useRestrictedDatabaseCache();
    $this->archive();
    $reports = app(SystemMaintenanceReports::class);
    $this->assertTrue($reports->refresh());
    Cache::purge('report-database');
    $this->assertSame('fresh', $reports->read()['status']);
    $payload = Cache::get($reports->cacheKey());
    $plain = function (mixed $value) use (&$plain): void {
      $this->assertTrue(is_array($value) || is_scalar($value) || $value === null);
      if (is_array($value)) {
        foreach ($value as $item) {
          $plain($item);
        }
      }
    };
    $plain($payload);
    $this->assertSame($payload, unserialize(DB::table('report_cache')->where('key', $reports->cacheKey())->value('value'), ['allowed_classes' => false]));
    $health = app(SystemHealthQuery::class)->report();
    $this->assertNotSame('unknown', $health['categories']['storage']['status']);
    $this->get(route('admin.system.health.index'))->assertOk()->assertSee('Storage &amp; cleanup', false);
    $this->forbidExpensiveReads();
    foreach ([0, 301] as $seconds) {
      if ($seconds) {
        $this->travel($seconds)->seconds();
      }
      $state = $seconds ? 'stale' : 'fresh';
      $this->get(route('admin.dashboard'))->assertOk()
        ->assertSee('data-wb-system-health-summary', false)
        ->assertSee(route('admin.system.health.index').'#health-storage', false)
        ->assertSee($seconds ? 'These figures may be out of date.' : 'Last checked:')
        ->assertDontSee('Report not available yet.');
      $this->get(route('admin.system.backups.index'))->assertOk()->assertSee('data-wb-maintenance-report="'.$state.'"', false);
      $this->get(route('admin.system.cleanup.index'))->assertOk()->assertSee('data-wb-maintenance-report="'.$state.'"', false)->assertSee('Storage report');
      $this->get(route('admin.system.cleanup.index', ['tab' => 'actions']))->assertOk()
        ->assertSee('class="wb-tabs-panel is-active" id="cleanup-actions-panel"', false)
        ->assertDontSee(__('webblocks-cms::maintenance_reports.cleanup_actions_unavailable'));
    }
    $this->travelBack();
  }

  #[Test]
  #[DataProvider('completedReports')]
  public function unreadable_database_writes_report_failure_restore_the_previous_report_and_release_the_lock(bool $hasPrevious): void
  {
    $this->useRestrictedDatabaseCache();
    $reports = app(SystemMaintenanceReports::class);
    if ($hasPrevious) {
      $reports->refresh();
    }
    $previous = $reports->read();
    $key = $reports->cacheKey();
    $corruptNextWrite = true;
    DB::listen(function ($query) use ($key, &$corruptNextWrite): void {
      if ($corruptNextWrite && str_starts_with($query->sql, 'insert into "report_cache"') && in_array($key, $query->bindings, true)) {
        $corruptNextWrite = false;
        DB::table('report_cache')->where('key', $key)->update(['value' => serialize(['unreadable' => true])]);
      }
    });
    $response = $this->post(route('admin.system.health.refresh'), ['cleanup_tab' => 'actions']);
    $this->assertFalse($corruptNextWrite);
    $response->assertRedirect(route('admin.system.cleanup.index', ['tab' => 'actions']))
      ->assertSessionHasErrors('health')->assertSessionMissing('status');
    $this->assertEquals($previous, $reports->read());
    $this->get($response->headers->get('Location'))->assertOk()
      ->assertSee(__('webblocks-cms::maintenance_reports.refresh_failed'))
      ->assertDontSee(__('webblocks-cms::maintenance_reports.refresh_completed'));
    $lock = Cache::lock($key.':refresh', 900);
    $this->assertTrue($lock->get());
    $lock->release();
  }

  #[Test]
  public function malformed_snapshot_fields_and_legacy_objects_remain_unavailable_without_scanning(): void
  {
    $this->useRestrictedDatabaseCache();
    $reports = app(SystemMaintenanceReports::class);
    $reports->refresh();
    $valid = Cache::get($reports->cacheKey());
    $invalid = [];
    $invalid[] = array_replace($valid, ['schema_version' => 999]);
    $invalid[] = array_replace($valid, ['snapshot_id' => '']);
    $invalid[] = array_replace_recursive($valid, ['backup' => ['candidateBytes' => '0']]);
    $invalid[] = array_replace_recursive($valid, ['backup' => ['candidateIds' => ['invalid']]]);
    $invalid[] = array_replace_recursive($valid, ['cleanup' => ['asset_revisions' => ['candidateCount' => -1]]]);
    $invalid[] = array_replace_recursive($valid, ['cleanup' => ['media_storage' => ['unexpected' => new \stdClass]]]);
    $legacy = $valid;
    $legacy['backup'] = $reports->read()['backup'];
    $invalid[] = $legacy;
    $this->forbidExpensiveReads();
    foreach ($invalid as $payload) {
      Cache::put($reports->cacheKey(), $payload, 300);
      $this->assertSame('missing', $reports->read()['status']);
      $this->get(route('admin.system.cleanup.index'))->assertOk()->assertSee('Report not available yet.');
    }
  }

  #[Test]
  #[DataProvider('reportStores')]
  public function opening_checks_for_the_first_time_returns_to_the_expanded_dashboard_card(bool $database): void
  {
    if ($database) {
      $this->useRestrictedDatabaseCache();
    }
    $url = route('admin.dashboard');
    $checksUrl = route('admin.dashboard.health.check');
    $detailsUrl = route('admin.system.health.index');
    $this->mock(MaintenanceCleanup::class, fn ($mock) => $mock->shouldNotReceive('overview'));

    $this->get($url)->assertOk()
      ->assertSee('action="'.$checksUrl.'"', false)
      ->assertSee('Report not available yet.')
      ->assertDontSee($detailsUrl.'#health-storage', false);
    $this->assertSame('missing', app(SystemHealthQuery::class)->dashboardSummary()['status']);

    $this->post($checksUrl)->assertStatus(303)->assertRedirect($url);
    $this->get($url)->assertOk()
      ->assertSee('id="dashboard-health-details" class="wb-collapse is-open"', false)
      ->assertSee('aria-controls="dashboard-health-details" aria-expanded="true"', false)
      ->assertSee($detailsUrl.'#health-storage', false)
      ->assertSee('Last checked:')
      ->assertDontSee('Report not available yet.');
    $this->assertSame('missing', app(SystemMaintenanceReports::class)->read()['status']);
    $this->get($url)->assertOk()->assertSee('aria-controls="dashboard-health-details" aria-expanded="false"', false);
  }

  #[Test]
  public function a_report_that_cannot_be_saved_leaves_the_dashboard_card_retryable(): void
  {
    Cache::setDefaultDriver('null');
    $url = route('admin.dashboard');
    $checksUrl = route('admin.dashboard.health.check');

    $this->post($checksUrl)->assertStatus(303)->assertRedirect($url);
    $this->get($url)->assertOk()
      ->assertSee('The health report could not be saved. Try again.')
      ->assertSee('action="'.$checksUrl.'"', false)
      ->assertDontSee('id="dashboard-health-details"', false);
  }

  #[Test]
  #[DataProvider('reportStores')]
  public function cold_panel_gets_never_run_reports_or_sync_queue_work_and_settings_remain_editable(bool $database): void
  {
    if ($database) {
      $this->useRestrictedDatabaseCache();
    }
    $this->archive();
    Cache::flush();
    $this->forbidExpensiveReads();
    $this->get(route('admin.dashboard'))->assertOk()->assertSee('Report not available yet.')->assertDontSee('No attention needed');
    $this->get(route('admin.system.backups.index'))->assertOk()->assertSee('data-wb-maintenance-report="missing"', false)->assertSee('name="retention_mode"', false)
      ->assertSee(__('webblocks-cms::storage.preview_unavailable'))->assertDontSee('Schema update required');
    $this->get(route('admin.system.cleanup.index', ['tab' => 'settings']))->assertOk()->assertSee('data-wb-maintenance-report="missing"', false)->assertSee('name="page_revision_days"', false);
  }

  #[Test]
  public function missing_reports_leave_both_cleanup_panels_with_an_explanation_and_refresh_action(): void
  {
    Cache::flush();
    $this->forbidExpensiveReads();
    foreach (['report', 'actions'] as $tab) {
      $response = $this->get(route('admin.system.cleanup.index', ['tab' => $tab]))->assertOk();
      $document = new \DOMDocument;
      @$document->loadHTML($response->getContent());
      $xpath = new \DOMXPath($document);
      $panel = $xpath->query('//*[@id="cleanup-'.$tab.'-panel"]')->item(0);
      $this->assertNotNull($panel);
      $this->assertFalse($panel->hasAttribute('hidden'));
      $this->assertStringContainsString(__('webblocks-cms::maintenance_reports.cleanup_'.$tab.'_unavailable'), $panel->textContent);
      $this->assertSame(1, $xpath->query('.//form[@action="'.route('admin.system.health.refresh').'"]//input[@name="cleanup_tab" and @value="'.$tab.'"]', $panel)->length);
      $this->assertSame(1, $xpath->query('.//button[@data-wb-busy]', $panel)->length);
      $response->assertDontSee('data-wb-target="#cleanup-', false)->assertSee('name="page_revision_days"', false);
    }
  }

  #[Test]
  #[DataProvider('reportStores')]
  public function manual_refresh_confirms_success_and_keeps_the_site_filter(bool $database): void
  {
    if ($database) {
      $this->useRestrictedDatabaseCache();
    }
    $site = Site::create(['name' => 'Synthetic', 'handle' => 'synthetic']);
    $response = $this->post(route('admin.system.health.refresh'), ['site_id' => $site->id]);
    $response->assertRedirect(route('admin.system.health.index', ['site_id' => $site->id]))
      ->assertSessionHas('status', __('webblocks-cms::maintenance_reports.refresh_completed'));
    $this->assertSame('fresh', app(SystemMaintenanceReports::class)->read()['status']);
    $this->get($response->headers->get('Location'))->assertOk()
      ->assertSee('Checks and maintenance reports refreshed.')
      ->assertSee('data-wb-busy-label="Refreshing health checks"', false);
  }

  #[Test]
  #[DataProvider('reportStores')]
  public function cleanup_refresh_returns_to_the_requested_panel_with_the_completed_report(bool $database): void
  {
    if ($database) {
      $this->useRestrictedDatabaseCache();
    }
    foreach (['report', 'actions'] as $tab) {
      $response = $this->post(route('admin.system.health.refresh'), ['cleanup_tab' => $tab]);
      $response->assertRedirect(route('admin.system.cleanup.index', ['tab' => $tab]))
        ->assertSessionHas('status', __('webblocks-cms::maintenance_reports.refresh_completed'));
      $this->get($response->headers->get('Location'))->assertOk()
        ->assertSee('id="cleanup-'.$tab.'-panel"', false)
        ->assertSee('data-wb-maintenance-report="fresh"', false)
        ->assertDontSee(__('webblocks-cms::maintenance_reports.cleanup_'.$tab.'_unavailable'))
        ->assertSee('Storage report');
    }
  }

  #[Test]
  public function a_busy_refresh_shows_a_notice_instead_of_claiming_success(): void
  {
    app(SystemHealthQuery::class)->refreshSnapshot();
    $reports = app(SystemMaintenanceReports::class);
    $lock = Cache::lock($reports->cacheKey().':refresh', 900);
    $this->assertTrue($lock->get());
    $this->forbidExpensiveReads();
    try {
      foreach ([[], ['cleanup_tab' => 'actions']] as $parameters) {
        $response = $this->post(route('admin.system.health.refresh'), $parameters);
        $response->assertSessionHas('maintenance_refresh_pending', true)->assertSessionMissing('status');
        $this->get($response->headers->get('Location'))->assertOk()
          ->assertSee(__('webblocks-cms::maintenance_reports.refresh_pending'))
          ->assertSee('role="status"', false)
          ->assertDontSee('Checks and maintenance reports refreshed.');
      }
    } finally {
      $lock->release();
    }
  }

  #[Test]
  public function cleanup_refresh_failures_remain_visible_in_the_requested_panel(): void
  {
    $this->app->instance(SystemMaintenanceReports::class, Mockery::mock(SystemMaintenanceReports::class)->makePartial()->shouldReceive('refresh')->once()->andThrow(new RuntimeException('SENTINEL_PRIVATE'))->getMock());
    $response = $this->post(route('admin.system.health.refresh'), ['cleanup_tab' => 'report']);
    $response->assertRedirect(route('admin.system.cleanup.index', ['tab' => 'report']))->assertSessionHasErrors('health');
    $this->get($response->headers->get('Location'))->assertOk()
      ->assertSee(__('webblocks-cms::maintenance_reports.refresh_failed'))
      ->assertDontSee('SENTINEL_PRIVATE');
  }

  #[Test]
  public function refresh_rejects_unknown_cleanup_destinations_before_doing_work(): void
  {
    $this->app->instance(SystemMaintenanceReports::class, Mockery::mock(SystemMaintenanceReports::class)->shouldNotReceive('refresh')->getMock());
    $this->postJson(route('admin.system.health.refresh'), ['cleanup_tab' => 'https://example.test'])->assertUnprocessable()->assertJsonValidationErrors('cleanup_tab');
  }

  #[Test]
  public function every_admin_language_has_all_maintenance_report_messages(): void
  {
    $english = require dirname(__DIR__, 2).'/resources/lang/en/maintenance_reports.php';
    foreach (AdminLocaleResolver::SUPPORTED_LOCALES as $locale) {
      $catalog = require dirname(__DIR__, 2).'/resources/lang/'.$locale.'/maintenance_reports.php';
      $this->assertSame(array_keys($english), array_keys($catalog));
      foreach ($catalog as $message) {
        $this->assertNotSame('', trim($message));
      }
    }
  }

  #[Test]
  public function warm_and_expired_reports_are_shared_without_reopening_sql_streams(): void
  {
    $this->archive();
    $reports = app(SystemMaintenanceReports::class);
    $this->assertTrue($reports->refresh());
    $this->assertSame('fresh', $reports->read()['status']);
    $this->forbidExpensiveReads();
    foreach ([0, 301] as $seconds) {
      if ($seconds) {
        $this->travel($seconds)->seconds();
      }
      $state = $seconds ? 'stale' : 'fresh';
      $this->get(route('admin.dashboard'))->assertOk()->assertSee('data-wb-system-health-summary', false);
      $this->get(route('admin.system.backups.index'))->assertOk()->assertSee('data-wb-maintenance-report="'.$state.'"', false);
      $this->get(route('admin.system.cleanup.index'))->assertOk()->assertSee('data-wb-maintenance-report="'.$state.'"', false)->assertSee('Storage report');
      $this->assertSame($state, app(SystemHealthQuery::class)->dashboardSummary()['status']);
    }
    $this->travelBack();
  }

  #[Test]
  public function incomplete_validation_is_explicit_and_can_never_produce_cleanup_candidates(): void
  {
    app(SystemSettings::class)->save([SystemSettings::BACKUP_LIFECYCLE_KEYS['manual_enabled'] => true, SystemSettings::BACKUP_LIFECYCLE_KEYS['keep_latest_manual'] => 1]);
    $this->archive(80);
    $this->archive(40);
    $preview = app(SystemBackupCleanup::class)->preview(verifyArchives: false);
    $this->assertSame([], $preview->candidateIds);
    $this->assertSame(2, $preview->overview['validation_pending']);
    $this->assertSame(1, app(BackupArchiveValidation::class)->validatePending(1));
    $this->assertSame(1, app(SystemBackupCleanup::class)->preview(false)->overview['validation_pending']);
    $this->assertSame(1, app(BackupArchiveValidation::class)->validatePending(1));
    $this->assertSame(0, app(SystemBackupCleanup::class)->preview(false)->overview['validation_pending']);
  }

  #[Test]
  public function a_replaced_archive_invalidates_provenance_and_full_cleanup_rechecks_recovery_floors(): void
  {
    app(SystemSettings::class)->save([SystemSettings::BACKUP_LIFECYCLE_KEYS['manual_enabled'] => true, SystemSettings::BACKUP_LIFECYCLE_KEYS['keep_latest_manual'] => 1]);
    $old = $this->archive(80);
    $latest = $this->archive(40);
    $reports = app(SystemMaintenanceReports::class);
    $reports->refresh();
    $this->assertSame([$old->id], $reports->read()['backup']->candidateIds);
    $path = Storage::disk('backups')->path($latest->archive_path);
    file_put_contents($path.'.replacement', 'invalid ZIP');
    rename($path.'.replacement', $path);
    $this->assertSame('pending', app(BackupArchiveValidation::class)->status(app(BackupArchiveValidation::class)->records([$latest->id])->get($latest->id), $path));
    $result = app(SystemBackupCleanup::class)->run(force: true);
    $this->assertSame([$latest->id], $result->deletedIds); // The broken archive is eligible; the remaining valid floor is protected.
    Storage::disk('backups')->assertExists($old->archive_path);
    $this->assertSame('minimum_count', collect(app(BackupRetentionPlan::class)->overview()['items'])->firstWhere('id', $old->id)['reason']);
  }

  #[Test]
  #[DataProvider('reportStores')]
  public function mutations_mark_the_last_report_stale_and_a_refresh_is_serialized(bool $database): void
  {
    if ($database) {
      $this->useRestrictedDatabaseCache();
    }
    $this->archive();
    $reports = app(SystemMaintenanceReports::class);
    $reports->refresh();
    $this->archive();
    $this->assertSame('stale', $reports->read()['status']);
    $this->assertNotNull($reports->read()['backup']);
    $lock = Cache::lock($reports->cacheKey().':refresh', 900);
    $this->assertTrue($lock->get());
    try {
      $this->forbidExpensiveReads();
      $this->assertFalse($reports->refresh());
    } finally {
      $lock->release();
    }
  }

  #[Test]
  public function cache_read_and_write_failure_never_recomputes_the_health_snapshot(): void
  {
    $this->app->instance(SystemHealthSiteQuery::class, Mockery::mock(SystemHealthSiteQuery::class)->shouldReceive('rows')->once()->andReturn([])->getMock());
    Cache::shouldReceive('get')->andReturnUsing(static fn (string $key, $default = null) => str_ends_with($key, ':generation') ? '' : throw new RuntimeException('Synthetic cache read failure'));
    Cache::shouldReceive('put')->once()->andThrow(new RuntimeException('Synthetic cache write failure'));
    $report = app(SystemHealthQuery::class)->report();
    $this->assertSame([], $report['sites']);
    $this->assertSame('unknown', $report['categories']['storage']['status']);
    $this->assertSame('missing', app(SystemHealthQuery::class)->dashboardSummary()['status']);
  }

  #[Test]
  #[DataProvider('reportStores')]
  public function refresh_failure_preserves_the_previous_report_and_releases_the_lease(bool $database): void
  {
    if ($database) {
      $this->useRestrictedDatabaseCache();
    }
    $reports = app(SystemMaintenanceReports::class);
    $reports->refresh();
    $before = $reports->read();
    $this->app->instance(MaintenanceCleanup::class, Mockery::mock(MaintenanceCleanup::class)->shouldReceive('overview')->once()->andThrow(new RuntimeException('Synthetic scan failure'))->getMock());
    try {
      $reports->refresh();
      $this->fail('Refresh should fail.');
    } catch (RuntimeException) {
      $this->assertEquals($before, $reports->read());
    }
    $lock = Cache::lock($reports->cacheKey().':refresh', 900);
    $this->assertTrue($lock->get());
    $lock->release();
  }

  #[Test]
  public function missing_validation_schema_never_reverts_to_full_inspection_during_reporting(): void
  {
    $this->archive();
    Schema::drop(BackupArchiveValidation::TABLE);
    $this->app->instance(BackupRestoreArchiveInspector::class, Mockery::mock(BackupRestoreArchiveInspector::class)->shouldNotReceive('inspect')->getMock());
    $this->assertSame(1, app(SystemBackupCleanup::class)->preview(false)->overview['validation_pending']);
    $migration = require dirname(__DIR__, 2).'/database/migrations/updates/2026_10_24_120000_create_backup_archive_validations.php';
    $migration->up();
    $migration->up();
    $this->assertTrue(Schema::hasTable(BackupArchiveValidation::TABLE));
  }

  #[Test]
  #[DataProvider('reportStores')]
  public function ordinary_requests_read_the_last_report_while_a_refresh_owns_the_lease(bool $database): void
  {
    if ($database) {
      $this->useRestrictedDatabaseCache();
    }
    $this->archive();
    $reports = app(SystemMaintenanceReports::class);
    $reports->refresh();
    $this->travel(301)->seconds();
    $cleanup = app(MaintenanceCleanup::class);
    $observations = [];
    $this->app->instance(MaintenanceCleanup::class, Mockery::mock(MaintenanceCleanup::class)->shouldReceive('overview')->once()->andReturnUsing(function () use ($cleanup, $reports, &$observations): array {
      // This hook runs inside the actual refresh, before its new snapshot is published.
      $lock = Cache::lock($reports->cacheKey().':refresh', 900);
      $this->assertFalse($lock->get());
      foreach (['dashboard' => 'admin.dashboard', 'backups' => 'admin.system.backups.index', 'cleanup' => 'admin.system.cleanup.index'] as $page => $route) {
        $start = hrtime(true);
        $response = $this->get(route($route))->assertOk();
        $observations[$page] = (hrtime(true) - $start) / 1e6;
        if ($page !== 'dashboard') {
          $response->assertSee('data-wb-maintenance-report="stale"', false);
        }
      }

      return $cleanup->overview();
    })->getMock());
    $this->assertTrue($reports->refresh());
    $this->assertSame('fresh', $reports->read()['status']);
    $this->assertSame('fresh', app(SystemHealthQuery::class)->dashboardSummary()['status']);
    if (getenv('CMS_REPORT_PROFILE') === '1') {
      fwrite(STDERR, 'REFRESH_REQUEST_MS='.json_encode($observations).PHP_EOL);
    }
    $this->travelBack();
  }

  #[Test]
  #[DataProvider('reportStores')]
  public function malformed_cached_reports_are_unavailable_and_never_rebuild_in_the_request(bool $database): void
  {
    if ($database) {
      $this->useRestrictedDatabaseCache();
    }
    $reports = app(SystemMaintenanceReports::class);
    Cache::put($reports->cacheKey(), ['checked_at' => now()->timestamp, 'generation' => '', 'backup' => 'invalid', 'cleanup' => []], 300);
    $this->forbidExpensiveReads();
    $this->assertSame('missing', $reports->read()['status']);
    $this->get(route('admin.system.cleanup.index'))->assertOk()->assertSee('Report not available yet.');
  }

  #[Test]
  #[DataProvider('reportStores')]
  public function a_mutation_during_refresh_cannot_publish_an_apparently_fresh_report(bool $database): void
  {
    if ($database) {
      $this->useRestrictedDatabaseCache();
    }
    $reports = app(SystemMaintenanceReports::class);
    $reports->refresh();
    $cleanup = app(MaintenanceCleanup::class);
    $this->app->instance(MaintenanceCleanup::class, Mockery::mock(MaintenanceCleanup::class)->shouldReceive('overview')->once()->andReturnUsing(function () use ($cleanup): array {
      app(SystemSettings::class)->save([SystemSettings::BACKUP_LIFECYCLE_KEYS['manual_enabled'] => true]);

      return $cleanup->overview();
    })->getMock());
    $reports->refresh();
    $this->assertSame('stale', $reports->read()['status']);
  }

  #[Test]
  public function a_mutation_during_health_measurement_keeps_the_dashboard_summary_stale(): void
  {
    $reports = app(SystemMaintenanceReports::class);
    $this->app->instance(SystemHealthSiteQuery::class, Mockery::mock(SystemHealthSiteQuery::class)->shouldReceive('rows')->once()->andReturnUsing(function () use ($reports): array {
      $reports->invalidate();

      return [];
    })->getMock());
    $health = app(SystemHealthQuery::class);
    $health->refreshSnapshot();
    $this->assertSame('stale', $health->dashboardSummary()['status']);
  }

  #[Test]
  public function starting_a_panel_backup_redirects_to_the_saved_record_and_its_status_is_read_only(): void
  {
    $launcher = $this->mock(AdminBackupLauncher::class);
    $launcher->shouldReceive('launch')->once();

    $response = $this->post(route('admin.system.backups.store'), [
      'retention_mode' => 'never',
      'is_protected' => '1',
    ]);
    $backup = SystemBackup::query()->sole();
    $response->assertStatus(303)->assertRedirect(route('admin.system.backups.show', $backup));
    $this->get(route('admin.system.backups.show', $backup))->assertOk()->assertSee('data-wb-backup-progress', false);
    $this->getJson(route('admin.system.backups.progress', $backup))->assertOk()->assertExactJson(['state' => 'running']);
    $this->assertNull($backup->fresh()->started_at);
    $this->assertTrue($backup->is_protected);
    Storage::disk('backups')->assertMissing($backup->archive_path);
  }

  #[Test]
  public function uploaded_archives_record_typed_provenance_and_removing_a_backup_removes_its_provenance(): void
  {
    $source = $this->archive();
    $temporary = tempnam(sys_get_temp_dir(), 'synthetic-upload-');
    copy(Storage::disk('backups')->path($source->archive_path), $temporary);
    try {
      $upload = new UploadedFile($temporary, 'synthetic.zip', 'application/zip', null, true);
      $backup = app(UploadedSystemBackupManager::class)->import($upload);
      $record = app(BackupArchiveValidation::class)->records([$backup->id])->get($backup->id);
      $this->assertSame('valid', $record->status);
      $this->assertSame(hash_file('sha256', Storage::disk('backups')->path($backup->archive_path)), $record->sha256);
      $this->assertSame(BackupArchiveValidation::VERSION, (int) $record->validator_version);
      $backup->delete();
      $this->assertDatabaseMissing(BackupArchiveValidation::TABLE, ['backup_id' => $backup->id]);
    } finally {
      if (is_file($temporary)) {
        unlink($temporary);
      }
    }
  }

  #[Test]
  public function manual_refresh_failure_retains_the_site_filter_and_hides_private_error_text(): void
  {
    $site = Site::create(['name' => 'Synthetic', 'handle' => 'synthetic']);
    $this->app->instance(SystemMaintenanceReports::class, Mockery::mock(SystemMaintenanceReports::class)->makePartial()->shouldReceive('refresh')->once()->andThrow(new RuntimeException('SENTINEL_PRIVATE'))->getMock());
    $response = $this->post(route('admin.system.health.refresh', ['site_id' => $site->id]));
    $response->assertRedirect(route('admin.system.health.index', ['site_id' => $site->id]))->assertSessionHasErrors('health');
    $this->assertStringNotContainsString('SENTINEL_PRIVATE', session('errors')->first('health'));
  }

  #[Test]
  public function the_scheduled_refresh_command_uses_the_same_service_and_reports_failure(): void
  {
    $reports = Mockery::mock(SystemMaintenanceReports::class);
    $reports->shouldReceive('refresh')->once()->andReturn(true);
    $this->app->instance(SystemMaintenanceReports::class, $reports);
    $this->artisan('system:reports:refresh')->assertSuccessful();
    $reports->shouldReceive('refresh')->once()->andThrow(new RuntimeException('SENTINEL_PRIVATE'));
    $this->artisan('system:reports:refresh')->expectsOutput(__('webblocks-cms::maintenance_reports.refresh_failed'))->assertFailed();
    $events = collect(app(Schedule::class)->events())->filter(fn ($event) => str_contains($event->command ?? '', 'webblocks:jobs:work'));
    $this->assertCount(1, $events);
    $this->assertSame('* * * * *', $events->first()->expression);
    $this->assertSame('*/5 * * * *', app(JobRegistry::class)->get('reports')->cron);
  }

  #[Test]
  public function cleanup_settings_hide_disposable_controls_and_preserve_backup_and_revision_fields(): void
  {
    $response = $this->get(route('admin.system.cleanup.index', ['tab' => 'settings']))->assertOk();
    $dom = new \DOMDocument;
    @$dom->loadHTML($response->getContent());
    $xpath = new \DOMXPath($dom);
    foreach (['temporary_workspace_hours', 'automatic[media-variants]', 'automatic[temporary-workspaces]'] as $name) {
      $this->assertSame(0, $xpath->query('//*[@name="'.$name.'"]')->length);
    }
    foreach (['backup_cleanup_enabled', 'backup_cleanup_pre_update_days', 'keep_latest_page_revisions', 'keep_latest_shared_slot_revisions', 'keep_latest_asset_revisions'] as $name) {
      $this->assertGreaterThan(0, $xpath->query('//*[@name="'.$name.'"]')->length);
    }
    $response->assertSee(__('webblocks-cms::storage.disposable_help'));
  }

  public static function cleanupCategories(): array
  {
    return array_map(fn ($category) => [$category], ['backups', ...MaintenanceCleanup::RUNNABLE]);
  }

  private function seedCleanupCandidate(string $category): void
  {
    $settings = app(SystemSettings::class);
    if ($category === 'backups') {
      $settings->save([SystemSettings::BACKUP_LIFECYCLE_KEYS['manual_enabled'] => true,
        SystemSettings::BACKUP_LIFECYCLE_KEYS['keep_latest_manual'] => 1]);
      $this->archive(80);
      $this->archive(1);
    } elseif ($category === 'asset-revisions') {
      $directory = storage_path('app/cms/site-assets/1/revisions/css');
      File::ensureDirectoryExists($directory);
      foreach (range(1, 21) as $index) {
        $path = $directory.'/20260101000000-'.str_pad((string) $index, 64, '0', STR_PAD_LEFT).'.css';
        file_put_contents($path, 'synthetic');
        touch($path, now()->subDays(120)->addMinutes($index)->timestamp);
      }
    } elseif ($category === 'media-variants') {
      $media = Media::create(['disk' => 'public', 'path' => 'media/original.png', 'filename' => 'original.png', 'kind' => 'image', 'size' => 8]);
      Storage::disk('public')->put('media/original.png', 'original');
      Storage::disk('public')->put('media/transforms/'.$media->id.'/obsolete/test.webp', 'synthetic');
    } elseif ($category === 'temporary-workspaces') {
      $directory = storage_path('app/temp/system-backups/20260101000000-abcdefgh');
      File::ensureDirectoryExists($directory);
      file_put_contents($directory.'/synthetic.sql', 'synthetic');
      touch($directory.'/synthetic.sql', now()->subDays(2)->timestamp);
      touch($directory, now()->subDays(2)->timestamp);
    } else {
      $site = Site::create(['name' => 'Synthetic', 'handle' => 'synthetic-'.$category]);
      $page = $category === 'page-revisions';
      $model = $page ? Page::class : SharedSlot::class;
      $owner = $model::create(['site_id' => $site->id, 'name' => 'Synthetic', 'handle' => 'synthetic', 'title' => 'Synthetic', 'slug' => 'synthetic']);
      $table = $page ? 'wbcms_page_revisions' : 'wbcms_shared_slot_revisions';
      foreach (range(1, 4) as $index) {
        DB::table($table)->insert([$page ? 'page_id' : 'shared_slot_id' => $owner->id, 'site_id' => $site->id,
          'snapshot_bytes' => 10, 'created_at' => now()->subDays(120)->addSeconds($index)]);
      }
    }
  }

  #[Test]
  public function combined_cleanup_retains_disposable_categories_for_automatic_housekeeping_and_remeasures_once(): void
  {
    $root = sys_get_temp_dir().'/cms-combined-cleanup-'.bin2hex(random_bytes(6));
    $this->app->useStoragePath($root);
    try {
      foreach (self::cleanupCategories() as [$category]) {
        $this->seedCleanupCandidate($category);
      }
      $reports = app(SystemMaintenanceReports::class);
      $this->assertTrue($reports->refresh());
      $before = $reports->read();
      $this->app->instance(SystemMaintenanceReports::class, Mockery::mock(SystemMaintenanceReports::class)->makePartial()->shouldReceive('refresh')->once()->with(0)->passthru()->getMock());
      $this->app->instance(BackupArchiveValidation::class, Mockery::mock(BackupArchiveValidation::class)->makePartial()->shouldNotReceive('validatePending')->getMock());

      $response = $this->get(route('admin.system.cleanup.index', ['tab' => 'actions']))->assertOk();
      $dom = new \DOMDocument;
      @$dom->loadHTML($response->getContent());
      $xpath = new \DOMXPath($dom);
      $panel = $xpath->query('//*[@id="cleanup-actions-panel"]')->item(0);
      $this->assertSame(1, $xpath->query('.//section[contains(@class,"wb-card")]', $panel)->length);
      $this->assertSame(1, $xpath->query('.//table', $panel)->length);
      $this->assertSame(4, $xpath->query('.//tbody/tr/th[@scope="row"]', $panel)->length);
      $this->assertSame(1, $xpath->query('.//button[@data-wb-target="#cleanup-all-modal"]', $panel)->length);
      $this->assertSame(1, $xpath->query('//*[@id="cleanup-all-modal"]//form[@action="'.route('admin.system.cleanup.run', 'all').'"]')->length);
      $this->assertStringNotContainsString('Time zone', $panel->textContent);
      if ($output = getenv('CMS_CLEANUP_FIXTURE_DIR')) {
        File::ensureDirectoryExists($output);
        file_put_contents($output.'/combined-ready.html', $response->getContent());
      }

      $this->post(route('admin.system.cleanup.run', 'all'))
        ->assertRedirect(route('admin.system.cleanup.index', ['tab' => 'actions']))->assertSessionHasNoErrors()
        ->assertSessionHas('cleanup_result', fn ($result) => $result['count'] === 4 && $result['bytes'] > 0 && $result['failures'] === []);
      $after = $reports->read();
      $this->assertSame('fresh', $after['status']);
      $this->assertFalse($after['invalidated']);
      $this->assertNotSame($before['snapshot_id'], $after['snapshot_id']);
      $this->assertSame(0, $after['backup']->candidateCount());
      foreach (['asset_revisions', 'media_variants', 'temporary_workspaces', 'page_revision_cleanup', 'shared_slot_revision_cleanup'] as $key) {
        $this->assertSame(in_array($key, ['media_variants', 'temporary_workspaces'], true) ? 1 : 0, $after['cleanup'][$key]->candidateCount, $key);
      }
      $this->assertSame(1, SystemBackup::count());
      Storage::disk('backups')->assertExists(SystemBackup::sole()->archive_path);
      Storage::disk('public')->assertExists('media/original.png');
      $this->assertDatabaseCount('wbcms_page_revisions', 3);
      $this->assertDatabaseCount('wbcms_shared_slot_revisions', 3);
      $this->assertCount(20, File::files(storage_path('app/cms/site-assets/1/revisions/css')));
      $this->assertSame(4, JobRun::where('state', 'complete')->whereIn('job_key', ['backups-cleanup', ...array_map(fn ($category) => 'cleanup-'.$category, MaintenanceCleanup::RUNNABLE)])->count());
      $response = $this->get(route('admin.system.cleanup.index', ['tab' => 'actions']))->assertOk()
        ->assertSee(__('webblocks-cms::storage.nothing_to_clean'))
        ->assertSee(__('webblocks-cms::cleanup-actions.completed'));
      @$dom->loadHTML($response->getContent());
      $xpath = new \DOMXPath($dom);
      $this->assertSame(4, $xpath->query('//*[@id="cleanup-actions-panel"]//tbody/tr[td[1][normalize-space(.)="0"] and td[2][normalize-space(.)="0 B"]]')->length);
      $this->assertSame(1, $xpath->query('//*[@id="cleanup-actions-panel"]//button[@disabled]')->length);
      if ($output = getenv('CMS_CLEANUP_FIXTURE_DIR')) {
        File::ensureDirectoryExists($output);
        file_put_contents($output.'/combined-completed.html', $response->getContent());
      }
    } finally {
      File::deleteDirectory($root);
    }
  }

  #[Test]
  public function combined_cleanup_reports_partial_failures_and_displays_actual_remaining_candidates(): void
  {
    $root = sys_get_temp_dir().'/cms-combined-partial-'.bin2hex(random_bytes(6));
    $this->app->useStoragePath($root);
    $lock = Cache::lock('cms:maintenance-cleanup', 86400);
    try {
      $this->seedCleanupCandidate('backups');
      $this->seedCleanupCandidate('asset-revisions');
      $reports = app(SystemMaintenanceReports::class);
      $this->assertTrue($reports->refresh());
      $this->assertTrue($lock->get());
      $this->post(route('admin.system.cleanup.run', 'all'))->assertSessionHasNoErrors()
        ->assertSessionHas('cleanup_result', fn ($result) => $result['count'] === 1 && $result['bytes'] > 0
          && in_array(['category' => 'asset-revisions', 'code' => 'busy'], $result['failures'], true));
      $after = $reports->read();
      $this->assertFalse($after['invalidated']);
      $this->assertSame(0, $after['backup']->candidateCount());
      $this->assertSame(1, $after['cleanup']['asset_revisions']->candidateCount);
      $response = $this->get(route('admin.system.cleanup.index', ['tab' => 'actions']))->assertOk()
        ->assertSee(__('webblocks-cms::cleanup-actions.incomplete'))
        ->assertSee(__('webblocks-cms::cleanup-actions.failure_busy'))
        ->assertSee(__('webblocks-cms::cleanup-actions.remaining_help'))
        ->assertDontSee('Validation error');
      $dom = new \DOMDocument;
      @$dom->loadHTML($response->getContent());
      $xpath = new \DOMXPath($dom);
      $this->assertSame('1', trim($xpath->query('//tr[@data-cleanup-category="asset-revisions"]/td[1]')->item(0)->textContent));
      $this->assertSame('0', trim($xpath->query('//tr[@data-cleanup-category="backups"]/td[1]')->item(0)->textContent));
      $this->assertSame(1, $xpath->query('//*[@id="cleanup-actions-panel"]//button[@data-wb-target="#cleanup-all-modal"]')->length);
    } finally {
      $lock->release();
      File::deleteDirectory($root);
    }
  }

  #[Test]
  public function cleanup_results_name_failed_categories_without_exposing_raw_failure_details(): void
  {
    $this->assertTrue(app(SystemMaintenanceReports::class)->refresh());
    $cleanup = Mockery::mock(MaintenanceCleanup::class);
    $cleanup->shouldReceive('run')->once()->andReturn(new MaintenanceCleanupResult(
      4, 8000000000, 1, 9976947, [
        ['path' => '/private/sensitive-workspace', 'code' => 'delete_failed'],
        ['code' => 'untrusted-failure-detail', 'message' => 'Sensitive exception text'],
      ],
    ));
    $this->app->instance(MaintenanceCleanup::class, $cleanup);

    $this->post(route('admin.system.cleanup.run', 'temporary-workspaces'))->assertSessionHasNoErrors()
      ->assertSessionHas('cleanup_result', ['count' => 1, 'bytes' => 9976947, 'failures' => [
        ['category' => 'temporary-workspaces', 'code' => 'delete_failed'],
        ['category' => 'temporary-workspaces', 'code' => 'failed'],
      ]]);
    $this->get(route('admin.system.cleanup.index', ['tab' => 'actions']))->assertOk()
      ->assertSee(__('webblocks-cms::cleanup-actions.incomplete'))
      ->assertSee(__('webblocks-cms::cleanup-actions.failure_delete_failed'))
      ->assertSee(__('webblocks-cms::cleanup-actions.failure_failed'))
      ->assertSee('Temporary workspaces:')->assertSee('9.5 MB')
      ->assertDontSee('Validation error')->assertDontSee('sensitive-workspace')
      ->assertDontSee('untrusted-failure-detail')->assertDontSee('Sensitive exception text');
  }

  #[Test]
  public function combined_cleanup_never_reuses_old_counts_when_the_report_lease_is_busy(): void
  {
    $this->seedCleanupCandidate('backups');
    $reports = app(SystemMaintenanceReports::class);
    $this->assertTrue($reports->refresh());
    $lock = Cache::lock($reports->cacheKey().':refresh', 900);
    $this->assertTrue($lock->get());
    try {
      $this->post(route('admin.system.cleanup.run', 'all'))->assertSessionHasNoErrors();
      $this->assertSame(1, SystemBackup::count());
      $this->assertTrue($reports->read()['invalidated']);
      $response = $this->get(route('admin.system.cleanup.index', ['tab' => 'actions']))->assertOk();
      $dom = new \DOMDocument;
      @$dom->loadHTML($response->getContent());
      $xpath = new \DOMXPath($dom);
      $this->assertSame(4, $xpath->query('//*[@id="cleanup-actions-panel"]//tbody/tr[td[1][normalize-space(.)="Unavailable"]]')->length);
      $this->assertSame(0, $xpath->query('//*[@id="cleanup-actions-panel"]//button[@data-wb-toggle="modal"]')->length);
      $this->assertSame(1, $xpath->query('//*[@id="cleanup-actions-panel"]//form[@action="'.route('admin.system.health.refresh').'"]')->length);
    } finally {
      $lock->release();
    }
  }

  #[Test]
  public function a_second_combined_request_cannot_run_while_the_combined_lease_is_held(): void
  {
    $this->seedCleanupCandidate('backups');
    $reports = app(SystemMaintenanceReports::class);
    $this->assertTrue($reports->refresh());
    $before = $reports->read();
    $lock = Cache::lock('cms:maintenance-cleanup-all', 86400);
    $this->assertTrue($lock->get());
    try {
      $this->post(route('admin.system.cleanup.run', 'all'))->assertSessionHasNoErrors()
        ->assertSessionHas('cleanup_result', ['count' => 0, 'bytes' => 0, 'failures' => [['category' => 'all', 'code' => 'busy']]]);
      $this->assertSame(2, SystemBackup::count());
      $this->assertEquals($before, $reports->read());
      $this->assertDatabaseCount('wbcms_job_runs', 0);
    } finally {
      $lock->release();
    }
  }

  #[Test]
  public function the_combined_panel_action_requires_system_management_authority(): void
  {
    $this->seedCleanupCandidate('backups');
    $this->actingAs($this->cmsActor(User::forceCreate(['name' => 'Synthetic editor', 'email' => 'editor@example.test', 'password' => 'unused', 'role' => 'editor', 'is_active' => true])));
    $this->post(route('admin.system.cleanup.run', 'all'))->assertForbidden();
    $this->assertSame(2, SystemBackup::count());
    $this->assertDatabaseCount('wbcms_job_runs', 0);
  }

  #[Test]
  #[DataProvider('cleanupCategories')]
  public function each_cleanup_category_remeasures_actual_remaining_candidates_after_the_explicit_post(string $category): void
  {
    $root = sys_get_temp_dir().'/cms-cleanup-report-'.bin2hex(random_bytes(6));
    $this->app->useStoragePath($root);
    try {
      $this->seedCleanupCandidate($category);
      $reports = app(SystemMaintenanceReports::class);
      $this->assertTrue($reports->refresh());
      $key = match ($category) {
        'page-revisions' => 'page_revision_cleanup', 'shared-slot-revisions' => 'shared_slot_revision_cleanup',
        default => str_replace('-', '_', $category),
      };
      $before = $reports->read();
      $candidate = $category === 'backups' ? $before['backup'] : $before['cleanup'][$key];
      $this->assertGreaterThan(0, $category === 'backups' ? $candidate->candidateCount() : $candidate->candidateCount);
      // A cleanup must not start another expensive archive-validation batch.
      $this->app->instance(BackupArchiveValidation::class, Mockery::mock(BackupArchiveValidation::class)->makePartial()->shouldNotReceive('validatePending')->getMock());
      $this->post(route('admin.system.cleanup.run', $category))->assertRedirect(route('admin.system.cleanup.index', ['tab' => 'actions']))->assertSessionHasNoErrors();
      $after = $reports->read();
      $this->assertSame('fresh', $after['status']);
      $this->assertFalse($after['invalidated']);
      $this->assertNotSame($before['snapshot_id'], $after['snapshot_id']);
      $remaining = $category === 'backups' ? $after['backup'] : $after['cleanup'][$key];
      $this->assertSame(0, $category === 'backups' ? $remaining->candidateCount() : $remaining->candidateCount);
      $response = $this->get(route('admin.system.cleanup.index', ['tab' => 'actions']))->assertOk();
      $dom = new \DOMDocument;
      @$dom->loadHTML($response->getContent());
      $xpath = new \DOMXPath($dom);
      if (in_array($category, MaintenanceCleanup::DISPOSABLE, true)) {
        $this->assertSame(0, $xpath->query('//tr[@data-cleanup-category="'.$category.'"]')->length);
      } else {
      $this->assertSame('0', trim($xpath->query('//tr[@data-cleanup-category="'.$category.'"]/td[1]')->item(0)->textContent));
      }
      $this->assertSame(1, $xpath->query('//*[@id="cleanup-actions-panel"]//button[@disabled]')->length);
      $this->assertStringContainsString(__('webblocks-cms::storage.nothing_to_clean'), $xpath->query('//*[@id="cleanup-actions-panel"]')->item(0)->textContent);
      if ($output = getenv('CMS_CLEANUP_FIXTURE_DIR')) {
        File::ensureDirectoryExists($output);
        file_put_contents($output.'/'.$category.'.html', $response->getContent());
      }
    } finally {
      File::deleteDirectory($root);
    }
  }

  #[Test]
  public function completed_cleanup_survives_report_failure_and_all_invalidated_actions_are_withheld(): void
  {
    app(SystemSettings::class)->save([SystemSettings::BACKUP_LIFECYCLE_KEYS['manual_enabled'] => true, SystemSettings::BACKUP_LIFECYCLE_KEYS['keep_latest_manual'] => 1]);
    $old = $this->archive(80);
    $this->archive(1);
    $reports = app(SystemMaintenanceReports::class);
    $reports->refresh();
    $this->app->instance(MaintenanceCleanup::class, Mockery::mock(MaintenanceCleanup::class)->shouldReceive('overview')->once()->andThrow(new RuntimeException('Synthetic measurement failure'))->getMock());
    $this->post(route('admin.system.cleanup.run', 'backups'))->assertSessionHasNoErrors();
    $this->assertDatabaseMissing('wbcms_system_backups', ['id' => $old->id]);
    Storage::disk('backups')->assertMissing($old->archive_path);
    $this->assertTrue($reports->read()['invalidated']);
    $this->forbidExpensiveReads();
    $response = $this->get(route('admin.system.cleanup.index', ['tab' => 'actions']))->assertOk()->assertSee(__('webblocks-cms::maintenance_reports.cleanup_preview_stale'));
    $dom = new \DOMDocument;
    @$dom->loadHTML($response->getContent());
    $xpath = new \DOMXPath($dom);
    $this->assertSame(0, $xpath->query('//*[@id="cleanup-actions-panel"]//button[@data-wb-toggle="modal"]')->length);
    $this->assertStringNotContainsString('Current cleanup preview', $xpath->query('//*[@id="cleanup-actions-panel"]')->item(0)->textContent);
    if ($output = getenv('CMS_CLEANUP_FIXTURE_DIR')) {
      File::ensureDirectoryExists($output);
      file_put_contents($output.'/invalidated.html', $response->getContent());
    }
    $backups = $this->get(route('admin.system.backups.index'))->assertOk()->assertSee(__('webblocks-cms::maintenance_reports.cleanup_preview_stale'));
    @$dom->loadHTML($backups->getContent());
    $button = (new \DOMXPath($dom))->query('//button[@data-wb-target="#backups-cleanup-run-modal"]')->item(0);
    $this->assertNotNull($button);
    $this->assertTrue($button->hasAttribute('disabled'));
  }

  #[Test]
  public function interrupted_report_releases_only_its_owned_leases_and_allows_a_new_explicit_request(): void
  {
    $reports = app(SystemMaintenanceReports::class);
    $reports->refresh();
    $previous = $reports->read();
    $this->app->instance(MaintenanceCleanup::class, Mockery::mock(MaintenanceCleanup::class)->shouldReceive('overview')->once()->andReturnUsing(function (): array {
      ReportRefreshRecovery::interrupt();
      throw new RuntimeException('Synthetic interrupted request');
    })->getMock());
    $this->post(route('admin.system.health.refresh'))->assertSessionHasErrors('health');
    $run = JobRun::where('job_key', 'reports')->sole();
    $this->assertSame('failed', $run->state);
    $this->assertNull($run->active_key);
    $this->assertNull($run->lease_token);
    $this->assertEquals($previous, $reports->read());
    $lock = Cache::lock($reports->cacheKey().':refresh', 900);
    $this->assertTrue($lock->get());
    $lock->release();
    $this->app->forgetInstance(MaintenanceCleanup::class);
    $this->post(route('admin.system.health.refresh'))->assertSessionHasNoErrors()->assertSessionHas('status', __('webblocks-cms::maintenance_reports.refresh_completed'));
    $this->assertSame(2, JobRun::where('job_key', 'reports')->count());
  }

  #[Test]
  public function an_unexpired_report_lease_is_not_stolen_and_an_expired_one_can_be_retried(): void
  {
    $runner = app(JobRunner::class);
    $run = $runner->request('reports');
    $run->update(['state' => 'running', 'lease_token' => 'other-owner', 'lease_until' => now()->addMinutes(15)]);
    $this->post(route('admin.system.health.refresh'))->assertSessionHas('maintenance_refresh_pending', true);
    $this->assertSame('other-owner', $run->fresh()->lease_token);
    $this->assertSame('running', $run->fresh()->state);
    $this->get(route('admin.system.health.index'))->assertSee(__('webblocks-cms::maintenance_reports.refresh_pending'))->assertDontSee('Another report refresh is already in progress.');
    $this->travel(901)->seconds();
    $this->post(route('admin.system.health.refresh'))->assertSessionHas('status', __('webblocks-cms::maintenance_reports.refresh_completed'));
    $this->assertSame('complete', $run->fresh()->state);
    $this->assertNull($run->fresh()->lease_token);
    $this->travelBack();
  }

  #[Test]
  public function shutdown_recovery_never_releases_a_replacement_owners_job_or_cache_lock(): void
  {
    $runner = app(JobRunner::class);
    $run = $runner->request('reports');
    $replacement = null;
    $finished = $runner->advance($run, step: function ($owned) use (&$replacement): array {
      $reports = app(SystemMaintenanceReports::class);
      $lock = Cache::lock($reports->cacheKey().':refresh', 900);
      $this->assertTrue($lock->get());
      ReportRefreshRecovery::watch(fn () => $lock->release());
      $lock->release();
      $replacement = Cache::lock($reports->cacheKey().':refresh', 900);
      $this->assertTrue($replacement->get());
      $owned->update(['lease_token' => 'replacement-owner']);
      ReportRefreshRecovery::interrupt();

      return ['state' => 'complete'];
    });
    try {
      $this->assertSame('running', $finished->state);
      $this->assertSame('replacement-owner', $finished->lease_token);
      $this->assertFalse(Cache::lock(app(SystemMaintenanceReports::class)->cacheKey().':refresh', 900)->get());
    } finally {
      $replacement?->release();
    }
  }
}
