<?php

declare(strict_types=1);

namespace WebBlocks\Cms\Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\PageSlot;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Models\SlotType;
use WebBlocks\Cms\Models\VisitorEvent;
use WebBlocks\Cms\Support\Catalog\CoreLayoutCatalogSyncer;
use WebBlocks\Cms\Support\ContentSources\ContentSourceContext;
use WebBlocks\Cms\Support\ContentSources\ContentSourceDefinition;
use WebBlocks\Cms\Support\ContentSources\ContentSourceRuntime;
use WebBlocks\Cms\Support\Database\RequestSchema;
use WebBlocks\Cms\Support\Navigation\NavigationCache;
use WebBlocks\Cms\Support\PublicRendering\RequestMemo;
use WebBlocks\Cms\Support\Visitors\VisitorEventLogger;
use WebBlocks\Cms\Tests\TestCase;

class PublicWarmLookupTest extends TestCase
{
  protected function defineEnvironment($app): void
  {
    parent::defineEnvironment($app);
    $app['config']->set('webblocks-cms.routes.public', true);
    $app['config']->set('cms.install.guard_enabled', false);
    $app['config']->set('cms.multisite.unknown_host_fallback', true);
  }

  protected function defineDatabaseMigrations(): void
  {
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
  }

  #[Test]
  public function repeated_cacheable_source_reads_do_not_query_the_backend_and_return_independent_results(): void
  {
    [$site, $page] = $this->fixture();
    $this->databaseCache();
    $this->request();
    $runtime = app(ContentSourceRuntime::class);
    $source = ContentSourceDefinition::collection('synthetic::books')->cacheFor(60);
    $context = new ContentSourceContext($site, $page, 'en', false);
    $calls = 0;
    $resolve = function () use (&$calls): array {
      $calls++;

      return ['row' => (object) ['title' => 'Original']];
    };
    $first = $runtime->remember($source, $context, [], $resolve);
    $first['row']->title = 'Unsaved caller edit';
    $queries = $this->queries(function () use ($runtime, $source, $context, $resolve): void {
      for ($index = 0; $index < 30; $index++) {
        $this->assertSame('Original', $runtime->remember($source, $context, [], $resolve)['row']->title);
      }
    });
    $this->assertSame(1, $calls);
    $this->assertCount(0, $queries);
    $runtime->remember($source, $context, ['page' => 2], $resolve);
    $runtime->remember($source, new ContentSourceContext($site, $page, 'de', false), [], $resolve);
    $other = new Page;
    $other->id = $page->id + 1;
    $runtime->remember($source, new ContentSourceContext($site, $other, 'en', false), [], $resolve);
    $otherSite = new Site;
    $otherSite->id = $site->id + 1;
    $runtime->remember($source, new ContentSourceContext($otherSite, $page, 'en', false), [], $resolve);
    $this->assertSame(5, $calls);
    Cache::setDefaultDriver('array');
    $runtime->remember($source, $context, [], $resolve);
    $this->assertSame(6, $calls);
  }

  #[Test]
  public function source_invalidation_new_requests_and_uncached_previews_keep_their_freshness_contract(): void
  {
    [$site, $page] = $this->fixture();
    $this->databaseCache();
    $this->request();
    $runtime = app(ContentSourceRuntime::class);
    $source = ContentSourceDefinition::collection('synthetic::books')->cacheFor(60);
    $context = new ContentSourceContext($site, $page, 'en', false);
    $value = 'First';
    $resolve = fn () => ['title' => $value];
    $this->assertSame('First', $runtime->remember($source, $context, [], $resolve)['title']);
    $runtime->invalidate($source);
    $this->assertSame('Second', $runtime->remember($source, $context, [], fn () => ['title' => 'Second'])['title']);
    Cache::flush();
    $this->request();
    $this->assertSame('Third', $runtime->remember($source, $context, [], fn () => ['title' => 'Third'])['title']);
    app()->forgetScopedInstances();
    $this->assertNotEmpty($this->queries(fn () => $runtime->remember($source, $context, [], $resolve)));
    $uncached = ContentSourceDefinition::collection('synthetic::live');
    $calls = 0;
    $count = function () use (&$calls): int {
    return ++$calls;
    };
    $this->assertSame(1, $runtime->remember($uncached, $context, [], $count));
    $this->assertSame(2, $runtime->remember($uncached, $context, [], $count));
    $preview = new ContentSourceContext($site, $page, 'en', true);
    $this->assertSame(3, $runtime->remember($source, $preview, [], $count));
    $this->assertSame(4, $runtime->remember($source, $preview, [], $count));
  }

