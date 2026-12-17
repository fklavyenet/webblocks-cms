<?php

namespace WebBlocks\Cms\Support\Blocks;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use WebBlocks\Cms\Support\Appearance\BlockStyleCatalog;
use WebBlocks\Cms\Support\Relational\PersistentDocuments;
use WebBlocks\Cms\Support\Relational\StructuredSettings;

final class AccordionSchema
{
  public static function ensure(): void
  {
    // Each column is independent so retry also repairs partially committed MySQL DDL.
    foreach (['wbcms_block_navigation_settings', 'wbcms_snapshot_block_navigation_settings'] as $name) {
      if (! Schema::hasTable($name)) {
        continue;
      }
      foreach (['single_open', 'single_open_kind', 'single_open_text'] as $column) {
        if (! Schema::hasColumn($name, $column)) {
          Schema::table($name, function (Blueprint $table) use ($column): void {
            match ($column) {
              'single_open' => $table->boolean($column)->nullable(),
              'single_open_kind' => $table->string($column, 12)->nullable(),
              default => $table->longText($column)->nullable(),
            };
          });
        }
      }
    }
    if (Schema::hasTable('wbcms_block_types')) {
      foreach ((new CoreBlockTypeCatalogSyncer)->definitions() as $definition) {
        if (! in_array($definition['slug'], ['accordion', 'accordion-item'], true)) {
          continue;
        }
        $query = DB::table('wbcms_block_types')->where('slug', $definition['slug']);
        if ($query->exists()) {
          $query->update($definition + ['updated_at' => now()]);
        } else {
          DB::table('wbcms_block_types')->insert($definition + ['created_at' => now(), 'updated_at' => now()]);
        }
      }
    }
    app(StructuredSettings::class)->clearAvailability();
    app(PersistentDocuments::class)->clear();
    if (Schema::hasTable('wbcms_style_properties')) {
      app(BlockStyleCatalog::class)->sync();
    }
  }
}
