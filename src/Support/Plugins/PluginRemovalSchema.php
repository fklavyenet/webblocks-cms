<?php

namespace WebBlocks\Cms\Support\Plugins;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use WebBlocks\Cms\Support\Jobs\PluginJobs;

final class PluginRemovalSchema
{
  public static function up(): void
  {
    if (! Schema::hasTable('wbcms_plugin_block_owners')) {
      Schema::create('wbcms_plugin_block_owners', function (Blueprint $t): void {
        $t->unsignedBigInteger('block_type_id')->primary();
        $t->string('plugin_handle');
        $t->string('plugin_version');
        $t->string('block_handle');
      });
    }
    // MySQL adds the FK separately. A failed ALTER must be retried on the next run.
    if (! collect(Schema::getForeignKeys('wbcms_plugin_block_owners'))->contains('columns', ['block_type_id'])) {
      Schema::table('wbcms_plugin_block_owners', function (Blueprint $t): void {
        $t->foreign('block_type_id', 'wbcms_owner_type_fk')->references('id')->on('wbcms_block_types')->cascadeOnDelete();
      });
    }
    if (! Schema::hasTable('wbcms_plugin_job_history')) {
      Schema::create('wbcms_plugin_job_history', function (Blueprint $t): void {
        $t->uuid('generation');
        $t->string('job_key', 120);
        $t->boolean('automatic');
        $t->timestamp('paused_at');
        $t->primary(['generation', 'job_key'], 'wbcms_job_history_pk');
      });
    }
    if (! Schema::hasColumn('wbcms_job_runs', 'plugin_generation')) {
      Schema::table('wbcms_job_runs', fn (Blueprint $t) => $t->uuid('plugin_generation')->nullable());
    }
    if (! Schema::hasColumn('wbcms_plugin_lifecycles', 'package_digest')) {
      Schema::table('wbcms_plugin_lifecycles', fn (Blueprint $t) => $t->char('package_digest', 64)->nullable());
    }
    if (! Schema::hasTable('wbcms_plugin_generations')) {
      Schema::create('wbcms_plugin_generations', function (Blueprint $t): void {
        $t->string('handle')->primary();
        $t->uuid('generation');
        $t->boolean('enabled');
      });
    }
    PluginBlockOwnership::backfill();
    $root = app(InstalledPluginRepository::class)->rootPath();
    $disabled = DB::table('wbcms_plugin_lifecycles')->where('root_hash', hash('sha256', realpath($root) ?: $root))
      ->where('version', '')->whereNotNull('disabled_at')->pluck('handle');
    foreach ($disabled as $handle) {
      if (PluginDefinition::isValidHandle($handle) && PluginJobs::current($handle) === null) {
        PluginJobs::retire($handle);
      }
    }
  }
}
