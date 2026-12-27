<?php

declare(strict_types=1);

namespace WebBlocks\Cms\Tests\Feature;

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Models\BlockType;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\PageSlot;
use WebBlocks\Cms\Models\PluginLifecycle;
use WebBlocks\Cms\Models\SharedSlot;
use WebBlocks\Cms\Models\SharedSlotBlock;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Models\SlotType;
use WebBlocks\Cms\Support\Blocks\CoreBlockTypeCatalogSyncer;
use WebBlocks\Cms\Support\Catalog\CoreLayoutCatalogSyncer;
use WebBlocks\Cms\Support\Locales\LocaleResolver;
use WebBlocks\Cms\Support\Pages\PageRouteResolver;
use WebBlocks\Cms\Support\Pages\PublicPageReadGraph;
use WebBlocks\Cms\Support\Pages\PublicSharedSlotResolver;
use WebBlocks\Cms\Support\Plugins\InstalledPluginRepository;
use WebBlocks\Cms\Support\PublicRendering\RequestMemo;
use WebBlocks\Cms\Support\SharedSlots\SharedSlotSourcePageManager;
use WebBlocks\Cms\Tests\TestCase;

class PublicReadGraphTest extends TestCase
{
  protected function defineEnvironment($app): void
  {
    parent::defineEnvironment($app);
    $app['config']->set('cms.install.guard_enabled', false);
    $app['config']->set('cms.multisite.unknown_host_fallback', true);
    $app['config']->set('webblocks-cms.routes.public', true);
  }

  protected function defineDatabaseMigrations(): void
  {
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
  }

  public function test_native_page_and_shared_blocks_use_one_settings_and_translation_batch(): void
  {
    [$site, $page] = $this->fixture();
    $page->setRelation('site', $site);
    $queries = $this->queries(fn () => app(PublicPageReadGraph::class)->load($page));
    foreach (['wbcms_blocks', 'wbcms_setting_documents', 'wbcms_setting_nodes', 'wbcms_block_text_translations'] as $table) {
      $this->assertSame(1, $this->reads($queries, $table), $table);
    }
    foreach (['wbcms_block_button_translations', 'wbcms_block_image_translations', 'wbcms_block_contact_form_translations'] as $table) {
      $this->assertSame(0, $this->reads($queries, $table), $table);
    }
    $this->assertSame(0, $this->reads($queries, 'wbcms_blocks', 'where "page_id" = ?'));
    $this->assertSame(9, $page->blocks->count());
    $this->assertSame(2, $page->slots->where('source_type', PageSlot::SOURCE_TYPE_SHARED_SLOT)->count());
    foreach ($page->slots->where('source_type', PageSlot::SOURCE_TYPE_SHARED_SLOT) as $slot) {
      $this->assertSame($page, $slot->page);
      foreach ($slot->sharedSlot->slotBlocks as $assignment) {
        $this->assertTrue($assignment->relationLoaded('block'));
        $this->assertTrue($assignment->block->relationLoaded('textTranslations'));
        $this->assertSame('center', $assignment->block->setting('alignment'));
      }
    }
    $this->get('https://example.test/catalog')->assertOk()->assertSee('Shared header')->assertSee('Shared footer')->assertSee('Visible catalogue');
    $this->get('https://example.test/tr/katalog')->assertOk()->assertSee('Translated header')->assertSee('Translated footer')->assertSee('/tr/hedef-0', false);
  }

  public function test_incompatible_shared_slots_and_draft_blocks_remain_unrendered(): void
  {
    [, $page] = $this->fixture();
    SharedSlot::where('handle', 'graph-footer')->update(['is_active' => false]);
    Block::where('title', 'Shared header')->update(['status' => 'draft']);
    Block::create(['page_id' => $page->id, 'slot_type_id' => SlotType::where('slug', 'main')->value('id'), 'type' => 'plain_text', 'status' => 'draft', 'content' => 'Unpublished secret']);
    $this->get('https://example.test/catalog')->assertOk()->assertDontSee('Shared header')->assertDontSee('Shared footer')->assertDontSee('Unpublished secret');
  }

  public function test_custom_block_scopes_keep_the_native_per_source_limit(): void
  {
    $this->fixture();
    $scopes = Block::getAllGlobalScopes();
    Block::addGlobalScope('synthetic-limit', fn ($query) => $query->limit(1));
    try {
      $this->get('https://example.test/catalog')->assertOk()->assertSee('Shared header')->assertSee('Shared footer')->assertSee('Visible catalogue');
    } finally {
      Block::setAllGlobalScopes($scopes);
    }
  }

