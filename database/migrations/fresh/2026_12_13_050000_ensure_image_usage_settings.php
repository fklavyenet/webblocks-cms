<?php

use Illuminate\Database\Migrations\Migration;
use WebBlocks\Cms\Support\Media\ImageUsageSchema;

return new class extends Migration
{
  public function up(): void
  {
    ImageUsageSchema::ensure();
  }

  public function down(): void
  {
    // Retain authored image purposes and historical revision values.
  }
};
