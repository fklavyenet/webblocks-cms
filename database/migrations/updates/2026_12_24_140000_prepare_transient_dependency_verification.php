<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
  public function up(): void
  {
    if (! Schema::hasColumn('wbcms_system_update_runs', 'dependency_verification_protocol')) {
      Schema::table('wbcms_system_update_runs', fn (Blueprint $table) => $table->unsignedSmallInteger('dependency_verification_protocol')->nullable());
    }
  }

  public function down(): void {} // A rollback must retain the owning engine's recovery identity.
};