  public function test_link_projection_does_not_hydrate_page_settings_and_refreshes_after_writes(): void
  {
    [$site] = $this->fixture();
    $routes = app(PageRouteResolver::class);
    app(LocaleResolver::class)->default();
    app(LocaleResolver::class)->enabled('tr', $site);
    $queries = $this->queries(fn () => $routes->primeLocalizedUrls(['/target-0', '/absent'], $site));
    foreach (['wbcms_pages', 'wbcms_persistent_documents', 'wbcms_persistent_nodes', 'wbcms_page_runtime_settings', 'wbcms_page_runtime_items'] as $table) {
      $this->assertSame(0, $this->reads($queries, $table), $table);
    }
    $this->assertSame(2, $this->reads($queries, 'wbcms_page_translations'));
    $this->assertCount(0, $this->queries(function () use ($routes, $site): void {
      $this->assertSame('/tr/hedef-0?q=1#heading', $routes->localizedPublicUrl('/target-0?q=1#heading', 'tr', $site));
      $this->assertSame('/absent', $routes->localizedPublicUrl('/absent', 'tr', $site));
    }));
    $id = Page::whereHas('translations', fn ($query) => $query->where('path', '/target-0'))->value('id');
    DB::table('wbcms_pages')->where('id', $id)->update(['status' => 'draft']);
    $this->assertSame('/target-0', $routes->localizedPublicUrl('/target-0', 'tr', $site));
    DB::table('wbcms_pages')->where('id', $id)->update(['status' => 'published']);
    DB::table('wbcms_page_translations')->where('page_id', $id)->where('path', '/hedef-0')->update(['path' => '/changed']);
    $this->assertSame('/tr/changed', $routes->localizedPublicUrl('/target-0', 'tr', $site));
  }

  public function test_page_retrieved_observers_keep_complete_model_and_settings_reads_for_links(): void
  {
    [$site] = $this->fixture();
    $seen = 0;
    app('events')->listen('eloquent.retrieved: '.Page::class, function (Page $page) use (&$seen): void {
      $this->assertSame('target-layout', $page->settings['public_shell']);
      $seen++;
    });
    try {
      $this->assertSame('/tr/hedef-0', app(PageRouteResolver::class)->localizedPublicUrl('/target-0', 'tr', $site));
      $this->assertSame(1, $seen);
    } finally {
      app('events')->forget('eloquent.retrieved: '.Page::class);
    }
  }

  public function test_decoded_settings_keep_defensive_values_clone_edits_raw_replacement_and_refresh(): void
  {
    [, $page] = $this->fixture();
    $block = $page->blocks()->firstOrFail();
    $expected = $block->decodedSettings();
    $copy = $block->decodedSettings();
    $copy['alignment'] = 'edited return';
    $this->assertSame($expected, $block->decodedSettings());
    $clone = clone $block;
    $clone->settings = ['alignment' => 'right'];
    $this->assertSame('right', $clone->setting('alignment'));
    $this->assertSame($expected, $block->decodedSettings());
    $block->settings = ['alignment' => 'left'];
    $block->save();
    $this->assertSame('left', $block->fresh()->setting('alignment'));
    $block->refresh();
    $this->assertSame('left', $block->setting('alignment'));
    $block->seedRelationalValue('title', 'Temporary override');
    $this->assertSame('Temporary override', $block->title);
    $block->title = 'Native replacement';
    $this->assertSame('Native replacement', $block->title);
    $unsaved = new Block;
    $unsaved->setRawAttributes(['settings' => '{"nested":{"value":1}}']);
    $this->assertSame(1, $unsaved->setting('nested.value'));
    $unsaved->setRawAttributes(['settings' => '{"nested":{"value":2}}']);
    $this->assertSame(2, $unsaved->setting('nested.value'));
    $unsaved->setRawAttributes(['settings' => 'invalid']);
    $this->assertSame([], $unsaved->decodedSettings());
  }

