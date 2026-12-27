<?php

namespace WebBlocks\Cms\Tests\Feature;

use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use WebBlocks\Cms\Actions\Access\WriteCmsAccess;
use WebBlocks\Cms\Actions\Seo\ManageSeoAudit;
use WebBlocks\Cms\Http\Controllers\InternalContentApi\InternalApiDiscoveryController;
use WebBlocks\Cms\Http\Middleware\EnsureInstalled;
use WebBlocks\Cms\Models\AutomaticPageRule;
use WebBlocks\Cms\Models\EmbeddedApplication;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Media;
use WebBlocks\Cms\Models\NavigationItem;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\PageSlot;
use WebBlocks\Cms\Models\SeoAudit;
use WebBlocks\Cms\Models\SharedSlot;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Models\SlotType;
use WebBlocks\Cms\Queries\SiteSeoAuditQuery;
use WebBlocks\Cms\Support\InternalApiTokens\CmsApiTokenIssuer;
use WebBlocks\Cms\Support\Pages\PublicPagePresenter;
use WebBlocks\Cms\Support\Seo\PageSeoReport;
use WebBlocks\Cms\Support\Seo\SeoAuditPageScope;
use WebBlocks\Cms\Support\Seo\SeoLinkResolver;
use WebBlocks\Cms\Support\Seo\SeoSourceVersion;
use WebBlocks\Cms\Support\Seo\SiteSeoAuditWorker;
use WebBlocks\Cms\Support\SharedSlots\SharedSlotSourcePageManager;
use WebBlocks\Cms\Support\WebBlocks;
use WebBlocks\Cms\Tests\Support\MaintenanceTestUser;
use WebBlocks\Cms\Tests\TestCase;

class SiteSeoAuditTest extends TestCase
{
  private Site $site;

  private Locale $en;

  private Locale $tr;

  private SlotType $slot;

  protected function defineEnvironment($app): void
  {
    parent::defineEnvironment($app);
    $app['config']->set('webblocks-cms.routes.admin', true);
    $app['config']->set('auth.providers.users.model', User::class);
  }

  protected function defineDatabaseMigrations(): void
  {
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
  }

  protected function setUp(): void
  {
    if (! class_exists(User::class)) {
      class_alias(MaintenanceTestUser::class, User::class);
    }
    parent::setUp();
    $this->withoutMiddleware(EnsureInstalled::class);
    Http::preventStrayRequests();
    $this->en = Locale::create(['code' => 'en', 'name' => 'English', 'is_default' => true, 'is_enabled' => true]);
    $this->tr = Locale::create(['code' => 'tr', 'name' => 'Türkçe', 'is_enabled' => true]);
    $this->site = Site::create(['name' => 'Synthetic studio', 'handle' => 'synthetic', 'domain' => 'example.test', 'is_primary' => true, 'seo_description' => 'Studio fallback']);
    $this->site->locales()->sync([$this->en->id => ['is_enabled' => true], $this->tr->id => ['is_enabled' => true]]);
    $this->slot = SlotType::create(['name' => 'Main', 'slug' => 'main', 'status' => 'published']);
  }

  private function page(string $slug, string $status = 'published', ?string $html = null): Page
  {
    $page = Page::create(['site_id' => $this->site->id, 'title' => 'Page '.$slug, 'slug' => $slug, 'status' => $status]);
    $page->slots()->create(['slot_type_id' => $this->slot->id]);
    $block = $page->blocks()->create(['slot_type_id' => $this->slot->id, 'type' => 'html', 'status' => 'published']);
    $block->textTranslations()->create(['locale_id' => $this->en->id, 'content' => $html ?? '<h1>Saved heading</h1>']);

    return $page;
  }

  private function actor(string $role = 'editor'): User
  {
    $user = (new User)->setTable('users')->forceFill(['name' => 'Synthetic editor', 'email' => uniqid().'@example.test', 'password' => 'unused', 'role' => $role, 'is_active' => true]);
    $user->save();
    $this->cmsActor($user, [$this->site->id]);

    return $user;
  }

  private function token(array $capabilities = ['content.read'], ?array $sites = null): string
  {
    return app(CmsApiTokenIssuer::class)->issue('Synthetic audit', capabilities: $capabilities, allowedSiteIds: $sites)->plainToken;
  }

  private function finish(SeoAudit $audit): SeoAudit
  {
    for ($i = 0; $i < 30 && in_array($audit->fresh()->state, ['queued', 'running'], true); $i++) {
      app(SiteSeoAuditWorker::class)->advance($audit->id, 20);
    }
    $audit->refresh();
    $this->assertContains($audit->state, ['complete', 'partial'], 'Audit failed: '.$audit->state.' / '.$audit->phase);

    return $audit;
  }

  #[Test]
  public function requests_only_enqueue_and_panel_and_api_share_paginated_results_without_content_mutations(): void
  {
    $this->page('one');
    $user = $this->actor();
    $before = $this->content();
    $this->withToken($this->token());
    $url = '/webadmin/api/sites/'.$this->site->id.'/seo-audits';
    $this->getJson($url)->assertOk()->assertJsonPath('audit', null);
    $id = $this->postJson($url)->assertStatus(202)->assertJsonPath('audit.state', 'queued')->json('audit.id');
    $this->assertDatabaseCount('wbcms_seo_audit_pages', 0);
    $this->postJson($url)->assertStatus(202)->assertJsonPath('audit.id', $id);
    $audit = $this->finish(SeoAudit::findOrFail($id));
    $api = $this->getJson($url.'?locale=en')->assertOk()->assertJsonPath('audit.complete', true)->assertJsonPath('audit.publication_blocked', false)
      ->assertHeader('Cache-Control', 'no-store, private');
    $this->assertGreaterThan(0, $api->json('findings.total'));
    $this->flushHeaders();
    $panel = $this->actingAs($user)->get('/webadmin/sites/'.$this->site->id.'/seo?locale=en')->assertOk()
      ->assertSee('SEO issues')->assertSee('seo-findings', false)->assertViewHas('audit', fn ($value) => json_decode(json_encode($value), true) === $api->json('audit'));
    $this->assertSame($before, $this->content());
    $this->assertSame($audit->total, $audit->processed);
    Http::assertNothingSent();
  }

  #[Test]
  public function panel_shows_only_current_editable_repairs_while_the_api_preserves_all_evidence(): void
  {
    $page = $this->page('repairs', html: '<h1>Saved heading</h1><img src="/synthetic.png">');
    $audit = $this->finish(app(ManageSeoAudit::class)->start($this->site));
    $row = DB::table('wbcms_seo_audit_pages')->where('audit_id', $audit->id)->where('page_id', $page->id)->where('locale', 'en')->first();
    foreach (['application_content', 'render_failed'] as $code) {
      DB::table('wbcms_seo_audit_findings')->insert(['audit_id' => $audit->id, 'audit_page_id' => $row->id, 'category' => 'not_checked', 'code' => $code]);
    }
    foreach (['noindex_present', 'block_translation_fallback', 'translation_missing', 'duplicate_title', 'no_incoming_links'] as $code) {
      DB::table('wbcms_seo_audit_findings')->insert(['audit_id' => $audit->id, 'audit_page_id' => $row->id, 'category' => 'editorial', 'code' => $code]);
    }
    foreach (['ok', 'external', 'language_transition', 'wrong_locale', 'protected_target', 'missing_page', 'old_url', 'unpublished_target', 'missing_target_translation'] as $state) {
      DB::table('wbcms_seo_audit_links')->insert(['audit_id' => $audit->id, 'audit_page_id' => $row->id, 'href' => '/'.$state, 'text' => $state, 'state' => $state]);
    }
    $foreignSite = Site::create(['name' => 'Foreign studio', 'handle' => 'foreign']);
    $foreignPage = Page::create(['site_id' => $foreignSite->id, 'title' => 'Private foreign page', 'slug' => 'foreign']);
    $foreignBlock = $foreignPage->blocks()->create(['type' => 'html', 'status' => 'published']);
    foreach ([$foreignBlock->id, 999999] as $blockId) {
      DB::table('wbcms_seo_audit_findings')->insert(['audit_id' => $audit->id, 'audit_page_id' => $row->id, 'category' => 'technical', 'code' => 'duplicate_ids', 'block_id' => $blockId]);
    }
    $before = $this->content();
    $repairs = app(SiteSeoAuditQuery::class)->run($this->site, ['locale' => 'en'], repairsOnly: true);
    $this->assertEqualsCanonicalizing(['image_alt_missing', 'image_dimensions_missing', 'old_url', 'unpublished_target', 'missing_target_translation'], $repairs['sources']->pluck('topic')->all());
    $this->assertNull($repairs['links']);
    foreach ($repairs['sources'] as $repair) {
      $this->assertNotNull($repair->action);
    }
    $this->withToken($this->token());
    $response = $this->getJson('/webadmin/api/sites/'.$this->site->id.'/seo-audits?locale=en')->assertOk()->assertJsonCount(10, 'links.data');
    // The shell bypass is recorded alongside the nine synthetic evidence rows.
    $bypass = collect($response->json('links.data'))->firstWhere('text', 'Skip to main content');
    $this->assertNotNull($bypass);
    $this->assertSame('outside_scope', $bypass['state']);
    $this->assertSame('rendered', $bypass['source']);
    $this->flushHeaders();
    $response = $this->actingAs($this->actor())->get('/webadmin/sites/'.$this->site->id.'/seo?locale=en&tab=links')->assertOk();
    $response->assertSee('SEO issues')->assertDontSee('Recorded links')->assertDontSee('data-wb-tabs', false)->assertDontSee('Private foreign page');
    $response->assertViewHas('repair_topics', fn ($topics) => ! $topics->contains('topic', 'duplicate_ids'));
    $this->get('/webadmin/sites/'.$this->site->id.'/seo/issues/image_alt_missing?locale=tr')->assertOk()->assertSee('Page list (0)')->assertDontSee('Showing 1-1');
    $this->get('/webadmin/sites/'.$this->site->id.'/seo/issues/image_alt_missing?audit=999999')->assertNotFound();
    $this->assertSame($before, $this->content());
  }

