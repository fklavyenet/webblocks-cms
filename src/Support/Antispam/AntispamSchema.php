<?php

namespace WebBlocks\Cms\Support\Antispam;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class AntispamSchema
{
  public static function ensure(): void
  {
    if (! Schema::hasTable('wbcms_antispam_sites')) {
      Schema::create('wbcms_antispam_sites', function (Blueprint $t): void {
        $t->unsignedBigInteger('site_id')->primary();
        $t->boolean('enabled')->default(false);
        $t->string('origin', 255);
        $t->text('api_key');
        $t->timestamps();
      });
    }
    if (! Schema::hasTable('wbcms_contact_antispam')) {
      Schema::create('wbcms_contact_antispam', function (Blueprint $t): void {
        $t->unsignedBigInteger('contact_message_id')->primary();
        $t->unsignedBigInteger('site_id');
        $t->uuid('reference');
        $t->char('binding_hash', 64);
        $t->char('input_hash', 64);
        $t->unsignedInteger('elapsed_seconds')->nullable();
        $t->unsignedSmallInteger('local_score');
        $t->uuid('assessment_id')->nullable();
        $t->unsignedSmallInteger('remote_score')->nullable();
        $t->string('decision', 12)->nullable();
        $t->string('engine_version', 100)->nullable();
        $t->string('model_version', 100)->nullable();
        $t->string('feature_version', 100)->nullable();
        $t->boolean('model_ready')->nullable();
        $t->boolean('test_mode')->nullable();
        $t->string('error_code', 32)->nullable();
        $t->timestamp('moderated_at')->nullable();
        $t->timestamps();
      });
    }
    if (! Schema::hasTable('wbcms_antispam_feedback')) {
      Schema::create('wbcms_antispam_feedback', function (Blueprint $t): void {
        $t->id();
        $t->unsignedBigInteger('contact_message_id');
        $t->unsignedInteger('revision');
        $t->string('label', 4);
        $t->timestamp('delivered_at')->nullable();
        $t->string('error_code', 32)->nullable();
        $t->timestamps();
      });
    }
    // Keys are separate from CREATE so retry repairs partially committed MySQL DDL.
    self::unique('wbcms_contact_antispam', ['reference'], 'as_contact_ref_uq');
    self::unique('wbcms_contact_antispam', ['assessment_id'], 'as_contact_assessment_uq');
    self::unique('wbcms_antispam_feedback', ['contact_message_id', 'revision'], 'as_feedback_revision_uq');
    self::foreign('wbcms_antispam_sites', 'site_id', 'wbcms_sites', 'id', 'as_site_fk');
    self::foreign('wbcms_contact_antispam', 'site_id', 'wbcms_sites', 'id', 'as_contact_site_fk');
    self::foreign('wbcms_contact_antispam', 'contact_message_id', 'wbcms_contact_messages', 'id', 'as_contact_msg_fk');
    self::foreign('wbcms_antispam_feedback', 'contact_message_id', 'wbcms_contact_antispam', 'contact_message_id', 'as_feedback_msg_fk');
  }

  public static function rollbackUnused(): void
  {
    $tables = ['wbcms_antispam_feedback', 'wbcms_contact_antispam', 'wbcms_antispam_sites'];
    foreach ($tables as $table) {
      if (Schema::hasTable($table) && DB::table($table)->exists()) {
        throw new \RuntimeException('Antispam contains saved data. Restore a verified backup instead of rolling back its schema.');
      }
    }
    foreach ($tables as $table) {
    Schema::dropIfExists($table);
    }
  }

  private static function unique(string $table, array $columns, string $name): void
  {
    if (! collect(Schema::getIndexes($table))->contains(fn ($i) => $i['unique'] && $i['columns'] === $columns)) {
      Schema::table($table, fn (Blueprint $t) => $t->unique($columns, $name));
    }
  }

  private static function foreign(string $table, string $column, string $target, string $key, string $name): void
  {
    if (! collect(Schema::getForeignKeys($table))->contains(fn ($fk) => $fk['columns'] === [$column])) {
      Schema::table($table, fn (Blueprint $t) => $t->foreign($column, $name)->references($key)->on($target)->cascadeOnDelete());
    }
  }
}
