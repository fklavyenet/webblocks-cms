<?php

declare(strict_types=1);

namespace WebBlocks\Cms\Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use WebBlocks\Cms\Http\Controllers\Public\PageController;
use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\PageSlot;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Models\SiteDomain;
use WebBlocks\Cms\Models\SlotType;
use WebBlocks\Cms\Models\VisitorEvent;
use WebBlocks\Cms\Support\Catalog\CoreLayoutCatalogSyncer;
use WebBlocks\Cms\Support\PublicRendering\RequestMemo;
use WebBlocks\Cms\Support\Sites\SiteResolver;
use WebBlocks\Cms\Support\Visitors\VisitorEventLogger;
use WebBlocks\Cms\Tests\TestCase;

class PublicCommonQueryTest extends TestCase
{
  protected function defineDatabaseMigrations(): void
  {
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
  }

  #[Test]
  public function repeated_site_resolution_shares_reads_but_separates_hosts_requests_and_worker_scopes(): void
  {
    [$site] = $this->fixture();
    $other = Site::query()->create(['name' => 'Other studio', 'handle' => 'other-studio']);
    SiteDomain::query()->create(['site_id' => $site->id, 'domain' => 'first.example.test', 'status' => 'active']);
    SiteDomain::query()->create(['site_id' => $other->id, 'domain' => 'second.example.test', 'status' => 'active']);
    $request = $this->request('https://first.example.test/page');
    $resolver = app(SiteResolver::class);
    $this->assertSame($site->id, $resolver->current($request)->id);
    $this->assertSame($site->id, $resolver->primary()->id);
    $queries = $this->queries(function () use ($site, $request): void {
      for ($index = 0; $index < 50; $index++) {
        $this->assertSame($site->id, app(SiteResolver::class)->current($request)->id);
        $this->assertSame($site->id, app(SiteResolver::class)->primary()->id);
      }
    });
    $this->assertCount(0, $queries);
    $this->assertSame($other->id, $resolver->current(Request::create('https://second.example.test/page'))->id);
    $this->request('https://first.example.test/next');
    $this->assertNotEmpty($this->queries(fn () => $resolver->current()));
    app()->forgetScopedInstances();
    $this->assertNotEmpty($this->queries(fn () => $resolver->current()));
  }

  #[Test]
  public function site_resolution_refreshes_after_raw_writes_rollbacks_and_unknown_host_policy_changes(): void
  {
    [$site] = $this->fixture();
    $other = Site::query()->create(['name' => 'Other studio', 'handle' => 'other-studio']);
    $domain = SiteDomain::query()->create(['site_id' => $site->id, 'domain' => 'first.example.test', 'status' => 'active']);
    $request = $this->request('https://first.example.test/page');
    $resolver = app(SiteResolver::class);
    $this->assertSame($site->id, $resolver->current($request)->id);
    DB::table('wbcms_site_domains')->where('id', $domain->id)->update(['site_id' => $other->id]);
    $this->assertSame($other->id, $resolver->current($request)->id);
    DB::beginTransaction();
    DB::table('wbcms_site_domains')->where('id', $domain->id)->update(['site_id' => $site->id]);
    $this->assertSame($site->id, $resolver->current($request)->id);
    DB::rollBack();
    $this->assertSame($other->id, $resolver->current($request)->id);
    $unknown = Request::create('https://unknown.example.test/page');
    config()->set('cms.multisite.unknown_host_fallback', true);
    $this->assertSame($site->id, $resolver->current($unknown)->id);
    config()->set('cms.multisite.unknown_host_fallback', false);
    $this->expectException(NotFoundHttpException::class);
    $resolver->current($unknown);
  }

  #[Test]
  public function public_slots_reuse_the_resolved_page_without_reading_it_once_per_slot(): void
  {
    [$site, $page] = $this->fixture();
    config(['cms.visitor_reports.enabled' => false, 'cms.multisite.unknown_host_fallback' => true]);
    app(CoreLayoutCatalogSyncer::class)->sync();
    foreach (['header', 'main', 'sidebar', 'footer'] as $slug) {
      $type = SlotType::query()->firstOrCreate(['slug' => $slug], ['name' => ucfirst($slug)]);
      PageSlot::query()->create(['page_id' => $page->id, 'slot_type_id' => $type->id]);
      Block::query()->create(['page_id' => $page->id, 'slot_type_id' => $type->id, 'type' => 'plain_text', 'status' => 'published', 'content' => 'Visible '.$slug]);
    }
    $request = $this->request('https://example.test/page');
    $view = null;
    $queries = $this->queries(function () use ($request, &$view): void {
      $view = app(PageController::class)->show($request, 'page');
      $view->render();
    });
    $data = $view->getData();
    $this->assertCount(4, $data['slots']);
    foreach ($data['page']->slots as $slot) {
      $this->assertSame($data['page'], $slot->getRelation('page'));
    }
    foreach ($data['page']->blocks as $block) {
      $this->assertSame($data['page'], $block->getRelation('page'));
    }
    $repeatedOwners = array_filter($queries, fn ($query) => $query['query'] === 'select * from "wbcms_pages" where "wbcms_pages"."id" = ? limit 1');
    $this->assertCount(0, $repeatedOwners);
    $this->assertSame('en', $data['publicLocaleCode']);
    $this->assertSame(4, Block::query()->count());
  }