  #[Test]
  public function summary_counts_pages_separately_from_languages_and_detail_pages_deduplicate_findings(): void
  {
    $one = $this->page('summary-one');
    $two = $this->page('summary-two');
    $three = $this->page('summary-three');
    $one->translations()->create(['locale_id' => $this->tr->id, 'name' => 'Bir', 'slug' => 'bir', 'path' => '/bir']);
    $audit = $this->finish(app(ManageSeoAudit::class)->start($this->site));
    foreach (DB::table('wbcms_seo_audit_pages')->where('audit_id', $audit->id)->where('page_id', '>', 0)->where('state', '!=', 'missing_translation')->get() as $row) {
      foreach ([1, 2] as $copy) {
        DB::table('wbcms_seo_audit_findings')->insert(['audit_id' => $audit->id, 'audit_page_id' => $row->id, 'category' => 'editorial', 'code' => 'description_missing']);
      }
    }
    $before = $this->content();
    $url = '/webadmin/sites/'.$this->site->id.'/seo';
    $this->actingAs($this->actor())->get($url)->assertOk()->assertSee('SEO description missing')
      ->assertDontSee('Page summary-one')->assertSee('wb-icon-list', false)
      ->assertViewHas('repair_topics', fn ($topics) => (int) $topics->firstWhere('topic', 'description_missing')->pages_count === 3 && (int) $topics->firstWhere('topic', 'description_missing')->variants === 4);
    $detail = $url.'/issues/description_missing?audit='.$audit->id.'&per_page=1';
    foreach ([1 => 'Showing 1-1 of 4', 2 => 'Showing 2-2 of 4', 4 => 'Showing 4-4 of 4'] as $page => $range) {
      $this->get($detail.'&pages_page='.$page)->assertOk()->assertSee($range)->assertSee('Back to SEO audit')
        ->assertSee('wb-icon-pencil', false)->assertSee('wb-icon-external-link', false)->assertSee('audit='.$audit->id, false);
    }
    $this->get($detail.'&locale=tr')->assertOk()->assertSee('Page list (1)')->assertDontSee('pages_page=2', false);
    $this->assertSame($before, $this->content());
    $two->delete();
    $three->delete();
    $this->get($detail.'&locale=en')->assertOk()->assertSee('Page list (1)');
    $this->get($url.'/issues/not_a_real_issue')->assertNotFound();
    $this->get($detail.'&audit=999999')->assertNotFound();
  }

  #[Test]
  public function alert_titles_do_not_create_heading_skips_but_real_content_skips_remain_visible(): void
  {
    $page = $this->page('alert-heading');
    $block = $page->blocks()->create(['slot_type_id' => $this->slot->id, 'type' => 'alert', 'status' => 'published', 'sort_order' => 1]);
    $block->textTranslations()->create(['locale_id' => $this->en->id, 'title' => 'How to read this article', 'content' => 'A contextual note.']);
    $report = app(PageSeoReport::class)->run($page, 'en', 'en', true);
    $this->assertNotContains('heading_skipped', array_column($report['editorial'], 'code'));
    $html = $this->get('/alert-heading')->assertOk()->getContent();
    $this->assertStringContainsString('class="wb-alert-title">How to read this article</p>', $html);
    $extra = $page->blocks()->create(['slot_type_id' => $this->slot->id, 'type' => 'html', 'status' => 'published', 'sort_order' => 2]);
    $extra->textTranslations()->create(['locale_id' => $this->en->id, 'content' => '<h2>Section</h2><h4>Real skipped heading</h4>']);
    $report = app(PageSeoReport::class)->run($page, 'en', 'en', true);
    $finding = collect($report['editorial'])->firstWhere('code', 'heading_skipped');
    $this->assertNotNull($finding);
    $this->assertSame('Real skipped heading', $finding['examples'][0]['example']);
  }

  #[Test]
  public function audit_access_enforces_capabilities_site_scope_and_parent_child_binding(): void
  {
    $this->page('one');
    $url = '/webadmin/api/sites/'.$this->site->id.'/seo-audits';
    $this->getJson($url)->assertUnauthorized();
    $this->withToken($this->token(['media.read']))->postJson($url)->assertForbidden();
    $this->withToken($this->token(sites: [$this->site->id + 50]))->getJson($url)->assertForbidden();
    $this->withToken($this->token(sites: [$this->site->id]));
    $id = $this->postJson($url)->assertStatus(202)->json('audit.id');
    $other = Site::create(['name' => 'Other', 'handle' => 'other']);
    $this->withToken($this->token());
    $this->postJson('/webadmin/api/sites/'.$other->id.'/seo-audits/'.$id.'/pause')->assertNotFound();
    $this->getJson('/webadmin/api/sites/'.$other->id.'/seo-audits?audit='.$id)->assertNotFound();
    $this->flushHeaders();
    $user = $this->actor();
    $this->actingAs($user)->get('/webadmin/sites/'.$other->id.'/seo')->assertForbidden();
    $personal = app(CmsApiTokenIssuer::class)->issue('Audit personal', creator: $user, capabilities: ['content.read'], tokenType: 'personal', allowedSiteIds: [$this->site->id])->plainToken;
    $this->withToken($personal)->getJson($url)->assertOk();
    $this->postJson($url.'/'.$id.'/pause')->assertStatus(202)->assertJsonPath('audit.state', 'paused');
    $this->getJson('/webadmin/api/sites/'.$other->id.'/seo-audits')->assertForbidden();
  }

  #[Test]
  public function pause_resume_and_worker_leases_preserve_progress_and_exclude_concurrent_workers(): void
  {
    $this->page('one');
    $manage = app(ManageSeoAudit::class);
    $audit = $manage->start($this->site);
    app(SiteSeoAuditWorker::class)->advance($audit->id, 1);
    $this->assertSame('inspect', $audit->fresh()->phase);
    $manage->transition($audit, 'pause');
    app(SiteSeoAuditWorker::class)->advance($audit->id);
    $this->assertSame(0, $audit->fresh()->processed);
    $manage->transition($audit, 'resume');
    $audit->refresh()->update(['worker_token' => 'synthetic-held-worker', 'worker_expires_at' => now()->addMinute()]);
    app(SiteSeoAuditWorker::class)->advance($audit->id);
    $this->assertSame(0, $audit->fresh()->processed);
    $audit->refresh()->update(['worker_expires_at' => now()->subMinute()]);
    $this->finish($audit);
    $this->assertNull($audit->worker_token);
  }

  #[Test]
  public function changed_sources_stop_a_run_and_old_completed_reports_are_marked_stale(): void
  {
    $page = $this->page('one');
    $audit = app(ManageSeoAudit::class)->start($this->site);
    app(SiteSeoAuditWorker::class)->advance($audit->id, 1);
    $page->translations()->first()->update(['seo_title' => 'Changed']);
    app(SiteSeoAuditWorker::class)->advance($audit->id);
    $this->assertSame('stale', $audit->fresh()->state);
    $complete = $this->finish(app(ManageSeoAudit::class)->start($this->site));
    $this->site->update(['seo_description' => 'Another fallback']);
    $report = app(SiteSeoAuditQuery::class)->run($this->site, ['audit' => $complete->id]);
    $this->assertTrue($report['audit']['stale']);
    $this->assertFalse($report['audit']['complete']);
  }

  #[Test]
  public function source_versions_include_raw_shared_navigation_and_block_writes_and_roll_back_with_content(): void
  {
    $page = $this->page('one');
    $version = app(SeoSourceVersion::class);
    $before = $version->current();
    DB::beginTransaction();
    DB::table('wbcms_block_text_translations')->update(['content' => '<h1>Rollback</h1>']);
    $this->assertNotSame($before, $version->current());
    DB::rollBack();
    $this->assertSame($before, $version->current());
    NavigationItem::create(['site_id' => $this->site->id, 'title' => 'A', 'link_type' => 'page', 'page_id' => $page->id, 'visibility' => 'visible']);
    $this->assertNotSame($before, $version->current());
  }

  #[Test]
  public function same_language_duplicates_missing_translations_and_fallbacks_are_separate_suggestions(): void
  {
    $one = $this->page('one');
    $two = $this->page('two', 'draft');
    $one->translations()->first()->update(['seo_title' => 'Same title', 'seo_description' => 'Same description']);
    $two->translations()->first()->update(['seo_title' => ' Same  TITLE ', 'seo_description' => 'Same description']);
    $one->translations()->create(['locale_id' => $this->tr->id, 'name' => 'Türkçe', 'path' => '/bir', 'slug' => 'bir']);
    $audit = $this->finish(app(ManageSeoAudit::class)->start($this->site, 'all'));
    $this->assertDatabaseHas('wbcms_seo_audit_findings', ['audit_id' => $audit->id, 'code' => 'translation_missing']);
    $report = app(SiteSeoAuditQuery::class)->run($this->site, ['locale' => 'en', 'code' => 'duplicate_description']);
    $this->assertSame(2, $report['findings']->total());
    $this->assertSame(2, $report['pages']->total());
    $this->assertSame(2, app(SiteSeoAuditQuery::class)->run($this->site, ['locale' => 'en', 'code' => 'duplicate_title'])['findings']->total());
    $this->assertStringContainsString('#translation_seo_description', $report['findings']->first()->action['href']);
    $tr = app(SiteSeoAuditQuery::class)->run($this->site, ['locale' => 'tr']);
    $codes = $tr['findings']->getCollection()->pluck('code');
    $this->assertContains('metadata_fallback', $codes);
    $this->assertContains('block_translation_fallback', $codes);
    $this->assertNotContains('duplicate_title', $codes);
  }

