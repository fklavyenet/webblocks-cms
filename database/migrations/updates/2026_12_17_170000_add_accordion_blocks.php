<?php

use Illuminate\Database\Migrations\Migration;
use WebBlocks\Cms\Support\Blocks\AccordionSchema;

return new class extends Migration
{
  public function up(): void
  {
    AccordionSchema::ensure();
  }

  public function down(): void
  {
    // Preserve authored blocks, settings and independent revision snapshots.
  }
};
