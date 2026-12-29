<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
  public function up(): void
  {
    if (Schema::hasTable('wbcms_sites') && ! Schema::hasColumn('wbcms_sites', 'maintenance_mode')) {
      Schema::table('wbcms_sites', function (Blueprint $table): void {
        $table->boolean('maintenance_mode')->default(false);
      });
    }
  }

  public function down(): void
  {
    // Preserve the operator's access setting across a package rollback.
  }
};
