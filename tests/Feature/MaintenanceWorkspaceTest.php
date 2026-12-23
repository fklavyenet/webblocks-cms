<?php

namespace WebBlocks\Cms\Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use WebBlocks\Cms\Actions\Jobs\RefreshMaintenanceReports;
use WebBlocks\Cms\Actions\Jobs\RunMaintenanceCleanup;
use WebBlocks\Cms\Actions\Jobs\UpdateAutomationSettings;
use WebBlocks\Cms\Http\Middleware\RedirectIfNotInstalled;
use WebBlocks\Cms\Models\JobRun;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Queries\SystemHealthQuery;
use WebBlocks\Cms\Support\Jobs\JobAutomation;
use WebBlocks\Cms\Support\Jobs\JobDefinition;
use WebBlocks\Cms\Support\Jobs\JobProgress;
use WebBlocks\Cms\Support\Jobs\JobRegistry;
use WebBlocks\Cms\Support\Jobs\JobRunner;
use WebBlocks\Cms\Support\SiteNotifications\SchedulerHealth;
use WebBlocks\Cms\Support\System\CountRetentionSettings;
use WebBlocks\Cms\Support\System\MaintenanceCleanup;
use WebBlocks\Cms\Support\System\MaintenanceCleanupResult;
use WebBlocks\Cms\Support\System\SystemMaintenanceReports;
use WebBlocks\Cms\Support\System\SystemSettings;
use WebBlocks\Cms\Tests\Support\MaintenanceTestUser;
use WebBlocks\Cms\Tests\TestCase;