  #[Test]
  public function schema_answers_refresh_for_ddl_new_requests_connections_and_rollbacks(): void
  {
    $this->request();
    $schema = app(RequestSchema::class);
    $this->assertFalse($schema->hasTable('synthetic_probe'));
    $this->assertCount(0, $this->queries(fn () => $schema->hasTable('synthetic_probe')));
    Schema::create('synthetic_probe', fn ($table) => $table->id());
    $this->assertTrue($schema->hasTable('synthetic_probe'));
    config()->set('database.connections.other-schema', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'other_']);
    $this->assertFalse($schema->hasTable('synthetic_probe', DB::connection('other-schema')));
    $this->request();
    $this->assertNotEmpty($this->queries(fn () => $schema->hasTable('synthetic_probe')));
    DB::beginTransaction();
    Schema::drop('synthetic_probe');
    $this->assertFalse($schema->hasTable('synthetic_probe'));
    DB::rollBack();
    $this->assertTrue($schema->hasTable('synthetic_probe'));
    DB::purge('other-schema');
  }

  #[Test]
  public function data_writes_preserve_schema_answers_but_discard_domain_values(): void
  {
    [$site] = $this->fixture();
    $this->request();
    $schema = app(RequestSchema::class);
    $memo = app(RequestMemo::class);
    $this->assertTrue($schema->hasTable('wbcms_pages'));
    $this->assertFalse($schema->hasTable('missing-probe'));
    foreach (['insert', 'update', 'delete'] as $operation) {
      $memo->put('page.synthetic', [], 'stale');
      if ($operation === 'insert') {
        $id = DB::table('wbcms_pages')->insertGetId(['site_id' => $site->id, 'status' => 'draft']);
      } elseif ($operation === 'update') {
        DB::table('wbcms_pages')->where('id', $id)->update(['status' => 'published']);
      } else {
        DB::table('wbcms_pages')->where('id', $id)->delete();
      }
      $this->assertFalse($memo->has('page.synthetic', []));
      $this->assertCount(0, $this->queries(function () use ($schema): void {
        $this->assertTrue($schema->hasTable('wbcms_pages'));
        $this->assertFalse($schema->hasTable('missing-probe'));
      }));
    }
  }

  #[Test]
  public function purging_a_connection_does_not_reuse_its_old_schema_snapshot(): void
  {
    config()->set('database.connections.schema-reconnect', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
    $old = DB::connection('schema-reconnect');
    $old->getSchemaBuilder()->create('reconnect_probe', fn ($table) => $table->id());
    $lookup = app(RequestSchema::class);
    $this->assertTrue($lookup->hasTable('reconnect_probe', $old));
    DB::purge('schema-reconnect');
    $this->assertFalse($lookup->hasTable('reconnect_probe', DB::connection('schema-reconnect')));
    DB::purge('schema-reconnect');
  }

  #[Test]
  public function long_lived_query_cache_refreshes_schema_after_changes_outside_its_connection_events(): void
  {
    $connection = DB::connection();
    $cache = app(NavigationCache::class);
    $this->request();
    $loads = 0;
    $load = function () use (&$loads) {
      $loads++;

      return collect();
    };
    $this->assertCount(0, $cache->remember($connection, ['synthetic'], $load));
    $this->assertSame(1, $loads);
    $events = $connection->getEventDispatcher();
    try {
      // Simulate schema maintenance from another process, invisible to this listener.
      $connection->unsetEventDispatcher();
      $connection->getSchemaBuilder()->drop(NavigationCache::TABLE);
    } finally {
      $connection->setEventDispatcher($events);
    }
    $this->request();
    $this->assertCount(0, $cache->remember($connection, ['synthetic'], $load));
    $this->assertSame(2, $loads);
  }

  #[Test]
  public function visitor_writes_follow_rendering_without_weakening_domain_write_invalidation(): void
  {
    [, $page] = $this->fixture();
    $request = $this->request();
    $logger = app(VisitorEventLogger::class);
    $memo = app(RequestMemo::class);
    $memo->put('render-graph', [], 'kept');
    $logger->afterRendering($request, function () use ($logger, $request, $page, $memo): void {
      $logger->logPageView($request, $page);
      $this->assertSame(0, VisitorEvent::query()->count());
      $this->assertTrue($memo->has('render-graph', []));
      $this->assertSame($page->site_id, $request->attributes->get('cms.consent.site')->id);
      DB::table('wbcms_locales')->where('code', 'en')->update(['name' => 'Changed']);
      $this->assertFalse($memo->has('render-graph', []));
      $memo->put('render-graph', [], 'after write');
    });
    $this->assertFalse($memo->has('render-graph', []));
    $event = VisitorEvent::query()->sole();
    $this->assertSame('basic', $event->tracking_mode);
    $this->assertNull($event->ip_hash);
    $this->assertNull($event->session_key);
  }

  #[Test]
  public function deferred_events_keep_the_original_consent_session_and_failure_behavior(): void
  {
    [, $page] = $this->fixture();
    $request = $this->request();
    $request->cookies->set('webblocks_visitor_consent', 'accepted');
    $logger = app(VisitorEventLogger::class);
    try {
      $logger->afterRendering($request, function () use ($logger, $request, $page): void {
        $logger->afterRendering($request, function () use ($logger, $request, $page): void {
          $logger->logPageView($request, $page);
        });
        $this->assertSame(0, VisitorEvent::query()->count());
        $this->assertNotEmpty($request->session()->get('cms.visitor_reports.session_key'));
        $request->cookies->set('webblocks_visitor_consent', 'declined');
        throw new RuntimeException('Synthetic renderer failed');
      });
      $this->fail('The renderer exception must survive');
    } catch (RuntimeException $exception) {
      $this->assertSame('Synthetic renderer failed', $exception->getMessage());
    }
    $event = VisitorEvent::query()->sole();
    $this->assertSame('full', $event->tracking_mode);
    $this->assertSame($request->session()->get('cms.visitor_reports.session_key'), $event->session_key);
    $this->assertNotNull($event->ip_hash);
    $logger->logPageView($request, $page);
    $this->assertSame(2, VisitorEvent::query()->count());
    $this->assertSame('basic', VisitorEvent::query()->latest('id')->first()->tracking_mode);
  }

  #[Test]
  public function public_http_render_profile_preserves_content_and_one_visitor_event(): void
  {
    $this->fixture();
    $queries = $this->queries(function (): void {
      $this->get('https://example.test/fixture-page')->assertOk()->assertSee('Visible main');
    });
    $this->assertSame(1, VisitorEvent::query()->count());
    if ($report = getenv('CMS_WARM_PERFORMANCE_REPORT')) {
      file_put_contents($report, json_encode(['queries' => count($queries), 'sql_ms' => array_sum(array_column($queries, 'time'))], JSON_THROW_ON_ERROR)."\n", FILE_APPEND);
    }
  }

  #[Test]
  public function the_real_http_pipeline_writes_visits_only_after_the_view_has_rendered(): void
  {
    $this->fixture();
    View::composer('webblocks-cms::public.pages.show', function (): void {
      $this->assertSame(0, VisitorEvent::query()->count());
    });
    $this->get('https://example.test/fixture-page')->assertOk();
    $this->assertSame(1, VisitorEvent::query()->count());
  }

  #[Test]
  public function full_consent_prepares_the_session_identity_before_native_database_session_save(): void
  {
    $this->fixture();
    Schema::create('sessions', function ($table): void {
      $table->string('id')->primary();
      $table->foreignId('user_id')->nullable();
      $table->string('ip_address', 45)->nullable();
      $table->text('user_agent')->nullable();
      $table->longText('payload');
      $table->integer('last_activity');
    });
    config()->set('session.driver', 'database');
    $queries = $this->queries(function (): void {
      $this->withCookie('webblocks_visitor_consent', 'accepted')->get('https://example.test/fixture-page')->assertOk();
    });
    $event = VisitorEvent::query()->sole();
    $this->assertSame('full', $event->tracking_mode);
    $saved = unserialize(base64_decode(DB::table('sessions')->sole()->payload), ['allowed_classes' => false]);
    $this->assertSame($event->session_key, data_get($saved, 'cms.visitor_reports.session_key'));
    $sessionWrite = array_key_first(array_filter($queries, fn ($query) => str_starts_with($query['query'], 'insert into "sessions"')));
    $visitWrite = array_key_first(array_filter($queries, fn ($query) => str_starts_with($query['query'], 'insert into "wbcms_visitor_events"')));
    $this->assertNotNull($sessionWrite);
    $this->assertNotNull($visitWrite);
    $this->assertGreaterThan($sessionWrite, $visitWrite);
  }

  private function fixture(): array
  {
    $locale = Locale::query()->create(['code' => 'en', 'name' => 'English', 'is_enabled' => true, 'is_default' => true]);
    $site = Site::query()->create(['name' => 'Synthetic studio', 'handle' => 'warm-query-fixture', 'is_primary' => true]);
    $site->locales()->sync([$locale->id => ['is_enabled' => true]]);
    $page = Page::query()->create(['site_id' => $site->id, 'status' => 'published']);
    $translation = $page->translations()->create(['site_id' => $site->id, 'locale_id' => $locale->id, 'name' => 'Fixture page', 'slug' => 'fixture-page', 'path' => '/fixture-page']);
    $page->setRelation('currentTranslation', $translation);
    app(CoreLayoutCatalogSyncer::class)->sync();
    foreach (['header', 'main', 'sidebar', 'footer'] as $slug) {
      $type = SlotType::query()->firstOrCreate(['slug' => $slug], ['name' => ucfirst($slug)]);
      PageSlot::query()->create(['page_id' => $page->id, 'slot_type_id' => $type->id]);
      Block::query()->create(['page_id' => $page->id, 'slot_type_id' => $type->id, 'type' => 'plain_text', 'status' => 'published', 'content' => 'Visible '.$slug]);
    }

    return [$site, $page];
  }

  private function request(): Request
  {
    $request = Request::create('https://example.test/fixture-page', server: ['REMOTE_ADDR' => '192.0.2.1', 'HTTP_USER_AGENT' => 'Synthetic browser']);
    $route = new Route('GET', '/fixture-page', fn () => null);
    $route->bind($request);
    $request->setRouteResolver(fn () => $route);
    $request->setLaravelSession(session()->driver());
    app()->instance('request', $request);

    return $request;
  }

  private function databaseCache(): void
  {
    Schema::create('synthetic_cache', function ($table): void {
      $table->string('key')->primary();
      $table->text('value');
      $table->integer('expiration');
    });
    config()->set('cache.stores.synthetic-database', ['driver' => 'database', 'connection' => config('database.default'), 'table' => 'synthetic_cache']);
    Cache::setDefaultDriver('synthetic-database');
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
