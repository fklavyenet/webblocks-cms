<?php

use Illuminate\Database\Migrations\Migration;
use WebBlocks\Cms\Support\Seo\SeoAuditScopeSchema;

return new class extends Migration
{
  public function up(): void
  {
    SeoAuditScopeSchema::ensure();
  }

  public function down(): void
  {
    // Retain the declared scope of saved historical evidence.
  }
};