class MaintenanceWorkspaceTest extends TestCase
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
    if (! class_exists(User::class)) {
      class_alias(MaintenanceTestUser::class, User::class);
    }
    parent::setUp();
    $this->withoutMiddleware(RedirectIfNotInstalled::class);
    Storage::fake('backups');
    Storage::fake('public');
  }

  private function actor(string $role = 'super_admin'): void
  {
    $this->actingAs($this->cmsActor(User::forceCreate(['name' => 'Synthetic operator', 'email' => 'maintenance@example.test', 'password' => 'unused', 'role' => $role, 'is_active' => true])));
  }

  #[Test]
  public function reading_historical_preferences_does_not_restore_retired_retention_jobs(): void
  {
    $settings = app(SystemSettings::class);
    $setting = SystemSettings::CLEANUP_AUTOMATIC_KEYS['asset-revisions'];
    $settings->save([$setting => true]);
    DB::table('wbcms_job_settings')->updateOrInsert(['job_key' => 'cleanup-asset-revisions'], ['automatic' => true]);
    $this->assertFalse($settings->automaticMaintenanceSettings()['asset-revisions']);
    $this->assertNull(app(JobRegistry::class)->get('cleanup-asset-revisions'));
    $this->assertArrayNotHasKey('cleanup-asset-revisions', app(JobAutomation::class)->status()['jobs']);
    $this->assertTrue((bool) DB::table('wbcms_job_settings')->where('job_key', 'cleanup-asset-revisions')->value('automatic'));
  }

  #[Test]
  public function legacy_automation_writes_do_not_reenable_revision_scheduling(): void
  {
    $action = app(UpdateAutomationSettings::class);
    $action->job('cleanup-page-revisions', true);
    $action->maintenance([SystemSettings::CLEANUP_AUTOMATIC_KEYS['page-revisions'] => true]);
    $this->assertFalse(app(SystemSettings::class)->automaticMaintenanceSettings()['page-revisions']);
    $this->assertNull(app(JobRegistry::class)->get('cleanup-page-revisions'));
    $this->assertSame(3, app(CountRetentionSettings::class)->revisions());
  }

  #[Test]
  public function backup_retention_is_on_creation_and_cannot_be_enabled_as_a_scheduled_job(): void
  {
    $registry = app(JobRegistry::class);
    $this->assertFalse(app(SystemSettings::class)->backupCleanupEnabled());
    app(UpdateAutomationSettings::class)->job('backups-cleanup', true);
    $this->assertNull($registry->get('backups-cleanup'));
    $this->assertSame('creation', app(SystemSettings::class)->backupCleanupSettings()['trigger']);
  }

  #[Test]
  public function health_includes_enabled_nonnotification_server_jobs_without_exposing_hosting_commands(): void
  {
    Site::create(['name' => 'Synthetic studio', 'handle' => 'studio']);
    $this->app->instance(JobRegistry::class, new class extends JobRegistry
    {
      public function all(): array
      {
        return ['cli-test' => new JobDefinition('cli-test', 'CLI test', fn () => ['state' => 'complete'], '* * * * *', automatic: true)];
      }
    });
    $report = app(SystemHealthQuery::class)->report();
    $this->assertSame('unknown', $report['categories']['scheduling']['status']);
    $this->assertTrue($report['automation']['server_required']);
    $this->assertArrayNotHasKey('instructions', $report['automation']);
    $this->assertSame('admin.jobs.index', $report['categories']['scheduling']['lead']['route']);
  }

  #[Test]
  public function independent_http_probes_verify_web_jobs_but_not_cli_only_jobs_or_legacy_heartbeat(): void
  {
    $this->travelTo(now()->startOfMinute());
    $this->app->instance(JobRegistry::class, new class extends JobRegistry
    {
      public function all(): array
      {
        return [
          'probe' => new JobDefinition('probe', 'test', fn () => ['state' => 'complete'], '* * * * *', web: true, automatic: true),
          'web-test' => new JobDefinition('web-test', 'test', fn () => ['state' => 'complete'], '* * * * *', web: true, automatic: true),
          'cli-test' => new JobDefinition('cli-test', 'test', fn () => ['state' => 'complete'], '* * * * *', automatic: true),
        ];
      }
    });
    DB::table('wbcms_job_automation')->where('id', 1)->update(['http_enabled' => true]);
    app(JobRunner::class)->tick('http');
    $this->travel(1)->minutes();
    app(JobRunner::class)->tick('http');
    $status = app(JobAutomation::class)->status();
    $this->assertSame('verified', $status['jobs']['web-test']['status']);
    $this->assertSame('unverified', $status['jobs']['cli-test']['status']);
    $this->assertSame('unverified', app(SchedulerHealth::class)->snapshot()['scheduler_status']);
    $this->travel(6)->minutes();
    $this->assertSame('delayed', app(JobAutomation::class)->status()['jobs']['web-test']['status']);
  }

  #[Test]
  public function skipped_and_busy_commands_preserve_cli_compatibility_and_show_truthful_results(): void
  {
    $this->assertSame(0, Artisan::call('system:cleanup', ['category' => 'asset-revisions', '--scheduled' => true]));
    $this->assertSame(0, JobRun::where('job_key', 'cleanup-asset-revisions')->count());
    $this->app->instance(SystemMaintenanceReports::class, Mockery::mock(SystemMaintenanceReports::class)->shouldReceive('refresh')->once()->andReturn(false)->getMock());
    $this->assertSame(0, Artisan::call('system:reports:refresh'));
    $run = JobRun::where('job_key', 'reports')->sole();
    $this->assertSame('busy', $run->reason);
    $this->assertSame('Not started', JobProgress::stateLabel($run, 'en'));
  }

  #[Test]
  public function retired_scheduled_commands_ignore_historical_enablement_without_deleting(): void
  {
    app(SystemSettings::class)->save([SystemSettings::CLEANUP_AUTOMATIC_KEYS['asset-revisions'] => true]);
    DB::table('wbcms_job_settings')->insert(['job_key' => 'cleanup-asset-revisions', 'automatic' => true]);
    $this->app->instance(MaintenanceCleanup::class, Mockery::mock(MaintenanceCleanup::class)->shouldNotReceive('run')->getMock());
    $this->assertSame(0, Artisan::call('system:cleanup', ['category' => 'asset-revisions', '--scheduled' => true]));
    $this->assertSame(0, Artisan::call('system:backups:cleanup', ['--scheduled' => true, '--force' => true]));
    $this->assertDatabaseCount('wbcms_job_runs', 0);
  }

  #[Test]
  public function legacy_manual_cleanup_remains_callable_without_registering_a_scheduled_job(): void
  {
    $this->app->instance(MaintenanceCleanup::class, Mockery::mock(MaintenanceCleanup::class)->shouldReceive('run')->once()->with('asset-revisions', 'manual', true)->andReturn(new MaintenanceCleanupResult(0, 0))->getMock());
    $result = app(RunMaintenanceCleanup::class)->execute('asset-revisions', source: 'api');
    $this->assertSame(0, $result->deletedCount);
    $this->assertDatabaseCount('wbcms_job_runs', 0);
    $this->assertNull(app(JobRegistry::class)->get('cleanup-asset-revisions'));
  }

  #[Test]
  public function explicit_report_refresh_is_in_history_and_diagnostics_do_not_start_it(): void
  {
    $this->actor();
    $this->app->instance(SystemMaintenanceReports::class, Mockery::mock(SystemMaintenanceReports::class)->makePartial()->shouldNotReceive('refresh')->getMock());
    $this->post(route('admin.system.health.refresh'), ['scope' => 'checks'])->assertRedirect()->assertSessionHas('status', __('webblocks-cms::maintenance_workspace.checks_completed'));
    $this->assertSame(0, JobRun::where('job_key', 'reports')->count());
    $this->app->instance(SystemMaintenanceReports::class, Mockery::mock(SystemMaintenanceReports::class)->shouldReceive('refresh')->once()->andReturn(true)->getMock());
    $this->assertTrue(app(RefreshMaintenanceReports::class)->execute(auth()->id()));
    $this->assertDatabaseHas('wbcms_job_runs', ['job_key' => 'reports', 'source' => 'panel', 'processed' => 1, 'state' => 'complete']);
  }

  #[Test]
  public function legacy_setup_redirects_to_the_same_workspace_and_all_languages_render_native_connection_controls(): void
  {
    $this->actor();
    $this->get(route('admin.system.scheduler.index'))->assertRedirect(route('admin.jobs.index', ['tab' => 'automation']));
    $this->get(route('admin.jobs.index'))->assertOk()->assertSee('href="'.route('admin.jobs.index', ['tab' => 'automation']).'" data-wb-action-link', false);
    foreach (['en', 'tr', 'de', 'fr', 'es', 'it'] as $locale) {
      app()->setLocale($locale);
      $response = $this->get(route('admin.jobs.index', ['tab' => 'automation']))->assertOk();
      $response->assertSee(__('webblocks-cms::jobs.title'))->assertSee('data-wb-copy', false)->assertDontSee('maintenance_workspace.');
      $dom = new \DOMDocument;
      @$dom->loadHTML($response->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
      $xpath = new \DOMXPath($dom);
      $this->assertSame(0, $xpath->query('//*[contains(concat(" ",normalize-space(@class)," ")," wb-tabs ")]//*[contains(concat(" ",normalize-space(@class)," ")," wb-tabs ")]')->length);
      $this->assertSame(0, $xpath->query('//fieldset|//legend')->length);
    }
    $this->actor('editor');
    $this->get(route('admin.system.scheduler.index'))->assertForbidden();
  }
}