  #[Test]
  public function links_preserve_source_block_text_target_and_detect_native_missing_draft_language_and_legacy_paths(): void
  {
    $target = $this->page('target');
    $target->translations()->create(['locale_id' => $this->tr->id, 'name' => 'Hedef', 'slug' => 'hedef', 'path' => '/hedef']);
    $draft = $this->page('draft', 'draft');
    $source = $this->page('source', html: '<h1>Source</h1><a href="/target?private=omitted">Target text</a><a href="/missing">Missing</a><a href="/draft">Draft</a><a href="/tr/hedef">Other language</a><a href="/p/target">Old link</a>');
    $audit = $this->finish(app(ManageSeoAudit::class)->start($this->site));
    $row = DB::table('wbcms_seo_audit_pages')->where('audit_id', $audit->id)->where('page_id', $source->id)->where('locale', 'en')->first();
    $links = DB::table('wbcms_seo_audit_links')->where('audit_page_id', $row->id)->orderBy('id')->get();
    $bypass = $links->shift();
    $this->assertSame('Skip to main content', $bypass->text);
    $this->assertSame('outside_scope', $bypass->state);
    $this->assertSame(['ok', 'missing_page', 'unpublished_target', 'wrong_locale', 'old_url'], $links->pluck('state')->all());
    $this->assertSame($source->blocks()->first()->id, $links->first()->block_id);
    $this->assertSame('Target text', $links->first()->text);
    $this->assertSame('/target', $links->first()->href);
    $this->assertSame($target->id, $links->first()->target_page_id);
    $this->assertStringContainsString('/target', $links->last()->suggested_url);
    $targetRow = DB::table('wbcms_seo_audit_pages')->where('audit_id', $audit->id)->where('page_id', $target->id)->where('locale', 'en')->first();
    $this->assertDatabaseMissing('wbcms_seo_audit_findings', ['audit_page_id' => $targetRow->id, 'code' => 'no_incoming_links']);
  }

  #[Test]
  public function explicit_language_transitions_stay_as_evidence_without_hiding_unmarked_or_broken_links(): void
  {
    $target = $this->page('target');
    $target->translations()->create(['locale_id' => $this->tr->id, 'name' => 'Hedef', 'slug' => 'hedef', 'path' => '/hedef']);
    $this->page('draft', 'draft');
    $source = $this->page('source', html: '<h1>Source</h1><a href="/tr/hedef" hreflang="tr">Türkçe</a><a href="/tr/hedef">Read (TR)</a><a href="/tr/hedef" lang="tr">Ordinary text language</a><a href="/tr/hedef" hreflang="en">Mismatched declaration</a><a href="/tr/missing" hreflang="tr">Missing (TR)</a><a href="/draft">Draft (EN)</a><a href="/tr/hedef">Unmarked</a>');
    $source->translations()->create(['locale_id' => $this->tr->id, 'name' => 'Kaynak', 'slug' => 'kaynak', 'path' => '/kaynak']);
    $source->blocks()->create(['slot_type_id' => $this->slot->id, 'type' => 'header-actions', 'status' => 'published', 'settings' => ['show_mode_toggle' => false, 'show_search' => false]]);
    $navigation = NavigationItem::create(['site_id' => $this->site->id, 'title' => 'Read (TR)', 'link_type' => 'custom_url', 'url' => '/tr/hedef', 'visibility' => 'visible']);
    $audit = $this->finish(app(ManageSeoAudit::class)->start($this->site));
    $row = DB::table('wbcms_seo_audit_pages')->where('audit_id', $audit->id)->where('page_id', $source->id)->where('locale', 'en')->first();
    $links = DB::table('wbcms_seo_audit_links')->where('audit_page_id', $row->id)->orderBy('id')->get();
    $bypass = $links->shift();
    $this->assertSame('Skip to main content', $bypass->text);
    $this->assertSame('outside_scope', $bypass->state);
    $this->assertSame(['language_transition', 'language_transition', 'wrong_locale', 'wrong_locale', 'missing_page', 'unpublished_target', 'wrong_locale', 'ok', 'language_transition'], $links->pluck('state')->all());
    $this->assertNull($links->first()->suggested_url);
    $this->assertDatabaseHas('wbcms_seo_audit_links', ['audit_id' => $audit->id, 'navigation_item_id' => $navigation->id, 'source' => 'navigation_definition', 'state' => 'language_transition']);
    $targetRow = DB::table('wbcms_seo_audit_pages')->where('audit_id', $audit->id)->where('page_id', $target->id)->where('locale', 'tr')->first();
    $this->assertDatabaseMissing('wbcms_seo_audit_findings', ['audit_page_id' => $targetRow->id, 'code' => 'no_incoming_links']);
    $projection = app(SiteSeoAuditQuery::class)->run($this->site, []);
    $this->assertFalse($projection['topics']->contains('topic', 'language_transition'));
    $this->assertTrue($projection['topics']->contains('topic', 'wrong_locale'));
    Http::assertNothingSent();
  }

  #[Test]
  public function mixed_editorial_and_application_content_remains_partial_without_false_absence_findings(): void
  {
    $page = $this->page('application');
    EmbeddedApplication::create(['handle' => 'synthetic', 'name' => 'Synthetic application', 'version' => '1.0.0', 'render_mode' => 'inline', 'mount_element' => 'div', 'is_enabled' => true]);
    $page->blocks()->create(['slot_type_id' => $this->slot->id, 'type' => 'application', 'status' => 'published', 'settings' => ['application_handle' => 'synthetic']]);
    $report = app(PageSeoReport::class)->run($page, 'en');
    $this->assertSame('partial', $report['inspection_status']);
    $this->assertContains('application_content', array_column($report['not_checked'], 'code'));
    $this->assertNotContains('h1_missing', array_column($report['editorial'], 'code'));
    $this->assertNotContains('main_content_empty', array_column($report['editorial'], 'code'));
    $audit = $this->finish(app(ManageSeoAudit::class)->start($this->site));
    $this->assertSame('partial', $audit->state);
    $row = DB::table('wbcms_seo_audit_pages')->where('audit_id', $audit->id)->where('page_id', $page->id)->where('locale', 'en')->first();
    $this->assertDatabaseHas('wbcms_seo_audit_findings', ['audit_page_id' => $row->id, 'category' => 'not_checked', 'code' => 'application_content']);
    foreach (['h1_missing', 'main_content_empty'] as $code) {
      $this->assertDatabaseMissing('wbcms_seo_audit_findings', ['audit_page_id' => $row->id, 'code' => $code]);
    }
    $this->actingAs($this->actor())->get('/webadmin/sites/'.$this->site->id.'/seo?audit='.$audit->id)->assertOk()
      ->assertSee('The check finished, but some content could not be fully inspected.')
      ->assertDontSee('Retry incomplete checks')->assertViewHas('sources', fn ($rows) => $rows->isEmpty());
    Http::assertNothingSent();
  }

  #[Test]
  public function application_only_destinations_are_excluded_from_all_site_audit_scopes_and_languages(): void
  {
    $application = $this->page('application-destination');
    $application->blocks()->delete();
    $application->blocks()->create(['slot_type_id' => $this->slot->id, 'type' => 'application', 'status' => 'published', 'settings' => ['application_handle' => 'synthetic']]);
    $header = SlotType::create(['name' => 'Header', 'slug' => 'header', 'status' => 'published']);
    $application->blocks()->create(['slot_type_id' => $header->id, 'type' => 'header', 'status' => 'published', 'variant' => 'h1']);
    $article = $this->page('editorial');
    foreach (['published', 'preparation', 'all'] as $scope) {
      $application->update(['status' => $scope === 'preparation' ? 'draft' : 'published']);
      $article->update(['status' => $scope === 'preparation' ? 'draft' : 'published']);
      $before = $this->content();
      $audit = $this->finish(app(ManageSeoAudit::class)->start($this->site, $scope));
      $this->assertSame('complete', $audit->state);
      $this->assertSame(4, $audit->total); // Two editorial languages and two navigation units.
      $this->assertDatabaseMissing('wbcms_seo_audit_pages', ['audit_id' => $audit->id, 'page_id' => $application->id]);
      $this->assertDatabaseHas('wbcms_seo_audit_pages', ['audit_id' => $audit->id, 'page_id' => $article->id, 'locale' => 'en']);
      $this->assertDatabaseHas('wbcms_seo_audit_pages', ['audit_id' => $audit->id, 'page_id' => $article->id, 'locale' => 'tr']);
      $this->assertSame($before, $this->content());
    }
    Http::assertNothingSent();
  }

  #[Test]
  public function empty_main_and_applications_outside_main_do_not_exclude_an_editorial_page(): void
  {
    $empty = $this->page('empty-main');
    $empty->blocks()->delete();
    $footer = SlotType::create(['name' => 'Footer', 'slug' => 'footer', 'status' => 'published']);
    $empty->blocks()->create(['slot_type_id' => $footer->id, 'type' => 'application', 'status' => 'published', 'settings' => ['application_handle' => 'synthetic']]);
    $audit = $this->finish(app(ManageSeoAudit::class)->start($this->site));
    $this->assertDatabaseHas('wbcms_seo_audit_pages', ['audit_id' => $audit->id, 'page_id' => $empty->id, 'locale' => 'en']);
    $row = DB::table('wbcms_seo_audit_pages')->where('audit_id', $audit->id)->where('page_id', $empty->id)->where('locale', 'en')->first();
    $this->assertDatabaseHas('wbcms_seo_audit_findings', ['audit_page_id' => $row->id, 'code' => 'main_content_empty']);
    Http::assertNothingSent();
  }

