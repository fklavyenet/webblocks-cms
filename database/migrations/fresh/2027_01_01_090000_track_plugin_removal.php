<?php

use Illuminate\Database\Migrations\Migration;
use WebBlocks\Cms\Support\Plugins\PluginRemovalSchema;

return new class extends Migration
{
  public function up(): void
  {
    PluginRemovalSchema::up();
  }

  public function down(): void
  {
    // Older runtimes can ignore this additive schema. Never discard ownership or history.
  }
};
