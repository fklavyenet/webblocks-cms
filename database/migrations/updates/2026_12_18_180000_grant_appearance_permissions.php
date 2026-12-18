<?php

use Illuminate\Database\Migrations\Migration;
use WebBlocks\Cms\Support\Access\AppearanceGrants;

return new class extends Migration
{
  public function up(): void
  {
    (new AppearanceGrants)->migrate();
  }

  public function down(): void
  {
    // Preserve subsequent permission edits and assignments.
  }
};
