<?php

namespace WebBlocks\Cms\Support\Appearance;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Support\PublicRendering\RequestMemo;

final class AppearanceSchema
{
  public const TABLES = ['style_properties', 'style_options', 'style_labels', 'style_option_labels', 'style_contexts', 'style_profiles', 'style_defaults', 'site_style_state', 'site_style_values', 'site_style_events'];

  public static function ensure(): void
  {
    self::create('style_properties', function (Blueprint $t): void {
      $t->id();
      $t->foreignId('block_type_id')->constrained('wbcms_block_types', indexName: 'sty_prop_type_fk')->restrictOnDelete();
      $t->string('property_key', 63);
      $t->string('part_key', 32)->default('root');
      $t->string('binding_key', 40);
      $t->string('control_key', 16);
      $t->string('value_kind', 16);
      $t->string('label_key', 100);
      $t->string('group_key', 32)->default('surface');
      $t->unsignedSmallInteger('group_order')->default(0);
      $t->decimal('minimum', 10, 3)->nullable();
      $t->decimal('maximum', 10, 3)->nullable();
      $t->decimal('step', 10, 3)->nullable();
      $t->string('unit', 8)->default('');
      $t->unsignedSmallInteger('sort_order')->default(0);
      $t->unsignedInteger('schema_version')->default(1);
      $t->string('owner', 100)->default('core');
      $t->boolean('is_enabled')->default(true);
      $t->unique(['block_type_id', 'property_key'], 'sty_prop_key_uq');
    });
    self::create('style_options', function (Blueprint $t): void {
      $t->id();
      $t->foreignId('property_id')->constrained('wbcms_style_properties', indexName: 'sty_opt_prop_fk')->cascadeOnDelete();
      $t->string('value', 100);
      $t->string('label_key', 100);
      $t->unsignedSmallInteger('sort_order')->default(0);
      $t->unique(['property_id', 'value'], 'sty_opt_val_uq');
    });
    self::create('style_labels', function (Blueprint $t): void {
      $t->id();
      $t->foreignId('property_id')->constrained('wbcms_style_properties', indexName: 'sty_label_prop_fk')->cascadeOnDelete();
      $t->string('locale', 20);
      $t->string('label', 190);
      $t->string('help', 1000)->nullable();
      $t->unique(['property_id', 'locale'], 'sty_label_lang_uq');
    });
    self::create('style_contexts', function (Blueprint $t): void {
      $t->id();
      $t->foreignId('property_id')->constrained('wbcms_style_properties', indexName: 'sty_ctx_prop_fk')->restrictOnDelete();
      $t->string('variant', 32)->default('all');
      $t->string('mode', 8)->default('all');
      $t->string('state', 16)->default('normal');
      $t->string('viewport', 8)->default('all');
      $t->unique(['property_id', 'variant', 'mode', 'state', 'viewport'], 'sty_ctx_key_uq');
    });
    self::create('style_option_labels', function (Blueprint $t): void {
      $t->id();
      $t->foreignId('option_id')->constrained('wbcms_style_options', indexName: 'sty_opt_label_fk')->cascadeOnDelete();
      $t->string('locale', 20);
      $t->string('label', 190);
      $t->unique(['option_id', 'locale'], 'sty_opt_label_lang_uq');
    });
    self::create('style_profiles', function (Blueprint $t): void {
      $t->id();
      $t->string('preset', 32)->nullable()->unique('sty_prof_preset_uq');
      $t->foreignId('theme_version_id')->nullable()->unique('sty_prof_theme_uq')->constrained('wbcms_theme_versions', indexName: 'sty_prof_theme_fk')->cascadeOnDelete();
    });
    self::create('style_defaults', function (Blueprint $t): void {
      $t->id();
      $t->foreignId('profile_id')->constrained('wbcms_style_profiles', indexName: 'sty_def_prof_fk')->cascadeOnDelete();
      $t->foreignId('context_id')->constrained('wbcms_style_contexts', indexName: 'sty_def_ctx_fk')->restrictOnDelete();
      self::valueColumns($t);
      $t->unique(['profile_id', 'context_id'], 'sty_def_key_uq');
    });
    self::create('site_style_state', function (Blueprint $t): void {
      $t->foreignId('site_id')->primary()->constrained('wbcms_sites', indexName: 'sty_state_site_fk')->cascadeOnDelete();
      $t->unsignedBigInteger('revision')->default(0);
      $t->unsignedBigInteger('updated_by')->nullable();
      $t->timestamp('updated_at')->nullable();
    });
    self::create('site_style_values', function (Blueprint $t): void {
      $t->id();
      $t->foreignId('site_id')->constrained('wbcms_sites', indexName: 'sty_value_site_fk')->cascadeOnDelete();
      $t->foreignId('context_id')->constrained('wbcms_style_contexts', indexName: 'sty_value_ctx_fk')->restrictOnDelete();
      self::valueColumns($t);
      $t->unsignedBigInteger('revision');
      $t->unique(['site_id', 'context_id'], 'sty_value_key_uq');
    });
    self::create('site_style_events', function (Blueprint $t): void {
      $t->id();
      $t->foreignId('site_id')->constrained('wbcms_sites', indexName: 'sty_event_site_fk')->cascadeOnDelete();
      $t->unsignedBigInteger('revision');
      $t->string('block_type', 100);
      $t->unsignedBigInteger('actor_id')->nullable();
      $t->unsignedInteger('changed_count');
      $t->char('dependencies', 64);
      $t->timestamp('created_at');
      $t->unique(['site_id', 'revision'], 'sty_event_rev_uq');
    });
    self::repairUniqueKeys();
    self::repairForeignKeys();
    foreach (Site::PUBLIC_THEME_PRESETS as $preset) {
      DB::table('wbcms_style_profiles')->insertOrIgnore(['preset' => $preset]);
    }
    app(BlockStyleCatalog::class)->sync();
  }

