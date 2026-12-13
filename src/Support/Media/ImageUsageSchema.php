<?php

namespace WebBlocks\Cms\Support\Media;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use WebBlocks\Cms\Support\Relational\PersistentDocuments;
use WebBlocks\Cms\Support\Relational\StructuredSettings;

/** Additive, retry-safe upgrade for the typed live and revision settings. */
final class ImageUsageSchema
{
  public static function ensure(): void
  {
    foreach (['wbcms_block_media_settings', 'wbcms_snapshot_block_media_settings'] as $name) {
      if (! Schema::hasTable($name)) {
        continue;
      }
      foreach (['image_usage', 'image_usage_kind', 'image_usage_text'] as $column) {
        if (! Schema::hasColumn($name, $column)) {
          Schema::table($name, function (Blueprint $table) use ($column): void {
            $column === 'image_usage_kind' ? $table->string($column, 12)->nullable() : $table->longText($column)->nullable();
          });
        }
      }
    }
    app(StructuredSettings::class)->clearAvailability();
    app(PersistentDocuments::class)->clear();
  }
}