  #[Test]
  public function logging_an_event_inspects_its_schema_once_and_preserves_basic_consent(): void
  {
    [, $page] = $this->fixture();
    config(['cms.visitor_reports.enabled' => true, 'cms.visitor_reports.consent_banner_enabled' => true]);
    $request = $this->request('https://example.test/page');
    $queries = $this->queries(fn () => app(VisitorEventLogger::class)->logPageView($request, $page));
    $metadata = array_filter($queries, fn ($query) => str_contains($query['query'], 'wbcms_visitor_events')
      && (str_contains($query['query'], 'sqlite_master') || str_contains($query['query'], 'pragma_table_xinfo')));
    $this->assertCount(1, array_filter($metadata, fn ($query) => str_contains($query['query'], 'pragma_table_xinfo')));
    $this->assertLessThanOrEqual(3, count($metadata));
    $event = VisitorEvent::query()->sole();
    $this->assertSame('basic', $event->tracking_mode);
    $this->assertNull($event->session_key);
    $this->assertNull($event->ip_hash);
    $this->assertSame('/page', $event->path);
  }

  #[Test]
  public function database_cache_counters_preserve_reads_but_domain_writes_and_rollbacks_still_clear_them(): void
  {
    $this->fixture();
    Schema::create('render_cache', function ($table): void {
      $table->string('key')->primary();
      $table->text('value');
      $table->integer('expiration');
    });
    config()->set('cache.stores.render-test', ['driver' => 'database', 'connection' => config('database.default'), 'table' => 'render_cache']);
    $memo = app(RequestMemo::class);
    $memo->put('domain-fixture', [], 'kept');
    $cache = Cache::store('render-test');
    $cache->put('counter', 1, 60);
    $this->assertSame(2, $cache->increment('counter'));
    $this->assertTrue($memo->has('domain-fixture', []));
    $cache->forget('counter');
    $this->assertTrue($memo->has('domain-fixture', []));
    config()->set('cache.stores.invalid-domain-cache', ['driver' => 'database', 'table' => 'wbcms_locales']);
    DB::table('wbcms_locales')->where('code', 'en')->update(['name' => 'Changed']);
    $this->assertFalse($memo->has('domain-fixture', []));
    $memo->put('rollback-fixture', [], 'before');
    DB::beginTransaction();
    $cache->put('counter', 1, 60);
    $this->assertTrue($memo->has('rollback-fixture', []));
    DB::rollBack();
    $this->assertFalse($memo->has('rollback-fixture', []));
    $memo->put('schema-fixture', [], 'before');
    Schema::drop('render_cache');
    $this->assertFalse($memo->has('schema-fixture', []));
  }

  #[Test]
  public function database_cache_exemption_respects_connection_and_table_prefix(): void
  {
    config()->set('database.connections.prefixed-cache', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'isolated_']);
    $columns = function ($table): void {
      $table->string('key')->primary();
      $table->text('value');
      $table->integer('expiration');
    };
    Schema::create('render_cache', $columns);
    DB::connection('prefixed-cache')->getSchemaBuilder()->create('render_cache', $columns);
    config()->set('cache.stores.prefixed-render', ['driver' => 'database', 'connection' => 'prefixed-cache', 'table' => 'render_cache']);
    $memo = app(RequestMemo::class);
    $memo->put('connection-fixture', [], 'kept');
    $cache = Cache::store('prefixed-render');
    $cache->put('counter', 1, 60);
    $this->assertSame(2, $cache->increment('counter'));
    $cache->forget('counter');
    $this->assertTrue($memo->has('connection-fixture', []));
    DB::table('render_cache')->insert(['key' => 'unconfigured-connection', 'value' => '1', 'expiration' => 60]);
    $this->assertFalse($memo->has('connection-fixture', []));
    $memo->put('compound-fixture', [], 'before');
    config()->set('cache.stores.local-render', ['driver' => 'database', 'table' => 'render_cache']);
    DB::unprepared('update render_cache set expiration = 0; delete from render_cache');
    $this->assertFalse($memo->has('compound-fixture', []));
    DB::purge('prefixed-cache');
  }

  private function fixture(): array
  {
    $locale = Locale::query()->create(['code' => 'en', 'name' => 'English', 'is_enabled' => true, 'is_default' => true]);
    $site = Site::query()->create(['name' => 'Synthetic studio', 'handle' => 'common-query-fixture', 'is_primary' => true]);
    $site->locales()->sync([$locale->id => ['is_enabled' => true]]);
    $page = Page::query()->create(['site_id' => $site->id, 'status' => 'published']);
    $translation = $page->translations()->create(['site_id' => $site->id, 'locale_id' => $locale->id, 'name' => 'Fixture page', 'slug' => 'page', 'path' => '/page']);
    $page->setRelation('currentTranslation', $translation);

    return [$site, $page];
  }

  private function request(string $url): Request
  {
    $request = Request::create($url);
    $route = new Route('GET', '/{path?}', fn () => null);
    $route->bind($request);
    $request->setRouteResolver(fn () => $route);
    $request->setLaravelSession(session()->driver());
    app()->instance('request', $request);

    return $request;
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
