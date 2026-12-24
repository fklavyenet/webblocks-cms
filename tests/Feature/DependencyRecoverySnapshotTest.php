<?php

namespace WebBlocks\Cms\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use WebBlocks\Cms\Models\AdminUpdateOperation;
use WebBlocks\Cms\Models\SystemUpdateRun;
use WebBlocks\Cms\Support\System\Updates\DependencyAuditRetirement;
use WebBlocks\Cms\Support\System\Updates\DependencyAuditStore;
use WebBlocks\Cms\Support\System\Updates\DependencyRecoverySnapshot;
use WebBlocks\Cms\Support\System\Updates\DependencySecurityException;
use WebBlocks\Cms\Support\System\Updates\RecoverDependencySecurityUpdate;
use WebBlocks\Cms\Support\System\Updates\SystemUpdateRunRetention;
use WebBlocks\Cms\Support\System\Updates\UpdateWorkerProcess;
use WebBlocks\Cms\Tests\TestCase;

class DependencyRecoverySnapshotTest extends TestCase
{
  private string $originalBase;

  private string $root;

  private AdminUpdateOperation $operation;

  protected function setUp(): void
  {
    parent::setUp();
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
    $this->originalBase = base_path();
    $this->root = sys_get_temp_dir().'/dependency-recovery-'.Str::uuid();
    File::ensureDirectoryExists($this->root.'/vendor/composer');
    File::ensureDirectoryExists($this->root.'/vendor/example/runtime');
    File::ensureDirectoryExists($this->root.'/bootstrap/cache');
    File::put($this->root.'/composer.json', '{"require":{"example/runtime":"^1"}}');
    $package = ['name' => 'example/runtime', 'version' => '1.0.0'];
    File::put($this->root.'/composer.lock', json_encode(['packages' => [$package], 'packages-dev' => []]));
    File::put($this->root.'/vendor/composer/installed.json', json_encode(['packages' => [$package], 'dev' => true]));
    File::put($this->root.'/vendor/example/runtime/code.php', '<?php // original');
    chmod($this->root.'/vendor/example/runtime/code.php', 0750);
    File::put($this->root.'/bootstrap/cache/packages.php', '<?php return [];');
    File::put($this->root.'/host-content.txt', 'preserve this host content');
    $this->app->setBasePath($this->root);
    $this->operation = AdminUpdateOperation::create([
      'id' => (string) Str::uuid(), 'operation_kind' => 'dependencies', 'from_version' => '1.0.0',
      'target_version' => '1.0.0', 'status' => 'running', 'started_at' => now(),
    ]);
  }

  protected function tearDown(): void
  {
    if (isset($this->root)) {
      $this->app->setBasePath($this->originalBase);
      File::deleteDirectory($this->root);
    }
    parent::tearDown();
  }

  public function test_interrupted_apply_restores_complete_tree_and_is_repeatable_without_touching_host_content(): void
  {
    $snapshot = new DependencyRecoverySnapshot($this->operation);
    $snapshot->capture();
    $this->assertFileExists($snapshot->path.'/recover.php');
    $this->assertSame($this->operation->id, File::get($snapshot->path.'/READY'));
    $this->operation->update(['dependency_snapshot_state' => 'applying']);
    File::put(base_path('composer.lock'), '{}');
    File::put(base_path('vendor/example/runtime/code.php'), '<?php // changed');
    File::put(base_path('vendor/new-file.php'), '<?php // partial extraction');
    File::put(base_path('bootstrap/cache/packages.php'), '<?php // changed');
    $snapshot->restore();
    $snapshot->restore();
    $this->assertSame('<?php // original', File::get(base_path('vendor/example/runtime/code.php')));
    $this->assertSame(0750, fileperms(base_path('vendor/example/runtime/code.php')) & 0777);
    $this->assertFileDoesNotExist(base_path('vendor/new-file.php'));
    $this->assertSame('<?php return [];', File::get(base_path('bootstrap/cache/packages.php')));
    $this->assertSame('preserve this host content', File::get(base_path('host-content.txt')));
    $snapshot->assertOriginal();
    $snapshot->discard('restored');
    $this->assertDirectoryDoesNotExist($snapshot->path);
  }

  public function test_partial_capture_never_authorizes_an_unverified_original(): void
  {
    $snapshot = new DependencyRecoverySnapshot($this->operation);
    $snapshot->capture();
    $this->operation->update(['dependency_snapshot_state' => 'copying']);
    File::put(base_path('vendor/example/runtime/code.php'), 'external drift');
    $this->expectException(DependencySecurityException::class);
    $snapshot->restore();
  }

  public function test_partial_schema_is_refused_before_any_new_operation(): void
  {
    Schema::table('wbcms_admin_update_operations', fn ($t) => $t->dropColumn('dependency_snapshot_state'));
    $this->expectException(DependencySecurityException::class);
    app(DependencyAuditStore::class)->assertReady();
  }

  public function test_unknown_worker_never_authorizes_recovery_or_deletes_the_snapshot(): void
  {
    if (Schema::hasTable('wbcms_dependency_checks')) {
      DB::table('wbcms_dependency_checks')->insert([
        'stage' => 'before', 'scope' => 'lock', 'status' => 'issues', 'checked_at' => now(),
        'manifest_sha256' => str_repeat('a', 64), 'lock_sha256' => str_repeat('b', 64),
      ]);
    }
    $history = static fn (): array => collect(DependencyAuditRetirement::TABLES)
      ->mapWithKeys(fn ($table) => [$table => Schema::hasTable($table) ? DB::table($table)->count() : null])->all();
    $before = $history();
    $snapshot = new DependencyRecoverySnapshot($this->operation);
    $snapshot->capture();
    $this->mock(UpdateWorkerProcess::class)->shouldReceive('state')->once()->andReturn('unknown');
    try {
      app(RecoverDependencySecurityUpdate::class)->execute($this->operation->id, null, 'Synthetic worker evidence check');
      $this->fail('Unknown process state authorized recovery.');
    } catch (DependencySecurityException) {
      $this->assertFileExists($snapshot->path.'/READY');
      $this->assertSame('ready', $this->operation->fresh()->dependency_snapshot_state);
      $this->assertSame('running', $this->operation->fresh()->status);
      $this->assertSame($before, $history(), 'Unknown worker evidence must preserve the preparation or retired schema and all existing history.');
    }
  }

  public function test_a_retained_copy_protects_its_success_receipts_even_when_flag_persistence_failed(): void
  {
    $run = SystemUpdateRun::create(['from_version' => '1.0.0', 'to_version' => '1.0.0', 'status' => 'success', 'started_at' => now()->subDays(2)]);
    $this->operation->update(['status' => 'success', 'system_update_run_id' => $run->id, 'recovery_required' => false]);
    (new DependencyRecoverySnapshot($this->operation))->capture();
    $this->operation->update(['dependency_snapshot_state' => 'committed']);
    foreach (range(1, 6) as $i) {
      SystemUpdateRun::create(['from_version' => '1.0.0', 'to_version' => '1.0.0', 'status' => 'success', 'started_at' => now()->subMinutes($i)]);
    }
    $retention = app(SystemUpdateRunRetention::class);
    $this->assertContains($run->id, $retention->retainedRuns(1)->pluck('id')->all());
    $retention->prune(1);
    $this->assertNotNull($run->fresh());
  }
}