  #[Test]
  public function shared_main_uses_published_content_to_decide_application_only_scope(): void
  {
    EmbeddedApplication::create(['handle' => 'synthetic', 'name' => 'Synthetic application', 'version' => '1.0.0', 'render_mode' => 'inline', 'mount_element' => 'div', 'is_enabled' => true]);
    $page = $this->page('shared-application');
    $shared = SharedSlot::create(['site_id' => $this->site->id, 'name' => 'Application main', 'handle' => 'application-main', 'slot_name' => 'main', 'is_active' => true]);
    $manager = app(SharedSlotSourcePageManager::class);
    $owner = $manager->ensureFor($shared);
    $frame = $owner->blocks()->create(['slot_type_id' => $this->slot->id, 'type' => 'container', 'status' => 'published']);
    $owner->blocks()->create(['slot_type_id' => $this->slot->id, 'parent_id' => $frame->id, 'type' => 'application', 'status' => 'published', 'settings' => ['application_handle' => 'synthetic']]);
    $editorial = $owner->blocks()->create(['slot_type_id' => $this->slot->id, 'type' => 'header', 'status' => 'draft', 'variant' => 'h1']);
    $editorial->textTranslations()->create(['locale_id' => $this->en->id, 'title' => 'Editorial introduction']);
    $manager->rebuildAssignments($shared);
    $page->slots()->first()->update(['source_type' => PageSlot::SOURCE_TYPE_SHARED_SLOT, 'shared_slot_id' => $shared->id]);
    $before = $this->content();
    $audit = $this->finish(app(ManageSeoAudit::class)->start($this->site));
    $this->assertSame('complete', $audit->state);
    $this->assertDatabaseMissing('wbcms_seo_audit_pages', ['audit_id' => $audit->id, 'page_id' => $page->id]);
    $this->assertSame($before, $this->content());

    $editorial->update(['status' => 'published']);
    $manager->rebuildAssignments($shared);
    $audit = $this->finish(app(ManageSeoAudit::class)->start($this->site));
    $this->assertSame('partial', $audit->state);
    $this->assertDatabaseHas('wbcms_seo_audit_pages', ['audit_id' => $audit->id, 'page_id' => $page->id, 'locale' => 'en']);
    Http::assertNothingSent();
  }

  #[Test]
  public function saved_draft_editorial_content_keeps_a_published_application_page_in_scope(): void
  {
    $page = $this->page('application-with-saved-copy');
    $page->blocks()->first()->update(['status' => 'draft']);
    EmbeddedApplication::create(['handle' => 'synthetic', 'name' => 'Synthetic application', 'version' => '1.0.0', 'render_mode' => 'inline', 'mount_element' => 'div', 'is_enabled' => true]);
    $page->blocks()->create(['slot_type_id' => $this->slot->id, 'type' => 'application', 'status' => 'published', 'settings' => ['application_handle' => 'synthetic']]);
    $audit = $this->finish(app(ManageSeoAudit::class)->start($this->site));
    $this->assertSame('partial', $audit->state);
    $this->assertDatabaseHas('wbcms_seo_audit_pages', ['audit_id' => $audit->id, 'page_id' => $page->id, 'locale' => 'en']);
    Http::assertNothingSent();
  }

  #[Test]
  public function layout_wrapped_applications_and_uncaptioned_embeds_are_excluded_but_empty_or_authored_content_is_not(): void
  {
    $wrapped = $this->page('wrapped-application');
    $wrapped->blocks()->delete();
    $section = $wrapped->blocks()->create(['slot_type_id' => $this->slot->id, 'type' => 'section', 'status' => 'published']);
    $container = $wrapped->blocks()->create(['slot_type_id' => $this->slot->id, 'parent_id' => $section->id, 'type' => 'container', 'status' => 'published']);
    $wrapped->blocks()->create(['slot_type_id' => $this->slot->id, 'parent_id' => $container->id, 'type' => 'application', 'status' => 'published', 'settings' => ['application_handle' => 'synthetic']]);
    $wrapped->blocks()->create(['slot_type_id' => $this->slot->id, 'type' => 'stack', 'status' => 'published']);
    $embed = $this->page('map-only');
    $embed->blocks()->delete();
    $embed->blocks()->create(['slot_type_id' => $this->slot->id, 'type' => 'external-content', 'status' => 'published', 'url' => 'https://www.google.com/maps/embed?pb=synthetic']);
    $captioned = $this->page('map-with-editorial-copy');
    $captioned->blocks()->delete();
    $block = $captioned->blocks()->create(['slot_type_id' => $this->slot->id, 'type' => 'external-content', 'status' => 'published', 'url' => 'https://www.google.com/maps/embed?pb=synthetic']);
    $block->textTranslations()->create(['locale_id' => $this->tr->id, 'title' => 'Office location', 'content' => 'How to reach our studio.']);
    $empty = $this->page('empty-layout');
    $empty->blocks()->delete();
    $empty->blocks()->create(['slot_type_id' => $this->slot->id, 'type' => 'container', 'status' => 'published']);
    $invalid = $this->page('invalid-embed');
    $invalid->blocks()->delete();
    $invalid->blocks()->create(['slot_type_id' => $this->slot->id, 'type' => 'external-content', 'status' => 'published', 'url' => 'https://example.test/not-an-embed']);
    $before = $this->content();
    $audit = $this->finish(app(ManageSeoAudit::class)->start($this->site));
    foreach ([$wrapped, $embed] as $page) {
      $this->assertDatabaseMissing('wbcms_seo_audit_pages', ['audit_id' => $audit->id, 'page_id' => $page->id]);
    }
    foreach ([$captioned, $empty, $invalid] as $page) {
      foreach (['en', 'tr'] as $locale) {
        $this->assertDatabaseHas('wbcms_seo_audit_pages', ['audit_id' => $audit->id, 'page_id' => $page->id, 'locale' => $locale]);
      }
    }
    $this->assertSame(8, $audit->total);
    $this->assertSame($before, $this->content());
    Http::assertNothingSent();
  }

  #[Test]
  public function standalone_forms_media_downloads_code_and_noindex_articles_remain_seo_targets(): void
  {
    $pages = [];
    foreach (['contact_form', 'search-form', 'comments', 'rating', 'video', 'image', 'file', 'download', 'code'] as $type) {
      $page = $this->page('content-'.$type);
      $page->blocks()->delete();
      $page->blocks()->create(['slot_type_id' => $this->slot->id, 'type' => $type, 'status' => 'published']);
      $pages[] = $page;
    }
    $pages[] = $this->page('noindex-article', html: '<meta name="robots" content="noindex"><h1>Intentional private preview</h1>');
    $video = $this->page('external-video-only');
    $video->blocks()->delete();
    $video->blocks()->create(['slot_type_id' => $this->slot->id, 'type' => 'external-content', 'status' => 'published', 'url' => 'https://vimeo.com/000000000']);
    $pages[] = $video;
    $audit = $this->finish(app(ManageSeoAudit::class)->start($this->site));
    foreach ($pages as $page) {
      $this->assertDatabaseHas('wbcms_seo_audit_pages', ['audit_id' => $audit->id, 'page_id' => $page->id, 'locale' => 'en']);
    }
    $this->assertSame(24, $audit->total);
    Http::assertNothingSent();
  }

  #[Test]
  public function dynamic_bindings_wrapper_copy_and_orphaned_content_prevent_runtime_only_exclusion(): void
  {
    $scope = app(SeoAuditPageScope::class);
    foreach (['content_collection', 'content_bindings', 'copy', 'media', 'unknown-wrapper', 'orphan'] as $case) {
      $page = $this->page('runtime-'.$case);
      $page->blocks()->delete();
      $settings = in_array($case, ['content_collection', 'content_bindings'], true) ? [$case => ['source' => 'synthetic']] : [];
      $wrapper = $page->blocks()->create(['slot_type_id' => $this->slot->id, 'type' => $case === 'unknown-wrapper' ? 'synthetic-wrapper' : 'container', 'status' => 'published', 'settings' => $settings]);
      $page->blocks()->create(['slot_type_id' => $this->slot->id, 'parent_id' => $wrapper->id, 'type' => 'application', 'status' => 'published', 'settings' => ['application_handle' => 'synthetic']]);
      if ($case === 'copy') {
        $wrapper->textTranslations()->create(['locale_id' => $this->tr->id, 'title' => 'Authored fallback']);
      }
      if ($case === 'media') {
        $image = Media::create(['disk' => 'public', 'path' => 'synthetic/scope.jpg', 'filename' => 'scope.jpg', 'mime_type' => 'image/jpeg', 'kind' => 'image', 'visibility' => 'public']);
        $wrapper->update(['media_id' => $image->id]);
      }
      if ($case === 'orphan') {
        $other = $this->page('foreign-parent');
        $page->blocks()->create(['slot_type_id' => $this->slot->id, 'parent_id' => $other->blocks()->first()->id, 'type' => 'application', 'status' => 'published', 'settings' => ['application_handle' => 'synthetic']]);
      }
      $this->assertFalse($scope->excludes($page->fresh()), $case.' must remain inspectable');
    }
    Http::assertNothingSent();
  }

