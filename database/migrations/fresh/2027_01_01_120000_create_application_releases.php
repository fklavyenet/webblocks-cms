<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use WebBlocks\Cms\Support\Applications\ApplicationReleaseSchema;

return new class extends Migration
{
  public function up(): void
  {
    ApplicationReleaseSchema::up();
  }

  public function down(): void
  {
    Schema::dropIfExists(ApplicationReleaseSchema::TABLE);
  }
};
