<?php

namespace WebBlocks\Cms\Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Mockery;
use WebBlocks\Cms\Actions\System\StartCmsUpdateChain;
use WebBlocks\Cms\Models\AdminUpdateOperation;
use WebBlocks\Cms\Models\SystemBackup;
use WebBlocks\Cms\Models\SystemUpdateRun;
use WebBlocks\Cms\Models\UpdateChainStep;
use WebBlocks\Cms\Support\System\Updates\CmsChainAdmission;
use WebBlocks\Cms\Support\System\Updates\CmsChainStepExecutor;
use WebBlocks\Cms\Support\System\Updates\CmsComposerState;
use WebBlocks\Cms\Support\System\Updates\CmsUpdateProgress;
use WebBlocks\Cms\Support\System\Updates\RunCmsUpdateChain;
use WebBlocks\Cms\Support\System\Updates\UpdateChainSchema;
use WebBlocks\Cms\Support\System\Updates\UpdateCommandRunner;
use WebBlocks\Cms\Support\System\Updates\UpdateException;
use WebBlocks\Cms\Support\System\Updates\UpdateInstaller;
use WebBlocks\Cms\Support\System\Updates\UpdateWorkerProcess;
use WebBlocks\Cms\Support\Updates\Client\Updates\SystemUpdater;
use WebBlocks\Cms\Support\WebBlocks;
use WebBlocks\Cms\Tests\TestCase;

class AutomaticUpdateChainTest extends TestCase
{
  private string $secret;

  protected function defineDatabaseMigrations(): void
  {
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
  }

  protected function setUp(): void
  {
    parent::setUp();
    $pair = sodium_crypto_sign_keypair();
    $this->secret = sodium_crypto_sign_secretkey($pair);
    config(['webblocks-updates.chains.enabled' => true, 'webblocks-updates.enabled' => true,
      'publisher-client.signature.public_key' => base64_encode(sodium_crypto_sign_publickey($pair))]);
  }

  private function step(string $from, string $to): array
  {
    $hash = hash('sha256', $to);

    return ['product' => 'webblocks-cms', 'channel' => 'stable', 'from_version' => $from, 'version' => $to,
      'checksum_sha256' => $hash, 'signature' => base64_encode(sodium_crypto_sign_detached($hash, $this->secret)),
      'artifact_url' => 'https://fixture.example.test/'.$to.'.zip'];
  }

  private function bridgeVersion(): string
  {
    [$major, $minor] = array_map('intval', explode('.', WebBlocks::version()));

    return $major.'.'.($minor + 1).'.0';
  }

  private function targetVersion(): string
  {
    $major = (int) explode('.', WebBlocks::version())[0];

    return ($major + 1).'.0.0';
  }

  private function followingVersion(): string
  {
    $major = (int) explode('.', WebBlocks::version())[0];

    return ($major + 1).'.1.0';
  }

  private function admit(bool $withBridge = true): AdminUpdateOperation
  {
    $from = WebBlocks::version();
    $steps = $withBridge
      ? [$this->step($from, $this->bridgeVersion()), $this->step($this->bridgeVersion(), $this->targetVersion())]
      : [$this->step($from, $this->targetVersion())];
    Http::fake(['*/api/updates/plan*' => Http::response(['data' => ['protocol_version' => 1,
      'product' => 'webblocks-cms', 'channel' => 'stable', 'installed_version' => $from, 'target_version' => $this->targetVersion(),
      'steps' => $steps]])]);

    return app(StartCmsUpdateChain::class)->execute(null, false);
  }

  public function test_admission_pins_final_target_and_all_steps_in_relational_records(): void
  {
    $operation = $this->admit();
    $this->assertSame($this->targetVersion(), $operation->target_version);
    $this->assertSame(WebBlocks::version(), $operation->last_verified_version);
    $this->assertSame([$this->bridgeVersion(), $this->targetVersion()], UpdateChainStep::where('operation_id', $operation->id)->orderBy('position')->pluck('version')->all());
    $this->expectException(UpdateException::class);
    $this->admit();
  }

  public function test_active_or_unresolved_chain_blocks_engine_and_manual_finalizer(): void
  {
    $operation = $this->admit();
    $this->assertTrue(app(SystemUpdater::class)->isLocked());
    $this->artisan('webblocks:updates:finalize', ['--force' => true])->assertFailed();
    $operation->update(['status' => 'interrupted', 'recovery_required' => true]);
    $this->assertTrue(app(CmsChainAdmission::class)->blocked());
    $this->expectException(UpdateException::class);
    app(SystemUpdater::class)->run();
  }

