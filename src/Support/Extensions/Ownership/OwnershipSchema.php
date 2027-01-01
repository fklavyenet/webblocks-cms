<?php

namespace WebBlocks\Cms\Support\Extensions\Ownership;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use WebBlocks\Cms\Support\Database\RequestSchema;

final class OwnershipSchema
{
  public static function up(): void
  {
    self::table('installs', function (Blueprint $t): void {
      $t->char('root_hash', 64);
      $t->string('product', 32);
      $t->string('kind', 16);
      $t->string('handle', 190);
      $t->string('version', 190);
      $t->char('zip_sha256', 64)->nullable();
      $t->uuid('generation');
      $t->unsignedBigInteger('previous_id')->nullable();
      $t->unsignedSmallInteger('manifest_schema')->nullable();
      $t->string('status', 24);
      $t->timestamp('started_at');
      $t->timestamp('ended_at')->nullable();
    }, ['previous_id' => 'installs'], ['wxe_install_lookup' => ['root_hash', 'kind', 'handle']]);

    self::table('resources', function (Blueprint $t): void {
      $t->char('identity_hash', 64);
      $t->string('kind', 32);
      $t->string('locator', 190)->nullable();
      $t->string('verification', 32);
      $t->timestamp('first_seen_at');
      $t->timestamp('last_seen_at');
    }, unique: ['wxe_resource_identity' => ['identity_hash']]);

    self::table('owners', function (Blueprint $t): void {
      $t->unsignedBigInteger('install_id');
      $t->unsignedBigInteger('resource_id');
      $t->string('declaration_id', 96);
      $t->string('role', 16);
      $t->string('evidence', 32);
      $t->string('scope', 24);
      $t->string('sensitivity', 24);
      $t->string('retention', 16);
      $t->string('sharing', 16);
      $t->string('since', 64)->nullable();
      $t->string('until', 64)->nullable();
      $t->string('action', 16);
      $t->timestamp('valid_from');
      $t->timestamp('valid_until')->nullable();
    }, ['install_id' => 'installs', 'resource_id' => 'resources'], unique: ['wxe_owner_identity' => ['install_id', 'declaration_id', 'resource_id']]);

    self::table('bindings', function (Blueprint $t): void {
      $t->unsignedBigInteger('owner_id');
      $t->string('kind', 32);
      $t->string('reference', 190);
    }, ['owner_id' => 'owners'], unique: ['wxe_binding_identity' => ['owner_id', 'kind', 'reference']]);

    self::table('operations', function (Blueprint $t): void {
      $t->unsignedBigInteger('install_id');
      $t->unsignedBigInteger('actor_id')->nullable();
      $t->string('action', 24);
      $t->uuid('operation_key');
      $t->char('approval_digest', 64)->nullable();
      $t->string('status', 24);
      $t->timestamp('started_at');
      $t->timestamp('finished_at')->nullable();
      $t->string('result_code', 40)->nullable();
    }, ['install_id' => 'installs'], unique: ['wxe_operation_key' => ['operation_key']]);

    self::table('steps', function (Blueprint $t): void {
      $t->unsignedBigInteger('operation_id');
      $t->unsignedBigInteger('resource_id')->nullable();
      $t->string('stage', 24);
      $t->string('target', 190);
      $t->string('status', 32);
      $t->unsignedInteger('attempt')->default(1);
      $t->char('expected_hash', 64)->nullable();
      $t->char('observed_hash', 64)->nullable();
      $t->string('error_code', 40)->nullable();
      $t->timestamp('observed_at');
    }, ['operation_id' => 'operations', 'resource_id' => 'resources'], ['wxe_step_lookup' => ['operation_id', 'stage']]);

    app(RequestSchema::class)->clear();
    LegacyOwnership::backfill();
  }

  // A MySQL CREATE can succeed while its subsequent index or constraint ALTER fails.
  private static function table(string $suffix, callable $columns, array $foreign = [], array $indexes = [], array $unique = []): void
  {
    $name = 'wbcms_ext_'.$suffix;
    if (! Schema::hasTable($name)) {
      Schema::create($name, function (Blueprint $t) use ($columns): void {
        $t->id();
        $columns($t);
      });
    }
    foreach ($indexes + $unique as $key => $fields) {
      if (! Schema::hasIndex($name, $key)) {
        Schema::table($name, fn (Blueprint $t) => isset($unique[$key]) ? $t->unique($fields, $key) : $t->index($fields, $key));
      }
    }
    foreach ($foreign as $column => $parent) {
      if (! collect(Schema::getForeignKeys($name))->contains('columns', [$column])) {
        Schema::table($name, function (Blueprint $t) use ($column, $suffix, $parent): void {
          $t->foreign($column, 'wxe_'.$suffix.'_'.$column)->references('id')->on('wbcms_ext_'.$parent)->restrictOnDelete();
        });
      }
    }
  }
}
