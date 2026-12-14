<?php

use Illuminate\Database\Migrations\Migration;
use WebBlocks\Cms\Support\Extensions\ExtensionInstallationSchema;

return new class extends Migration
{
  public function up(): void
  {
    ExtensionInstallationSchema::ensure();
  }

  public function down(): void
  {
    // Keep recorded dates; migration rollback cannot reconstruct them.
  }
};
