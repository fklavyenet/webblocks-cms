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
  public function reading_historical_disagreements_preserves_values_and_keeps_effective_automation_off(): void
  {
    $settings = app(SystemSettings::class);
    $setting = SystemSettings::CLEANUP_AUTOMATIC_KEYS['asset-revisions'];
    $settings->save([$setting => true]);
    DB::table('wbcms_job_settings')->updateOrInsert(['job_key' => 'cleanup-asset-revisions'], ['automatic' => false]);
    $registry = app(JobRegistry::class);
    $this->assertFalse($registry->automatic($registry->get('cleanup-asset-revisions')));
    $this->assertTrue($settings->automaticMaintenanceSettings()['asset-revisions']);
    $settings->save([$setting => false]);
    DB::table('wbcms_job_settings')->where('job_key', 'cleanup-asset-revisions')->update(['automatic' => true]);
    $this->assertFalse($registry->automatic($registry->get('cleanup-asset-revisions')));
    $this->assertSame('policy_disabled', app(JobAutomation::class)->status()['jobs']['cleanup-asset-revisions']['status']);
    $this->assertTrue((bool) DB::table('wbcms_job_settings')->where('job_key', 'cleanup-asset-revisions')->value('automatic'));
  }

  #[Test]
  public function both_explicit_setting_paths_update_one_effective_preference_and_preserve_unmentioned_policy(): void
  {
    $action = app(UpdateAutomationSettings::class);
    $settings = app(SystemSettings::class);
    $settings->save([SystemSettings::CLEANUP_PAGE_REVISION_DAYS => 365]);
    $action->job('cleanup-page-revisions', true);
    $this->assertTrue($settings->automaticMaintenanceSettings()['page-revisions']);
    $this->assertTrue(app(JobRegistry::class)->automatic(app(JobRegistry::class)->get('cleanup-page-revisions')));
    $action->maintenance([SystemSettings::CLEANUP_AUTOMATIC_KEYS['page-revisions'] => false]);
    $this->assertFalse(app(JobRegistry::class)->automatic(app(JobRegistry::class)->get('cleanup-page-revisions')));
    $this->assertDatabaseHas('wbcms_job_settings', ['job_key' => 'cleanup-page-revisions', 'automatic' => false]);
    $this->assertSame(365, $settings->maintenanceCleanupSettings()['page_revision_days']);
    $action->maintenance([SystemSettings::CLEANUP_PAGE_REVISION_DAYS => 366]);
    $this->assertFalse($settings->automaticMaintenanceSettings()['page-revisions']);
  }

  #[Test]
  public function fresh_manual_backup_policy_is_not_implicitly_enabled_until_explicitly_requested(): void
  {
    $registry = app(JobRegistry::class);
    $this->assertTrue(app(SystemSettings::class)->backupCleanupEnabled());
    $this->assertFalse($registry->automatic($registry->get('backups-cleanup')));
    app(UpdateAutomationSettings::class)->job('backups-cleanup', true);
    $this->assertTrue($registry->automatic($registry->get('backups-cleanup')));
    app(UpdateAutomationSettings::class)->job('backups-cleanup', false);
    $this->assertFalse(app(SystemSettings::class)->backupCleanupEnabled());
  }

  #[Test]
  public function health_includes_enabled_nonnotification_server_jobs_without_exposing_hosting_commands(): void
  {
    Site::create(['name' => 'Synthetic studio', 'handle' => 'studio']);
    app(UpdateAutomationSettings::class)->job('cleanup-asset-revisions', true);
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
    $run = JobRun::where('job_key', 'cleanup-asset-revisions')->sole();
    $this->assertSame('policy_disabled', $run->reason);
    $this->assertSame('Skipped', JobProgress::stateLabel($run, 'en'));
    $this->app->instance(SystemMaintenanceReports::class, Mockery::mock(SystemMaintenanceReports::class)->shouldReceive('refresh')->once()->andReturn(false)->getMock());
    $this->assertSame(0, Artisan::call('system:reports:refresh'));
    $run = JobRun::where('job_key', 'reports')->sole();
    $this->assertSame('busy', $run->reason);
    $this->assertSame('Not started', JobProgress::stateLabel($run, 'en'));
  }

  #[Test]
  public function scheduled_cli_respects_the_effective_gate_and_busy_cleanup_does_not_claim_a_failed_automatic_job(): void
  {
    app(SystemSettings::class)->save([SystemSettings::CLEANUP_AUTOMATIC_KEYS['asset-revisions'] => true]);
    DB::table('wbcms_job_settings')->insert(['job_key' => 'cleanup-asset-revisions', 'automatic' => false]);
    $this->assertSame(0, Artisan::call('system:cleanup', ['category' => 'asset-revisions', '--scheduled' => true]));
    $this->assertSame('policy_disabled', JobRun::where('job_key', 'cleanup-asset-revisions')->latest('id')->first()->reason);
    app(UpdateAutomationSettings::class)->job('cleanup-asset-revisions', true);
    $this->app->instance(MaintenanceCleanup::class, Mockery::mock(MaintenanceCleanup::class)->shouldReceive('run')->once()->andReturn(new MaintenanceCleanupResult(0, 0, failures: [['code' => 'busy']]))->getMock());
    $this->assertSame(1, Artisan::call('system:cleanup', ['category' => 'asset-revisions', '--scheduled' => true]));
    $this->assertSame('busy', JobRun::where('job_key', 'cleanup-asset-revisions')->latest('id')->first()->reason);
    $this->assertSame('unverified', app(JobAutomation::class)->status()['jobs']['cleanup-asset-revisions']['status']);
  }

  #[Test]
  public function authorized_domain_cleanup_is_in_history_without_making_the_job_web_step_capable(): void
  {
    $this->app->instance(MaintenanceCleanup::class, Mockery::mock(MaintenanceCleanup::class)->shouldReceive('run')->once()->with('asset-revisions', 'manual', true)->andReturn(new MaintenanceCleanupResult(0, 0))->getMock());
    $result = app(RunMaintenanceCleanup::class)->execute('asset-revisions', source: 'api');
    $this->assertSame(0, $result->deletedCount);
    $this->assertDatabaseHas('wbcms_job_runs', ['job_key' => 'cleanup-asset-revisions', 'source' => 'api', 'reason' => 'nothing_to_do']);
    $this->assertFalse(app(JobRegistry::class)->get('cleanup-asset-revisions')->web);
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
