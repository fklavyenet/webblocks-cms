<?php

namespace WebBlocks\Cms\Tests\Feature;

use Illuminate\Contracts\Queue\Job;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use WebBlocks\Cms\Actions\Jobs\TransitionJobRun;
use WebBlocks\Cms\Actions\Jobs\UpdateAutomationSettings;
use WebBlocks\Cms\Support\Jobs\JobCommandBridge;
use WebBlocks\Cms\Support\Jobs\JobDefinition;
use WebBlocks\Cms\Support\Jobs\JobRegistry;
use WebBlocks\Cms\Support\Jobs\JobRunner;
use WebBlocks\Cms\Support\Jobs\PluginJobs;
use WebBlocks\Cms\Support\Plugins\InstalledPluginRepository;
use WebBlocks\Cms\Support\Plugins\PluginBlockOwnership;
use WebBlocks\Cms\Support\Plugins\PluginDefinition;
use WebBlocks\Cms\Support\Plugins\PluginRegistry;
use WebBlocks\Cms\Tests\TestCase;

final class PluginRemovalTest extends TestCase
{
  protected function defineDatabaseMigrations(): void
  {
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
  }

  private function registerJob(): void
  {
    $plugin = PluginDefinition::make('sample')->label('Sample')->version('1.0.0')
      ->jobs([new JobDefinition('sample:task', 'Task', fn () => ['state' => 'complete'], web: true, owner: 'sample')]);
    $this->app->instance(PluginRegistry::class, (new PluginRegistry(['sample' => true]))->register($plugin));
  }

  public function test_worker_lease_history_and_stale_worker_after_reinstall(): void
  {
    $this->registerJob();
    $runner = app(JobRunner::class);
    $key = 'sample:task';
    app(UpdateAutomationSettings::class)->job($key, true);
    $slot = hash('sha256', 'fixture');
    $run = $runner->request($key, slot: $slot);
    $run->update(['state' => 'running', 'lease_token' => (string) Str::uuid(), 'lease_until' => now()->addMinute()]);
    DB::table('wbcms_job_attempts')->insert(['run_id' => $run->id, 'token' => $run->lease_token, 'source' => 'cli',
      'state' => 'running', 'started_at' => now()]);
    $this->assertSame('running', $runner->advance($run)->state);
    try {
      PluginJobs::retire('sample');
      $this->fail('Lease still held.');
    } catch (RuntimeException $error) {
      $this->assertSame(__('webblocks-cms::plugin-removal.busy'), $error->getMessage());
    }
    $this->travel(61)->seconds();
    PluginJobs::retire('sample');
    PluginJobs::retire('sample');
    $this->assertSame('paused', $run->refresh()->state);
    $this->assertNull($run->slot_key);
    $this->assertNull($run->active_key);
    $this->assertDatabaseHas('wbcms_job_attempts', ['run_id' => $run->id, 'state' => 'interrupted']);
    $this->assertDatabaseHas('wbcms_plugin_job_history', ['generation' => $run->plugin_generation, 'automatic' => true]);
    $this->assertSame(0, JobCommandBridge::run($key, fn () => $this->fail('Inactive command ran.')));
    PluginJobs::enable('sample');
    $this->assertNull(app(JobRegistry::class)->get($key));
    $this->registerJob();
    $registry = app(JobRegistry::class);
    $this->assertFalse($registry->automatic($registry->get($key)));
    $this->assertNotSame($run->id, $runner->request($key)->id);
    try {
      app(TransitionJobRun::class)->execute($run, 'resume');
      $this->fail('Retired work resumed.');
    } catch (HttpException $error) {
      $this->assertSame(409, $error->getStatusCode());
    }
    app(TransitionJobRun::class)->execute($run, 'cancel');
    $this->assertSame('cancelled', $run->refresh()->state);
  }

  public function test_only_missing_legacy_commerce_envelopes_are_consumed(): void
  {
    foreach (['OtherJob', 'WebBlocks\\Commerce\\Jobs\\DeliverIntegration'] as $name) {
      $job = \Mockery::mock(Job::class);
      $job->shouldReceive('payload')->andReturn(['data' => ['commandName' => $name, 'command' => 'not serialized']]);
      $job->shouldReceive('delete')->times($name === 'OtherJob' ? 0 : 1);
      event(new JobProcessing('test', $job));
    }
  }

  public function test_known_slug_with_custom_metadata_is_never_claimed(): void
  {
    $root = app(InstalledPluginRepository::class)->rootPath();
    DB::table('wbcms_plugin_lifecycles')->insert(['handle' => 'webblocks-memberships', 'version' => '0.2.6',
      'root_hash' => hash('sha256', realpath($root) ?: $root)]);
    $types = DB::table('wbcms_block_types');
    $types->insert(['slug' => 'webblocks-memberships-account', 'source_type' => 'static', 'name' => 'Personal']);
    PluginBlockOwnership::backfill();
    $this->assertSame([], PluginBlockOwnership::owners());
    $types->where('slug', 'webblocks-memberships-account')->update(['name' => 'My membership account']);
    PluginBlockOwnership::backfill();
    $this->assertCount(1, PluginBlockOwnership::owners());
  }

  public function test_modified_packages_symlinks_read_only_directories_and_concurrent_updates_fail_closed(): void
  {
    $root = sys_get_temp_dir().'/removal-'.Str::uuid();
    $path = $root.'/sample/1.0.0';
    File::ensureDirectoryExists($path);
    config(['webblocks-plugins.install.root' => $root]);
    $this->app->usePublicPath($root.'/public');
    $repo = app(InstalledPluginRepository::class);
    $reject = function () use ($repo, $path): void {
      try {
        $repo->uninstall('sample', '1.0.0');
        $this->fail('Unsafe uninstall reported success.');
      } catch (RuntimeException $error) {
        $this->assertDirectoryExists($path);
      }
    };
    try {
      file_put_contents($path.'/manifest.json', '{"handle":"sample","version":"1.0.0","label":"Test"}');
      $repo->rememberDigest('sample', '1.0.0', $path);
      file_put_contents($path.'/extra', 'local change');
      $reject();
      unlink($path.'/extra');
      symlink($root, $path.'/link');
      $reject();
      unlink($path.'/link');
      chmod($path, 0555);
      if (! is_writable($path)) {
        $reject();
      }
      chmod($path, 0755);
      $lock = Cache::lock('webblocks-plugin-install-'.hash('sha256', $root.'/sample'), 180);
      $this->assertTrue($lock->get());
      $reject();
      $lock->release();
      File::ensureDirectoryExists($root.'/public');
      symlink($root, $root.'/public/cms');
      $reject();
      unlink($root.'/public/cms');
      $repo->uninstall('sample', '1.0.0');
      $this->assertDirectoryDoesNotExist($root.'/sample');
      mkdir($root.'/sample');
      $repo->uninstall('sample', '1.0.0');
      $this->assertDirectoryDoesNotExist($root.'/sample');
    } finally {
      File::deleteDirectory($root);
    }
  }
}
