<?php

namespace WebBlocks\Cms\Tests\Support;

use Illuminate\Database\Events\DatabaseRefreshed;
use Illuminate\Database\Events\MigrationEnded;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Database\Events\MigrationsStarted;
use Illuminate\Database\Events\MigrationStarted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Orchestra\Testbench\TestCase as FrameworkTestCase;
use ReflectionClass;
use ReflectionMethod;
use WebBlocks\Cms\Tests\TestCase;

/** Opt-in fixture reuse; Laravel still owns transactions, callbacks and rollback. */
trait RefreshDatabaseFromSnapshot
{
  use RefreshDatabase {
    migrateDatabases as private migrateFreshDatabaseNormally;
  }

  private array $snapshotMigrationPaths = [];

  protected function loadMigrationsFrom(array|string $paths): void
  {
    $this->snapshotMigrationPaths[] = $paths;
    parent::loadMigrationsFrom($paths);
  }

  protected function migrateDatabases(): void
  {
    $test = static::class.'::'.$this->nameWithDataSet();
    $normal = fn () => $this->migrateFreshDatabaseNormally();
    $options = $this->migrateFreshUsing();
    if (! $this->canReuseTransactionalFixture($options)) {
      TestLifecycleProfile::measure($test, 'transactional_migration_bypass', $normal);

      return;
    }
    $connection = $this->app['db']->connection();
    $database = $connection->getPdo();
    if ($connection->transactionLevel() !== 0 || $database->inTransaction()
      || (int) $database->query('SELECT count(*) FROM sqlite_master')->fetchColumn() !== 0) {
      TestLifecycleProfile::measure($test, 'transactional_migration_bypass', $normal);

      return;
    }
    try {
      $boundary = getenv('WEBBLOCKS_CMS_TEST_FRESH_SCHEMA_SCOPE') === 'class' ? static::class : null;
      $key = FreshDatabaseSnapshots::key(
        ['configuration' => $this->app['config']->all(), 'refresh_options' => $options, 'paths' => $this->snapshotMigrationPaths],
        $this->app->getLoadedProviders(), FreshDatabaseSnapshots::sourceFingerprint(), $boundary,
      );
    } catch (\Exception) {
      TestLifecycleProfile::measure($test, 'transactional_migration_bypass', $normal);

      return;
    }
    $snapshot = FreshDatabaseSnapshots::get($key);
    if ($snapshot === null) {
      TestLifecycleProfile::measure($test, 'transactional_migration_miss', $normal);
      if (! $database->inTransaction() && $connection->transactionLevel() === 0) {
        FreshDatabaseSnapshots::put($key, TestLifecycleProfile::measure($test, 'transactional_snapshot_capture', fn () => SqliteDatabaseSnapshot::capture($database)));
      }
    } else {
      TestLifecycleProfile::measure($test, 'transactional_snapshot_hit', fn () => $snapshot->restore($database));
      $this->app['events']->dispatch(new DatabaseRefreshed($options['--database'] ?? null, false));
    }
  }

  private function canReuseTransactionalFixture(array $options): bool
  {
    if (! $this->cacheFreshDatabaseSchema || getenv('WEBBLOCKS_CMS_TEST_FRESH_SCHEMA_CACHE') === '0'
      || ! $this->usesSqliteInMemoryDatabaseConnection()
      || $this->app['config']->get('database.connections.'.$this->app['config']->get('database.default').'.database') !== ':memory:'
      || $this->snapshotMigrationPaths !== [dirname(__DIR__, 2).'/database/migrations/fresh']
      || (new ReflectionMethod($this, 'getPackageProviders'))->getDeclaringClass()->getName() !== TestCase::class
      || count($this->connectionsToTransact()) !== 1
      || ! in_array($this->connectionsToTransact()[0], [null, $this->app['config']->get('database.default')], true)
      || ($options['--seed'] ?? false) || ($options['--seeder'] ?? false)
      || array_diff(array_keys($options), ['--drop-views', '--drop-types', '--seed', '--seeder']) !== []
      || (new ReflectionMethod($this, 'defineDatabaseMigrationsAfterDatabaseRefreshed'))->getDeclaringClass()->getName()
        !== (new ReflectionMethod(FrameworkTestCase::class, 'defineDatabaseMigrationsAfterDatabaseRefreshed'))->getDeclaringClass()->getName()
      || (method_exists($this, 'shouldDispatchMigrationEvents') && ! $this->shouldDispatchMigrationEvents())) {
      return false;
    }
    foreach ([MigrationStarted::class, MigrationEnded::class, MigrationsStarted::class, MigrationsEnded::class] as $event) {
      if ($this->app['events']->hasListeners($event)) {
        return false;
      }
    }
    // Testbench itself has one DatabaseRefreshed listener. Additional observers
    // and declarative custom database hooks must see the real migration path.
    if (count($this->app['events']->getListeners(DatabaseRefreshed::class)) !== 1) {
      return false;
    }
    $class = new ReflectionClass($this);
    foreach ([new ReflectionMethod($this, $this->name()), $class, ...$this->snapshotParentClasses($class)] as $reflection) {
      foreach ($reflection->getAttributes() as $attribute) {
        if (str_starts_with($attribute->getName(), 'Orchestra\\Testbench\\Attributes\\')) {
          return false;
        }
      }
    }

    return true;
  }

  private function snapshotParentClasses(ReflectionClass $class): array
  {
    $parents = [];
    while ($class = $class->getParentClass()) {
      $parents[] = $class;
    }

    return $parents;
  }
}
