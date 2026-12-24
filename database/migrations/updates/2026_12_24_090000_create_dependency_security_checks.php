<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
  public function up(): void
  {
    if (! Schema::hasColumn('wbcms_system_update_runs', 'operation_kind')) {
      Schema::table('wbcms_system_update_runs', fn (Blueprint $t) => $t->string('operation_kind', 30)->default('cms'));
    }
    if (! Schema::hasColumn('wbcms_admin_update_operations', 'operation_kind')) {
      Schema::table('wbcms_admin_update_operations', fn (Blueprint $t) => $t->string('operation_kind', 30)->default('cms'));
    }
    foreach (['input_fingerprint', 'dependency_original_manifest_sha256', 'dependency_original_lock_sha256', 'dependency_original_installed_sha256', 'dependency_original_vendor_sha256'] as $column) {
      if (! Schema::hasColumn('wbcms_admin_update_operations', $column)) {
        Schema::table('wbcms_admin_update_operations', fn (Blueprint $t) => $t->string($column, 64)->nullable());
      }
    }
    if (! Schema::hasColumn('wbcms_admin_update_operations', 'dependency_snapshot_state')) {
      Schema::table('wbcms_admin_update_operations', fn (Blueprint $t) => $t->string('dependency_snapshot_state', 30)->nullable());
    }
    $operationColumns = collect(Schema::getColumns('wbcms_admin_update_operations'))->keyBy('name');
    if (isset($operationColumns['checksum_sha256']) && ! $operationColumns['checksum_sha256']['nullable']) {
      Schema::table('wbcms_admin_update_operations', fn (Blueprint $t) => $t->string('checksum_sha256', 64)->nullable()->change());
    }
    if (isset($operationColumns['user_id']) && ! $operationColumns['user_id']['nullable']) {
      Schema::table('wbcms_admin_update_operations', fn (Blueprint $t) => $t->unsignedBigInteger('user_id')->nullable()->change());
    }
    if (! Schema::hasTable('wbcms_dependency_checks')) {
      Schema::create('wbcms_dependency_checks', function (Blueprint $t): void {
        $t->id();
        $t->uuid('operation_id')->nullable();
        $t->unsignedBigInteger('system_update_run_id')->nullable();
        $t->string('stage', 30);
        $t->string('scope', 20);
        $t->string('actor_type', 20)->default('worker');
        $t->unsignedBigInteger('actor_id')->nullable();
        $t->string('reason', 1000)->nullable();
        $t->string('status', 30);
        $t->string('failure_code', 40)->nullable();
        $t->string('composer_version', 40)->nullable();
        $t->string('composer_sha256', 64)->nullable();
        $t->string('policy_version', 30)->default('1');
        $t->string('manifest_sha256', 64);
        $t->string('lock_sha256', 64);
        $t->string('inventory_sha256', 64)->nullable();
        $t->unsignedInteger('finding_count')->default(0);
        $t->unsignedInteger('abandoned_count')->default(0);
        $t->timestamp('checked_at');
        $t->index(['system_update_run_id', 'stage'], 'wbcms_dep_check_run_stage_idx');
        $t->index('operation_id', 'wbcms_dep_check_operation_idx');
        $t->foreign('system_update_run_id', 'wbcms_dep_check_run_fk')->references('id')->on('wbcms_system_update_runs')->cascadeOnDelete();
        $t->foreign('operation_id', 'wbcms_dep_check_operation_fk')->references('id')->on('wbcms_admin_update_operations')->cascadeOnDelete();
      });
    }
    if (! Schema::hasTable('wbcms_dependency_findings')) {
      Schema::create('wbcms_dependency_findings', function (Blueprint $t): void {
        $t->id();
        $t->unsignedBigInteger('check_id');
        $t->string('package_name', 190);
        $t->string('package_version', 80);
        $t->string('scope', 20);
        $t->string('advisory_id', 190);
        $t->string('finding_kind', 20)->default('advisory');
        $t->string('severity', 20);
        $t->text('affected_versions');
        $t->unique(['check_id', 'package_name', 'advisory_id'], 'wbcms_dep_finding_identity_uq');
        $t->foreign('check_id', 'wbcms_dep_finding_check_fk')->references('id')->on('wbcms_dependency_checks')->cascadeOnDelete();
      });
    }
    if (! Schema::hasTable('wbcms_dependency_changes')) {
      Schema::create('wbcms_dependency_changes', function (Blueprint $t): void {
        $t->id();
        $t->unsignedBigInteger('check_id');
        $t->string('package_name', 190);
        $t->string('scope', 20);
        $t->string('from_version', 80)->nullable();
        $t->string('to_version', 80)->nullable();
        $t->string('reason', 30);
        $t->unique(['check_id', 'package_name'], 'wbcms_dep_change_package_uq');
        $t->foreign('check_id', 'wbcms_dep_change_check_fk')->references('id')->on('wbcms_dependency_checks')->cascadeOnDelete();
      });
    }
    if (! Schema::hasColumn('wbcms_dependency_checks', 'composer_sha256')) {
      Schema::table('wbcms_dependency_checks', fn (Blueprint $t) => $t->string('composer_sha256', 64)->nullable());
    }
    if (! Schema::hasColumn('wbcms_dependency_checks', 'failure_code')) {
      Schema::table('wbcms_dependency_checks', fn (Blueprint $t) => $t->string('failure_code', 40)->nullable());
    }
    foreach (['actor_type', 'actor_id', 'reason'] as $column) {
      if (! Schema::hasColumn('wbcms_dependency_checks', $column)) {
        Schema::table('wbcms_dependency_checks', function (Blueprint $t) use ($column): void {
          match ($column) {
            'actor_type' => $t->string($column, 20)->default('worker'),
            'actor_id' => $t->unsignedBigInteger($column)->nullable(),
            'reason' => $t->string($column, 1000)->nullable(),
          };
        });
      }
    }
    if (! Schema::hasColumn('wbcms_dependency_findings', 'finding_kind')) {
      Schema::table('wbcms_dependency_findings', fn (Blueprint $t) => $t->string('finding_kind', 20)->default('advisory'));
    }
    // MySQL can commit CREATE TABLE before a later index/FK statement fails.
    // A retry repairs those missing constraints without replacing saved rows.
    foreach ([
      ['wbcms_dependency_checks', 'system_update_run_id', 'wbcms_system_update_runs', 'wbcms_dep_check_run_fk'],
      ['wbcms_dependency_checks', 'operation_id', 'wbcms_admin_update_operations', 'wbcms_dep_check_operation_fk'],
      ['wbcms_dependency_findings', 'check_id', 'wbcms_dependency_checks', 'wbcms_dep_finding_check_fk'],
      ['wbcms_dependency_changes', 'check_id', 'wbcms_dependency_checks', 'wbcms_dep_change_check_fk'],
    ] as [$table, $column, $parent, $name]) {
      $exists = collect(Schema::getForeignKeys($table))->contains(fn ($key) => $key['columns'] === [$column] && $key['foreign_table'] === $parent);
      if (! $exists) {
        Schema::table($table, fn (Blueprint $t) => $t->foreign($column, $name)->references('id')->on($parent)->cascadeOnDelete());
      }
    }
    foreach ([
      ['wbcms_dependency_checks', ['system_update_run_id', 'stage'], 'wbcms_dep_check_run_stage_idx', false],
      ['wbcms_dependency_checks', ['operation_id'], 'wbcms_dep_check_operation_idx', false],
      ['wbcms_dependency_findings', ['check_id', 'package_name', 'advisory_id'], 'wbcms_dep_finding_identity_uq', true],
      ['wbcms_dependency_changes', ['check_id', 'package_name'], 'wbcms_dep_change_package_uq', true],
    ] as [$table, $columns, $name, $unique]) {
      if (! Schema::hasIndex($table, $name)) {
        Schema::table($table, fn (Blueprint $t) => $unique ? $t->unique($columns, $name) : $t->index($columns, $name));
      }
    }
  }

  // Security and recovery evidence is preserved when a product is downgraded.
  public function down(): void {}
};
