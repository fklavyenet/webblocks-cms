<?php

namespace WebBlocks\Cms\Support\Blocks;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use WebBlocks\Cms\Support\Appearance\BlockStyleCatalog;
use WebBlocks\Cms\Support\Relational\PersistentDocuments;
use WebBlocks\Cms\Support\Relational\StructuredSettings;

final class NavbarLogoSchema
{
  public static function ensure(): void
  {
    // Independent nullable columns make partially committed MySQL DDL retry-safe.
    foreach (['wbcms_block_navigation_settings', 'wbcms_snapshot_block_navigation_settings'] as $name) {
      if (! Schema::hasTable($name)) {
        continue;
      }
      foreach ([...array_keys(NavbarLogo::WIDTHS), 'logo_position'] as $field) {
        foreach ([$field, $field.'_kind', $field.'_text'] as $column) {
          if (! Schema::hasColumn($name, $column)) {
            Schema::table($name, function (Blueprint $table) use ($column, $field): void {
              match ($column) {
                $field => $field === 'logo_position' ? $table->longText($column)->nullable() : $table->bigInteger($column)->nullable(),
                $field.'_kind' => $table->string($column, 12)->nullable(),
                default => $table->longText($column)->nullable(),
              };
            });
          }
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
