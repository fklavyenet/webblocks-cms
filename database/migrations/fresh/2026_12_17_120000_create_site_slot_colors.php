<?php

use Illuminate\Database\Migrations\Migration;
use WebBlocks\Cms\Support\Appearance\SlotColorSchema;

return new class extends Migration
{
  public function up(): void
  {
    SlotColorSchema::ensure();
  }

  public function down(): void
  {
    SlotColorSchema::rollbackUnused();
  }
};
