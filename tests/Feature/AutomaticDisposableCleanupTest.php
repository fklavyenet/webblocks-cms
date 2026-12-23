<?php

namespace WebBlocks\Cms\Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\Response;
use WebBlocks\Cms\Models\JobRun;
use WebBlocks\Cms\Models\Media;
use WebBlocks\Cms\Queries\SystemHealthQuery;
use WebBlocks\Cms\Support\Jobs\JobAutomation;
use WebBlocks\Cms\Support\Jobs\JobRegistry;
use WebBlocks\Cms\Support\Jobs\JobRunner;
use WebBlocks\Cms\Support\Media\MediaTransformService;
use WebBlocks\Cms\Support\System\CleanupSettingsFields;
use WebBlocks\Cms\Support\System\DisposableCleanup;
use WebBlocks\Cms\Support\System\MaintenanceCleanup;
use WebBlocks\Cms\Support\System\SystemSettings;
use WebBlocks\Cms\Tests\TestCase;

class AutomaticDisposableCleanupTest extends TestCase
{
  private string $root;

  protected function defineDatabaseMigrations(): void
  {
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
  }

  protected function setUp(): void
  {
    parent::setUp();
    $this->root = sys_get_temp_dir().'/wb-disposable-'.bin2hex(random_bytes(8));
    $this->app->useStoragePath($this->root.'/storage');
    foreach (['backups', 'public'] as $disk) {
      config()->set('filesystems.disks.'.$disk, ['driver' => 'local', 'root' => $this->root.'/'.$disk, 'throw' => true]);
      Storage::forgetDisk($disk);
    }
  }

  protected function tearDown(): void
  {
    File::deleteDirectory($this->root);
    parent::tearDown();
  }

  private function scratch(string $suffix = 'abcdefgh', int $hours = 48): string
  {
    $path = storage_path('app/temp/system-backups/20260101120000-'.$suffix);
    File::ensureDirectoryExists($path);
    File::put($path.'/dump.sql', 'synthetic');
    touch($path.'/dump.sql', now()->subHours($hours)->timestamp);
    touch($path, now()->subHours($hours)->timestamp);

    return $path;
  }

  private function image(): Media
  {
    $media = Media::create(['disk' => 'public', 'path' => 'media/'.bin2hex(random_bytes(5)).'.png', 'filename' => 'image.png',
      'original_name' => 'image.png', 'kind' => Media::KIND_IMAGE, 'size' => 8, 'extension' => 'png', 'mime_type' => 'image/png']);
    Storage::disk('public')->put($media->path, 'original');

    return $media;
  }

  private function variant(Media $media, string $fingerprint, int $hours = 48): string
  {
    $path = 'media/transforms/'.$media->id.'/'.$fingerprint.'/image.png';
    Storage::disk('public')->put($path, 'variant');
    touch(Storage::disk('public')->path($path), now()->subHours($hours)->timestamp);

    return $path;
  }

  #[Test]
  public function legacy_switches_and_age_cannot_disable_housekeeping_or_enable_retention(): void
  {
    $backupEnabled = app(SystemSettings::class)->backupCleanupEnabled();
    app(SystemSettings::class)->save([SystemSettings::CLEANUP_TEMPORARY_WORKSPACE_HOURS => 8760,
      SystemSettings::CLEANUP_AUTOMATIC_KEYS['temporary-workspaces'] => false, SystemSettings::CLEANUP_AUTOMATIC_KEYS['media-variants'] => false]);
    foreach (MaintenanceCleanup::DISPOSABLE as $category) {
      DB::table('wbcms_job_settings')->updateOrInsert(['job_key' => 'cleanup-'.$category], ['automatic' => false]);
      $this->assertTrue(app(JobRegistry::class)->automatic(app(JobRegistry::class)->get('cleanup-'.$category)));
    }
    $old = $this->scratch();
    $recent = $this->scratch('ijklmnop', 1);
    app(DisposableCleanup::class)->advance();
    $this->assertDirectoryDoesNotExist($old);
    $this->assertDirectoryExists($recent);
    $this->assertSame($backupEnabled, app(SystemSettings::class)->backupCleanupEnabled());
    foreach (MaintenanceCleanup::MANUAL as $category) {
      $this->assertFalse(app(JobRegistry::class)->automatic(app(JobRegistry::class)->get('cleanup-'.$category)));
    }
    $this->assertSame(24, app(SystemSettings::class)->maintenanceCleanupSettings()['temporary_workspace_hours']);
    $this->assertFalse(app(JobAutomation::class)->status()['has_automatic']);
    $this->assertSame(['cleanup-media-variants', 'cleanup-temporary-workspaces'], JobRun::orderBy('id')->pluck('job_key')->all());
  }

