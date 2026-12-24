<?php

use Illuminate\Database\Migrations\Migration;
use WebBlocks\Cms\Support\System\Updates\DependencyAuditRetirement;

/** Cutover release only: publish after the preparation engine and restart boundary. */
return new class extends Migration
{
  public function up(): void
  {
    app(DependencyAuditRetirement::class)->execute();
  }

  public function down(): void {} // Removed advisory history is not recreated on rollback.
};
