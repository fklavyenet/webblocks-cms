<?php

namespace WebBlocks\Cms\Tests\Feature;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use WebBlocks\Cms\Http\Middleware\RedirectIfNotInstalled;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Models\VisitorEvent;
use WebBlocks\Cms\Support\Visitors\VisitorEventLogger;
use WebBlocks\Cms\Support\Visitors\VisitorReportsQuery;
use WebBlocks\Cms\Tests\CmsSqlTestUser;
use WebBlocks\Cms\Tests\TestCase;

class VisitorReferrerSafetyTest extends TestCase
{
  private const PROBE = 'if(now()=sysdate(),sleep(15),0)';

  private Site $site;

  protected function defineEnvironment($app): void
  {
    parent::defineEnvironment($app);
    $app['config']->set('webblocks-cms.routes.admin', true);
    $app['config']->set('webblocks-cms.routes.public', true);
    $app['config']->set('app.url', 'http://example.test');
  }

  protected function defineDatabaseMigrations(): void
  {
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
  }

  protected function setUp(): void
  {
    parent::setUp();
    if (! class_exists('App\\Models\\User')) {
      class_alias(CmsSqlTestUser::class, 'App\\Models\\User');
    }
    $this->travelTo(now()->setDate(2026, 12, 10)->setTime(12, 0));
    $this->site = Site::query()->create(['name' => 'Synthetic studio', 'handle' => 'synthetic', 'domain' => 'example.test', 'is_primary' => true]);
  }

  private function event(array $attributes = []): VisitorEvent
  {
    return VisitorEvent::query()->create([
      'site_id' => $this->site->id, 'path' => '/page', 'visited_at' => now(),
      'tracking_mode' => 'basic', 'is_bot' => false, ...$attributes,
    ]);
  }

  private function report(array $filters = []): array
  {
    return app(VisitorReportsQuery::class)->build([
      'from' => '2026-12-10', 'to' => '2026-12-10', 'site' => 'all', 'locale' => 'all', 'traffic' => 'all', ...$filters,
    ]);
  }

  #[Test]
  public function public_logging_keeps_views_without_storing_invalid_metadata_or_inventing_bot_identity(): void
  {
    $locale = Locale::query()->create(['name' => 'English', 'code' => 'en', 'is_enabled' => true, 'is_default' => true]);
    $this->site->locales()->syncWithoutDetaching([$locale->id => ['is_enabled' => true]]);
    $page = Page::query()->create(['site_id' => $this->site->id, 'status' => Page::STATUS_PUBLISHED]);
    $page->translations()->create(['locale_id' => $locale->id, 'name' => 'Synthetic page', 'slug' => 'page', 'path' => '/page']);
    config()->set('cms.visitor_reports.ignored_user_agents', ['known-crawler']);
    foreach ([self::PROBE, 'https://bücher.example/path?secret=private', 'https://example.test/other', ''] as $referrer) {
      $this->withHeaders(['Referer' => $referrer, 'User-Agent' => 'Unrecognized automation/1.0'])->get('http://example.test/page')->assertOk();
    }
    $this->withHeaders(['Referer' => self::PROBE, 'User-Agent' => 'Known-Crawler/1.0'])->get('http://example.test/page')->assertOk();
    $rows = VisitorEvent::query()->orderBy('id')->get();
    $this->assertSame(['invalid', 'external', 'internal', 'direct', 'invalid'], $rows->pluck('referrer_type')->all());
    $this->assertSame([null, 'bücher.example', 'example.test', null, null], $rows->pluck('referrer_host')->all());
    $this->assertSame($rows->pluck('referrer_host')->all(), $rows->pluck('referrer')->all());
    $this->assertSame([false, false, false, false, true], $rows->pluck('is_bot')->all());
    $this->assertSame(['basic'], $rows->pluck('tracking_mode')->unique()->values()->all());
    $this->assertSame(0, $rows->whereNotNull('session_key')->count());
    $this->assertSame(0, $rows->whereNotNull('ip_hash')->count());
    $report = $this->report();
    $this->assertSame(5, $report['summary']['total_page_views']);
    $this->assertSame(4, $report['summary']['human_page_views']);
    $this->assertSame(1, $report['summary']['bot_page_views']);
    $this->assertSame(4, $this->report(['traffic' => 'human'])['summary']['total_page_views']);
    $this->assertSame(1, $this->report(['traffic' => 'bots'])['summary']['total_page_views']);
    $this->assertNull($report['summary']['unique_visitors']);
    $this->assertSame(2, $report['top_referrers']->firstWhere('label', 'Invalid referrer')['visits']);
  }