  #[Test]
  public function response_hook_only_defers_successful_cms_writes_and_never_uses_reads(): void
  {
    $path = $this->scratch();
    $service = app(DisposableCleanup::class);
    foreach ([['GET', 'admin.synthetic.update', 200], ['POST', 'host.synthetic.update', 200], ['POST', 'admin.synthetic.update', 422], ['POST', 'admin.pages.editor.preview', 200], ['POST', 'internal-content-api.media.inspect', 200], ['POST', 'admin.synthetic.unknown', 200]] as [$method, $name, $status]) {
      $request = Request::create('/synthetic', $method);
      $route = (new \Illuminate\Routing\Route([$method], '/synthetic', fn () => null))->name($name);
      $request->setRouteResolver(fn () => $route);
      $service->afterResponse($request, new Response('', $status));
    }
    $this->app->terminate();
    $this->assertDirectoryExists($path);
    $this->assertDatabaseCount('wbcms_job_runs', 0);

    // Exercise the actual provider event registration and kernel termination.
    Route::post('/disposable-test', fn () => response()->noContent())->name('internal-content-api.synthetic.update');
    $this->post('/disposable-test')->assertNoContent();
    $this->assertDirectoryDoesNotExist($path);
    $this->assertDatabaseHas('wbcms_job_runs', ['job_key' => 'cleanup-temporary-workspaces', 'source' => 'system']);
  }

  #[Test]
  public function automatic_media_sweep_keeps_originals_active_fingerprints_and_recent_obsolete_urls(): void
  {
    $media = $this->image();
    $definition = array_values(config('media_transforms.variants'))[0];
    $current = substr(app(MediaTransformService::class)->fingerprint($media, $definition), 0, 16);
    $active = $this->variant($media, $current);
    $old = $this->variant($media, str_repeat('a', 16));
    $recent = $this->variant($media, str_repeat('b', 16), 1);
    app(DisposableCleanup::class)->advance();
    Storage::disk('public')->assertExists([$media->path, $active, $recent]);
    Storage::disk('public')->assertMissing($old);
    $this->assertSame(1, JobRun::where('job_key', 'cleanup-media-variants')->firstOrFail()->processed);
  }

  #[Test]
  public function media_generation_lock_defers_cleanup_until_a_later_step(): void
  {
    $media = $this->image();
    $old = $this->variant($media, str_repeat('a', 16));
    $lock = Cache::lock('wbcms:media-transform:'.hash('sha256', $media->disk.'|'.$media->path), 180);
    $this->assertTrue($lock->get());
    try {
      app(DisposableCleanup::class)->advance();
      Storage::disk('public')->assertExists($old);
      $run = JobRun::where('job_key', 'cleanup-media-variants')->firstOrFail();
      $this->assertSame(0, $run->cursor);
      $this->assertSame('running', $run->state);
    } finally {
      $lock->release();
    }
    $this->travel(61)->seconds();
    app(DisposableCleanup::class)->advance();
    Storage::disk('public')->assertMissing($old);
  }

  #[Test]
  public function workspace_batches_resume_without_a_scheduler_and_throttle_repeated_writes(): void
  {
    $paths = [$this->scratch('abcdefgh'), $this->scratch('ijklmnop'), $this->scratch('qrstuvwx')];
    app(DisposableCleanup::class)->advance();
    $this->assertCount(2, array_filter($paths, 'is_dir'));
    app(DisposableCleanup::class)->advance();
    $this->assertCount(2, array_filter($paths, 'is_dir'));
    foreach (range(1, 4) as $step) {
      $this->travel(61)->seconds();
      app(DisposableCleanup::class)->advance();
    }
    foreach ($paths as $path) {
      $this->assertDirectoryDoesNotExist($path);
    }
    $this->assertDatabaseHas('wbcms_job_runs', ['job_key' => 'cleanup-temporary-workspaces', 'state' => 'complete', 'processed' => 3]);
  }

  #[Test]
  public function scratch_batch_keeps_active_and_unknown_trees_and_cannot_delete_a_symlink(): void
  {
    $path = $this->scratch();
    $unknown = storage_path('app/temp/system-backups/not-a-run');
    File::ensureDirectoryExists($unknown);
    $outside = $this->root.'/outside';
    File::ensureDirectoryExists($outside);
    File::put($outside.'/keep', 'keep');
    $link = storage_path('app/temp/system-backups/20260101120000-ijklmnop');
    symlink($outside, $link);
    $lock = Cache::lock('system-updates:run', 600);
    $this->assertTrue($lock->get());
    try {
      app(DisposableCleanup::class)->advance();
      $this->assertDirectoryExists($path);
    } finally {
      $lock->release();
    }
    $this->travel(61)->seconds();
    app(DisposableCleanup::class)->advance();
    $this->assertDirectoryDoesNotExist($path);
    $this->assertDirectoryExists($unknown);
    $this->assertTrue(is_link($link));
    $this->assertFileExists($outside.'/keep');
  }

