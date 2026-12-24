<?php

namespace WebBlocks\Cms\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use WebBlocks\Cms\Models\AdminUpdateOperation;
use WebBlocks\Cms\Models\SystemUpdateRun;
use WebBlocks\Cms\Support\System\Updates\DependencyAuditRetirement;
use WebBlocks\Cms\Support\System\Updates\DependencySecurityException;
use WebBlocks\Cms\Tests\TestCase;

class DependencyAuditRetirementTest extends TestCase
{
  protected function setUp(): void
  {
    parent::setUp();
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
    $migration = require dirname(__DIR__, 2).'/database/migrations/updates/2026_12_24_090000_create_dependency_security_checks.php';
    $migration->up();
  }

  protected function tearDown(): void
  {
    putenv('WEBBLOCKS_UPDATE_RUN_ID');
    parent::tearDown();
  }

  private function legacyHistory(): SystemUpdateRun
  {
    $run = SystemUpdateRun::create(['from_version' => '1.169.4', 'to_version' => '1.169.5', 'status' => 'success', 'started_at' => now()]);
    $id = DB::table('wbcms_dependency_checks')->insertGetId([
      'system_update_run_id' => $run->id, 'stage' => 'before', 'scope' => 'lock', 'status' => 'issues', 'checked_at' => now(),
      'manifest_sha256' => str_repeat('a', 64), 'lock_sha256' => str_repeat('b', 64),
    ]);
    DB::table('wbcms_dependency_findings')->insert(['check_id' => $id, 'package_name' => 'example/runtime', 'package_version' => '1.0.0',
      'scope' => 'production', 'advisory_id' => 'PKSA-fixture', 'severity' => 'high', 'affected_versions' => '<1.0.1']);

    return $run;
  }

  public function test_retirement_deletes_only_detail_history_and_is_safe_after_partial_ddl(): void
  {
    $run = $this->legacyHistory();
    $attributes = $run->fresh()->getAttributes();
    Schema::drop('wbcms_dependency_changes'); // A previous DDL statement already committed.
    app(DependencyAuditRetirement::class)->execute();
    app(DependencyAuditRetirement::class)->execute();
    foreach (DependencyAuditRetirement::TABLES as $table) {
      $this->assertFalse(Schema::hasTable($table));
    }
    $this->assertSame($attributes, $run->fresh()->getAttributes());
  }

  public function test_active_legacy_worker_refuses_before_any_table_is_deleted(): void
  {
    $run = $this->legacyHistory();
    $run->update(['status' => 'running']);
    putenv('WEBBLOCKS_UPDATE_RUN_ID='.$run->id);
    try {
      app(DependencyAuditRetirement::class)->execute();
      $this->fail('A legacy active verifier lost its history tables.');
    } catch (DependencySecurityException) {
      $this->assertDatabaseCount('wbcms_dependency_checks', 1);
      $this->assertDatabaseCount('wbcms_dependency_findings', 1);
      $this->assertTrue(Schema::hasTable('wbcms_dependency_changes'));
    }
  }

  public function test_only_the_owning_protocol_two_update_may_retire_during_application(): void
  {
    $run = $this->legacyHistory();
    $run->update(['status' => 'running', 'dependency_verification_protocol' => 2]);
    putenv('WEBBLOCKS_UPDATE_RUN_ID='.$run->id);
    $this->assertSame(2, (int) DB::table('wbcms_system_update_runs')->where('id', $run->id)->value('dependency_verification_protocol'));
    $this->assertSame((string) $run->id, getenv('WEBBLOCKS_UPDATE_RUN_ID'));
    app(DependencyAuditRetirement::class)->execute();
    $this->assertFalse(Schema::hasTable('wbcms_dependency_checks'));
    $this->assertSame('running', $run->fresh()->status);
  }

  public function test_unresolved_recovery_retains_history_even_when_no_worker_is_running(): void
  {
    $this->legacyHistory();
    AdminUpdateOperation::create(['id' => (string) Str::uuid(), 'from_version' => '1.169.5',
      'target_version' => '1.169.5', 'status' => 'success_with_warnings', 'recovery_required' => true, 'started_at' => now()]);
    $this->expectException(DependencySecurityException::class);
    app(DependencyAuditRetirement::class)->execute();
  }
}