  #[Test]
  public function historical_values_are_validated_in_both_reports_without_rewriting_rows_or_interpolating_sql(): void
  {
    $queries = [];
    DB::listen(function (QueryExecuted $query) use (&$queries): void {
      $queries[] = $query;
    });
    foreach ([
      ['referrer' => self::PROBE, 'is_bot' => null],
      ['referrer_host' => self::PROBE, 'referrer_type' => 'external'],
      ['referrer_host' => self::PROBE, 'referrer_type' => 'internal'],
      ['referrer_host' => '<svg/onload=confirm(1)>', 'referrer_type' => 'direct'],
      ['referrer_type' => 'invalid'],
      ['referrer' => 'https://WWW.Partner.example/path?secret=private'],
      ['referrer_host' => 'bücher.example', 'referrer_type' => 'external'],
      [],
    ] as $attributes) {
      for ($i = 0; $i < 5; $i++) {
        $this->event($attributes);
      }
    }
    $before = DB::table('wbcms_visitor_events')->orderBy('id')->get()->toJson();
    $report = $this->report();
    $this->assertSame(40, $report['summary']['total_page_views']);
    $this->assertSame(40, $report['summary']['human_page_views']);
    $this->assertSame(40, $this->report(['traffic' => 'human'])['summary']['total_page_views']);
    $this->assertSame([40], array_column($report['insights']['buckets'], 'views'));
    $this->assertSame(['Direct / Unknown' => 5, 'Invalid referrer' => 25, 'bücher.example' => 5, 'partner.example' => 5], $report['top_referrers']->pluck('visits', 'label')->sortKeys()->all());
    $groups = collect($report['top_pages']->sole()['details']['referrers'])->pluck('views', 'label');
    $this->assertSame(25, $groups['Invalid referrer']);
    $this->assertSame(40, $groups->sum());
    $this->assertSame($before, DB::table('wbcms_visitor_events')->orderBy('id')->get()->toJson());
    $this->assertTrue(collect($queries)->contains(fn ($query) => in_array(self::PROBE, $query->bindings, true)));
    foreach ($queries as $query) {
      $this->assertStringNotContainsString(self::PROBE, $query->sql);
    }
  }

  #[Test]
  public function invalid_groups_respect_scope_and_small_group_privacy(): void
  {
    $locale = Locale::query()->create(['name' => 'English', 'code' => 'en']);
    $other = Site::query()->create(['name' => 'Other studio', 'handle' => 'other']);
    $class = 'App\\Models\\User';
    $user = $this->cmsActor((new $class)->forceFill(['role' => 'site_admin', 'is_active' => true]), [$this->site->id]);
    foreach (range(1, 5) as $i) {
      $this->event(['referrer_host' => self::PROBE, 'locale_id' => $locale->id]);
    }
    $this->event(['referrer_host' => 'partner.example', 'locale_id' => $locale->id]);
    $this->event(['referrer_host' => self::PROBE, 'site_id' => $other->id]);
    $this->event(['referrer_host' => self::PROBE, 'visited_at' => now()->subDay()]);
    $this->event(['referrer_host' => self::PROBE, 'is_bot' => true]);
    $report = $this->report(['user' => $user, 'locale' => (string) $locale->id, 'traffic' => 'human']);
    $this->assertSame(5, $report['top_referrers']->firstWhere('label', 'Invalid referrer')['visits']);
    $this->assertSame([], $report['top_pages']->sole()['details']['referrers']);
    $this->assertSame(0, $this->report(['user' => $user, 'site' => (string) $other->id])['summary']['total_page_views']);
    $this->assertSame(1, $this->report(['user' => $user, 'traffic' => 'bots'])['summary']['total_page_views']);
  }

