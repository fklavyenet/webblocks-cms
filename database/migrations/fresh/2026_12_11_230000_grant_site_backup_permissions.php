<?php

use Illuminate\Database\Migrations\Migration;
use WebBlocks\Cms\Support\Access\SiteBackupGrants;

return new class extends Migration
{
  public function up(): void
  {
    (new SiteBackupGrants)->migrate();
  }

  public function down(): void
  {
    // Permission edits made after adoption must not be overwritten on rollback.
  }
};
