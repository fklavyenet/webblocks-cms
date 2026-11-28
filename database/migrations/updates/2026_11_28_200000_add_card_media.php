<?php

use Illuminate\Database\Migrations\Migration;
use WebBlocks\Cms\Support\Blocks\CoreBlockTypeCatalogSyncer;
use WebBlocks\Cms\Support\Relational\PersistentSchema;
use WebBlocks\Cms\Support\Relational\StructuredSettingsSchema;

return new class extends Migration
{
  public function up(): void
  {
    StructuredSettingsSchema::ensure();
    PersistentSchema::ensure();
    app(CoreBlockTypeCatalogSyncer::class)->sync();
  }

  public function down(): void
  {
    // Retain authored images and typed values on rollback.
  }
};
