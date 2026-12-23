<?php

namespace WebBlocks\Cms\Tests\Feature;

use Illuminate\Support\Facades\DB;
use WebBlocks\Cms\Tests\Support\RefreshDatabaseFromSnapshot;
use WebBlocks\Cms\Tests\TestCase;

class TransactionalFreshSchemaRefreshHookTest extends TestCase
{
  use RefreshDatabaseFromSnapshot;

  protected function defineDatabaseMigrations(): void
  {
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
  }

  protected function defineDatabaseMigrationsAfterDatabaseRefreshed(): void
  {
    DB::statement('CREATE TABLE custom_refresh_fixture (test_name TEXT)');
    DB::table('custom_refresh_fixture')->insert(['test_name' => $this->name()]);
  }

  public function test_custom_refresh_hook_runs_once_before_the_transaction(): void
  {
    $this->assertSame($this->name(), DB::table('custom_refresh_fixture')->value('test_name'));
    $this->assertSame(1, DB::transactionLevel());
  }

  public function test_custom_refresh_hook_gets_a_new_migration_result(): void
  {
    $this->assertSame($this->name(), DB::table('custom_refresh_fixture')->value('test_name'));
    $this->assertSame(1, DB::transactionLevel());
  }
}