  public function test_shared_slot_loaded_overrides_and_rendered_model_edits_stay_independent(): void
  {
    [$site, $page] = $this->fixture();
    $page->setRelation('site', $site);
    app(PublicPageReadGraph::class)->load($page);
    $slot = $page->slots->firstWhere('source_type', PageSlot::SOURCE_TYPE_SHARED_SLOT);
    $assignment = $slot->sharedSlot->slotBlocks->first();
    $original = $assignment->block;
    $override = clone $original;
    $override->settings = ['alignment' => 'right'];
    $assignment->setRelation('block', $override);
    $resolver = app(PublicSharedSlotResolver::class);
    $first = $resolver->resolve($slot, 'en')->first();
    $this->assertSame('right', $first->setting('alignment'));
    $first->settings = ['alignment' => 'left'];
    $this->assertSame('right', $resolver->resolve($slot, 'en')->first()->setting('alignment'));
    $this->assertSame('center', $original->setting('alignment'));
    $this->assertSame('center', $original->fresh()->setting('alignment'));
  }

  public function test_shared_sources_do_not_share_mutable_loaded_translation_or_type_models(): void
  {
    [$site, $page] = $this->fixture();
    $header = SharedSlot::where('handle', 'graph-header')->firstOrFail();
    $footer = SharedSlot::where('handle', 'graph-footer')->firstOrFail();
    $blockId = $header->slotBlocks()->firstOrFail()->block_id;
    SharedSlotBlock::where('shared_slot_id', $footer->id)->update(['block_id' => $blockId]);
    $page->setRelation('site', $site);
    app(PublicPageReadGraph::class)->load($page);
    $sources = $page->slots->where('source_type', PageSlot::SOURCE_TYPE_SHARED_SLOT)->values();
    $first = $sources[0]->sharedSlot->slotBlocks->first()->block;
    $second = $sources[1]->sharedSlot->slotBlocks->first()->block;
    $this->assertNotSame($first, $second);
    $name = $second->blockType->name;
    $content = $second->textTranslations->first()->content;
    $first->blockType->name = 'Render-only edit';
    $first->textTranslations->first()->content = 'Render-only copy';
    $this->assertSame($name, $second->blockType->name);
    $this->assertSame($name, $page->blocks->first()->blockType->name);
    $this->assertSame($content, $second->textTranslations->first()->content);
  }

  public function test_public_graph_profile_preserves_the_full_http_surface(): void
  {
    $this->fixture();
    $this->get('https://example.test/catalog')->assertOk();
    $this->queries(function (): void {
      $started = microtime(true);
      $this->get('https://example.test/catalog')->assertOk()->assertSee('Shared header')->assertSee('Shared footer')->assertSee('Visible catalogue');
      if ($report = getenv('CMS_RENDER_GRAPH_REPORT')) {
        $queries = DB::getQueryLog();
        file_put_contents($report, json_encode(['queries' => count($queries), 'sql_ms' => array_sum(array_column($queries, 'time')), 'seconds' => microtime(true) - $started], JSON_THROW_ON_ERROR)."\n", FILE_APPEND);
      }
    });
  }

  public function test_installed_plugin_checks_and_full_http_profile(): void
  {
    $this->fixture();
    $root = storage_path('framework/testing/runtime-read-profile');
    File::ensureDirectoryExists($root);
    config(['webblocks-plugins.install.root' => $root]);
    foreach (['', '1.0.0'] as $version) {
      PluginLifecycle::create([
        'root_hash' => hash('sha256', realpath($root)), 'handle' => 'synthetic', 'version' => $version,
        'enabled_version' => '1.0.0', 'setup_result' => ['status' => 'success', 'details' => ['complete' => true]],
        'previous_state' => ['version' => '0.9.0'], 'legacy_state' => [],
      ]);
    }
    $repository = app(InstalledPluginRepository::class);
    $kernel = app(Kernel::class);
    try {
      for ($sample = 0; $sample < 6; $sample++) {
        $request = Request::create('https://example.test/catalog');
        app()->instance('request', $request);
        $this->queries(function () use ($repository, $kernel, $request, $sample): void {
          $start = microtime(true);
          $this->assertSame('1.0.0', $repository->enabledVersion('synthetic'));
          $this->assertFalse($repository->isDisabled('synthetic'));
          $blocked = method_exists($repository, 'setupBlocksBoot') ? $repository->setupBlocksBoot('synthetic', '1.0.0')
            : in_array($repository->setupResult('synthetic', '1.0.0')['status'] ?? null, ['running', 'failed'], true);
          $this->assertFalse($blocked);
          $this->assertFalse($repository->runtimeFailed('synthetic', '1.0.0'));
          $pluginQueries = count(DB::getQueryLog());
          $response = $kernel->handle($request);
          $this->assertSame(200, $response->getStatusCode());
          foreach (['Shared header', 'Shared footer', 'Visible catalogue'] as $text) {
            $this->assertStringContainsString($text, $response->getContent());
          }
          if ($report = getenv('CMS_RUNTIME_QUERY_REPORT')) {
            $queries = DB::getQueryLog();
            file_put_contents($report, json_encode(['sample' => $sample, 'plugin_checks' => $pluginQueries,
              'queries' => count($queries), 'sql_ms' => array_sum(array_column($queries, 'time')),
              'seconds' => microtime(true) - $start], JSON_THROW_ON_ERROR)."\n", FILE_APPEND);
          }
        });
      }
    } finally {
      File::deleteDirectory($root);
    }
  }

