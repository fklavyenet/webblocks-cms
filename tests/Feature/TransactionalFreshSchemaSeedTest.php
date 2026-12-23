<?php

namespace WebBlocks\Cms\Tests\Feature;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use WebBlocks\Cms\Tests\Support\RefreshDatabaseFromSnapshot;
use WebBlocks\Cms\Tests\TestCase;

class TransactionalFreshSchemaSeedTest extends TestCase
{
  use RefreshDatabaseFromSnapshot;

  protected $seeder = TransactionalSnapshotSeeder::class;

  protected function defineDatabaseMigrations(): void
  {
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
  }

  public function test_seeded_refresh_uses_the_native_seeder_and_test_transaction(): void
  {
    $this->assertSame('Fresh seed', DB::table('wbcms_sites')->value('name'));
    $this->assertSame(1, DB::transactionLevel());
    DB::table('wbcms_sites')->update(['name' => 'Committed mutation']);
    DB::commit();
  }

  public function test_seeded_data_is_recreated_after_the_previous_case_committed(): void
  {
    $this->assertSame('Fresh seed', DB::table('wbcms_sites')->value('name'));
    $this->assertSame(1, DB::table('wbcms_sites')->count());
    $this->assertSame(1, DB::transactionLevel());
  }
}

class TransactionalSnapshotSeeder extends Seeder
{
  public function run(): void
  {
    DB::table('wbcms_sites')->insert(['name' => 'Fresh seed', 'handle' => 'seed']);
  }
}