  public function test_step_completion_does_not_finish_the_parent_or_reset_total_elapsed_time(): void
  {
    $operation = $this->admit();
    $operation->update(['status' => 'running', 'started_at' => now()->subSeconds(90), 'heartbeat_at' => now()]);
    $run = SystemUpdateRun::create(['from_version' => WebBlocks::version(), 'to_version' => $this->bridgeVersion(),
      'status' => 'success', 'duration_ms' => 1000, 'started_at' => now()->subSeconds(5)]);
    $progress = app(CmsUpdateProgress::class);
    $progress->operation($operation->id);
    $progress->start($run);
    $progress->completed('success', 'Step complete');
    $payload = $progress->payload($operation->id);
    $this->assertFalse($payload['terminal']);
    $this->assertSame('running', $operation->fresh()->status);
    $this->assertGreaterThanOrEqual(90000, $payload['elapsed_ms']);
    $this->assertCount(2, $payload['chain_steps']);
    $this->assertSame('Step 1/2: '.WebBlocks::version().' → '.$this->bridgeVersion(), $payload['chain_label']);

    $operation->update(['last_verified_version' => $this->bridgeVersion()]);
    $steps = UpdateChainStep::where('operation_id', $operation->id);
    (clone $steps)->where('position', 1)->update(['status' => 'success']);
    (clone $steps)->where('position', 2)->update(['status' => 'running']);
    $this->assertSame('Step 2/2: '.$this->bridgeVersion().' → '.$this->targetVersion(), $progress->payload()['chain_label']);
  }

  public function test_single_transition_keeps_the_current_phase_without_a_chain_label(): void
  {
    $operation = $this->admit(withBridge: false);
    $this->assertNull(app(CmsUpdateProgress::class)->payload($operation->id)['chain_label']);

    $operation->update(['status' => 'running', 'heartbeat_at' => now()]);
    $run = SystemUpdateRun::create(['from_version' => WebBlocks::version(), 'to_version' => $this->targetVersion(),
      'status' => 'running', 'started_at' => now()]);
    $progress = app(CmsUpdateProgress::class);
    $progress->operation($operation->id);
    $progress->start($run);
    $progress->stage('backup');

    $payload = $progress->payload();
    $this->assertSame($operation->id, $payload['operation_id']);
    $this->assertCount(1, $payload['chain_steps']);
    $this->assertNull($payload['chain_label']);
    $this->assertSame('Backup', $payload['stage_label']);
  }

  public function test_database_rollback_preserves_the_parent_and_every_chain_receipt(): void
  {
    $operation = $this->admit();
    $operation->update(['status' => 'running', 'last_verified_version' => $this->bridgeVersion()]);
    $runs = [];
    foreach (UpdateChainStep::where('operation_id', $operation->id)->orderBy('position')->get() as $step) {
      $run = SystemUpdateRun::create(['from_version' => $step->from_version, 'to_version' => $step->version,
        'status' => $step->position === 1 ? 'success' : 'running', 'started_at' => now()]);
      $step->update(['system_update_run_id' => $run->id, 'status' => $run->status]);
      $runs[] = $run;
    }
    $progress = app(CmsUpdateProgress::class);
    $progress->operation($operation->id);
    $progress->start($runs[1]);
    $progress->restorePreservingProgress(function (): void {
      DB::table('wbcms_update_chain_steps')->delete();
      DB::table('wbcms_admin_update_operations')->delete();
      DB::table('wbcms_system_update_run_steps')->delete();
      DB::table('wbcms_system_update_runs')->delete();
    });
    $this->assertSame(2, SystemUpdateRun::count());
    $this->assertSame(2, UpdateChainStep::count());
    $this->assertSame($this->bridgeVersion(), $operation->fresh()->last_verified_version);
    $this->assertSame('running', $operation->fresh()->status);
  }

  public function test_rollback_can_restore_the_backup_when_a_failed_step_lost_the_step_table(): void
  {
    $operation = $this->admit(withBridge: false);
    $operation->update(['status' => 'running']);
    $step = UpdateChainStep::sole();
    $run = SystemUpdateRun::create(['from_version' => $step->from_version, 'to_version' => $step->version,
      'status' => 'running', 'started_at' => now()]);
    $step->update(['system_update_run_id' => $run->id, 'status' => 'running']);
    $checkpointStep = (array) DB::table('wbcms_update_chain_steps')->first();
    $progress = app(CmsUpdateProgress::class);
    $progress->operation($operation->id);
    $progress->start($run);

    Schema::drop('wbcms_update_chain_steps');
    $progress->restorePreservingProgress(function () use ($checkpointStep): void {
      (require app(UpdateChainSchema::class)->migrationPath())->up();
      DB::table('wbcms_update_chain_steps')->insert($checkpointStep);
    });

    $this->assertTrue(app(UpdateChainSchema::class)->ready());
    $this->assertSame($run->id, $step->fresh()->system_update_run_id);
    $this->assertSame($run->id, $operation->fresh()->system_update_run_id);
    $this->assertNotNull($run->fresh());
  }

