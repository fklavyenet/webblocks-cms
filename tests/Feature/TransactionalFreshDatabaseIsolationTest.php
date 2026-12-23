<?php

namespace WebBlocks\Cms\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use WebBlocks\Cms\Tests\Support\RefreshDatabaseFromSnapshot;
use WebBlocks\Cms\Tests\TestCase;

class TransactionalFreshDatabaseIsolationTest extends TestCase
{
  use RefreshDatabaseFromSnapshot;

  private static array $connections = [];

  protected function defineEnvironment($app): void
  {
    parent::defineEnvironment($app);
    $app['config']->set('app.locale', $this->providedData()[0]);
  }

  protected function defineDatabaseMigrations(): void
  {
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
  }

  public static function mutations(): array
  {
    return ['commit English rows' => ['en', 'rows'], 'commit Turkish schema' => ['tr', 'schema'],
      'commit English schema' => ['en', 'schema'], 'commit Turkish rows' => ['tr', 'rows']];
  }

  #[DataProvider('mutations')]
  public function test_native_transactions_callbacks_and_pristine_connections_survive_each_case(string $locale, string $mutation): void
  {
    $connection = DB::connection();
    $database = $connection->getPdo();
    $this->assertInstanceOf(PDO::class, $database);
    foreach (self::$connections as $previous) {
      $this->assertNotSame($previous, $database);
    }
    self::$connections[] = $database;
    $this->assertSame(1, $connection->transactionLevel());
    $this->assertTrue($database->inTransaction());
    $this->assertSame(0, DB::table('wbcms_sites')->count());
    $this->assertFalse(Schema::hasColumn('wbcms_sites', 'leaked'));
    $this->assertSame(1, (int) $database->query('PRAGMA foreign_keys')->fetchColumn());
    $this->assertSame([], DB::select('PRAGMA foreign_key_check'));

    $committedCallback = false;
    DB::transaction(function () use (&$committedCallback): void {
      DB::table('wbcms_sites')->insert(['name' => 'Nested', 'handle' => 'nested']);
      DB::afterCommit(function () use (&$committedCallback): void {
        $committedCallback = true;
      });
      $this->assertSame(2, DB::transactionLevel());
      $this->assertFalse($committedCallback);
    });
    $this->assertTrue($committedCallback);
    $this->assertSame(1, DB::transactionLevel());
    $this->assertTrue($database->inTransaction());
    $this->assertSame(1, (int) DB::table('wbcms_sites')->value('id'));

    $rolledBackCallback = false;
    DB::beginTransaction();
    DB::table('wbcms_sites')->insert(['name' => 'Rollback', 'handle' => 'rollback']);
    DB::afterCommit(function () use (&$rolledBackCallback): void {
      $rolledBackCallback = true;
    });
    DB::rollBack();
    $this->assertFalse($rolledBackCallback);
    $this->assertSame(1, DB::table('wbcms_sites')->count());
    if ($mutation === 'schema') {
      Schema::table('wbcms_sites', fn ($table) => $table->string('leaked')->nullable());
    }
    // Deliberately commit past Laravel's test transaction. The next case must
    // still get a different PDO and the original rows/schema/sequence.
    DB::commit();
    $this->assertSame(0, DB::transactionLevel());
    $this->assertFalse($database->inTransaction());
  }

  public static function tearDownAfterClass(): void
  {
    self::$connections = [];
    parent::tearDownAfterClass();
  }
}
