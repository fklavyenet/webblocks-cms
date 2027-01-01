<?php

use Illuminate\Database\Migrations\Migration;
use WebBlocks\Cms\Support\Extensions\Ownership\OwnershipSchema;

return new class extends Migration
{
  public function up(): void
  {
    OwnershipSchema::up();
  }

  public function down(): void
  {
    // Rollback preserves the observation history and never removes package data.
  }
};
