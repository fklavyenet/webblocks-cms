<?php

namespace WebBlocks\Cms\Support\Applications;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

final class ApplicationReleaseSchema
{
  public const TABLE = 'wbcms_application_releases';

  public static function up(): void
  {
    if (! Schema::hasTable(self::TABLE)) {
      Schema::create(self::TABLE, function (Blueprint $table): void {
        $table->id();
        $table->unsignedBigInteger('site_id');
        $table->unsignedBigInteger('application_id');
        $table->string('handle', 63);
        $table->string('version', 64);
        $table->string('cms_version', 64);
        $table->char('sha256', 64);
        $table->unsignedInteger('size_bytes');
        $table->text('release_notes');
        foreach (['locale', 'resize', 'navigation', 'guest_progress'] as $feature) {
          $table->string($feature, 8)->nullable();
        }
        $table->timestamp('installed_at');
        $table->timestamp('activated_at')->nullable();
      });
    }

    // MySQL can commit CREATE before any of the following ALTERs.
    if (! Schema::hasIndex(self::TABLE, 'war_version')) {
      Schema::table(self::TABLE, fn (Blueprint $t) => $t->unique(['site_id', 'application_id', 'version'], 'war_version'));
    }
    foreach (['site_id' => 'sites', 'application_id' => 'embedded_applications'] as $column => $parent) {
      if (! collect(Schema::getForeignKeys(self::TABLE))->contains('columns', [$column])) {
        Schema::table(self::TABLE, fn (Blueprint $t) => $t->foreign($column, 'war_'.$column)->references('id')->on('wbcms_'.$parent)->cascadeOnDelete());
      }
    }
  }
}
