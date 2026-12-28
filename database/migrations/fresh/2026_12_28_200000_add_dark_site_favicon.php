<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
  public function up(): void
  {
    if (! Schema::hasTable('wbcms_sites') || ! Schema::hasTable('wbcms_media')) {
      return;
    }
    if (! Schema::hasColumn('wbcms_sites', 'dark_favicon_media_id')) {
      Schema::table('wbcms_sites', function (Blueprint $table): void {
        $table->unsignedBigInteger('dark_favicon_media_id')->nullable();
      });
    }
    // A previous MySQL run may have committed the column before the constraint.
    if (! collect(Schema::getForeignKeys('wbcms_sites'))->contains('columns', ['dark_favicon_media_id'])) {
      Schema::table('wbcms_sites', function (Blueprint $table): void {
        $table->foreign('dark_favicon_media_id', 'wb_site_dark_icon_fk')
          ->references('id')->on('wbcms_media')->nullOnDelete();
      });
    }
  }

  public function down(): void
  {
    // Preserve authored site branding on package rollback.
  }
};