  private function fixture(): array
  {
    $en = Locale::firstOrCreate(['code' => 'en'], ['name' => 'English', 'is_enabled' => true, 'is_default' => true]);
    $tr = Locale::firstOrCreate(['code' => 'tr'], ['name' => 'Turkish', 'is_enabled' => true, 'is_default' => false]);
    $site = Site::create(['name' => 'Synthetic studio', 'handle' => 'read-graph', 'is_primary' => true]);
    $site->locales()->sync([$en->id => ['is_enabled' => true], $tr->id => ['is_enabled' => true]]);
    app(CoreLayoutCatalogSyncer::class)->sync();
    app(CoreBlockTypeCatalogSyncer::class)->sync();
    $page = $this->page($site, $en, $tr, 'catalog', 'katalog');
    foreach (['header', 'main', 'footer'] as $order => $name) {
      $type = SlotType::firstOrCreate(['slug' => $name], ['name' => ucfirst($name), 'status' => 'published']);
      $values = ['page_id' => $page->id, 'slot_type_id' => $type->id, 'sort_order' => $order];
      if ($name !== 'main') {
        $shared = SharedSlot::create(['site_id' => $site->id, 'name' => 'Shared '.$name, 'handle' => 'graph-'.$name, 'slot_name' => $name, 'is_active' => true]);
        $source = app(SharedSlotSourcePageManager::class)->ensureFor($shared);
        $block = $this->block($source, $type, 'plain_text', 'Shared '.$name);
        $block->textTranslations()->create(['locale_id' => $en->id, 'title' => 'Shared '.$name, 'content' => 'Shared '.$name]);
        $block->textTranslations()->create(['locale_id' => $tr->id, 'title' => 'Translated '.$name, 'content' => 'Translated '.$name]);
        app(SharedSlotSourcePageManager::class)->rebuildAssignments($shared);
        $values += ['source_type' => PageSlot::SOURCE_TYPE_SHARED_SLOT, 'shared_slot_id' => $shared->id];
      }
      PageSlot::create($values);
      if ($name === 'main') {
        $this->block($page, $type, 'plain_text', 'Visible catalogue');
        foreach (range(0, 7) as $index) {
          $this->page($site, $en, $tr, 'target-'.$index, 'hedef-'.$index, ['public_shell' => 'target-layout']);
          $this->block($page, $type, 'button_link', 'Target '.$index, ['url' => '/target-'.$index]);
        }
      }
    }
    app(RequestMemo::class)->clear();

    return [$site, $page];
  }

  private function page(Site $site, Locale $en, Locale $tr, string $path, string $translated, array $settings = []): Page
  {
    $page = Page::create(['site_id' => $site->id, 'status' => 'published', 'settings' => $settings]);
    foreach ([[$en, '/'.$path], [$tr, '/'.$translated]] as [$locale, $route]) {
      $page->translations()->create(['site_id' => $site->id, 'locale_id' => $locale->id, 'name' => $path, 'slug' => basename($route), 'path' => $route]);
    }

    return $page;
  }

  private function block(Page $page, SlotType $slot, string $slug, string $copy, array $values = []): Block
  {
    $settings = ['alignment' => 'center'];
    if (isset($values['url'])) {
      $settings['url'] = $values['url'];
    }

    return Block::create($values + ['page_id' => $page->id, 'slot_type_id' => $slot->id, 'block_type_id' => BlockType::where('slug', $slug)->value('id'), 'type' => $slug, 'title' => $copy, 'content' => $copy, 'status' => 'published', 'settings' => $settings]);
  }

  private function reads(array $queries, string $table, ?string $contains = null): int
  {
    return count(array_filter($queries, function ($query) use ($table, $contains): bool {
      preg_match('/\bfrom\s+"([^"]+)"/i', $query['query'], $match);

      return ($match[1] ?? null) === $table && ($contains === null || str_contains($query['query'], $contains));
    }));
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