  public function test_failed_second_step_restores_its_checkpoint_and_never_replays_the_first(): void
  {
    $operation = $this->admit();
    $runner = $this->mock(UpdateCommandRunner::class)->makePartial();
    $runner->shouldReceive('run')->with(Mockery::type('array'), base_path(), Mockery::type('array'))->andReturnNull();
    $executor = Mockery::mock(CmsChainStepExecutor::class);
    $executor->expects('execute')->with(1, Mockery::type('array'))->andReturnUsing(function () use ($operation): string {
      $probe = Cache::lock('system-updates:run', 1);
      $this->assertFalse($probe->get());
      UpdateChainStep::where('operation_id', $operation->id)->where('position', 1)->update(['status' => 'success']);
      $operation->update(['last_verified_version' => $this->bridgeVersion()]);

      return $this->bridgeVersion();
    });
    $executor->expects('execute')->with(2, Mockery::type('array'))->andReturnUsing(function () use ($operation): string {
      UpdateChainStep::where('operation_id', $operation->id)->where('position', 2)->update(['status' => 'restored']);
      throw new UpdateException('Synthetic second-step failure.');
    });
    $this->app->bind(CmsChainStepExecutor::class, fn () => $executor);
    $this->assertFalse(app(RunCmsUpdateChain::class)->run($operation));
    $this->assertSame('restored', $operation->fresh()->status);
    $this->assertSame($this->bridgeVersion(), $operation->fresh()->last_verified_version);
    $this->assertFalse($operation->fresh()->recovery_required);
    $this->assertFalse(app(CmsChainAdmission::class)->blocked());
  }

  public function test_unknown_child_exit_keeps_maintenance_recovery_required_and_blocks_replay(): void
  {
    $operation = $this->admit();
    $runner = $this->mock(UpdateCommandRunner::class)->makePartial();
    $runner->shouldReceive('run')->andReturnNull();
    $executor = Mockery::mock(CmsChainStepExecutor::class);
    $executor->expects('execute')->once()->andReturnUsing(function () use ($operation): string {
      UpdateChainStep::where('operation_id', $operation->id)->where('position', 1)->update(['status' => 'running']);
      throw new UpdateException('Synthetic lost process.');
    });
    $this->app->bind(CmsChainStepExecutor::class, fn () => $executor);
    $this->assertFalse(app(RunCmsUpdateChain::class)->run($operation));
    $this->assertSame('interrupted', $operation->fresh()->status);
    $this->assertTrue($operation->fresh()->recovery_required);
    $this->assertTrue(app(CmsChainAdmission::class)->blocked());
    $this->assertFalse(app(RunCmsUpdateChain::class)->run($operation->fresh()));
  }

  private function recordFailedBackup(AdminUpdateOperation $operation): void
  {
    $step = UpdateChainStep::where('operation_id', $operation->id)->orderBy('position')->firstOrFail();
    $run = SystemUpdateRun::create(['from_version' => $step->from_version, 'to_version' => $step->version,
      'status' => 'failed', 'started_at' => now()->subMinutes(3), 'finished_at' => now(),
      'worker_pid' => 99999, 'worker_host' => str_repeat('a', 64)]);
    DB::table('wbcms_system_update_run_steps')->insert(['system_update_run_id' => $run->id,
      'stage' => 'backup', 'state' => 'failed', 'started_at' => $run->started_at, 'finished_at' => $run->finished_at]);
    $step->update(['status' => 'failed', 'system_update_run_id' => $run->id, 'worker_pid' => 99999,
      'started_at' => $run->started_at, 'finished_at' => $run->finished_at]);
    $operation->update(['system_update_run_id' => $run->id, 'maintenance_owned' => true]);
  }

