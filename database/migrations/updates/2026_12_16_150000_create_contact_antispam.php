<?php

use Illuminate\Database\Migrations\Migration;
use WebBlocks\Cms\Support\Antispam\AntispamSchema;

return new class extends Migration
{
  public function up(): void
  {
  AntispamSchema::ensure();
  }

  public function down(): void
  { /* Preserve site credentials and moderation history. */
  }
};
