<?php

namespace WebBlocks\Cms\Tests\Feature;

use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Support\Facades\DB;
use WebBlocks\Cms\Tests\Support\RefreshDatabaseFromSnapshot;
use WebBlocks\Cms\Tests\TestCase;

class TransactionalFreshSchemaCustomLifecycleTest extends TestCase
{
  use RefreshDatabaseFromSnapshot;

  protected function defineDatabaseMigrations(): void
  {
    $name = $this->name();
    $this->app['events']->listen(MigrationsEnded::class, static function () use ($name): void {
      DB::statement('CREATE TABLE custom_migration_fixture (test_name TEXT)');
      DB::table('custom_migration_fixture')->insert(['test_name' => $name]);
    });
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
  }

  public function test_first_custom_hook_uses_real_migrations_before_the_transaction(): void
  {
    $this->assertSame($this->name(), DB::table('custom_migration_fixture')->value('test_name'));
    $this->assertSame(1, DB::transactionLevel());
    DB::table('custom_migration_fixture')->delete();
  }

  public function test_the_next_custom_hook_is_not_replaced_by_a_cached_fixture(): void
  {
    $this->assertSame($this->name(), DB::table('custom_migration_fixture')->value('test_name'));
    $this->assertSame(1, DB::transactionLevel());
  }
}