  #[Test]
  public function technical_update_records_and_active_automatic_designs_are_not_standalone_audit_targets(): void
  {
    $article = $this->page('ordinary-article');
    $system = $this->page('technical-system');
    $system->update(['page_type' => Page::TYPE_SYSTEM]);
    $staged = $this->page('technical-update', 'draft');
    $staged->update(['settings' => ['staged_update' => ['type' => Page::STAGED_UPDATE_TYPE, 'source_page_id' => $article->id, 'state' => 'draft']]]);
    $restore = $this->page('technical-restore', 'draft');
    $restore->update(['settings' => ['revision_restore_candidate' => ['source_page_id' => $article->id]]]);
    $activeDesign = $this->page('active-design');
    $draftDesign = $this->page('draft-design');
    $pausedDesign = $this->page('paused-design');
    foreach ([[$activeDesign, 'active', '/records'], [$draftDesign, 'draft', '/draft-records'], [$pausedDesign, 'paused', '/paused-records']] as [$page, $status, $path]) {
      $rule = AutomaticPageRule::create(['name' => 'Synthetic '.$status, 'site_id' => $this->site->id, 'source_handle' => 'synthetic', 'base_path' => $path, 'template_page_id' => $page->id]);
      $rule->forceFill(['status' => $status])->save();
    }
    $retained = $this->page('retained-provider-copy');
    $retained->translations()->first()->update(['path' => '/records/provider-copy']);
    $foreign = Site::create(['name' => 'Other studio', 'handle' => 'other-studio']);
    $foreignRule = AutomaticPageRule::create(['name' => 'Foreign design', 'site_id' => $foreign->id, 'source_handle' => 'synthetic', 'base_path' => '/foreign', 'template_page_id' => $article->id]);
    $foreignRule->forceFill(['status' => 'active'])->save();
    $before = $this->content();
    $audit = $this->finish(app(ManageSeoAudit::class)->start($this->site, 'all'));
    foreach ([$system, $staged, $restore, $activeDesign] as $page) {
      $this->assertDatabaseMissing('wbcms_seo_audit_pages', ['audit_id' => $audit->id, 'page_id' => $page->id]);
    }
    foreach ([$article, $draftDesign, $pausedDesign, $retained] as $page) {
      $this->assertDatabaseHas('wbcms_seo_audit_pages', ['audit_id' => $audit->id, 'page_id' => $page->id, 'locale' => 'en']);
    }
    $this->assertDatabaseHas('wbcms_seo_audit_pages', ['audit_id' => $audit->id, 'page_id' => $retained->id, 'locale' => 'en', 'state' => 'partial']);
    $this->assertSame(10, $audit->total);
    $this->assertSame($before, $this->content());
    Http::assertNothingSent();
  }

  #[Test]
  public function excluding_a_runtime_destination_does_not_verify_its_previous_findings_as_fixed(): void
  {
    $page = $this->page('new-runtime-destination');
    $baseline = $this->finish(app(ManageSeoAudit::class)->start($this->site));
    $page->blocks()->delete();
    $page->blocks()->create(['slot_type_id' => $this->slot->id, 'type' => 'application', 'status' => 'published', 'settings' => ['application_handle' => 'synthetic']]);
    $audit = $this->finish(app(ManageSeoAudit::class)->start($this->site, 'published', $baseline->id));
    $this->assertSame('complete', $audit->state);
    $projection = app(SiteSeoAuditQuery::class)->run($this->site, ['audit' => $audit->id, 'compare' => $baseline->id, 'topic' => 'metadata_fallback']);
    $this->assertTrue($projection['comparison']['eligible']);
    $this->assertNotEmpty($projection['sources']);
    $this->assertNotContains('absent', $projection['sources']->pluck('verification')->all());
    $this->assertContains('unverified', $projection['sources']->pluck('verification')->all());
  }

  #[Test]
  public function mounted_relative_localized_urls_and_automatic_prefixes_are_not_false_missing_targets(): void
  {
    config(['webblocks-cms.public.mount' => 'content']);
    $target = $this->page('target');
    $target->translations()->create(['locale_id' => $this->tr->id, 'name' => 'Hedef', 'slug' => 'hedef', 'path' => '/hedef']);
    $resolver = app(SeoLinkResolver::class);
    $this->assertSame('ok', $resolver->resolve($this->site, 'https://example.test/content/source', 'en', 'target')['state']);
    $this->assertSame('ok', $resolver->resolve($this->site, 'https://example.test/content/tr/kaynak', 'tr', 'hedef')['state']);
    $this->assertSame('outside_scope', $resolver->resolve($this->site, 'https://example.test/content/source', 'en', '/target')['state']);
    $this->assertSame('external', $resolver->resolve($this->site, 'https://example.test/content/source', 'en', 'https://foreign.test/content/target')['state']);
    $this->assertSame('outside_scope', $resolver->resolve($this->site, 'https://example.test/content/source', 'en', '/content/search')['state']);
    $rule = AutomaticPageRule::create(['name' => 'Synthetic', 'site_id' => $this->site->id, 'source_handle' => 'synthetic', 'base_path' => '/records', 'template_page_id' => $target->id]);
    $rule->forceFill(['status' => 'active'])->save();
    $this->assertSame('automatic_not_checked', $resolver->resolve($this->site, 'https://example.test/content/source', 'en', '/content/records/synthetic')['state']);
    $this->assertSame('ok', $resolver->resolve($this->site, 'https://example.test/content/source', 'en', '/content/target')['state']);
    Http::assertNothingSent();
  }

  #[Test]
  public function navigation_definitions_are_traceable_and_do_not_hide_an_orphan_or_count_draft_and_self_sources(): void
  {
    $target = $this->page('target', html: '<h1>Target</h1><a href="/target">Self</a>');
    $this->page('draft-source', 'draft', '<h1>Draft</h1><a href="/target">Draft link</a>');
    $draft = $this->page('draft-target', 'draft');
    $nav = NavigationItem::create(['site_id' => $this->site->id, 'title' => 'Unplaced navigation', 'link_type' => 'page', 'page_id' => $target->id, 'visibility' => 'visible']);
    NavigationItem::create(['site_id' => $this->site->id, 'title' => 'Draft definition', 'link_type' => 'page', 'page_id' => $draft->id, 'visibility' => 'visible']);
    $audit = $this->finish(app(ManageSeoAudit::class)->start($this->site));
    $row = DB::table('wbcms_seo_audit_pages')->where('audit_id', $audit->id)->where('page_id', $target->id)->where('locale', 'en')->first();
    $this->assertDatabaseHas('wbcms_seo_audit_findings', ['audit_page_id' => $row->id, 'code' => 'no_incoming_links']);
    $this->assertDatabaseHas('wbcms_seo_audit_links', ['audit_id' => $audit->id, 'navigation_item_id' => $nav->id, 'source' => 'navigation_definition', 'target_page_id' => $target->id]);
    $this->assertDatabaseHas('wbcms_seo_audit_links', ['audit_id' => $audit->id, 'source' => 'navigation_definition', 'target_page_id' => $draft->id, 'state' => 'unpublished_target']);
    $this->assertDatabaseHas('wbcms_seo_audit_links', ['audit_id' => $audit->id, 'navigation_item_id' => $nav->id, 'target_locale' => 'tr', 'state' => 'missing_target_translation']);
  }

  #[Test]
  public function failed_renders_are_unavailable_retryable_and_never_leak_exception_text(): void
  {
    $this->page('one');
    $presenter = app(PublicPagePresenter::class);
    $this->mock(PublicPagePresenter::class)->shouldReceive('present')->andThrow(new \RuntimeException('synthetic-private-detail'));
    $audit = $this->finish(app(ManageSeoAudit::class)->start($this->site));
    $this->assertSame('partial', $audit->state);
    $this->assertDatabaseHas('wbcms_seo_audit_pages', ['audit_id' => $audit->id, 'state' => 'unavailable']);
    $report = app(SiteSeoAuditQuery::class)->run($this->site, []);
    $this->assertStringNotContainsString('synthetic-private-detail', json_encode($report));
    $this->app->instance(PublicPagePresenter::class, $presenter);
    app(ManageSeoAudit::class)->transition($audit, 'retry');
    $this->finish($audit);
    $this->assertSame('complete', $audit->state);
    $this->assertDatabaseMissing('wbcms_seo_audit_findings', ['audit_id' => $audit->id, 'code' => 'render_failed']);
  }

  #[Test]
  public function inventory_and_processing_are_bounded_and_scheduler_command_resumes_work(): void
  {
    for ($i = 0; $i < 51; $i++) {
      Page::create(['site_id' => $this->site->id, 'title' => 'Page '.$i, 'slug' => 'page-'.$i, 'status' => 'draft']);
    }
    $audit = app(ManageSeoAudit::class)->start($this->site, 'all');
    app(SiteSeoAuditWorker::class)->advance($audit->id, 1);
    $audit->refresh();
    $this->assertSame('inventory', $audit->phase);
    $this->assertSame(102, $audit->total);
    $this->assertSame(0, $audit->processed);
    $this->artisan('webblocks:seo:work', ['--limit' => 1])->assertSuccessful();
    $audit->refresh();
    $this->assertSame('inspect', $audit->phase);
    $this->assertSame(104, $audit->total);
  }