  public function test_backup_timeout_stops_the_chain_and_leaves_maintenance_only_after_fresh_checkpoint_verification(): void
  {
    $operation = $this->admit();
    $this->mock(UpdateWorkerProcess::class)->makePartial()->shouldReceive('state')->andReturn('dead');
    $commands = [];
    $runner = $this->mock(UpdateCommandRunner::class)->makePartial();
    $runner->shouldReceive('run')->andReturnUsing(function (array $command) use (&$commands): void {
      $commands[] = implode(' ', $command);
    });
    $executor = Mockery::mock(CmsChainStepExecutor::class);
    $executor->expects('execute')->once()->andReturnUsing(function () use ($operation): void {
      $this->recordFailedBackup($operation);
      throw new UpdateException('Synthetic mysqldump timeout before apply.');
    });
    $this->app->bind(CmsChainStepExecutor::class, fn () => $executor);
    $this->assertFalse(app(RunCmsUpdateChain::class)->run($operation));
    $this->assertSame('failed', $operation->fresh()->status);
    $this->assertFalse($operation->fresh()->recovery_required);
    $this->assertFalse($operation->fresh()->maintenance_owned);
    $this->assertStringContainsString('webblocks:updates:chain-verify '.$operation->id.' 1 --checkpoint', $commands[0]);
    $this->assertStringEndsWith(' up', $commands[1]);
    $this->assertCount(2, $commands);
    $this->assertSame('queued', UpdateChainStep::where('operation_id', $operation->id)->where('position', 2)->value('status'));
    $this->assertFalse(app(CmsChainAdmission::class)->blocked());
    $this->assertSame(600, config('cms.backup.dump_timeout_seconds'));
  }

  public function test_failed_fresh_checkpoint_verification_retains_maintenance_and_blocks_another_update(): void
  {
    $operation = $this->admit(withBridge: false);
    $this->mock(UpdateWorkerProcess::class)->makePartial()->shouldReceive('state')->andReturn('dead');
    $commands = [];
    $runner = $this->mock(UpdateCommandRunner::class)->makePartial();
    $runner->shouldReceive('run')->andReturnUsing(function (array $command) use (&$commands): void {
      $commands[] = implode(' ', $command);
      if (in_array('webblocks:updates:chain-verify', $command, true)) {
        throw new UpdateException('Synthetic fresh-process checkpoint mismatch.');
      }
    });
    $executor = Mockery::mock(CmsChainStepExecutor::class);
    $executor->expects('execute')->once()->andReturnUsing(function () use ($operation): void {
      $this->recordFailedBackup($operation);
      throw new UpdateException('Synthetic backup failure.');
    });
    $this->app->bind(CmsChainStepExecutor::class, fn () => $executor);
    $this->assertFalse(app(RunCmsUpdateChain::class)->run($operation));
    $this->assertSame('interrupted', $operation->fresh()->status);
    $this->assertTrue($operation->fresh()->maintenance_owned);
    $this->assertTrue($operation->fresh()->recovery_required);
    $this->assertTrue(app(CmsChainAdmission::class)->blocked());
    $this->assertStringNotContainsString(' up', implode("\n", $commands));
  }

  public function test_failed_dependency_preflight_stops_without_entering_maintenance_or_restoring_a_backup(): void
  {
    $operation = $this->admit(withBridge: false);
    $this->mock(UpdateWorkerProcess::class)->makePartial()->shouldReceive('state')->andReturn('dead');
    $commands = [];
    $runner = $this->mock(UpdateCommandRunner::class)->makePartial();
    $runner->shouldReceive('run')->andReturnUsing(function (array $command) use (&$commands): void {
      $commands[] = implode(' ', $command);
    });
    $executor = Mockery::mock(CmsChainStepExecutor::class);
    $executor->expects('execute')->once()->andReturnUsing(function () use ($operation): void {
      $this->recordFailedBackup($operation);
      $operation->update(['maintenance_owned' => false]);
      DB::table('wbcms_system_update_run_steps')->delete();
      foreach (['download', 'verify', 'extract', 'preflight'] as $stage) {
        DB::table('wbcms_system_update_run_steps')->insert(['system_update_run_id' => $operation->system_update_run_id,
          'stage' => $stage, 'state' => $stage === 'preflight' ? 'failed' : 'complete',
          'started_at' => now(), 'finished_at' => now()]);
      }
      throw new UpdateException('Synthetic incompatible dependency.');
    });
    $this->app->bind(CmsChainStepExecutor::class, fn () => $executor);
    $this->assertFalse(app(RunCmsUpdateChain::class)->run($operation));
    $this->assertSame('failed', $operation->fresh()->status);
    $this->assertFalse($operation->fresh()->recovery_required);
    $this->assertFalse($operation->fresh()->maintenance_owned);
    $this->assertCount(1, $commands);
    $this->assertStringContainsString('webblocks:updates:chain-verify', $commands[0]);
    $this->assertSame(0, SystemBackup::count());
    $this->assertFalse(app(CmsChainAdmission::class)->blocked());
  }

