<?php

namespace WebBlocks\Cms\Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use WebBlocks\Cms\Http\Middleware\ServeCmsPageBeforeRedirectCatchAll;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\PageAccessRule;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Support\Pages\Contracts\PublicRouteDiscoveryProvider;
use WebBlocks\Cms\Support\Pages\PublicPageDiscovery;
use WebBlocks\Cms\Support\Pages\PublicRouteDiscovery;
use WebBlocks\Cms\Support\Plugins\PluginDefinition;
use WebBlocks\Cms\Support\Plugins\PluginRegistry;
use WebBlocks\Cms\Support\Sitemap\SitemapGenerator;
use WebBlocks\Cms\Tests\TestCase;

class PublicDiscoveryTest extends TestCase
{
  protected function defineDatabaseMigrations(): void
  {
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
  }

  protected function defineEnvironment($app): void
  {
    parent::defineEnvironment($app);
    $app['config']->set('app.url', 'https://discovery.test');
    $app['config']->set('cms.multisite.unknown_host_fallback', false);
  }

  #[Test]
  public function effective_host_redirects_are_filtered_after_the_cache_without_executing_routes(): void
  {
    Http::preventStrayRequests();
    $site = $this->site();
    $page = $this->page($site, 'about');
    $generator = app(SitemapGenerator::class);
    $before = $generator->sitemap($site);
    $this->assertStringContainsString('https://discovery.test/tr/about', $before);
    // A route added after the native sitemap cache is warm must take effect now.
    Route::redirect('/tr/about', 'https://destination.test/about', 301);
    $xml = $generator->sitemap($site);
    $this->assertStringNotContainsString('https://discovery.test/tr/about', $xml);
    $this->assertStringNotContainsString('destination.test', $xml);
    $this->assertStringContainsString('https://discovery.test/about', $xml);
    $this->assertSame(['en', 'de'], array_keys(app(PublicPageDiscovery::class)->urls($page, $site)));
    $head = $this->headMarkup($page, $site);
    $this->assertStringNotContainsString('hreflang="tr"', $head);
    $this->assertStringContainsString('hreflang="de" href="https://discovery.test/de/about"', $head);
    $this->get('https://discovery.test/tr/about')->assertRedirect('https://destination.test/about')->assertStatus(301);
    Http::assertNothingSent();
  }

  #[Test]
  public function route_candidates_preserve_order_and_decoded_segments(): void
  {
    $site = $this->site();
    $policy = app(PublicRouteDiscovery::class);
    Route::get('/{language}/manual', fn () => 'manual')->where('language', 'es');
    Route::redirect('/es/manual', '/elsewhere', 301);
    Route::redirect('/manual/{chapter}', '/elsewhere', 301);
    Route::redirect('/{language}/intro', '/elsewhere', 301)->where('language', 'it');
    $this->assertFalse($policy->redirects('https://discovery.test/es/manual', $site));
    $this->assertTrue($policy->redirects('https://discovery.test/%6Danual/install', $site));
    $this->assertTrue($policy->redirects('https://discovery.test/it/intro', $site));
    $this->assertFalse($policy->redirects('https://discovery.test/de/intro', $site));
  }

  #[Test]
  public function inspecting_alternates_does_not_rebind_the_live_route_or_dispatch_unknown_controllers(): void
  {
    $site = $this->site();
    $page = $this->page($site, 'about');
    $calls = 0;
    $route = Route::get('/unknown/{locale}', function () use (&$calls) {
      $calls++;

      return redirect('/destination');
    });
    $route->bind(Request::create('https://discovery.test/unknown/tr'));
    $request = Request::create('https://discovery.test/unknown/tr');
    $request->setRouteResolver(fn () => $route);
    $this->app->instance('request', $request);
    app(PublicPageDiscovery::class)->urls($page, $site);
    $this->assertFalse(app(PublicRouteDiscovery::class)->redirects('https://discovery.test/unknown/de', $site));
    $this->assertSame('tr', $request->route('locale'));
    $this->assertSame(0, $calls);
  }

