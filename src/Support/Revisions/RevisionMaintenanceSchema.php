<?php

namespace WebBlocks\Cms\Support\Revisions;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class RevisionMaintenanceSchema
{
  public const TABLES = ['revision_admission', 'revision_maintenance', 'revision_maintenance_targets'];

  public static function ensure(): void
  {
    if (! Schema::hasTable('wbcms_revision_admission')) {
      Schema::create('wbcms_revision_admission', function (Blueprint $table): void {
        $table->unsignedTinyInteger('id')->primary();
        $table->unsignedBigInteger('epoch')->default(0);
      });
    }
    DB::table('wbcms_revision_admission')->insertOrIgnore(['id' => 1, 'epoch' => 0]);
    if (! Schema::hasTable('wbcms_revision_maintenance')) {
      Schema::create('wbcms_revision_maintenance', function (Blueprint $table): void {
        $table->foreignId('run_id')->primary()->constrained('wbcms_job_runs', indexName: 'rev_work_run')->cascadeOnDelete();
        $table->string('scope_type', 16);
        $table->unsignedBigInteger('site_id')->nullable();
        $table->string('owner_kind', 16);
        $table->unsignedBigInteger('owner_id')->nullable();
        $table->unsignedSmallInteger('page_keep')->nullable();
        $table->unsignedSmallInteger('shared_keep')->nullable();
        $table->boolean('activate_limit');
        $table->char('preview_hash', 64);
        $table->unsignedBigInteger('page_watermark')->default(0);
        $table->unsignedBigInteger('shared_watermark')->default(0);
        $table->unsignedBigInteger('epoch');
        $table->timestamp('admitted_until')->nullable();
        $table->unsignedBigInteger('target_cursor')->default(0);
        $table->unsignedBigInteger('deleted_revisions')->default(0);
        $table->unsignedBigInteger('converted_revisions')->default(0);
      });
    }
    foreach (['page_watermark', 'shared_watermark'] as $column) {
      if (! Schema::hasColumn('wbcms_revision_maintenance', $column)) {
        Schema::table('wbcms_revision_maintenance', fn (Blueprint $table) => $table->unsignedBigInteger($column)->default(0));
      }
    }
    if (! Schema::hasTable('wbcms_revision_maintenance_targets')) {
      Schema::create('wbcms_revision_maintenance_targets', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('run_id')->constrained('wbcms_job_runs', indexName: 'rev_target_run')->cascadeOnDelete();
        $table->string('owner_kind', 16);
        $table->unsignedBigInteger('owner_id');
        $table->index(['run_id', 'id'], 'rev_target_cursor');
      });
    }
  }
}
