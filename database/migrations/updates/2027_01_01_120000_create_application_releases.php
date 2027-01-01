<?php

use Illuminate\Database\Migrations\Migration;
use WebBlocks\Cms\Support\Applications\ApplicationReleaseSchema;

return new class extends Migration
{
  public function up(): void
  {
    ApplicationReleaseSchema::up();
  }

  public function down(): void
  {
    // Preserve verified rollback receipts.
  }
};