  #[Test]
  public function obsolete_policy_fields_are_optional_and_ignored_in_api_payloads(): void
  {
    $data = ['asset_revision_days' => 90, 'keep_latest_asset_revisions' => 20, 'page_revision_days' => 90,
      'keep_latest_page_revisions' => 3, 'shared_slot_revision_days' => 90, 'keep_latest_shared_slot_revisions' => 3,
      'automatic' => ['media-variants' => false, 'temporary-workspaces' => false]];
    $validator = Validator::make($data, CleanupSettingsFields::maintenanceRules());
    $this->assertFalse($validator->fails());
    $payload = CleanupSettingsFields::maintenancePayload($validator->validated());
    foreach (MaintenanceCleanup::DISPOSABLE as $category) {
      $this->assertArrayNotHasKey(SystemSettings::CLEANUP_AUTOMATIC_KEYS[$category], $payload);
    }
    $data['temporary_workspace_hours'] = 1;
    $payload = CleanupSettingsFields::maintenancePayload($data);
    $this->assertArrayNotHasKey(SystemSettings::CLEANUP_TEMPORARY_WORKSPACE_HOURS, $payload);
  }

  #[Test]
  public function scheduler_advances_housekeeping_with_both_legacy_switches_off(): void
  {
    $path = $this->scratch();
    app(JobRunner::class)->tick('cli');
    $this->assertDirectoryDoesNotExist($path);
    $this->assertDatabaseHas('wbcms_job_attempts', ['source' => 'cli', 'state' => 'running']);
  }

  #[Test]
  public function media_sweep_resumes_past_its_owner_limit_and_newly_invalid_variants_are_collected(): void
  {
    $paths = [];
    foreach (range(1, 26) as $index) {
      $media = $this->image();
      $paths[] = $this->variant($media, str_repeat('a', 16));
    }
    app(DisposableCleanup::class)->advance();
    Storage::disk('public')->assertExists($paths[25]);
    Storage::disk('public')->assertMissing($paths[0]);
    $this->travel(61)->seconds();
    app(DisposableCleanup::class)->advance();
    Storage::disk('public')->assertMissing($paths[25]);

    $this->travel(61)->seconds();
    app(DisposableCleanup::class)->advance();
    $this->assertDatabaseHas('wbcms_job_runs', ['job_key' => 'cleanup-media-variants', 'state' => 'complete', 'processed' => 26]);
    $again = $this->variant(Media::firstOrFail(), str_repeat('c', 16));
    $this->travel(61)->seconds();
    app(DisposableCleanup::class)->advance();
    Storage::disk('public')->assertMissing($again);
  }

  #[Test]
  public function automatic_media_cleanup_does_not_follow_local_symlinked_namespaces(): void
  {
    $media = $this->image();
    $outside = $this->root.'/outside';
    File::ensureDirectoryExists($outside.'/obsolete');
    File::put($outside.'/obsolete/keep.png', 'keep');
    touch($outside.'/obsolete/keep.png', now()->subDays(2)->timestamp);
    File::ensureDirectoryExists(Storage::disk('public')->path('media/transforms'));
    symlink($outside, Storage::disk('public')->path('media/transforms/'.$media->id));
    app(DisposableCleanup::class)->advance();
    $this->assertFileExists($outside.'/obsolete/keep.png');
    $this->assertDatabaseHas('wbcms_maintenance_cleanup_states', ['category' => 'media-variants', 'status' => 'failed']);
  }

  #[Test]
  public function health_surfaces_repeated_housekeeping_failure_without_requiring_scheduler_setup(): void
  {
    foreach (range(1, 3) as $index) {
      JobRun::create(['job_key' => 'cleanup-media-variants', 'source' => 'system', 'state' => 'failed', 'reason' => 'delete_failed']);
    }
    $report = app(SystemHealthQuery::class)->report();
    $issues = collect($report['issues'])->where('code', 'disposable_cleanup');
    $this->assertCount(1, $issues);
    $this->assertSame('warning', $issues->first()['status']);
    $this->assertSame('not_enabled', app(JobAutomation::class)->status()['status']);
    JobRun::create(['job_key' => 'cleanup-media-variants', 'source' => 'system', 'state' => 'complete']);
    $this->assertCount(0, collect(app(SystemHealthQuery::class)->report()['issues'])->where('code', 'disposable_cleanup'));
  }

  #[Test]
  public function abandoned_backup_metadata_does_not_permanently_block_scratch_recovery(): void
  {
    $path = $this->scratch();
    $id = DB::table('wbcms_system_backups')->insertGetId(['type' => 'manual', 'status' => 'running',
      'started_at' => now()->subDays(3), 'created_at' => now()->subDays(3)]);
    app(DisposableCleanup::class)->advance();
    $this->assertDirectoryDoesNotExist($path);
    $this->assertDatabaseHas('wbcms_system_backups', ['id' => $id, 'status' => 'running']);

    $recent = $this->scratch('ijklmnop');
    DB::table('wbcms_system_backups')->where('id', $id)->update(['started_at' => now()]);
    $this->travel(61)->seconds();
    app(DisposableCleanup::class)->advance();
    $this->assertDirectoryExists($recent);
  }
}