  #[Test]
  public function legacy_schema_keeps_views_and_validates_legacy_referrers(): void
  {
    Schema::table('wbcms_visitor_events', fn ($table) => $table->dropColumn(['referrer_host', 'referrer_type', 'is_bot']));
    $this->eventWithoutBotColumn(['referrer' => self::PROBE]);
    $this->eventWithoutBotColumn(['referrer' => 'https://www.partner.example/path']);
    $report = $this->report();
    $this->assertSame(2, $report['summary']['total_page_views']);
    $this->assertSame(1, $report['top_referrers']->firstWhere('label', 'Invalid referrer')['visits']);
    $page = Page::query()->create(['site_id' => $this->site->id]);
    $page->setRelation('currentTranslation', null);
    $request = Request::create('http://example.test/page');
    $request->headers->set('referer', self::PROBE);
    app(VisitorEventLogger::class)->logPageView($request, $page);
    $this->assertSame(3, VisitorEvent::query()->count());
    $this->assertNull(VisitorEvent::query()->latest('id')->first()->referrer);
  }

  private function eventWithoutBotColumn(array $attributes): void
  {
    VisitorEvent::query()->create(['site_id' => $this->site->id, 'path' => '/page', 'visited_at' => now(), 'tracking_mode' => 'basic', ...$attributes]);
  }

  #[Test]
  public function localized_report_explains_classification_and_escapes_even_unclassified_output(): void
  {
    for ($i = 0; $i < 5; $i++) {
      $this->event(['referrer_host' => self::PROBE]);
    }
    $this->event(['device_type' => 'bot', 'is_bot' => true]);
    $class = 'App\\Models\\User';
    $user = $this->cmsActor((new $class)->forceFill(['role' => 'super_admin', 'is_active' => true]));
    $this->withoutMiddleware(RedirectIfNotInstalled::class);
    foreach (['en', 'tr', 'de', 'es', 'it', 'fr'] as $locale) {
      config()->set('app.locale', $locale);
      $admin = (require dirname(__DIR__, 2).'/resources/lang/'.$locale.'/admin.php')['visitor_reports'];
      $insights = require dirname(__DIR__, 2).'/resources/lang/'.$locale.'/visitor_insights.php';
      $response = $this->actingAs($user)->get('/webadmin/reports/visitors?date_range=today');
      $response->assertOk()->assertSee($admin['human_only'])->assertSee($admin['human_page_views'])
        ->assertSee($admin['bots_only'])->assertSee($insights['bot_help'])
        ->assertSee($insights['invalid_referrer'])->assertSee($insights['referrer_help'])->assertSee($insights['bot'])
        ->assertDontSee('Human / unknown')->assertDontSee(self::PROBE);
      $this->assertSame([$admin['human_only'], $admin['bots_only']], $response->original->getData()['report']['bot_summary']->pluck('label')->all());
    }
    $probe = '<svg/onload=confirm("referrer-probe")>';
    $data = $response->original->getData();
    $data['report']['top_referrers'] = collect([['label' => $probe, 'visits' => 5]]);
    $data['report']['top_pages'] = $data['report']['top_pages']->map(fn ($row) => [...$row, 'details' => ['referrers' => [['label' => $probe, 'views' => 5]]]]);
    $html = view('webblocks-cms::admin.reports.visitors.index', $data)->render();
    $this->assertStringContainsString(e($probe), $html);
    $this->assertStringNotContainsString($probe, $html);
  }
}
