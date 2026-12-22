<?php

namespace WebBlocks\Cms\Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/** Frozen 1.168 fixture; never loaded by the distributable runtime. */
final class LegacyInstallationSchema
{
  public const TABLES = ['installations', 'installation_aliases', 'installation_bindings', 'installation_events', 'installation_connections', 'installation_deliveries'];

  public const RECOVERY = 'wbcms_identity_recovery';

  public static function table(string $name): string
  {
    return 'wbcms_'.$name;
  }

  public static function recoveryTable(string $name): string
  {
    return 'wbcms_ir_'.str_replace('installation_', '', $name);
  }

  public static function protectedTables(): array
  {
    return [self::RECOVERY, 'wbcms_ir_credentials', ...array_map(self::recoveryTable(...), self::TABLES)];
  }

  public static function ensure(): void
  {
    foreach (self::TABLES as $name) {
      self::create(self::table($name), $name);
      self::create(self::recoveryTable($name), $name, true);
    }
    if (! Schema::hasTable(self::RECOVERY)) {
      Schema::create(self::RECOVERY, function (Blueprint $t): void {
        $t->unsignedTinyInteger('id')->primary();
        $t->uuid('operation_id');
        $t->string('mode', 20);
        $t->char('source_checksum', 64);
        $t->uuid('selected_uuid')->nullable();
        $t->string('stage', 24);
        $t->timestamp('prepared_at');
        $t->timestamp('completed_at')->nullable();
        $t->string('safety_archive', 255)->nullable();
      });
    }
    if (! Schema::hasTable('wbcms_ir_credentials')) {
      Schema::create('wbcms_ir_credentials', function (Blueprint $t): void {
        $t->string('key', 100)->primary();
        $t->text('value')->nullable();
      });
    }
    // Retry constraints independently: MySQL can commit CREATE before failing DDL.
    foreach ([
      ['installations', ['installation_id'], 'wbi_uuid_uq'],
      ['installation_aliases', ['kind', 'value'], 'wbi_alias_uq'],
      ['installation_events', ['operation_id'], 'wbi_operation_uq'],
      ['installation_connections', ['service'], 'wbi_service_uq'],
      ['installation_deliveries', ['stream'], 'wbi_stream_uq'],
    ] as [$name, $columns, $index]) {
      $table = self::table($name);
      if (! collect(Schema::getIndexes($table))->contains(fn ($i) => $i['unique'] && $i['columns'] === $columns)) {
        Schema::table($table, fn (Blueprint $t) => $t->unique($columns, $index));
      }
    }
  }

  private static function create(string $table, string $kind, bool $recovery = false): void
  {
    if (Schema::hasTable($table)) {
      return;
    }
    Schema::create($table, function (Blueprint $t) use ($kind, $recovery): void {
      if ($recovery) {
        $t->unsignedBigInteger('id')->primary();
      } elseif (in_array($kind, ['installations', 'installation_bindings'], true)) {
        $t->unsignedTinyInteger('id')->primary();
      } else {
        $t->id();
      }
      match ($kind) {
        'installations' => self::identityColumns($t),
        'installation_aliases' => self::aliasColumns($t),
        'installation_bindings' => self::bindingColumns($t),
        'installation_events' => self::eventColumns($t),
        'installation_connections' => self::connectionColumns($t),
        'installation_deliveries' => self::deliveryColumns($t),
      };
    });
  }

  private static function identityColumns(Blueprint $t): void
  {
    $t->uuid('installation_id')->nullable();
    $t->timestamp('installed_at')->nullable();
    $t->date('installed_on')->nullable();
    $t->timestamp('adopted_at');
    $t->string('state', 24)->default('initializing');
    $t->unsignedBigInteger('revision')->default(0);
  }

  private static function aliasColumns(Blueprint $t): void
  {
    $t->string('kind', 24);
    $t->string('value', 128);
    $t->string('state', 20)->default('pending');
  }

  private static function bindingColumns(Blueprint $t): void
  {
    $t->unsignedSmallInteger('sensor_version')->default(1);
    $t->char('machine_digest', 64)->nullable();
    $t->char('root_digest', 64)->nullable();
    $t->char('hostname_digest', 64)->nullable();
    $t->timestamp('bound_at');
  }

  private static function eventColumns(Blueprint $t): void
  {
    $t->uuid('operation_id');
    $t->string('kind', 24);
    $t->uuid('previous_uuid')->nullable();
    $t->uuid('result_uuid')->nullable();
    $t->unsignedBigInteger('actor_id')->nullable();
    $t->timestamp('occurred_at');
  }

  private static function connectionColumns(Blueprint $t): void
  {
    $t->string('service', 32);
    $t->string('remote_id', 128)->nullable();
    $t->string('state', 20)->default('active');
  }

  private static function deliveryColumns(Blueprint $t): void
  {
    $t->string('stream', 24);
    $t->unsignedBigInteger('sequence')->default(0);
    $t->unsignedBigInteger('accepted_sequence')->default(0);
    $t->timestamp('accepted_at')->nullable();
    $t->timestamp('attempted_at')->nullable();
    $t->string('state', 24)->default('never');
    $t->string('migration_request', 64)->nullable();
    $t->string('installed_version', 100)->nullable();
  }

  public static function rollbackUnused(): void
  {
    foreach ([...self::TABLES, ...self::protectedTables()] as $name) {
      $table = str_starts_with($name, 'wbcms_') ? $name : self::table($name);
      if (Schema::hasTable($table) && DB::table($table)->exists()) {
        throw new RuntimeException('Installation identity has saved data; restore a verified backup.');
      }
    }
    foreach ([...array_map(self::table(...), self::TABLES), ...self::protectedTables()] as $table) {
      Schema::dropIfExists($table);
    }
  }
}
