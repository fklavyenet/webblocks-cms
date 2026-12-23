<?php

namespace WebBlocks\Cms\Tests\Feature;

use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Input\StringInput;
use Symfony\Component\Console\Output\BufferedOutput;
use WebBlocks\Cms\Actions\Jobs\TransitionJobRun;
use WebBlocks\Cms\Actions\Seo\ManageSeoAudit;
use WebBlocks\Cms\Http\Middleware\RedirectIfNotInstalled;
use WebBlocks\Cms\Models\JobRun;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\SeoAudit;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Support\Jobs\JobAutomation;
use WebBlocks\Cms\Support\Jobs\JobDefinition;
use WebBlocks\Cms\Support\Jobs\JobRegistry;
use WebBlocks\Cms\Support\Jobs\JobRunner;
use WebBlocks\Cms\Support\Jobs\JobSchema;
use WebBlocks\Cms\Support\SiteNotifications\SchedulerHealth;
use WebBlocks\Cms\Tests\Support\MaintenanceTestUser;
use WebBlocks\Cms\Tests\TestCase;

class JobExecutionTest extends TestCase
{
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
    if (! class_exists(User::class)) {
      class_alias(MaintenanceTestUser::class, User::class);
    }
    parent::setUp();
    $this->withoutMiddleware(RedirectIfNotInstalled::class);
  }

  private function actor(string $role = 'super_admin', array $sites = []): User
  {
    $actor = User::forceCreate(['name' => 'Synthetic operator', 'email' => uniqid().'@example.test', 'password' => 'unused', 'role' => $role, 'is_active' => true]);
    $this->cmsActor($actor, $sites);
    $this->actingAs($actor);

    return $actor;
  }

  private function site(): Site
  {
    $locale = Locale::firstOrCreate(['code' => 'en'], ['name' => 'English', 'is_default' => true, 'is_enabled' => true]);
    $site = Site::create(['name' => 'Synthetic studio', 'handle' => uniqid('studio'), 'domain' => uniqid().'.example.test']);
    $site->locales()->sync([$locale->id => ['is_enabled' => true]]);

    return $site;
  }

  private function registry(array $jobs): void
  {
    $this->app->instance(JobRegistry::class, new class($jobs) extends JobRegistry
    {
      public function __construct(private array $jobs) {}

      public function all(): array
      {
        return collect($this->jobs)->keyBy('key')->all();
      }
    });
  }

  #[Test]
  public function jobs_panel_names_only_unfinished_runs_and_history_keeps_completed_runs(): void
  {
    $this->actor();
    $headings = function ($response, string $panel): array {
      $dom = new \DOMDocument;
      @$dom->loadHTML($response->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

      return array_map(fn ($node) => trim($node->textContent), iterator_to_array((new \DOMXPath($dom))->query('//section[@id="'.$panel.'"]//h2')));
    };
    $this->assertSame(['Jobs'], $headings($this->get('/webadmin/jobs')->assertOk(), 'jobs-jobs'));
    $this->post('/webadmin/jobs', ['job_key' => 'probe'])->assertRedirect();
    $run = JobRun::latest('id')->firstOrFail();
    $this->assertSame(['Active runs', 'Jobs'], $headings($this->get('/webadmin/jobs')->assertOk(), 'jobs-jobs'));
    $run->update(['state' => 'complete']);
    $response = $this->get('/webadmin/jobs?tab=history')->assertOk()->assertSee('#'.$run->id);
    $this->assertSame(['Jobs'], $headings($response, 'jobs-jobs'));
    $this->assertSame(['Run history'], $headings($response, 'jobs-history'));
  }

  #[Test]
  public function site_jobs_hide_system_automation_metadata_without_expanding_permissions(): void
  {
    $site = $this->site();
    $this->actor('editor', [$site->id]);
    $response = $this->get('/webadmin/jobs')->assertOk()->assertSee('SEO audits')->assertDontSee('Next scheduled check')->assertDontSee('id="jobs-automation"', false)
      ->assertDontSee('Run registered tasks, review progress and connect automatic execution.');
    $dom = new \DOMDocument;
    @$dom->loadHTML($response->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    $this->assertSame(3, (new \DOMXPath($dom))->query('//section[@id="jobs-jobs"]//thead/tr/th')->length);
    $this->post('/webadmin/jobs', ['job_key' => 'probe'])->assertForbidden();
    $this->get('/webadmin/system/updates')->assertForbidden();
  }

  #[Test]
  public function history_filters_run_before_pagination_and_preserve_inclusive_dates_and_links(): void
  {
    $this->actor();
    $record = ['job_key' => 'editor-recovery', 'source' => 'cli', 'state' => 'failed', 'created_at' => '2026-12-19 23:59:59'];
    for ($i = 0; $i < 23; $i++) {
      JobRun::create($record);
    }
    JobRun::create([...$record, 'created_at' => '2026-12-18 23:59:59']);
    JobRun::create([...$record, 'created_at' => '2026-12-20 00:00:00']);
    JobRun::create([...$record, 'state' => 'complete']);
    JobRun::create([...$record, 'job_key' => 'visitors-cleanup']);
    $url = '/webadmin/jobs?tab=history&job=editor-recovery&state=failed&from=2026-12-19&to=2026-12-19';
    $response = $this->get($url)->assertOk();
    $runs = $response->viewData('runs');
    $this->assertSame(23, $runs->total());
    $this->assertSame(20, $runs->count());
    $this->assertSame(23, $runs->first()->id);
    parse_str(parse_url($runs->nextPageUrl(), PHP_URL_QUERY), $next);
    $this->assertSame(['tab' => 'history', 'job' => 'editor-recovery', 'state' => 'failed', 'from' => '2026-12-19', 'to' => '2026-12-19', 'page' => '2'], $next);
    $this->assertSame(3, $this->get($runs->nextPageUrl())->assertOk()->viewData('runs')->count());
    $this->get('/webadmin/jobs?tab=history&to=2026-12-19')->assertOk();
    $this->get('/webadmin/jobs?tab=history&job=missing')->assertOk()->assertSee('No runs match these filters.');
    $this->assertDatabaseCount('wbcms_job_runs', 27);
    $this->assertDatabaseCount('wbcms_job_attempts', 0);
    $this->assertDatabaseCount('wbcms_job_ticks', 0);
  }

  #[Test]
  public function history_rejects_invalid_filters_without_executing_work(): void
  {
    $this->actor();
    foreach (['state=unknown', 'from=2026-02-30', 'from=2026-12-20&to=2026-12-19', 'job[]=seo'] as $query) {
      $this->getJson('/webadmin/jobs?tab=history&'.$query)->assertUnprocessable();
    }
    $this->assertDatabaseCount('wbcms_job_runs', 0);
  }

  #[Test]
  public function history_filters_and_latest_results_keep_site_authorization_and_unfiltered_active_work(): void
  {
    $site = $this->site();
    $other = $this->site();
    $other->update(['name' => 'Private studio']);
    $this->actor('editor', [$site->id]);
    $visible = JobRun::create(['job_key' => 'seo', 'site_id' => $site->id, 'source' => 'panel', 'state' => 'complete']);
    $active = JobRun::create(['job_key' => 'seo', 'site_id' => $site->id, 'source' => 'panel', 'state' => 'paused']);
    JobRun::create(['job_key' => 'seo', 'site_id' => $other->id, 'source' => 'panel', 'state' => 'failed']);
    JobRun::create(['job_key' => 'private-plugin:job', 'source' => 'cli', 'state' => 'failed']);
    $response = $this->get('/webadmin/jobs?tab=history&state=complete')->assertOk()->assertDontSee('private-plugin:job')->assertDontSee('Private studio');
    $this->assertSame([$visible->id], $response->viewData('runs')->pluck('id')->all());
    $this->assertSame($active->id, $response->viewData('latestRuns')->get('seo')->id);
    $this->assertSame([$active->id], $response->viewData('activeRuns')->pluck('id')->all());
    $this->assertSame(['seo'], $response->viewData('historyJobs'));
    $this->assertSame(0, $this->get('/webadmin/jobs?tab=history&job=private-plugin:job')->assertOk()->viewData('runs')->total());
  }

  #[Test]
  public function compact_jobs_keep_connection_requirements_outcomes_and_details_without_timezone_rows(): void
  {
    $this->actor();
    $this->registry([
      new JobDefinition('probe', 'webblocks-cms::jobs.probe', fn () => [], web: true),
      new JobDefinition('web-task', 'Web task', fn () => [], '* * * * *', web: true, automatic: true),
      new JobDefinition('server-task', 'Server task', fn () => [], '* * * * *', automatic: true),
    ]);
    DB::table('wbcms_job_automation')->where('id', 1)->update(['http_enabled' => true]);
    foreach ([1, 2] as $minutes) {
      DB::table('wbcms_job_ticks')->insert(['source' => 'http', 'minute' => now()->subMinutes($minutes), 'completed_at' => now()->subMinutes($minutes), 'probe_completed' => true]);
    }
    $run = JobRun::create(['job_key' => 'server-task', 'source' => 'cli', 'state' => 'complete', 'reason' => 'nothing_to_do', 'total' => 0]);
    $response = $this->get('/webadmin/jobs')->assertOk()->assertDontSee('Time zone:')->assertSee('Nothing to clean');
    $dom = new \DOMDocument;
    @$dom->loadHTML($response->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new \DOMXPath($dom);
    $rows = $xpath->query('//section[@id="jobs-jobs"]//table/tbody/tr');
    $this->assertCount(2, $rows);
    $this->assertStringContainsString('Enabled', $rows->item(0)->textContent);
    $this->assertStringContainsString('Connection required', $rows->item(1)->textContent);
    $this->assertStringNotContainsString('0 / 0', $rows->item(1)->textContent);
    $this->assertSame(0, $xpath->query('//section[@id="jobs-history"]//thead//th[contains(., "Execution source")]')->length);
    $this->assertSame(1, $xpath->query('//dialog[@id="job-run-history-'.$run->id.'"]')->length);
    $this->assertDatabaseCount('wbcms_job_runs', 1);
  }

  #[Test]
  public function seo_completes_from_explicit_panel_steps_without_cron_or_get_side_effects(): void
  {
    $site = $this->site();
    Page::create(['site_id' => $site->id, 'title' => 'Synthetic', 'slug' => 'sample', 'status' => 'published']);
    $this->actor('editor', [$site->id]);
    $this->post('/webadmin/sites/'.$site->id.'/seo-audits')->assertSessionHas('seo_manual_run');
    $audit = SeoAudit::latest('id')->firstOrFail();
    $beforeRead = JobRun::count();
    $this->get('/webadmin/sites/'.$site->id.'/seo')->assertOk()->assertSee('Run in this screen')->assertDontSee('<dl', false);
    $this->assertDatabaseCount('wbcms_job_runs', $beforeRead);
    $this->assertSame(0, JobRun::where('job_key', 'seo')->count());
    $this->assertDatabaseCount('wbcms_seo_audit_pages', 0);
    $url = '/webadmin/sites/'.$site->id.'/seo-audits/'.$audit->id.'/work';
    for ($i = 0; $i < 20 && in_array($audit->fresh()->state, ['queued', 'running'], true); $i++) {
      $this->postJson($url)->assertOk();
    }
    $this->assertContains($audit->fresh()->state, ['complete', 'partial']);
    $this->assertGreaterThan(0, DB::table('wbcms_seo_audit_findings')->count());
    $this->assertSame(1, JobRun::where('job_key', 'seo')->count());
    $this->assertDatabaseCount('wbcms_job_ticks', 0);
    $this->assertNull(app(SchedulerHealth::class)->snapshot()['last_seen_at']);
    $this->assertFalse(app(JobAutomation::class)->status()['sources']['cli']['verified']);
  }

  #[Test]
  public function site_users_cannot_execute_other_sites_or_system_jobs_and_automation_requires_confirmation(): void
  {
    $site = $this->site();
    $other = $this->site();
    $this->actor('editor', [$site->id]);
    $run = app(JobRunner::class)->request('seo', $other->id, app(ManageSeoAudit::class)->start($other)->id);
    $this->postJson('/webadmin/jobs/'.$run->id.'/step')->assertForbidden();
    $this->postJson('/webadmin/jobs', ['job_key' => 'probe'])->assertForbidden();
    $this->postJson('/webadmin/jobs/automation/rotate', ['confirmed' => 1])->assertForbidden();
    $this->get('/webadmin/jobs')->assertOk()->assertDontSee('Hosting setup commands');
    $this->actor();
    $this->postJson('/webadmin/jobs/automation/rotate')->assertStatus(422);
    $this->postJson('/webadmin/jobs', ['job_key' => 'not-registered'])->assertStatus(422);
    $this->postJson('/webadmin/jobs', ['job_key' => 'notifications'])->assertStatus(422);
    $this->post('/webadmin/jobs', ['job_key' => 'probe'])->assertRedirect();
    $this->get('/webadmin/jobs?tab=automation')->assertOk()->assertSee('Jobs and automation')->assertSee('jobs-automation', false);
  }

  #[Test]
  public function automatic_ticks_do_not_take_over_manual_runs_and_changed_policy_pauses_before_work(): void
  {
    $calls = 0;
    $policy = 'first';
    // Capture mutable policy by reference to model an operator changing saved settings.
    $this->registry([new JobDefinition('guarded', 'test', function () use (&$calls) {
      $calls++;

      return ['state' => 'running', 'processed' => $calls];
    }, '* * * * *', web: true, automatic: false, guard: function () use (&$policy) {
    return hash('sha256', $policy);
    })]);
    $runner = app(JobRunner::class);
    $run = $runner->request('guarded');
    $runner->tick('cli');
    $this->assertSame(0, $calls);
    $this->assertSame('running', $runner->advance($run)->state);
    $policy = 'second';
    $this->assertSame('paused', $runner->advance($run)->state);
    $this->assertSame('policy_changed', $run->reason);
    $this->assertSame(1, $calls);
    $this->assertDatabaseCount('wbcms_job_attempts', 1);
  }

  #[Test]
  public function manual_installations_have_no_implicit_domain_automation_or_web_cron_installer(): void
  {
    $this->site();
    $registry = app(JobRegistry::class);
    foreach ($registry->all() as $job) {
      if ($job->key !== 'probe' && ! $job->system) {
      $this->assertFalse($registry->automatic($job), $job->key);
      }
    }
    $this->assertFalse(app(JobAutomation::class)->status()['has_automatic']);
    $this->actor();
    $this->get('/webadmin/jobs')->assertOk()->assertSee('Manual operation is available without cron or a queue worker.');
    $this->post('/webadmin/jobs/automation/install', ['confirmed' => 1])->assertNotFound();
    $this->post('/webadmin/jobs', ['job_key' => 'reports'])->assertSessionHasErrors('job_key');
    $this->assertDatabaseCount('wbcms_job_runs', 0);
    $this->post('/webadmin/jobs', ['job_key' => 'editor-recovery', 'confirmed' => 1])->assertSessionHas('job_manual_run');
    $this->get('/webadmin/jobs')->assertOk()->assertSee('data-autostart="true"', false);
    $this->get('/webadmin/jobs')->assertOk()->assertDontSee('data-autostart="true"', false);
    DB::table('wbcms_job_settings')->insert(['job_key' => 'seo', 'automatic' => true]);
    $this->assertTrue($registry->automatic($registry->get('seo')));
  }

  #[Test]
  public function disposable_system_jobs_have_read_only_history_and_no_operator_switches(): void
  {
    $this->actor();
    $response = $this->get('/webadmin/jobs')->assertOk();
    $definitions = $response->viewData('definitions');
    foreach (['cleanup-media-variants', 'cleanup-temporary-workspaces'] as $key) {
      $this->assertArrayNotHasKey($key, $definitions);
      $this->post('/webadmin/jobs/automation/schedule', ['job_key' => $key, 'automatic' => false, 'confirmed' => true])->assertUnprocessable();
      $this->post('/webadmin/jobs', ['job_key' => $key, 'confirmed' => true])->assertUnprocessable();
      $run = app(JobRunner::class)->request($key, source: 'system');
      $this->postJson('/webadmin/jobs/'.$run->id.'/transition', ['action' => 'pause'])->assertForbidden();
      $this->assertSame('queued', $run->fresh()->state);
      $this->get('/webadmin/jobs?tab=history&job='.$key)->assertOk()->assertSee('#'.$run->id);
    }
  }

  #[Test]
  public function progress_reads_are_passive_scoped_and_json_pause_waits_for_the_saved_boundary(): void
  {
    $site = $this->site();
    $other = $this->site();
    for ($i = 0; $i < 12; $i++) {
    Page::create(['site_id' => $site->id, 'title' => 'Synthetic '.$i, 'slug' => 'unit-'.$i, 'status' => 'published']);
    }
    $audit = app(ManageSeoAudit::class)->start($site);
    $runner = app(JobRunner::class);
    $run = $runner->request('seo', $site->id, $audit->id);
    $this->actor('editor', [$site->id]);
    $url = '/webadmin/jobs/'.$run->id;
    $this->getJson($url.'/progress')->assertOk()->assertJsonPath('run_id', $run->id)->assertJsonPath('state', 'queued')
      ->assertJsonPath('pause_url', url($url.'/transition'))->assertHeader('Cache-Control', 'no-store, private');
    $this->assertDatabaseCount('wbcms_job_attempts', 0);
    $this->assertDatabaseCount('wbcms_seo_audit_pages', 0);
    $foreign = $runner->request('seo', $other->id, app(ManageSeoAudit::class)->start($other)->id);
    $this->getJson('/webadmin/jobs/'.$foreign->id.'/progress')->assertForbidden();
    $this->postJson('/webadmin/jobs/'.$foreign->id.'/transition', ['action' => 'pause'])->assertForbidden();
    $run->update(['lease_until' => now()->addMinute(), 'lease_token' => 'synthetic-owner']);
    $this->postJson($url.'/transition', ['action' => 'pause'])->assertOk()->assertJsonPath('state', 'queued')->assertJsonPath('requested_state', 'paused');
    $this->assertSame('queued', $audit->fresh()->state);
    $this->getJson($url.'/progress')->assertOk()->assertJsonPath('requested_state', 'paused');
    $this->assertDatabaseCount('wbcms_job_attempts', 0);
    $run->update(['lease_until' => now()->subSecond(), 'lease_token' => null]);
    $this->postJson($url.'/step')->assertOk()->assertJsonPath('state', 'paused')->assertJsonPath('requested_state', null);
    $this->assertSame('paused', $audit->fresh()->state);
    $this->getJson($url.'/progress')->assertOk()->assertJsonPath('state', 'paused');
    $this->postJson($url.'/transition', ['action' => 'resume'])->assertOk()->assertJsonPath('state', 'queued');
  }

  #[Test]
  public function work_responses_keep_domain_warnings_and_localized_modal_messages(): void
  {
    $site = $this->site();
    $actor = $this->actor('editor', [$site->id]);
    $actor->forceFill(['admin_locale' => 'tr'])->save();
    $audit = app(ManageSeoAudit::class)->start($site);
    $response = $this->postJson('/webadmin/sites/'.$site->id.'/seo-audits/'.$audit->id.'/work')->assertOk();
    $run = JobRun::firstOrFail();
    $response->assertJsonPath('run_id', $run->id)->assertJsonPath('subject_id', $audit->id)
      ->assertJsonPath('progress_url', route('admin.jobs.progress', $run));
    $run->update(['state' => 'complete', 'reason' => 'partial']);
    $this->getJson('/webadmin/jobs/'.$run->id.'/progress')->assertOk()->assertJsonPath('state', 'complete')
      ->assertJsonPath('message', trans('webblocks-cms::jobs.states.complete', [], 'tr'))
      ->assertJsonPath('notice', trans('webblocks-cms::seo_workspace.incomplete', [], 'tr'));
  }

  #[Test]
  public function job_progress_browser_fixture_uses_the_real_dialog_and_runner(): void
  {
    $this->actor();
    $this->post('/webadmin/jobs', ['job_key' => 'probe'])->assertRedirect();
    $response = $this->get('/webadmin/jobs')->assertOk()->assertSee('data-wb-job-modal', false)
      ->assertSee('Pause and exit')->assertSee('Please keep this tab open')->assertDontSee('wb-toast');
    if ($path = getenv('WEBBLOCKS_JOB_PROGRESS_FIXTURE')) {
    $control = '<form data-wb-block-status-form action="/synthetic-block-status" data-published-label="Published" data-draft-label="Draft" data-published-message="Published" data-draft-message="Draft" data-error-message="Not saved"><input type="checkbox" data-wb-block-status-toggle aria-label="Synthetic block status"><span data-wb-block-status-label>Draft</span><p data-wb-block-status-message role="status" hidden></p></form>';
    file_put_contents($path, str_replace('</main>', $control.'</main>', $response->getContent()));
    }
  }

  #[Test]
  public function jobs_browser_fixture_keeps_terminal_details_and_one_manual_autostart(): void
  {
    $this->actor();
    $site = $this->site();
    foreach (range(1, 24) as $index) {
      JobRun::create(['job_key' => $index % 2 ? 'backups-cleanup' : 'cleanup-temporary-workspaces',
        'source' => 'cli', 'state' => $index % 2 ? 'complete' : 'failed',
        'reason' => $index % 2 ? 'nothing_to_do' : 'execution_failed',
        'total' => $index % 2 ? 0 : 4, 'completed_at' => now()->subMinutes($index)]);
    }
    JobRun::create(['job_key' => 'seo', 'site_id' => $site->id, 'source' => 'panel', 'state' => 'paused', 'processed' => 3, 'total' => 10]);
    $this->post('/webadmin/jobs', ['job_key' => 'editor-recovery', 'confirmed' => true])->assertRedirect();
    $response = $this->get('/webadmin/jobs')->assertOk();
    $dom = new \DOMDocument;
    @$dom->loadHTML($response->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new \DOMXPath($dom);
    $this->assertSame(1, $xpath->query('//*[@data-autostart="true"]')->length);
    $ids = array_map(fn ($node) => $node->getAttribute('id'), iterator_to_array($xpath->query('//*[@id]')));
    $this->assertSame($ids, array_values(array_unique($ids)));
    foreach ($xpath->query('//button[@data-wb-toggle="modal"]') as $button) {
      $target = ltrim($button->getAttribute('data-wb-target'), '#');
      $this->assertSame(1, $xpath->query('//*[@id="'.$target.'"]')->length);
    }
    if ($path = getenv('WEBBLOCKS_JOBS_FIXTURE')) {
      file_put_contents($path, str_replace('data-autostart="true"', 'data-autostart="false"', $response->getContent()));
    }
  }

  #[Test]
  public function admissions_are_idempotent_and_live_leases_exclude_other_workers(): void
  {
    $calls = 0;
    $this->registry([new JobDefinition('synthetic', 'test', function () use (&$calls) {
    $calls++;

    return ['state' => 'complete'];
    }, web: true)]);
    $runner = app(JobRunner::class);
    $run = $runner->request('synthetic');
    $this->assertSame($run->id, $runner->request('synthetic')->id);
    $run->update(['lease_token' => 'other', 'lease_until' => now()->addMinute()]);
    $runner->advance($run);
    $this->assertSame(0, $calls);
    $run->update(['lease_until' => now()->subSecond()]);
    $this->assertSame('complete', $runner->advance($run)->state);
    $this->assertSame(1, $calls);
    $this->assertDatabaseCount('wbcms_job_attempts', 1);
    $this->assertNotSame($run->id, $runner->request('synthetic')->id);
  }

  #[Test]
  public function old_worker_cannot_commit_after_lease_replacement(): void
  {
    $this->registry([new JobDefinition('synthetic', 'test', function ($run) {
      JobRun::query()->whereKey($run->id)->update(['lease_token' => 'replacement', 'processed' => 77]);

      return ['state' => 'complete', 'processed' => 1];
    }, web: true)]);
    $runner = app(JobRunner::class);
    $run = $runner->advance($runner->request('synthetic'));
    $this->assertSame(77, $run->processed);
    $this->assertSame('replacement', $run->lease_token);
    $this->assertNull($run->completed_at);
  }

  #[Test]
  public function http_is_separate_authenticated_automatic_evidence_and_rotation_revokes_previous_key(): void
  {
    $this->registry([new JobDefinition('probe', 'test', fn () => ['state' => 'complete'], '* * * * *', web: true, automatic: true)]);
    $service = app(JobAutomation::class);
    $first = $service->rotate();
    $this->assertStringNotContainsString($first, (string) DB::table('wbcms_job_automation')->value('token_hash'));
    $this->postJson('https://localhost/webblocks-jobs/tick')->assertUnauthorized();
    $this->withToken($first)->postJson('http://localhost/webblocks-jobs/tick')->assertNotFound();
    $this->postJson('https://localhost/webblocks-jobs/tick')->assertOk()->assertExactJson(['ok' => true]);
    $this->assertFalse($service->status()['sources']['http']['verified']);
    $this->postJson('https://localhost/webblocks-jobs/tick')->assertOk();
    $this->assertDatabaseCount('wbcms_job_runs', 1);
    $this->travel(1)->minutes();
    $this->postJson('https://localhost/webblocks-jobs/tick')->assertOk();
    $this->assertTrue($service->status()['sources']['http']['verified']);
    $this->assertFalse($service->status()['sources']['cli']['verified']);
    $this->assertNull(app(SchedulerHealth::class)->snapshot()['last_seen_at']);
    $next = $service->rotate();
    $this->withToken($first)->postJson('https://localhost/webblocks-jobs/tick')->assertUnauthorized();
    $this->withToken($next)->postJson('https://localhost/webblocks-jobs/tick')->assertOk();
    $service->disable();
    $this->postJson('https://localhost/webblocks-jobs/tick')->assertUnauthorized();
    $this->travelBack();
  }

  #[Test]
  public function cli_only_tasks_are_not_executed_in_web_and_new_automatic_tasks_require_opt_in(): void
  {
    $calls = 0;
    $this->registry([new JobDefinition('synthetic', 'test', function () use (&$calls) {
    $calls++;

    return ['state' => 'complete'];
    }, '* * * * *', automatic: false)]);
    $runner = app(JobRunner::class);
    $runner->tick('cli');
    $this->assertSame(0, $calls);
    DB::table('wbcms_job_settings')->insert(['job_key' => 'synthetic', 'automatic' => true]);
    $runner->tick('http');
    $this->assertSame(0, $calls);
    $run = $runner->request('synthetic');
    $runner->advance($run);
    $this->assertSame(0, $calls);
    $runner->advance($run, 'cli');
    $this->assertSame(1, $calls);
  }

  #[Test]
  public function failure_records_only_safe_codes_and_keeps_sensitive_exception_text_out_of_history(): void
  {
    $this->registry([new JobDefinition('synthetic', 'test', function () {
    throw new \RuntimeException('private-provider-secret');
    }, web: true)]);
    $runner = app(JobRunner::class);
    $run = $runner->advance($runner->request('synthetic'));
    $this->assertSame('failed', $run->state);
    $this->assertSame('execution_failed', $run->reason);
    $this->assertStringNotContainsString('private-provider-secret', json_encode(DB::table('wbcms_job_attempts')->get()));
  }

  #[Test]
  public function migrations_are_idempotent_and_all_stored_fields_are_relational(): void
  {
    JobSchema::up();
    app(JobRunner::class)->request('probe');
    JobSchema::up();
    $this->assertDatabaseCount('wbcms_job_runs', 1);
    foreach (['runs', 'attempts', 'automation', 'ticks', 'settings'] as $table) {
      foreach (Schema::getColumns('wbcms_job_'.$table) as $column) {
        $this->assertNotSame('json', $column['type_name']);
      }
    }
  }

  #[Test]
  public function laravel_scheduled_worker_records_a_completed_automatic_tick(): void
  {
    $this->registry([new JobDefinition('probe', 'test', fn () => ['state' => 'complete'], '* * * * *', web: true, automatic: true)]);
    $event = collect(app(Schedule::class)->events())
      ->sole(fn ($event) => str_contains($event->command ?? '', 'webblocks:jobs:work'));
    $input = new StringInput(strstr($event->command, 'webblocks:jobs:work'));
    $output = new BufferedOutput;

    $this->assertSame(0, app(Kernel::class)->handle($input, $output), $output->fetch());
    $this->assertDatabaseHas('wbcms_job_ticks', ['source' => 'cli', 'probe_completed' => true]);
    $this->assertNotNull(DB::table('wbcms_job_ticks')->where('source', 'cli')->value('completed_at'));
  }

  #[Test]
  public function manual_cli_does_not_establish_automatic_health_and_failed_probe_does_not_verify_a_tick(): void
  {
    $this->registry([new JobDefinition('probe', 'test', fn () => ['state' => 'failed'], '* * * * *', web: true, automatic: true)]);
    $this->artisan('webblocks:jobs:work')->assertSuccessful();
    $this->assertDatabaseCount('wbcms_job_ticks', 0);
    app(JobRunner::class)->tick('cli');
    $this->travel(1)->minutes();
    app(JobRunner::class)->tick('cli');
    $this->assertDatabaseCount('wbcms_job_ticks', 2);
    $this->assertFalse(app(JobAutomation::class)->status()['sources']['cli']['verified']);
    $this->travelBack();
  }

  #[Test]
  public function pause_resume_and_cancel_preserve_seo_domain_state_and_defer_leased_transitions(): void
  {
    $site = $this->site();
    $this->actor('editor', [$site->id]);
    $audit = app(ManageSeoAudit::class)->start($site);
    $run = app(JobRunner::class)->request('seo', $site->id, $audit->id);
    $url = '/webadmin/jobs/'.$run->id.'/transition';
    $this->post($url, ['action' => 'pause'])->assertRedirect();
    $this->assertSame('paused', $audit->fresh()->state);
    $this->assertSame('paused', $run->fresh()->state);
    $this->post($url, ['action' => 'resume'])->assertRedirect();
    $this->assertSame('queued', $audit->fresh()->state);
    $run->update(['lease_token' => 'other', 'lease_until' => now()->addMinute()]);
    $this->post($url, ['action' => 'cancel'])->assertRedirect();
    $this->assertSame('cancelled', $run->fresh()->requested_state);
    $run->update(['lease_token' => null, 'lease_until' => null, 'requested_state' => null]);
    $this->post($url, ['action' => 'cancel'])->assertRedirect();
    $this->assertSame('cancelled', $run->fresh()->state);
    $this->assertSame('paused', $audit->fresh()->state);
  }

  #[Test]
  public function six_locales_render_the_jobs_workspace_without_expanded_metadata_stacks(): void
  {
    $actor = $this->actor();
    $english = require dirname(__DIR__, 2).'/resources/lang/en/jobs.php';
    foreach (['en', 'tr', 'de', 'es', 'fr', 'it'] as $locale) {
      $catalog = require dirname(__DIR__, 2).'/resources/lang/'.$locale.'/jobs.php';
      $this->assertSame(array_keys($english), array_keys($catalog));
      $actor->forceFill(['admin_locale' => $locale])->save();
      $this->get('/webadmin/jobs?tab=automation')->assertOk()->assertSee($catalog['title'])->assertDontSee('jobs.title')->assertDontSee('<dl', false);
    }
    $this->assertDatabaseCount('wbcms_job_ticks', 0);
    $this->assertDatabaseCount('wbcms_job_runs', 0);
  }

  #[Test]
  public function stop_requests_take_effect_after_the_current_step_without_replaying_its_effect(): void
  {
    $calls = 0;
    $this->registry([new JobDefinition('synthetic', 'test', function ($run) use (&$calls) {
      $calls++;
      app(TransitionJobRun::class)->execute($run, 'pause');

      return ['state' => 'running', 'processed' => 1];
    }, web: true)]);
    $runner = app(JobRunner::class);
    $run = $runner->advance($runner->request('synthetic'));
    $this->assertSame('paused', $run->state);
    $this->assertSame(1, $run->processed);
    $this->assertNull($run->requested_state);
    $runner->advance($run);
    $this->assertSame(1, $calls);
  }

  #[Test]
  public function leased_or_disabled_work_cannot_starve_an_available_job(): void
  {
    $this->registry([new JobDefinition('synthetic', 'test', fn () => ['state' => 'complete'], web: true, automatic: true)]);
    $runner = app(JobRunner::class);
    for ($i = 1; $i <= 25; $i++) {
      $run = $runner->request('synthetic', subject: $i);
      $run->update(['lease_token' => 'busy', 'lease_until' => now()->addMinutes(5)]);
    }
    $available = $runner->request('synthetic', subject: 100);
    $runner->tick('http');
    $this->assertSame('complete', $available->fresh()->state);
    $this->assertSame(25, JobRun::query()->whereNotNull('lease_token')->count());
  }
}
