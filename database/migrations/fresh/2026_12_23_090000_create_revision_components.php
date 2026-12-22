<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use WebBlocks\Cms\Support\Revisions\RevisionGraphSchema;
use WebBlocks\Cms\Support\Revisions\RevisionGraphStore;

return new class extends Migration
{
  public function up(): void
  {
    RevisionGraphSchema::ensure(fresh: true);
  }

  public function down(): void
  {
    // Fresh installation rollback removes its dependent tables before the base schema.
    // The independently shipped update migration deliberately retains historical data.
    foreach (['revision_maintenance_targets', 'revision_maintenance', 'revision_admission',
      'revision_manifests', 'revision_component_links', ...array_map(RevisionGraphSchema::table(...), array_keys(RevisionGraphSchema::definitions())),
      'revision_components', 'revision_owner_states'] as $name) {
      Schema::dropIfExists(str_starts_with($name, 'wbcms_') ? $name : 'wbcms_'.$name);
    }
    app(RevisionGraphStore::class)->clear();
  }
};