  public function test_checkpoint_command_checks_canonical_files_and_refuses_a_later_journal_stage(): void
  {
    $operation = $this->admit(withBridge: false);
    $operation->update(['status' => 'running']);
    $this->recordFailedBackup($operation);
    $this->mock(UpdateWorkerProcess::class)->makePartial()->shouldReceive('state')->andReturn('dead');
    $this->mock(CmsComposerState::class)->shouldReceive('assertCurrent')->twice();
    $this->mock(UpdateInstaller::class)->shouldReceive('verifyAppliedVersion')->with(WebBlocks::version(), Mockery::type('array'))->once();
    touch(storage_path('framework/maintenance.php'));
    try {
      $arguments = ['operation' => $operation->id, 'position' => '1', '--checkpoint' => true];
      $this->artisan('webblocks:updates:chain-verify', $arguments)->assertSuccessful();
      DB::table('wbcms_system_update_run_steps')->insert(['system_update_run_id' => $operation->fresh()->system_update_run_id,
        'stage' => 'apply', 'started_at' => now()]);
      $this->artisan('webblocks:updates:chain-verify', $arguments)->assertFailed();
    } finally {
      unlink(storage_path('framework/maintenance.php'));
    }
  }

  public function test_migration_profiles_are_idempotent_and_keep_recovery_receipts(): void
  {
    $operation = $this->admit();
    foreach (['fresh', 'updates'] as $profile) {
      $migration = require dirname(__DIR__, 2).'/database/migrations/'.$profile.'/2026_11_02_200000_add_update_chains.php';
      $migration->up();
      $migration->up();
      $migration->down();
    }
    $this->assertSame(2, UpdateChainStep::where('operation_id', $operation->id)->count());
    $this->assertNull($operation->fresh()->user_id);
  }

  public function test_disabled_updates_do_not_fetch_or_admit_a_chain(): void
  {
    config(['webblocks-updates.enabled' => false]);
    Http::preventStrayRequests();
    try {
    app(StartCmsUpdateChain::class)->execute(null, false);
    $this->fail('Expected disabled update');
    } catch (UpdateException) {
    $this->assertSame(0, AdminUpdateOperation::count());
    }
  }

  public function test_private_step_cannot_claim_an_unstarted_operation(): void
  {
    $operation = $this->admit();
    Http::preventStrayRequests();
    $this->artisan('webblocks:updates:chain-step', ['operation' => $operation->id, 'position' => 1])->assertFailed();
    $this->assertSame('queued', UpdateChainStep::first()->status);
  }

  public function test_clearing_cache_does_not_release_the_chain_or_interrupt_its_sql_progress(): void
  {
    $operation = $this->admit();
    $operation->update(['status' => 'running', 'heartbeat_at' => now(), 'worker_pid' => getmypid()]);
    Cache::flush();
    $this->assertTrue(app(CmsChainAdmission::class)->blocked());
    $this->assertSame('running', app(CmsUpdateProgress::class)->payload($operation->id)['state']);
    $this->expectException(UpdateException::class);
    $this->admit();
  }

  public function test_terminal_chain_does_not_hide_a_later_independent_api_run(): void
  {
    $operation = $this->admit();
    $earlier = SystemUpdateRun::create(['from_version' => WebBlocks::version(), 'to_version' => $this->targetVersion(),
      'status' => 'success', 'started_at' => now()]);
    $operation->update(['status' => 'success', 'system_update_run_id' => $earlier->id, 'finished_at' => now()]);
    $later = SystemUpdateRun::create(['from_version' => $this->targetVersion(), 'to_version' => $this->followingVersion(),
      'status' => 'success', 'started_at' => now()]);
    $this->assertSame($later->id, app(CmsUpdateProgress::class)->payload()['run_id']);
    $this->assertSame($operation->id, app(CmsUpdateProgress::class)->payload($operation->id)['operation_id']);
  }

  public function test_busy_execution_lease_does_not_leave_an_unstarted_chain_queued(): void
  {
    $operation = $this->admit();
    $lock = Cache::lock((string) config('publisher-client.lock.name'), 60);
    $this->assertTrue($lock->get());
    try {
      $this->assertFalse(app(RunCmsUpdateChain::class)->run($operation));
      $this->assertSame('failed', $operation->fresh()->status);
      $this->assertFalse($operation->fresh()->maintenance_owned);
      $this->assertFalse(app(CmsChainAdmission::class)->blocked());
      $this->assertSame(['queued', 'queued'], UpdateChainStep::orderBy('position')->pluck('status')->all());
    } finally {
      $lock->release();
    }
  }
}
