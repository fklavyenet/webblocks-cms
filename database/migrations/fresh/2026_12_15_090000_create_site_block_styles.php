<?php

use Illuminate\Database\Migrations\Migration;
use WebBlocks\Cms\Support\Appearance\AppearanceSchema;

return new class extends Migration
{
  public function up(): void
  {
    AppearanceSchema::ensure();
  }

  public function down(): void
  {
    AppearanceSchema::rollbackUnused();
  }
};