  #[Test]
  public function single_page_metadata_targets_and_freshness_use_saved_changes_and_preserve_publication(): void
  {
    $page = $this->page('one', 'draft', '<h1>First</h1><h1>Second</h1>');
    $this->withToken($this->token());
    $report = app(PageSeoReport::class)->run($page, 'en');
    $this->assertFalse($report['stale']);
    $this->assertSame('site_fallback', $report['metadata']['description']['source']);
    $finding = collect($report['editorial'])->firstWhere('code', 'h1_multiple');
    $this->assertSame('First', $finding['examples'][0]['example']);
    $this->assertSame('block', $finding['action']['kind']);
    $this->assertStringContainsString('edit='.$page->blocks()->first()->id, $finding['action']['href']);
    $this->assertStringContainsString('locale=en', $finding['action']['href']);
    $url = '/webadmin/api/pages/'.$page->id.'/seo-check/freshness?locale=en&source_version='.$report['source_version'];
    $this->getJson($url)->assertOk()->assertJsonPath('stale', false);
    $page->translations()->first()->update(['seo_description' => 'Page-specific description']);
    $this->getJson($url)->assertOk()->assertJsonPath('stale', true);
    $updated = $this->getJson('/webadmin/api/pages/'.$page->id.'/seo-check?locale=en')->assertOk();
    $updated->assertJsonPath('report.metadata.description.source', 'translation_seo_description')->assertJsonPath('report.metadata.description.value', 'Page-specific description');
    $this->assertSame('draft', $page->fresh()->status);
  }

  #[Test]
  public function update_migration_is_idempotent_and_evidence_has_no_json_columns(): void
  {
    $migration = require dirname(__DIR__, 2).'/database/migrations/updates/2026_11_03_120000_create_seo_audits.php';
    $migration->up();
    $migration->up();
    Schema::drop('wbcms_seo_audit_links');
    $migration->up();
    $this->assertTrue(Schema::hasTable('wbcms_seo_audit_links'));
    foreach (['wbcms_seo_audits', 'wbcms_seo_audit_pages', 'wbcms_seo_audit_findings', 'wbcms_seo_audit_links'] as $table) {
      foreach (Schema::getColumns($table) as $column) {
        $this->assertNotSame('json', $column['type_name']);
      }
    }
    $audit = $this->finish(app(ManageSeoAudit::class)->start($this->site));
    $audit->delete();
    $this->assertDatabaseCount('wbcms_seo_audit_pages', 0);
    $this->assertDatabaseCount('wbcms_seo_audit_locales', 0);
  }

  #[Test]
  public function shared_rendered_links_keep_owner_and_navigation_identity_without_public_trace_markup(): void
  {
    $target = $this->page('target');
    $source = $this->page('source');
    $nav = NavigationItem::create(['site_id' => $this->site->id, 'title' => 'Target nav', 'menu_key' => 'primary', 'link_type' => 'page', 'page_id' => $target->id, 'visibility' => 'visible']);
    $header = SlotType::create(['name' => 'Header', 'slug' => 'header', 'status' => 'published']);
    $shared = SharedSlot::create(['site_id' => $this->site->id, 'name' => 'Shared header', 'handle' => 'header', 'slot_name' => 'header', 'is_active' => true]);
    $manager = app(SharedSlotSourcePageManager::class);
    $owner = $manager->ensureFor($shared);
    $block = $owner->blocks()->create(['slot_type_id' => $header->id, 'type' => 'navigation-auto', 'status' => 'published']);
    $manager->rebuildAssignments($shared);
    $source->slots()->create(['slot_type_id' => $header->id, 'source_type' => PageSlot::SOURCE_TYPE_SHARED_SLOT, 'shared_slot_id' => $shared->id]);
    $report = app(PageSeoReport::class)->run($source, 'en', 'en', true);
    $link = collect($report['links'])->firstWhere('navigation_item_id', $nav->id);
    $this->assertNotNull($link);
    $this->assertSame($block->id, $link['block_id']);
    $this->assertSame($owner->id, $link['owner_page_id']);
    $this->get('/source')->assertOk()->assertDontSee('data-wb-seo-navigation', false)->assertDontSee('<!--seo-', false);
    $audit = $this->finish(app(ManageSeoAudit::class)->start($this->site));
    $this->assertDatabaseMissing('wbcms_seo_audit_pages', ['audit_id' => $audit->id, 'page_id' => $owner->id]);
    $this->assertDatabaseHas('wbcms_seo_audit_links', ['audit_id' => $audit->id, 'source' => 'rendered', 'block_id' => $block->id, 'navigation_item_id' => $nav->id, 'is_public_source' => true]);
  }

  #[Test]
  public function draft_blocks_and_protected_published_sources_do_not_count_as_public_incoming_links(): void
  {
    $target = $this->page('target');
    $source = $this->page('source', html: '<h1>Source</h1><a href="/target">Draft block link</a>');
    $source->blocks()->first()->update(['status' => 'draft']);
    $protected = $this->page('protected', html: '<h1>Restricted</h1><a href="/target">Restricted link</a>');
    $protected->accessRule()->create(['package_id' => null]);
    $audit = $this->finish(app(ManageSeoAudit::class)->start($this->site));
    $row = DB::table('wbcms_seo_audit_pages')->where('audit_id', $audit->id)->where('page_id', $target->id)->where('locale', 'en')->first();
    $this->assertDatabaseHas('wbcms_seo_audit_findings', ['audit_page_id' => $row->id, 'code' => 'no_incoming_links']);
    $this->assertDatabaseMissing('wbcms_seo_audit_links', ['audit_id' => $audit->id, 'target_page_id' => $target->id, 'is_public_source' => true]);
  }

  #[Test]
  public function retrying_an_interrupted_inventory_cannot_skip_uninventoried_pages(): void
  {
    for ($i = 0; $i < 51; $i++) {
      Page::create(['site_id' => $this->site->id, 'title' => 'Page '.$i, 'slug' => 'page-'.$i, 'status' => 'draft']);
    }
    $audit = app(ManageSeoAudit::class)->start($this->site, 'all');
    app(SiteSeoAuditWorker::class)->advance($audit->id, 1);
    $audit->refresh()->update(['state' => 'failed']);
    app(ManageSeoAudit::class)->transition($audit, 'retry');
    $this->assertSame('inventory', $audit->fresh()->phase);
    app(SiteSeoAuditWorker::class)->advance($audit->id, 1);
    $this->assertSame(104, $audit->fresh()->total);
    $this->assertSame('inspect', $audit->fresh()->phase);
  }

  #[Test]
  public function exact_image_examples_and_custom_head_targets_point_to_the_actual_source(): void
  {
    $page = $this->page('one', html: '<h1>One</h1><img alt="" src="decorative" width="20" height="20"><img src="missing-alt" width="20" height="20"><h3>Skipped</h3>');
    $this->site->update(['custom_head_html' => '<title>Extra title</title>']);
    $report = app(PageSeoReport::class)->run($page, 'en');
    $finding = collect($report['technical'])->firstWhere('code', 'image_alt_missing');
    $this->assertCount(1, $finding['examples']);
    $this->assertStringContainsString('missing-alt', $finding['examples'][0]['example']);
    $titles = collect($report['technical'])->firstWhere('code', 'title_multiple');
    $extra = collect($titles['examples'])->firstWhere('origin', 'site_head');
    $this->assertSame('site_head', $extra['action']['kind']);
    $this->assertStringContainsString('tab=head', $extra['action']['href']);
    $skipped = collect($report['editorial'])->firstWhere('code', 'heading_skipped');
    $this->assertSame('Skipped', $skipped['examples'][0]['example']);
  }

  #[Test]
  public function malformed_filters_disabled_languages_and_sites_without_languages_are_rejected(): void
  {
    $this->withToken($this->token());
    $url = '/webadmin/api/sites/'.$this->site->id.'/seo-audits';
    foreach (['locale[]=en', 'locale=de', 'page_id=-1', 'per_page=101', 'category=invalid', 'link_state=invalid', 'audit=invalid', 'pages_page=0'] as $query) {
      $this->getJson($url.'?'.$query)->assertUnprocessable();
    }
    $this->getJson($url.'?locale=TR')->assertOk();
    $this->site->locales()->updateExistingPivot($this->tr->id, ['is_enabled' => false]);
    $this->getJson($url.'?locale=tr')->assertUnprocessable();
    $this->site->locales()->updateExistingPivot($this->en->id, ['is_enabled' => false]);
    $this->postJson($url)->assertUnprocessable();
    $this->assertDatabaseCount('wbcms_seo_audits', 0);
    $this->flushHeaders();
    $this->actingAs($this->actor())->get('/webadmin/sites/'.$this->site->id.'/seo?tab=links&per_page=101')
      ->assertRedirect(route('admin.sites.seo-audits.index', ['site' => $this->site, 'tab' => 'links']));
  }

  #[Test]
  public function translations_and_discovery_cover_the_workspace_and_audit_operations(): void
  {
    $english = require dirname(__DIR__, 2).'/resources/lang/en/seo_workspace.php';
    foreach (['tr', 'de', 'es', 'fr', 'it'] as $locale) {
      $other = require dirname(__DIR__, 2).'/resources/lang/'.$locale.'/seo_workspace.php';
      $this->assertSame(array_keys($english), array_keys($other));
      foreach (['states', 'phases', 'page_states', 'results'] as $group) {
        $this->assertSame(array_keys($english[$group]), array_keys($other[$group]));
      }
    }
    $reviewSource = Arr::dot(require dirname(__DIR__, 2).'/resources/lang/en/seo_review.php');
    foreach (['tr', 'de', 'es', 'fr', 'it'] as $locale) {
      $target = Arr::dot(require dirname(__DIR__, 2).'/resources/lang/'.$locale.'/seo_review.php');
      $this->assertSame(array_keys($reviewSource), array_keys($target));
      foreach ($reviewSource as $key => $english) {
        preg_match_all('/:[a-z_]+/', $english, $expected);
        preg_match_all('/:[a-z_]+/', $target[$key], $actual);
        $this->assertEqualsCanonicalizing($expected[0], $actual[0], $locale.': '.$key);
      }
    }
    $paths = app(InternalApiDiscoveryController::class)->openapi()->getData(true)['paths'];
    $this->assertSame('content.read', $paths['/sites/{site}/seo-audits']['post']['x-required-capability']);
    $this->assertSame('content.read', $paths['/pages/{page}/seo-check/freshness']['get']['x-required-capability']);
  }