  #[Test]
  public function a_host_can_supply_read_only_route_knowledge_without_a_plugin(): void
  {
    $site = $this->site();
    $page = $this->page($site, 'about');
    $provider = new class implements PublicRouteDiscoveryProvider
    {
      public function redirects(Request $request, Site $site): bool
      {
        return $request->getHost() === 'discovery.test' && $request->getPathInfo() === '/de/about';
      }
    };
    $this->app->instance('host.discovery', $provider);
    $this->app->tag('host.discovery', PublicRouteDiscoveryProvider::class);
    $xml = app(SitemapGenerator::class)->sitemap($site);
    $this->assertStringNotContainsString('https://discovery.test/de/about', $xml);
    $this->assertStringNotContainsString('hreflang="de"', $this->headMarkup($page, $site));
  }

  #[Test]
  public function redirect_manager_respects_scope_order_self_targets_enabled_state_and_live_changes(): void
  {
    $site = $this->site();
    $page = $this->page($site, 'about');
    $this->redirectManager();
    $this->redirect('/about', '/moved');
    $this->redirect('/about', '/about', 'site', $site->id);
    $domain = $this->redirect('/about', 'https://destination.test/about', 'domain', 'discovery.test');
    $this->redirect('/de/about', '/moved', 'domain', 'another.test');
    $this->redirect('/tr/about', '/moved', 'site', $site->id + 1);
    $generator = app(SitemapGenerator::class);
    $xml = $generator->sitemap($site);
    $this->assertStringNotContainsString('<loc>https://discovery.test/about</loc>', $xml);
    $this->assertStringContainsString('<loc>https://discovery.test/de/about</loc>', $xml);
    $this->assertStringNotContainsString('hreflang="x-default"', $xml);
    $this->assertStringNotContainsString('hreflang="en"', $this->headMarkup($page, $site));
    DB::table('webblocks_redirect_manager_redirects')->where('id', $domain)->update(['is_enabled' => false]);
    // The site self-target wins over the global redirect and falls through.
    $this->assertStringContainsString('<loc>https://discovery.test/about</loc>', $generator->sitemap($site));
    DB::table('webblocks_redirect_manager_redirects')->where('id', $domain)->update(['is_enabled' => true]);
    $this->assertStringNotContainsString('<loc>https://discovery.test/about</loc>', $generator->sitemap($site));
    $this->assertSame(0, DB::table('webblocks_redirect_manager_redirects')->sum('hit_count'));
    $this->assertNull(DB::table('webblocks_redirect_manager_redirects')->max('last_hit_at'));
  }

  #[Test]
  public function an_inactive_plugin_or_unmounted_middleware_does_not_hide_a_published_page(): void
  {
    $site = $this->site();
    $this->page($site, 'about');
    $this->redirectManager(middleware: false);
    $this->redirect('/about', '/moved');
    $generator = app(SitemapGenerator::class);
    $this->assertStringContainsString('<loc>https://discovery.test/about</loc>', $generator->sitemap($site));
    $this->app['router']->prependMiddlewareToGroup('web', 'WebBlocks\\RedirectManager\\Http\\Middleware\\PublicRedirectMiddleware');
    $this->assertStringNotContainsString('<loc>https://discovery.test/about</loc>', $generator->sitemap($site));
    app(PluginRegistry::class)->suppress('webblocks-redirect-manager');
    $this->assertStringContainsString('<loc>https://discovery.test/about</loc>', $generator->sitemap($site));
    $unknown = new PluginRegistry(['webblocks-redirect-manager' => true]);
    $unknown->register(PluginDefinition::make('webblocks-redirect-manager')->version('0.2.0'));
    $this->app->instance(PluginRegistry::class, $unknown);
    $this->assertStringContainsString('<loc>https://discovery.test/about</loc>', $generator->sitemap($site));
  }