  /** Remove an unused schema, but never erase saved design data during rollback. */
  public static function rollbackUnused(): void
  {
    foreach (['site_style_values', 'site_style_state', 'site_style_events', 'style_defaults', 'style_labels', 'style_option_labels'] as $table) {
      if (Schema::hasTable('wbcms_'.$table) && DB::table('wbcms_'.$table)->exists()) {
        throw new \RuntimeException('Appearance contains saved data. Restore a verified backup instead of rolling back its schema.');
      }
    }
    if (Schema::hasTable('wbcms_style_properties') && DB::table('wbcms_style_properties')->where(fn ($q) => $q->where('owner', '!=', 'core')->orWhere('is_enabled', false))->exists()) {
      throw new \RuntimeException('Appearance contains custom definitions. Restore a verified backup instead of rolling back its schema.');
    }
    foreach (['site_style_events', 'site_style_values', 'site_style_state', 'style_defaults', 'style_profiles', 'style_contexts', 'style_option_labels', 'style_labels', 'style_options', 'style_properties'] as $table) {
      Schema::dropIfExists('wbcms_'.$table);
    }
    app(RequestMemo::class)->clear();
  }

  private static function repairUniqueKeys(): void
  {
    foreach ([
      ['style_properties', ['block_type_id', 'property_key'], 'sty_prop_key_uq'],
      ['style_options', ['property_id', 'value'], 'sty_opt_val_uq'],
      ['style_labels', ['property_id', 'locale'], 'sty_label_lang_uq'],
      ['style_option_labels', ['option_id', 'locale'], 'sty_opt_label_lang_uq'],
      ['style_contexts', ['property_id', 'variant', 'mode', 'state', 'viewport'], 'sty_ctx_key_uq'],
      ['style_profiles', ['preset'], 'sty_prof_preset_uq'],
      ['style_profiles', ['theme_version_id'], 'sty_prof_theme_uq'],
      ['style_defaults', ['profile_id', 'context_id'], 'sty_def_key_uq'],
      ['site_style_values', ['site_id', 'context_id'], 'sty_value_key_uq'],
      ['site_style_events', ['site_id', 'revision'], 'sty_event_rev_uq'],
    ] as [$table, $columns, $name]) {
      $present = collect(Schema::getIndexes('wbcms_'.$table))->contains(fn ($index) => $index['unique'] && $index['columns'] === $columns);
      if (! $present) {
        Schema::table('wbcms_'.$table, fn (Blueprint $t) => $t->unique($columns, $name));
      }
    }
    if (! collect(Schema::getIndexes('wbcms_site_style_state'))->contains(fn ($index) => $index['primary'])) {
      Schema::table('wbcms_site_style_state', fn (Blueprint $t) => $t->primary('site_id', 'sty_state_pk'));
    }
  }

  private static function repairForeignKeys(): void
  {
    // MySQL may have committed CREATE TABLE before a later ADD CONSTRAINT failed.
    foreach ([
      ['style_properties', 'block_type_id', 'block_types', 'sty_prop_type_fk', 'restrict'],
      ['style_options', 'property_id', 'style_properties', 'sty_opt_prop_fk', 'cascade'],
      ['style_labels', 'property_id', 'style_properties', 'sty_label_prop_fk', 'cascade'],
      ['style_option_labels', 'option_id', 'style_options', 'sty_opt_label_fk', 'cascade'],
      ['style_contexts', 'property_id', 'style_properties', 'sty_ctx_prop_fk', 'restrict'],
      ['style_profiles', 'theme_version_id', 'theme_versions', 'sty_prof_theme_fk', 'cascade'],
      ['style_defaults', 'profile_id', 'style_profiles', 'sty_def_prof_fk', 'cascade'],
      ['style_defaults', 'context_id', 'style_contexts', 'sty_def_ctx_fk', 'restrict'],
      ['site_style_state', 'site_id', 'sites', 'sty_state_site_fk', 'cascade'],
      ['site_style_values', 'site_id', 'sites', 'sty_value_site_fk', 'cascade'],
      ['site_style_values', 'context_id', 'style_contexts', 'sty_value_ctx_fk', 'restrict'],
      ['site_style_events', 'site_id', 'sites', 'sty_event_site_fk', 'cascade'],
    ] as [$table, $column, $target, $name, $delete]) {
      $present = collect(Schema::getForeignKeys('wbcms_'.$table))->contains(fn ($key) => $key['columns'] === [$column] && $key['foreign_table'] === 'wbcms_'.$target);
      if (! $present) {
        Schema::table('wbcms_'.$table, fn (Blueprint $t) => $t->foreign($column, $name)->references('id')->on('wbcms_'.$target)->onDelete($delete));
      }
    }
  }

  private static function create(string $name, callable $columns): void
  {
    if (! Schema::hasTable('wbcms_'.$name)) {
      Schema::create('wbcms_'.$name, $columns);
    }
  }

  private static function valueColumns(Blueprint $t): void
  {
    $t->string('value_kind', 16);
    $t->char('colour_value', 7)->nullable();
    $t->decimal('number_value', 10, 3)->nullable();
    $t->string('text_value', 180)->nullable();
    $t->boolean('boolean_value')->nullable();
  }
}