  #[Test]
  public function custom_roles_need_all_source_read_permissions_and_revocation_remains_effective(): void
  {
    $page = $this->page('one');
    $admin = $this->actor('super_admin');
    $reader = $this->actor();
    $role = app(WriteCmsAccess::class)->role($admin, ['name' => 'Synthetic page reader', 'permissions' => ['cms.panel.access', 'cms.pages.read']]);
    $reader->sites()->updateExistingPivot($this->site->id, ['role_id' => $role->id]);
    $this->actingAs($reader)->get('/webadmin/pages/'.$page->id.'/seo-check')->assertOk();
    $this->get('/webadmin/sites/'.$this->site->id.'/seo')->assertForbidden();
    foreach (['cms.navigation.read', 'cms.shared-slots.read'] as $permission) {
      DB::table('wbcms_acl_role_permissions')->insert(['role_id' => $role->id, 'permission' => $permission]);
    }
    $this->get('/webadmin/sites/'.$this->site->id.'/seo')->assertOk();
    $token = app(CmsApiTokenIssuer::class)->issue('Synthetic reader', creator: $reader, capabilities: ['content.read'], tokenType: 'personal', allowedSiteIds: [$this->site->id])->plainToken;
    $url = '/webadmin/api/sites/'.$this->site->id.'/seo-audits';
    $this->withToken($token)->postJson($url)->assertStatus(202);
    DB::table('wbcms_acl_role_permissions')->where('role_id', $role->id)->where('permission', 'cms.navigation.read')->delete();
    $this->getJson($url)->assertForbidden();
  }

  #[Test]
  public function a_pause_during_render_rejects_that_workers_late_result(): void
  {
    $page = $this->page('one');
    $manage = app(ManageSeoAudit::class);
    $audit = $manage->start($this->site);
    app(SiteSeoAuditWorker::class)->advance($audit->id, 3); // Inventory and both navigation languages.
    $presenter = app(PublicPagePresenter::class);
    $this->mock(PublicPagePresenter::class)->shouldReceive('present')->once()->andReturnUsing(function (...$arguments) use ($presenter, $manage, $audit) {
      $manage->transition($audit, 'pause');

      return $presenter->present(...$arguments);
    });
    app(SiteSeoAuditWorker::class)->advance($audit->id, 1);
    $this->assertSame('paused', $audit->fresh()->state);
    $this->assertSame(2, $audit->fresh()->processed);
    $this->assertDatabaseHas('wbcms_seo_audit_pages', ['audit_id' => $audit->id, 'page_id' => $page->id, 'locale' => 'en', 'state' => 'pending']);
    $this->app->instance(PublicPagePresenter::class, $presenter);
    $manage->transition($audit, 'resume');
    $this->finish($audit);
  }

  #[Test]
  public function rendered_link_truncation_is_partial_and_never_silently_complete(): void
  {
    $page = $this->page('heavy', html: '<h1>Heavy</h1>'.str_repeat('<a href="/target">Target</a>', 2001));
    $report = app(PageSeoReport::class)->run($page, 'en', 'en', true);
    $this->assertCount(2000, $report['links']);
    $this->assertSame('partial', $report['inspection_status']);
    $this->assertContains('links_truncated', array_column($report['not_checked'], 'code'));
  }

  #[Test]
  public function retention_is_processed_in_the_background_and_enqueue_never_deletes_large_evidence(): void
  {
    for ($i = 0; $i < 10; $i++) {
      SeoAudit::create(['site_id' => $this->site->id, 'state' => 'complete', 'phase' => 'finished', 'source_version' => app(SeoSourceVersion::class)->current(), 'cms_version' => 'synthetic']);
    }
    $oldest = SeoAudit::min('id');
    $audit = app(ManageSeoAudit::class)->start($this->site);
    $this->assertDatabaseCount('wbcms_seo_audits', 11);
    $this->assertDatabaseHas('wbcms_seo_audits', ['id' => $oldest]);
    app(SiteSeoAuditWorker::class)->advance($audit->id, 1);
    $this->assertDatabaseCount('wbcms_seo_audits', 10);
    $this->assertDatabaseMissing('wbcms_seo_audits', ['id' => $oldest]);
    $this->assertDatabaseHas('wbcms_seo_audits', ['id' => $audit->id]);
  }

  #[Test]
  public function published_is_the_run_default_and_other_scopes_are_explicit_and_saved(): void
  {
    $published = $this->page('public');
    $draft = $this->page('draft', 'draft');
    $review = $this->page('review', 'in_review');
    $archived = $this->page('archive', 'archived');
    $this->withToken($this->token());
    $url = '/webadmin/api/sites/'.$this->site->id.'/seo-audits';
    $id = $this->postJson($url)->assertStatus(202)->json('audit.id');
    $audit = $this->finish(SeoAudit::findOrFail($id));
    $this->assertSame('published', $audit->content_scope);
    $this->assertSame([$published->id], DB::table('wbcms_seo_audit_pages')->where('audit_id', $id)->where('page_id', '>', 0)->distinct()->pluck('page_id')->all());
    $preparationId = $this->postJson($url, ['content_scope' => 'preparation'])->assertStatus(202)->json('audit.id');
    $this->postJson($url, ['content_scope' => 'all'])->assertConflict();
    $this->finish(SeoAudit::findOrFail($preparationId));
    $this->assertSame([$draft->id, $review->id], DB::table('wbcms_seo_audit_pages')->where('audit_id', $preparationId)->where('page_id', '>', 0)->distinct()->orderBy('page_id')->pluck('page_id')->all());
    $all = $this->finish(app(ManageSeoAudit::class)->start($this->site, 'all'));
    $this->assertDatabaseHas('wbcms_seo_audit_pages', ['audit_id' => $all->id, 'page_id' => $archived->id]);
    $this->postJson($url, ['content_scope' => 'unsupported'])->assertUnprocessable();
  }

  #[Test]
  public function common_limits_are_not_repeated_findings_or_topics_in_new_or_historical_runs(): void
  {
    $this->page('one');
    $audit = $this->finish(app(ManageSeoAudit::class)->start($this->site));
    $this->assertSame(0, DB::table('wbcms_seo_audit_findings')->where('audit_id', $audit->id)->whereIn('code', ['live_delivery', 'performance', 'scripts'])->count());
    $row = DB::table('wbcms_seo_audit_pages')->where('audit_id', $audit->id)->where('page_id', '>', 0)->first();
    DB::table('wbcms_seo_audit_findings')->insert(['audit_id' => $audit->id, 'audit_page_id' => $row->id, 'category' => 'not_checked', 'code' => 'performance']);
    $report = app(SiteSeoAuditQuery::class)->run($this->site, []);
    $this->assertNotContains('performance', $report['topics']->pluck('topic')->all());
    $this->assertSame(1, $report['summary']['pages']);
    $this->assertSame(2, $report['summary']['variants']);
  }

