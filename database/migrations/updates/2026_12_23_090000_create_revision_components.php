<?php

use Illuminate\Database\Migrations\Migration;
use WebBlocks\Cms\Support\Revisions\RevisionGraphSchema;

return new class extends Migration
{
  public function up(): void
  {
    RevisionGraphSchema::ensure();
  }

  public function down(): void
  {
    // Retain readable history. Reinstalling an old writer is not a data rollback.
  }
};