  #[Test]
  public function a_cms_bridge_before_the_redirect_middleware_keeps_its_delivery_precedence(): void
  {
    $site = $this->site();
    $this->page($site, 'about');
    $this->redirectManager(middleware: false);
    $this->redirect('/about', '/moved');
    $this->redirect('/unknown', '/moved');
    Route::get('/{webblocksRedirectManagerPath}', fn () => response('fallback'))
      ->where('webblocksRedirectManagerPath', '.+')
      ->middleware(['web', ServeCmsPageBeforeRedirectCatchAll::class, 'WebBlocks\\RedirectManager\\Http\\Middleware\\PublicRedirectMiddleware']);
    $policy = app(PublicRouteDiscovery::class);
    $this->assertFalse($policy->redirects('https://discovery.test/about', $site));
    $this->assertTrue($policy->redirects('https://discovery.test/unknown', $site));
    $this->assertStringContainsString('<loc>https://discovery.test/about</loc>', app(SitemapGenerator::class)->sitemap($site));
  }

  #[Test]
  public function cached_routes_and_domain_overrides_follow_laravel_matching_without_controller_construction(): void
  {
    $site = $this->site();
    $this->page($site, 'about');
    Route::get('/constructed', DiscoveryConstructorController::class)->name('discovery.constructor');
    Route::redirect('/de/about', '/elsewhere')->name('discovery.redirect');
    Route::redirect('/about', '/elsewhere')->domain('another.test')->name('discovery.other-domain');
    $this->redirectManager(middleware: false);
    DiscoveryConstructorController::$constructions = 0;
    $policy = app(PublicRouteDiscovery::class);
    $this->assertFalse($policy->redirects('https://discovery.test/constructed', $site));
    $this->assertSame(0, DiscoveryConstructorController::$constructions);
    $router = $this->app['router'];
    $router->setCompiledRoutes($router->getRoutes()->compile());
    $xml = app(SitemapGenerator::class)->sitemap($site);
    $this->assertStringNotContainsString('https://discovery.test/de/about', $xml);
    $this->assertStringContainsString('<loc>https://discovery.test/about</loc>', $xml);
  }

  #[Test]
  public function mount_language_and_native_cache_changes_use_the_same_alternate_policy(): void
  {
    config(['webblocks-cms.public.mount' => 'journal']);
    $site = $this->site();
    $page = $this->page($site, 'about');
    $this->redirectManager();
    $this->redirect('/journal/tr/about', '/moved', 'domain', 'discovery.test');
    $generator = app(SitemapGenerator::class);
    $this->assertStringNotContainsString('/journal/tr/about', $generator->sitemap($site));
    $this->assertSame(['en', 'de'], array_keys(app(PublicPageDiscovery::class)->urls($page, $site)));
    $this->assertStringContainsString('https://discovery.test/journal/de/about', $generator->sitemap($site));
    $site->locales()->updateExistingPivot(Locale::where('code', 'de')->value('id'), ['is_enabled' => false]);
    $this->assertStringNotContainsString('/journal/de/about', $generator->sitemap($site));
    $this->assertSame([], app(PublicPageDiscovery::class)->alternates(app(PublicPageDiscovery::class)->urls($page, $site), $site));
    $page->settings = ['seo' => ['noindex' => true]];
    $page->save();
    $this->assertStringNotContainsString('<url>', $generator->sitemap($site));
    $this->assertStringNotContainsString('hreflang=', $this->headMarkup($page, $site));
  }

  #[Test]
  public function protecting_a_page_removes_cached_entries_and_html_alternates(): void
  {
    $site = $this->site();
    $page = $this->page($site, 'about');
    $generator = app(SitemapGenerator::class);
    $this->assertStringContainsString('<url>', $generator->sitemap($site));
    PageAccessRule::create(['page_id' => $page->id]);
    $this->assertStringNotContainsString('<url>', $generator->sitemap($site));
    $this->assertStringNotContainsString('hreflang=', $this->headMarkup($page, $site));
  }

