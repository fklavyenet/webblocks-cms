<?php

namespace WebBlocks\Cms\Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use WebBlocks\Cms\Tests\TestCase;

class DependencySecuritySchemaTest extends TestCase
{
  public function test_install_and_partial_ddl_retry_preserve_receipts_and_foreign_keys(): void
  {
    Schema::create('wbcms_admin_update_operations', fn (Blueprint $t) => $t->uuid('id')->primary());
    Schema::create('wbcms_system_update_runs', fn (Blueprint $t) => $t->id());
    $migration = require dirname(__DIR__, 2).'/database/migrations/updates/2026_12_24_090000_create_dependency_security_checks.php';
    $migration->up();
    $run = DB::table('wbcms_system_update_runs')->insertGetId([]);
    $id = DB::table('wbcms_dependency_checks')->insertGetId([
      'system_update_run_id' => $run, 'stage' => 'before', 'scope' => 'lock', 'status' => 'issues',
      'manifest_sha256' => str_repeat('a', 64), 'lock_sha256' => str_repeat('b', 64), 'checked_at' => now(),
    ]);
    Schema::drop('wbcms_dependency_changes');
    Schema::drop('wbcms_dependency_findings');
    $migration->up();
    $migration->up();
    $this->assertSame('issues', DB::table('wbcms_dependency_checks')->where('id', $id)->value('status'));
    $this->assertCount(2, Schema::getForeignKeys('wbcms_dependency_checks'));
    $this->assertCount(1, Schema::getForeignKeys('wbcms_dependency_changes'));
    $this->assertTrue(Schema::hasIndex('wbcms_dependency_findings', 'wbcms_dep_finding_identity_uq'));
    DB::table('wbcms_system_update_runs')->where('id', $run)->delete();
    $this->assertSame(0, DB::table('wbcms_dependency_checks')->count());
  }
}