  #[Test]
  public function shared_links_merge_by_real_source_and_language_with_distinct_page_counts_and_paginated_uses(): void
  {
    $one = $this->page('one');
    $two = $this->page('two');
    $local = $this->page('local', html: '<h1>Local</h1><img src="/synthetic.png"><a href="/missing">Missing</a><a href="/missing-other">Different address</a>');
    $header = SlotType::create(['name' => 'Header', 'slug' => 'header', 'status' => 'published']);
    $shared = SharedSlot::create(['site_id' => $this->site->id, 'name' => 'Shared header', 'handle' => 'header', 'slot_name' => 'header', 'is_active' => true]);
    $manager = app(SharedSlotSourcePageManager::class);
    $owner = $manager->ensureFor($shared);
    $block = $owner->blocks()->create(['slot_type_id' => $header->id, 'type' => 'html', 'status' => 'published']);
    foreach ([$this->en, $this->tr] as $language) {
      $block->textTranslations()->create(['locale_id' => $language->id, 'content' => '<a id="shared-duplicate" href="/missing">Missing</a><span id="shared-duplicate">Repeated ID</span>']);
    }
    $manager->rebuildAssignments($shared);
    foreach ([$one, $two] as $page) {
      $page->slots()->create(['slot_type_id' => $header->id, 'source_type' => PageSlot::SOURCE_TYPE_SHARED_SLOT, 'shared_slot_id' => $shared->id]);
    }
    foreach ([$one, $two] as $page) {
      $page->translations()->create(['locale_id' => $this->tr->id, 'name' => 'Sayfa '.$page->id, 'path' => '/sayfa-'.$page->id, 'slug' => 'sayfa-'.$page->id]);
    }
    $audit = $this->finish(app(ManageSeoAudit::class)->start($this->site));
    $query = app(SiteSeoAuditQuery::class);
    $turkish = $query->run($this->site, ['topic' => 'missing_page', 'locale' => 'tr']);
    $this->assertSame(1, $turkish['sources']->total());
    $this->assertSame('tr', $turkish['sources']->first()->locale);
    $this->assertSame(2, $turkish['sources']->first()->pages_count);
    $report = $query->run($this->site, ['topic' => 'missing_page', 'locale' => 'en', 'per_page' => 1]);
    $this->assertSame(3, $report['sources']->total()); // One shared source, two distinct page-owned URLs.
    $source = $report['sources']->first();
    $this->assertSame('block', $source->source_kind);
    $this->assertSame($block->id, $source->source_id);
    $this->assertSame(2, $source->pages_count);
    $this->assertStringContainsString('/shared-slots/'.$shared->id, $source->action['href']);
    $topic = $report['topics']->firstWhere('topic', 'missing_page');
    $this->assertSame(3, $topic->pages_count); // Local page is counted once despite its two links.
    $uses = $query->run($this->site, ['topic' => 'missing_page', 'locale' => 'en', 'source' => $source->source, 'per_page' => 1]);
    $this->assertSame(2, $uses['affected_pages']->total());
    $this->assertSame('en', $uses['affected_pages']->first()->locale);
    $actor = $this->actor();
    $repairReport = $query->run($this->site, ['locale' => 'en', 'per_page' => 1], repairsOnly: true);
    $repairSource = $repairReport['sources']->first();
    $this->assertSame('duplicate_ids', $repairSource->topic);
    $this->assertSame(2, $repairSource->pages_count);
    $base = '/webadmin/sites/'.$this->site->id.'/seo/issues/duplicate_ids?audit='.$audit->id.'&locale=en&per_page=1';
    $fixtureResponse = $this->actingAs($actor)->get($base)->assertOk()->assertSee('Back to SEO audit')->assertSee('pages_page=2', false)->assertSee('Go to page (new tab)')->assertSee('Edit (new tab)');
    if ($path = getenv('WEBBLOCKS_SEO_FIXTURE')) {
      $response = getenv('WEBBLOCKS_SEO_FIXTURE_SCREEN') === 'sources' ? $fixtureResponse : $this->get('/webadmin/sites/'.$this->site->id.'/seo?audit='.$audit->id)->assertOk();
      file_put_contents($path, $response->getContent());
    }
    $this->get($base.'&pages_page=2')->assertOk()->assertSee('Showing 2-2 of 2')->assertSee('locale=en', false);
    $this->get('/webadmin/sites/'.$this->site->id.'/seo?locale=tr')->assertOk()->assertSee('SEO issues')->assertDontSee('sources_page=2', false);
    $this->get('/webadmin/sites/'.$this->site->id.'/seo/issues/duplicate_ids?locale=tr')->assertOk()->assertSee('Page list (2)');
    $this->get('/webadmin/sites/'.$this->site->id.'/seo/issues/title_missing?locale=tr')->assertNotFound();

  }

  #[Test]
  public function verification_compares_saved_evidence_without_editing_or_publishing_and_requires_complete_coverage(): void
  {
    $page = $this->page('one');
    $old = $this->finish(app(ManageSeoAudit::class)->start($this->site));
    $page->translations()->where('locale_id', $this->en->id)->update(['seo_description' => 'A page-specific description']);
    $this->assertSame('published', $page->fresh()->status);
    $this->withToken($this->token());
    $url = '/webadmin/api/sites/'.$this->site->id.'/seo-audits';
    $id = $this->postJson($url, ['content_scope' => 'published', 'compare' => $old->id, 'topic' => 'metadata_fallback'])->assertStatus(202)->json('audit.id');
    $pending = app(SiteSeoAuditQuery::class)->run($this->site, ['compare' => $old->id, 'topic' => 'metadata_fallback']);
    $this->assertFalse($pending['comparison']['eligible']);
    $this->assertNotContains('absent', $pending['sources']->pluck('verification')->all());
    $new = $this->finish(SeoAudit::findOrFail($id));
    $before = $this->content();
    $report = app(SiteSeoAuditQuery::class)->run($this->site, ['topic' => 'metadata_fallback']);
    $this->assertTrue($report['comparison']['eligible']); // Baseline persists when the URL is reopened.
    $resolved = $report['sources']->firstWhere('locale', 'en');
    $this->assertSame('absent', $resolved->verification);
    $this->assertSame($before, $this->content());
    $this->flushHeaders();
    $this->actingAs($this->actor())->get('/webadmin/sites/'.$this->site->id.'/seo?topic=metadata_fallback')->assertOk()->assertViewHas('sources', fn ($rows) => $rows->isEmpty())->assertDontSee('No longer reported in the new check');
    DB::table('wbcms_seo_audit_pages')->where('audit_id', $new->id)->where('page_id', $page->id)->where('locale', 'en')->update(['state' => 'unavailable']);
    $unavailable = app(SiteSeoAuditQuery::class)->run($this->site, ['topic' => 'metadata_fallback']);
    $this->assertSame('unverified', $unavailable['sources']->firstWhere('locale', 'en')->verification);
    $new->update(['cms_version' => 'different-runtime']);
    $this->assertFalse(app(SiteSeoAuditQuery::class)->run($this->site, [])['comparison']['eligible']);
    $new->update(['cms_version' => WebBlocks::VERSION]);
    $new->update(['content_scope' => 'all']);
    $this->assertFalse(app(SiteSeoAuditQuery::class)->run($this->site, [])['comparison']['eligible']);
    $new->update(['content_scope' => 'published']);
    $this->site->update(['seo_description' => 'Changed after verification']);
    $this->assertFalse(app(SiteSeoAuditQuery::class)->run($this->site, [])['comparison']['eligible']);
  }

  #[Test]
  public function comparisons_reject_foreign_audits_and_sources_and_preserve_an_old_baseline_during_processing(): void
  {
    $this->page('one');
    $baseline = $this->finish(app(ManageSeoAudit::class)->start($this->site));
    for ($i = 0; $i < 9; $i++) {
      SeoAudit::create(['site_id' => $this->site->id, 'state' => 'complete', 'source_version' => 'older', 'cms_version' => 'synthetic']);
    }
    $new = app(ManageSeoAudit::class)->start($this->site, 'published', $baseline->id);
    $this->finish($new);
    $this->assertDatabaseHas('wbcms_seo_audits', ['id' => $baseline->id]);
    $other = Site::create(['name' => 'Other', 'handle' => 'other']);
    $foreign = app(ManageSeoAudit::class)->start($other);
    $this->withToken($this->token());
    $url = '/webadmin/api/sites/'.$this->site->id.'/seo-audits';
    $count = SeoAudit::count();
    $this->postJson($url, ['compare' => $foreign->id])->assertNotFound();
    $this->assertSame($count, SeoAudit::count());
    $this->getJson($url.'?compare='.$foreign->id)->assertNotFound();
    $this->getJson($url.'?topic=metadata_fallback&source=f-999999')->assertNotFound();
    $this->getJson($url.'?source=invalid')->assertUnprocessable();
  }

  #[Test]
  public function scope_upgrade_preserves_legacy_meaning_and_retries_after_partial_ddl(): void
  {
    $old = SeoAudit::create(['site_id' => $this->site->id, 'source_version' => 'historical', 'cms_version' => 'historical']);
    Schema::table('wbcms_seo_audits', fn ($table) => $table->dropColumn(['content_scope', 'comparison_audit_id']));
    $migration = require dirname(__DIR__, 2).'/database/migrations/updates/2026_12_25_120000_add_seo_audit_scope.php';
    $migration->up();
    $this->assertSame('all', $old->fresh()->content_scope);
    $old->refresh()->update(['content_scope' => 'preparation']);
    Schema::table('wbcms_seo_audits', fn ($table) => $table->dropColumn('comparison_audit_id'));
    $migration->up();
    $migration->up();
    $this->assertSame('preparation', $old->fresh()->content_scope);
    $this->assertSame('historical', $old->fresh()->source_version);
  }

  #[Test]
  public function historical_names_and_editing_sources_never_cross_the_audited_site_boundary(): void
  {
    $local = $this->page('local', html: '<h1>Local</h1><a href="/missing">Missing</a>');
    $audit = $this->finish(app(ManageSeoAudit::class)->start($this->site));
    $other = Site::create(['name' => 'Private other-site name', 'handle' => 'other-private']);
    $other->locales()->sync([$this->en->id => ['is_enabled' => true]]);
    $foreign = Page::create(['site_id' => $other->id, 'title' => 'Private other-site page', 'slug' => 'private', 'status' => 'published']);
    $foreignBlock = $foreign->blocks()->create(['slot_type_id' => $this->slot->id, 'type' => 'html', 'status' => 'published']);
    DB::table('wbcms_seo_audit_links')->where('audit_id', $audit->id)->update(['block_id' => $foreignBlock->id, 'owner_page_id' => $foreign->id]);
    $report = app(SiteSeoAuditQuery::class)->run($this->site, ['topic' => 'missing_page']);
    $this->assertNull($report['sources']->first()->name);
    $this->assertNull($report['sources']->first()->action);
    DB::table('wbcms_seo_audit_pages')->where('audit_id', $audit->id)->where('page_id', $local->id)->update(['page_id' => $foreign->id]);
    $moved = app(SiteSeoAuditQuery::class)->run($this->site, ['topic' => 'missing_page']);
    $this->assertStringNotContainsString('Private other-site', json_encode($moved));
    $this->assertFalse($moved['pages']->firstWhere('page_id', $foreign->id)->available);
    $this->actingAs($this->actor())->get('/webadmin/sites/'.$this->site->id.'/seo?topic=missing_page')->assertOk()->assertDontSee('Private other-site');
  }

  private function content(): array
  {
    return array_map(fn ($table) => DB::table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all(), [
      'wbcms_pages', 'wbcms_page_translations', 'wbcms_blocks', 'wbcms_block_text_translations', 'wbcms_page_revisions',
    ]);
  }
}
