<?php

namespace WebBlocks\Cms\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use WebBlocks\Cms\Models\AdminUpdateOperation;
use WebBlocks\Cms\Models\SystemUpdateRun;
use WebBlocks\Cms\Support\System\Updates\DependencyAuditResult;
use WebBlocks\Cms\Support\System\Updates\DependencyRuntimeProbe;
use WebBlocks\Cms\Support\System\Updates\DependencySecurityAudit;
use WebBlocks\Cms\Support\System\Updates\DependencySecurityException;
use WebBlocks\Cms\Support\System\Updates\DependencySecurityVerification;
use WebBlocks\Cms\Support\System\Updates\PreparedDependencyVerification;
use WebBlocks\Cms\Support\System\Updates\UpdateCommandRunner;
use WebBlocks\Cms\Tests\TestCase;

class TransientDependencyVerificationTest extends TestCase
{
  private string $originalBase;

  private string $root;

  private SystemUpdateRun $run;

  private AdminUpdateOperation $operation;

  protected function setUp(): void
  {
    parent::setUp();
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
    $this->originalBase = base_path();
    $this->root = sys_get_temp_dir().'/transient-verification-'.Str::uuid();
    File::ensureDirectoryExists($this->root.'/vendor/composer');
    File::put($this->root.'/composer.json', '{}');
    $package = ['name' => 'example/runtime', 'version' => '1.0.0'];
    File::put($this->root.'/composer.lock', json_encode(['packages' => [$package], 'packages-dev' => []]));
    File::put($this->root.'/vendor/composer/installed.json', json_encode(['packages' => [$package], 'dev' => true]));
    File::put($this->root.'/tool.phar', 'synthetic verified tool');
    $this->app->setBasePath($this->root);
    $this->run = SystemUpdateRun::create(['from_version' => '1.0.0', 'to_version' => '1.0.1', 'status' => 'running', 'started_at' => now()]);
    $this->operation = AdminUpdateOperation::create(['id' => (string) Str::uuid(), 'status' => 'running', 'system_update_run_id' => $this->run->id, 'from_version' => '1.0.0', 'target_version' => '1.0.1', 'started_at' => now()]);
    $runner = $this->mock(UpdateCommandRunner::class);
    $runner->shouldReceive('composerEntryPath')->andReturn($this->root.'/tool.phar');
    $runner->shouldReceive('composerCommand')->andReturn(['php', 'tool.phar', 'check-platform-reqs']);
    $runner->shouldReceive('runOffline');
    $this->mock(DependencyRuntimeProbe::class)->shouldReceive('verify');
  }

  protected function tearDown(): void
  {
    $this->app->setBasePath($this->originalBase);
    File::deleteDirectory($this->root);
    parent::tearDown();
  }

  private function proof(): PreparedDependencyVerification
  {
    return new PreparedDependencyVerification((int) $this->run->id, $this->operation->id,
      hash_file('sha256', base_path('composer.json')), hash_file('sha256', base_path('composer.lock')),
      hash_file('sha256', base_path('tool.phar')), time());
  }

  private function cleanAudits(): void
  {
    $result = new DependencyAuditResult([], [], gmdate('c'), '2.11.4');
    $audit = $this->mock(DependencySecurityAudit::class);
    $audit->shouldReceive('check')->with($this->root, false)->once()->andReturn($result);
    $audit->shouldReceive('check')->with($this->root, true)->once()->andReturn($result);
  }

  public function test_both_scopes_are_checked_without_any_history_tables(): void
  {
    foreach (['wbcms_dependency_findings', 'wbcms_dependency_changes', 'wbcms_dependency_checks'] as $table) {
      Schema::dropIfExists($table);
    }
    $this->cleanAudits();
    $proof = PreparedDependencyVerification::decode($this->proof()->encode());
    app(DependencySecurityVerification::class)->installed($proof);
    $this->assertSame('running', $this->run->fresh()->status);
    $this->assertFalse(Schema::hasTable('wbcms_dependency_checks'));
  }

  public function test_old_numeric_protocol_is_read_only_during_adoption(): void
  {
    // Reproduce the preparation stage's retained schema in a cutover source checkout.
    $migration = require dirname(__DIR__, 2).'/database/migrations/updates/2026_12_24_090000_create_dependency_security_checks.php';
    $migration->up();
    $proof = $this->proof();
    $id = DB::table('wbcms_dependency_checks')->insertGetId([
      'system_update_run_id' => $proof->runId, 'operation_id' => $proof->operationId,
      'stage' => 'candidate', 'scope' => 'lock', 'status' => 'clean', 'checked_at' => now(),
      'manifest_sha256' => $proof->manifestHash, 'lock_sha256' => $proof->lockHash, 'composer_sha256' => $proof->toolHash,
    ]);
    $this->cleanAudits();
    app(DependencySecurityVerification::class)->legacy($id);
    $this->assertDatabaseCount('wbcms_dependency_checks', 1);
    $this->assertDatabaseCount('wbcms_dependency_findings', 0);
    $this->assertDatabaseCount('wbcms_dependency_changes', 0);
  }

  #[DataProvider('invalidProofs')]
  public function test_stale_drifted_or_unbound_proofs_are_refused(string $case): void
  {
    $proof = $this->proof();
    $data = json_decode($proof->encode(), true);
    if ($case === 'stale') {
      $data['preparedAt'] -= 901;
    } elseif ($case === 'future') {
      $data['preparedAt'] += 30;
    } elseif ($case === 'manifest') {
      File::put(base_path('composer.json'), '{"changed":true}');
    } elseif ($case === 'tool') {
      File::put(base_path('tool.phar'), 'changed tool');
    } elseif ($case === 'operation') {
      $this->operation->update(['status' => 'success']);
    } elseif ($case === 'run') {
      $this->run->update(['status' => 'failed']);
    }
    $this->mock(DependencySecurityAudit::class)->shouldNotReceive('check');
    $this->expectException(DependencySecurityException::class);
    app(DependencySecurityVerification::class)->installed(PreparedDependencyVerification::decode(json_encode($data)));
  }

  public static function invalidProofs(): array
  {
    return array_map(fn ($value) => [$value], ['stale', 'future', 'manifest', 'tool', 'operation', 'run']);
  }
}
