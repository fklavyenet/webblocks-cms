<?php

declare(strict_types=1);

namespace WebBlocks\Cms\Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Models\BlockType;
use WebBlocks\Cms\Models\LayoutType;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\PageSlot;
use WebBlocks\Cms\Models\PageType;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Models\SlotType;
use WebBlocks\Cms\Support\Appearance\AppearanceSchema;
use WebBlocks\Cms\Support\Appearance\BlockStyleCatalog;
use WebBlocks\Cms\Support\Blocks\CoreBlockTypeCatalogSyncer;
use WebBlocks\Cms\Support\Database\RequestSchema;
use WebBlocks\Cms\Support\Install\InstallState;
use WebBlocks\Cms\Support\Locales\LocaleResolver;
use WebBlocks\Cms\Support\Pages\SlotTypeLookup;
use WebBlocks\Cms\Support\PublicRendering\RequestMemo;
use WebBlocks\Cms\Support\Relational\PersistentDocuments;
use WebBlocks\Cms\Support\System\InstalledVersionStore;
use WebBlocks\Cms\Tests\TestCase;

class PublicCatalogueReadsTest extends TestCase
{
  protected function defineDatabaseMigrations(): void
  {
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
  }

  public function test_schema_batch_matches_native_tables_views_case_prefix_and_qualified_names(): void
  {
    config()->set('database.connections.schema-prefix', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'fixture_']);
    $connection = DB::connection('schema-prefix');
    $schema = $connection->getSchemaBuilder();
    $schema->create('First', fn ($table) => $table->id());
    $schema->create('second', fn ($table) => $table->id());
    $connection->statement('create view fixture_visible as select * from fixture_second');
    $lookup = app(RequestSchema::class);
    try {
      foreach (['First', 'first', 'second', 'visible', 'missing', 'main.First', 'main.second'] as $name) {
        $this->assertSame($schema->hasTable($name), $lookup->hasTable($name, $connection), $name);
      }
      $lookup->clear();
      $connection->enableQueryLog();
      $connection->flushQueryLog();
      $this->assertTrue($lookup->hasTable('First', $connection));
      $listingQueries = count($connection->getQueryLog());
      $this->assertGreaterThan(0, $listingQueries);
      $this->assertTrue($lookup->hasTable('second', $connection));
      $this->assertCount($listingQueries, $connection->getQueryLog());
      $schema->drop('second');
      $this->assertFalse($lookup->hasTable('second', $connection));
      $schema->create('second', fn ($table) => $table->id());
      $this->assertTrue($lookup->hasTable('second', $connection));
      app()->instance('request', Request::create('/another-request'));
      $connection->flushQueryLog();
      $this->assertTrue($lookup->hasTable('second', $connection));
      $this->assertNotEmpty($connection->getQueryLog());
    } finally {
      $connection->disableQueryLog();
      DB::purge('schema-prefix');
    }
  }

  public function test_locale_lookup_shares_default_connection_alias_and_honours_loaded_overrides_and_writes(): void
  {
    $locale = Locale::create(['code' => 'en', 'name' => 'English', 'is_enabled' => true]);
    $site = Site::create(['name' => 'Synthetic studio', 'handle' => 'catalogue-read-fixture']);
    $site->locales()->sync([$locale->id => ['is_enabled' => true]]);
    $implicit = (new Site)->forceFill(['id' => $site->id]);
    $explicit = (new Site)->setConnection(DB::connection()->getName())->forceFill(['id' => $site->id]);
    $resolver = app(LocaleResolver::class);
    $this->assertSame([$locale->id], $resolver->enabledForSite($implicit)->modelKeys());
    $this->assertCount(0, $this->queries(fn () => $this->assertSame([$locale->id], $resolver->enabledForSite($explicit)->modelKeys())));
    $explicit->setRelation('enabledLocales', collect());
    $this->assertCount(0, $resolver->enabledForSite($explicit));
    DB::table('wbcms_site_locales')->where('site_id', $site->id)->update(['is_enabled' => false]);
    $this->assertCount(0, $resolver->enabledForSite($implicit));
  }

  public function test_slot_types_are_shared_as_independent_models_with_overrides_and_negative_invalidation(): void
  {
    $type = SlotType::create(['slug' => 'synthetic-slot', 'name' => 'Original']);
    $lookup = app(SlotTypeLookup::class);
    $lookup->prime(collect([$type]));
    $owners = collect([(new PageSlot)->forceFill(['slot_type_id' => $type->id]), (new Block)->forceFill(['slot_type_id' => $type->id])]);
    $this->assertCount(0, $this->queries(fn () => $lookup->hydrate($owners)));
    $owners[0]->slotType->name = 'Unsaved caller edit';
    $this->assertSame('Original', $owners[1]->slotType->name);
    $this->assertSame('Original', $type->name);
    $override = (new PageSlot)->forceFill(['slot_type_id' => $type->id])->setRelation('slotType', null);
    $lookup->hydrate(collect([$override]));
    $this->assertNull($override->slotType);
    $missingId = $type->id + 100;
    $first = (new Block)->forceFill(['slot_type_id' => $missingId]);
    $lookup->hydrate(collect([$first]));
    $this->assertNull($first->slotType);
    $second = (new PageSlot)->forceFill(['slot_type_id' => $missingId]);
    $this->assertCount(0, $this->queries(fn () => $lookup->hydrate(collect([$second]))));
    DB::table('wbcms_slot_types')->insert(['id' => $missingId, 'slug' => 'late-slot', 'name' => 'Late slot']);
    $lookup->hydrate(collect([$third = (new PageSlot)->forceFill(['slot_type_id' => $missingId])]));
    $this->assertSame('Late slot', $third->slotType->name);
    DB::table('wbcms_slot_types')->where('id', $type->id)->update(['name' => 'Raw write']);
    $lookup->hydrate(collect([$fresh = (new Block)->forceFill(['slot_type_id' => $type->id])]));
    $this->assertSame('Raw write', $fresh->slotType->name);
    app()->instance('request', Request::create('/next-request'));
    $this->assertCount(1, $this->queries(fn () => $lookup->hydrate(collect([(new PageSlot)->forceFill(['slot_type_id' => $type->id])]))));
  }

  public function test_public_style_projection_keeps_render_contract_without_loading_editor_labels(): void
  {
    app(CoreBlockTypeCatalogSyncer::class)->sync();
    AppearanceSchema::ensure();
    $catalog = app(BlockStyleCatalog::class);
    $type = BlockType::where('slug', 'navbar-brand')->firstOrFail();
    $admin = $catalog->fields($type->id);
    app(RequestMemo::class)->clear();
    $render = null;
    $queries = $this->queries(function () use ($catalog, $type, &$render): void {
      $render = $catalog->renderFields($type->id);
    });
    $this->assertNotEmpty($render);
    $this->assertSame($admin->keys()->all(), $render->keys()->all());
    foreach ($render as $key => $row) {
      $expected = (array) $admin[$key];
      unset($expected['labels'], $expected['options']);
      $actual = (array) $row;
      unset($actual['labels'], $actual['options']);
      $this->assertEquals($expected, $actual);
      $this->assertSame(collect($admin[$key]->options)->pluck('value')->all(), collect($row->options)->pluck('value')->all());
    }
    foreach ($queries as $query) {
      $this->assertStringNotContainsString('from "wbcms_style_labels"', $query['query']);
      $this->assertStringNotContainsString('from "wbcms_style_option_labels"', $query['query']);
    }
    $this->assertCount(0, $this->queries(fn () => $catalog->renderFields($type->id)));
    // Editor callers still receive the complete labelled catalog after a render.
    $this->assertEquals($admin, $catalog->fields($type->id));
  }

  public function test_slot_lookup_keeps_connection_and_prefix_boundaries(): void
  {
    $type = SlotType::create(['slug' => 'synthetic-slot', 'name' => 'Default definition']);
    config()->set('database.connections.other-slots', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'other_']);
    $connection = DB::connection('other-slots');
    $connection->getSchemaBuilder()->create('wbcms_slot_types', function ($table): void {
      $table->id();
      $table->string('name');
    });
    $connection->table('wbcms_slot_types')->insert(['id' => $type->id, 'name' => 'Other definition']);
    try {
      $default = (new Block)->forceFill(['slot_type_id' => $type->id]);
      $other = (new Block)->setConnection('other-slots')->forceFill(['slot_type_id' => $type->id]);
      app(SlotTypeLookup::class)->hydrate(collect([$default, $other]));
      $this->assertSame('Default definition', $default->slotType->name);
      $this->assertSame('Other definition', $other->slotType->name);
    } finally {
      DB::purge('other-slots');
    }
  }

  public function test_retired_attributes_share_one_column_listing_and_explicit_clear_refreshes_it(): void
  {
    $documents = app(PersistentDocuments::class);
    $documents->clear();
    $documents->available();
    $queries = $this->queries(function () use ($documents): void {
      foreach (['meta', 'settings'] as $attribute) {
        $this->assertSame(! Schema::hasColumn('wbcms_blocks', $attribute), $documents->retired(new Block, $attribute));
      }
    });
    $columns = array_filter($queries, fn ($query) => str_contains($query['query'], 'pragma_table_xinfo'));
    $this->assertCount(3, $columns); // Two native reference reads plus one shared listing.
    Schema::table('wbcms_blocks', fn ($table) => $table->text('meta')->nullable());
    $documents->clear();
    $this->assertFalse($documents->retired(new Block, 'meta'));
    // A previously unseen attribute must inspect the schema after DDL even
    // when another attribute has already populated the shared column listing.
    Schema::table('wbcms_blocks', fn ($table) => $table->text('settings')->nullable());
    $this->assertFalse($documents->retired(new Block, 'settings'));
  }

  public function test_install_seed_probe_preserves_scopes_bindings_and_missing_records_without_cross_request_cache(): void
  {
    Site::create(['name' => 'Synthetic studio', 'handle' => 'install-read-fixture']);
    $locale = Locale::create(['code' => 'en', 'name' => 'English', 'is_enabled' => true]);
    foreach ([PageType::class, LayoutType::class, SlotType::class, BlockType::class] as $model) {
      $model::create(['name' => 'Synthetic definition', 'slug' => 'synthetic-definition']);
    }
    app(InstalledVersionStore::class)->persist('1.0.0');
    $state = app(InstallState::class);
    $this->assertTrue($state->coreInstalled());
    $queries = $this->queries(fn () => $this->assertTrue($state->coreInstalled()));
    $seedReads = array_filter($queries, fn ($query) => str_contains($query['query'], '"seed_0"'));
    $this->assertCount(1, $seedReads);
    $locale->update(['is_enabled' => false]);
    $this->assertFalse($state->coreInstalled());
    $locale->update(['is_enabled' => true]);
    $scopes = PageType::getAllGlobalScopes();
    PageType::addGlobalScope('synthetic-missing', fn ($query) => $query->where('slug', 'absent-scope-binding'));
    try {
      $this->assertFalse($state->coreInstalled());
    } finally {
      PageType::setAllGlobalScopes($scopes);
    }
    $this->assertTrue($state->coreInstalled());
    PageType::addGlobalScope('synthetic-callback', fn ($query) => $query->beforeQuery(fn ($query) => $query->where('slug', 'absent-callback-binding')));
    try {
      $this->assertFalse($state->coreInstalled());
    } finally {
      PageType::setAllGlobalScopes($scopes);
    }
    $this->assertTrue($state->coreInstalled());
    PageType::addGlobalScope('synthetic-aggregate', fn ($query) => $query->select('slug')->selectRaw('count(*) as total')->groupBy('slug')->having('total', '>', 1));
    try {
      $this->assertFalse($state->coreInstalled());
    } finally {
      PageType::setAllGlobalScopes($scopes);
    }
    $this->assertTrue($state->coreInstalled());
    SlotType::query()->delete();
    $this->assertFalse($state->coreInstalled());
  }

  private function queries(callable $work): array
  {
    DB::flushQueryLog();
    DB::enableQueryLog();
    try {
      $work();

      return DB::getQueryLog();
    } finally {
      DB::disableQueryLog();
      DB::flushQueryLog();
    }
  }
}
