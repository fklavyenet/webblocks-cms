<?php

namespace WebBlocks\Cms\Support\Appearance;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use WebBlocks\Cms\Support\PublicRendering\RequestMemo;

final class SlotColorSchema
{
  public const TABLE = 'wbcms_site_slot_colors';

  public static function ensure(): void
  {
    if (! Schema::hasTable(self::TABLE)) {
      Schema::create(self::TABLE, function (Blueprint $table): void {
        $table->id();
        $table->unsignedBigInteger('site_id');
        $table->unsignedBigInteger('slot_type_id');
        $table->string('mode', 8);
        $table->char('background', 7)->nullable();
        $table->char('text', 7)->nullable();
        $table->unsignedBigInteger('revision');
      });
    }
    // MySQL can commit CREATE TABLE before a subsequent constraint fails.
    if (! collect(Schema::getIndexes(self::TABLE))->contains(fn ($index) => $index['unique'] && $index['columns'] === ['site_id', 'slot_type_id', 'mode'])) {
      Schema::table(self::TABLE, fn (Blueprint $table) => $table->unique(['site_id', 'slot_type_id', 'mode'], 'slot_color_scope_uq'));
    }
    foreach (['site_id' => ['wbcms_sites', 'slot_color_site_fk'], 'slot_type_id' => ['wbcms_slot_types', 'slot_color_type_fk']] as $column => [$target, $name]) {
      if (! collect(Schema::getForeignKeys(self::TABLE))->contains(fn ($key) => $key['columns'] === [$column])) {
        Schema::table(self::TABLE, fn (Blueprint $table) => $table->foreign($column, $name)->references('id')->on($target)->cascadeOnDelete());
      }
    }
    app(RequestMemo::class)->clear();
  }

  public static function rollbackUnused(): void
  {
    if (Schema::hasTable(self::TABLE) && DB::table(self::TABLE)->exists()) {
      throw new \RuntimeException('Slot colors contain saved data. Restore a verified backup instead of rolling back their schema.');
    }
    Schema::dropIfExists(self::TABLE);
    app(RequestMemo::class)->clear();
  }
}
