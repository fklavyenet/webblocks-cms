<?php

use Illuminate\Database\Migrations\Migration;
use WebBlocks\Cms\Support\Installation\InstallationSchema;

return new class extends Migration
{
  public function up(): void
  {
    InstallationSchema::migrate();
  }

  public function down(): void
  {
    // The UUID remains in system settings. Do not recreate retired tracking tables.
  }
};