  #[Test]
  public function homepage_and_legacy_schema_rules_match_the_middleware_contract(): void
  {
    $site = $this->site();
    $this->redirectManager();
    $this->redirect('/', '/moved');
    $policy = app(PublicRouteDiscovery::class);
    $this->assertFalse($policy->redirects('https://discovery.test/', $site));
    $this->redirect('/', '/moved', 'domain', 'discovery.test');
    $this->assertTrue($policy->redirects('https://discovery.test/', $site));
    $this->redirect('/about/', '/moved');
    $this->redirect('/cms/managed', '/moved');
    $this->redirect('/site-only', '/moved', 'site', $site->id);
    $this->assertFalse($policy->redirects('https://unknown.test/site-only', $site));
    $this->assertTrue($policy->redirects('https://discovery.test/site-only', $site));
    Schema::table('webblocks_redirect_manager_redirects', fn (Blueprint $table) => $table->dropColumn('scope_key'));
    $this->assertFalse($policy->redirects('https://discovery.test/', $site));
    $this->assertTrue($policy->redirects('https://discovery.test/about', $site));
    $this->assertFalse($policy->redirects('https://discovery.test/cms/managed', $site));
  }

  private function redirectManager(bool $middleware = true): void
  {
    $registry = new PluginRegistry(['webblocks-redirect-manager' => true]);
    $registry->register(PluginDefinition::make('webblocks-redirect-manager')->version('0.1.32'));
    $this->app->instance(PluginRegistry::class, $registry);
    Schema::create('webblocks_redirect_manager_redirects', function (Blueprint $table): void {
      $table->id();
      $table->string('scope_type');
      $table->unsignedBigInteger('site_id')->nullable();
      $table->string('source_host')->nullable();
      $table->string('scope_key');
      $table->string('source_path');
      $table->string('target_url');
      $table->unsignedSmallInteger('status_code')->default(301);
      $table->boolean('is_enabled')->default(true);
      $table->unsignedBigInteger('hit_count')->default(0);
      $table->timestamp('last_hit_at')->nullable();
    });
    if ($middleware) {
      $this->app['router']->prependMiddlewareToGroup('web', 'WebBlocks\\RedirectManager\\Http\\Middleware\\PublicRedirectMiddleware');
    }
  }

  private function redirect(string $path, string $target, string $scope = 'global', int|string|null $value = null): int
  {
    return DB::table('webblocks_redirect_manager_redirects')->insertGetId([
      'scope_type' => $scope, 'site_id' => $scope === 'site' ? $value : null,
      'source_host' => $scope === 'domain' ? $value : null,
      'scope_key' => hash('sha256', match ($scope) {
      'site' => 'site:'.$value, 'domain' => 'domain:'.$value, default => 'global'
      }),
      'source_path' => $path, 'target_url' => $target,
    ]);
  }

  private function headMarkup(Page $page, Site $site): string
  {
    return view('webblocks-cms::partials.head-meta', ['hreflangPage' => $page->fresh(['translations.locale']), 'hreflangSite' => $site])->render();
  }

  private function site(): Site
  {
    $site = Site::create(['name' => 'Discovery', 'handle' => 'discovery', 'domain' => 'discovery.test', 'is_primary' => true]);
    foreach (['en', 'tr', 'de'] as $code) {
      $locale = Locale::firstOrCreate(['code' => $code], ['name' => $code, 'is_default' => $code === 'en', 'is_enabled' => true]);
      $site->locales()->syncWithoutDetaching([$locale->id => ['is_enabled' => true]]);
    }

    return $site;
  }

  private function page(Site $site, string $slug): Page
  {
    $page = Page::create(['site_id' => $site->id, 'status' => 'published']);
    foreach ($site->enabledLocales()->get() as $locale) {
      $page->translations()->create(['locale_id' => $locale->id, 'name' => ucfirst($slug), 'slug' => $slug, 'path' => '/'.$slug]);
    }

    return $page;
  }
}

class DiscoveryConstructorController extends Controller
{
  public static int $constructions = 0;

  public function __construct()
  {
    self::$constructions++;
  }

  public function __invoke(): RedirectResponse
  {
    return redirect('/elsewhere');
  }
}
