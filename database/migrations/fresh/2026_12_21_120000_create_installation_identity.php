<?php

use Illuminate\Database\Migrations\Migration;
use WebBlocks\Cms\Support\Installation\InstallationSchema;

return new class extends Migration
{
  public function up(): void
  {
    InstallationSchema::ensure();
  }

  public function down(): void
  {
    InstallationSchema::rollbackUnused();
  }
};
