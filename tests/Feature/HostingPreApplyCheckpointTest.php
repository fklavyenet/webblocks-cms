<?php

namespace WebBlocks\Cms\Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use WebBlocks\Cms\Models\AdminUpdateOperation;
use WebBlocks\Cms\Models\SystemUpdateRun;
use WebBlocks\Cms\Models\UpdateChainStep;
use WebBlocks\Cms\Support\System\Updates\CmsComposerState;
use WebBlocks\Cms\Support\System\Updates\DependencySecurityException;
use WebBlocks\Cms\Support\System\Updates\HostingPreApplyCheckpoint;
use WebBlocks\Cms\Support\System\Updates\SystemUpdateLiveness;
use WebBlocks\Cms\Support\System\Updates\UpdateCommandRunner;
use WebBlocks\Cms\Support\System\Updates\UpdateException;
use WebBlocks\Cms\Support\System\Updates\UpdateInstaller;
use WebBlocks\Cms\Support\System\Updates\UpdateWorkerProcess;
use WebBlocks\Cms\Support\WebBlocks;
use WebBlocks\Cms\Tests\TestCase;

class HostingPreApplyCheckpointTest extends TestCase
{
  #[DataProvider('outcomes')]
  public function test_old_supervisor_checkpoint_keeps_protection_until_verified_resolution(string $case): void
  {
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
    config(['publisher-client.lock.name' => 'system-updates:run']);
    $this->mock(UpdateWorkerProcess::class)->shouldReceive('state')->andReturn($case === 'unknown' ? 'unknown' : 'dead');
    $this->mock(SystemUpdateLiveness::class)->shouldReceive('inspect')->andReturn(['state' => 'recovery', 'reasons' => ['worker_dead', 'recovery_required']]);
    $this->mock(CmsComposerState::class)->shouldReceive('assertCurrent');
    $this->mock(UpdateInstaller::class)->shouldReceive('verifyAppliedVersion');
    $run = SystemUpdateRun::create(['from_version' => WebBlocks::version(), 'to_version' => '99.0.0', 'status' => 'failed',
      'started_at' => now()->subHour(), 'finished_at' => now()->subMinutes(59), 'worker_pid' => 99999, 'worker_host' => str_repeat('a', 64)]);
    $operation = AdminUpdateOperation::create(['id' => (string) Str::uuid(), 'chain_protocol' => 1, 'operation_kind' => 'cms',
      'from_version' => $run->from_version, 'target_version' => $run->to_version, 'last_verified_version' => $run->from_version,
      'status' => 'interrupted', 'recovery_required' => true, 'maintenance_owned' => true, 'system_update_run_id' => $run->id,
      'worker_pid' => 99998, 'worker_host' => str_repeat('a', 64), 'started_at' => $run->started_at]);
    UpdateChainStep::create(['operation_id' => $operation->id, 'position' => 1, 'from_version' => $run->from_version,
      'version' => $run->to_version, 'status' => 'failed', 'system_update_run_id' => $run->id, 'worker_pid' => $run->worker_pid,
      'started_at' => $run->started_at, 'finished_at' => $run->finished_at, 'checksum_sha256' => str_repeat('a', 64),
      'signature' => 'synthetic', 'artifact_url' => 'https://fixture.example.test/update.zip']);
    foreach (['download', 'verify', 'extract', 'preflight'] as $stage) {
      DB::table('wbcms_system_update_run_steps')->insert(['system_update_run_id' => $run->id, 'stage' => $stage,
        'state' => $stage === 'preflight' ? 'failed' : 'complete', 'started_at' => $run->started_at, 'finished_at' => $run->finished_at]);
    }
    $runner = $this->mock(UpdateCommandRunner::class);
    $runner->shouldReceive('phpBinary')->andReturn(PHP_BINARY);
    $runner->shouldReceive('run')->andReturnUsing(function ($command) use ($case): void {
      $this->assertStringStartsWith('--verify-operation=', $command[3]);
      if ($case === 'child') {
        throw new UpdateException('Synthetic fresh checkpoint failure.');
      }
    });
    if ($case === 'receipt') {
      DB::unprepared("CREATE TRIGGER reject_host_checkpoint BEFORE UPDATE ON wbcms_admin_update_operations BEGIN SELECT RAISE(ABORT, 'Synthetic receipt failure'); END");
    }
    $lock = $case === 'held' ? Cache::lock('system-updates:run', 60) : null;
    $lock?->get();
    touch(storage_path('framework/down'));
    try {
      (new HostingPreApplyCheckpoint)->execute($operation->id, '/verified-release/resources/maintenance/prepare-host-updates.php', true);
      $this->assertSame('success', $case);
      $this->assertFalse($operation->fresh()->maintenance_owned);
      $this->assertFalse($operation->fresh()->recovery_required);
      $this->assertFileDoesNotExist(storage_path('framework/down'));
      $this->assertSame('failed', $operation->fresh()->status);
      $this->assertDatabaseCount('wbcms_update_reconciliations', 2);
    } catch (DependencySecurityException|UpdateException|QueryException) {
      $this->assertNotSame('success', $case);
      $this->assertTrue($operation->fresh()->maintenance_owned);
      $this->assertTrue($operation->fresh()->recovery_required);
      $this->assertSame('interrupted', $operation->fresh()->status);
      $this->assertFileExists(storage_path('framework/down'));
      $this->assertDatabaseCount('wbcms_update_reconciliations', in_array($case, ['child', 'receipt'], true) ? 1 : 0);
    } finally {
      $lock?->release();
      foreach (['down', 'maintenance.php'] as $file) {
        if (is_file(storage_path('framework/'.$file))) {
          unlink(storage_path('framework/'.$file));
        }
      }
    }
    $this->assertSame('failed', $run->fresh()->status);
  }

  public static function outcomes(): array
  {
    return array_map(fn ($value) => [$value], ['success', 'child', 'receipt', 'held', 'unknown']);
  }
}
