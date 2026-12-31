<?php

namespace WebBlocks\Cms\Tests\Feature;

use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Auth\User as BaseUser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use WebBlocks\Cms\Http\Middleware\RedirectIfNotInstalled;
use WebBlocks\Cms\Models\AutomaticPageRule;
use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Models\BlockType;
use WebBlocks\Cms\Models\Concerns\HasCmsAdminAccess;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\PageSlot;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Models\SlotType;
use WebBlocks\Cms\Support\ContentSources\AutomaticPagePreview;
use WebBlocks\Cms\Support\ContentSources\ContentCollectionRenderer;
use WebBlocks\Cms\Support\ContentSources\ContentPublicationPage;
use WebBlocks\Cms\Support\ContentSources\ContentPublicationRecord;
use WebBlocks\Cms\Support\ContentSources\ContentSourceContext;
use WebBlocks\Cms\Support\ContentSources\ContentSourceContract;
use WebBlocks\Cms\Support\ContentSources\ContentSourceDefinition;
use WebBlocks\Cms\Support\ContentSources\ContentSourceRegistry;
use WebBlocks\Cms\Support\ContentSources\Contracts\ContentCollectionSourceResolver;
use WebBlocks\Cms\Support\ContentSources\Contracts\ContentPublicationSource;
use WebBlocks\Cms\Support\ContentSources\Contracts\ContentSourceResolver;
use WebBlocks\Cms\Support\Pages\PublicPagePresenter;
use WebBlocks\Cms\Support\Plugins\PluginDefinition;
use WebBlocks\Cms\Support\Plugins\PluginRegistry;
use WebBlocks\Cms\Tests\TestCase;

class CollectionRenderTargetsTest extends TestCase
{
  protected function defineEnvironment($app): void
  {
    parent::defineEnvironment($app);
    $app['config']->set('webblocks-cms.routes.admin', true);
  }

  protected function defineDatabaseMigrations(): void
  {
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
  }

  protected function setUp(): void
  {
    parent::setUp();
    if (! class_exists('App\\Models\\User')) {
      class_alias(CollectionTargetActor::class, 'App\\Models\\User');
    }
    CollectionTargetRecords::$keys = ['release/one?x="<>', 'release:two', 'release-three'];
    CollectionTargetRecords::$copy = 'Release';
    $registry = new PluginRegistry(['targets' => true]);
    $registry->register(PluginDefinition::make('targets')->contentSources([
      ContentSourceDefinition::collection('targets::items')
        ->standard(ContentSourceContract::languages(), 'Synthetic releases', 'Test provider', 'identity.key')
        ->resolver(CollectionTargetRecords::class)->fields(['identity.key' => 'text', 'title' => 'text', 'slug' => 'text'])
        ->publishesPages('targets::item', 'slug', 'title'),
      ContentSourceDefinition::entity('targets::item')
        ->standard(ContentSourceContract::languages(), 'Synthetic release', 'Test provider', 'identity.key')
        ->resolver(CollectionTargetRecords::class)->fields(['identity.key' => 'text', 'title' => 'text', 'slug' => 'text']),
      ContentSourceDefinition::collection('targets::legacy')->resolver(CollectionLegacyTargetRecords::class)->fields(['title' => 'text']),
    ]));
    $this->app->instance(PluginRegistry::class, $registry);
    $this->app->forgetInstance(ContentSourceRegistry::class);
  }

  #[Test]
  public function native_repeated_headers_have_stable_safe_targets_without_changing_stored_blocks_or_records(): void
  {
    [$page, $slot] = $this->fixture();
    [$loop, , $header] = $this->loop($page, $slot);
    $editorial = $this->block($page, $slot, 'header', settings: ['anchor' => 'editorial-target']);
    $before = $page->blocks()->get()->map->getAttributes()->all();
    $first = $this->headings($this->render($page, 'en'));
    $this->assertCount(4, $first, json_encode($first));
    $this->assertCount(4, array_unique(array_values($first)));
    $this->assertSame('editorial-target', $first['Editorial']);
    foreach ($first as $anchor) {
      $this->assertMatchesRegularExpression('/^[A-Za-z0-9][A-Za-z0-9_.:-]*$/', $anchor);
    }
    $this->assertSame('template-target', $header->fresh()->headerAnchor());
    $this->assertSame('editorial-target', $editorial->fresh()->headerAnchor());

    CollectionTargetRecords::$keys = array_reverse(CollectionTargetRecords::$keys);
    CollectionTargetRecords::$copy = 'Renamed';
    $second = $this->headings($this->render($page->fresh(), 'tr'));
    foreach (CollectionTargetRecords::$keys as $key) {
      $this->assertSame($first['Release '.$key.' en'], $second['Renamed '.$key.' tr']);
    }
    $this->assertSame($before, $page->blocks()->get()->map->getAttributes()->all());
    $loop->load('children.children.children');
    $clones = app(ContentCollectionRenderer::class)->children($loop);
    $this->assertSame($loop->children->first()->id, $clones->first()->id);
    $this->assertSame(CollectionTargetRecords::$keys[0], data_get($clones->first()->getAttribute('content_source_item'), 'identity.key'));
    $this->assertNull($loop->children->first()->getAttribute('content_source_instance'));
  }

  #[Test]
  public function nested_and_separate_loops_and_distinct_headers_do_not_share_targets(): void
  {
    [$page, $slot] = $this->fixture();
    [$outer, $body] = $this->loop($page, $slot);
    $second = $this->block($page, $slot, 'header', $body, ['anchor' => 'other-template-target']);
    $second->title = 'Second heading';
    $second->variant = 'h3';
    $second->save();
    $this->loop($page, $slot, $body);
    $this->loop($page, $slot);
    $this->block($page, $slot, 'toc');
    $before = Block::count();
    $html = $this->render($page, 'en');
    $ids = $this->headingIds($html);
    // Outer: 3 x (2 headings + 3 inner headings), separate loop: 3 headings.
    $this->assertCount(18, $ids);
    $this->assertCount(18, array_unique($ids));
    $this->assertSame($ids, $this->headingIds($this->render($page->fresh(), 'en')));
    $links = $this->xpath($html)->query('//nav[contains(@class,"wb-section-nav")]//a');
    $this->assertCount(18, $links);
    $this->assertCount(3, $this->xpath($html)->query('//nav[contains(@class,"wb-section-nav")]//ul/ul | //nav[contains(@class,"wb-section-nav")]//li/ul'));
    foreach ($links as $link) {
      $this->assertContains(substr($link->getAttribute('href'), 1), $ids);
    }
    $this->assertSame($before, Block::count());
    $this->assertNull($outer->fresh()->getAttribute('content_source_instance'));
  }

  #[Test]
  public function toc_links_target_the_current_rendered_records_and_keep_editorial_targets(): void
  {
    [$page, $slot] = $this->fixture();
    [$loop] = $this->loop($page, $slot);
    $this->block($page, $slot, 'toc');
    $this->block($page, $slot, 'header', settings: ['anchor' => 'editorial-target']);
    $loop->update(['settings' => [...$loop->decodedSettings(), 'content_collection' => [...$loop->setting('content_collection'), 'paginate' => true, 'per_page' => 1]]]);
    request()->query->set('wb_collection_'.$loop->id.'_page', 2);
    $html = $this->render($page, 'tr');
    $xpath = $this->xpath($html);
    $targets = $this->headingIds($html);
    $links = $xpath->query('//nav[contains(@class,"wb-section-nav")]//a');
    $this->assertCount(2, $targets);
    $this->assertCount(2, $links);
    foreach ($links as $link) {
      $this->assertContains(substr($link->getAttribute('href'), 1), $targets);
    }
    $this->assertStringContainsString('href="#editorial-target"', $html);
  }

  #[Test]
  public function legacy_sources_without_record_keys_still_render_distinct_targets(): void
  {
    [$page, $slot] = $this->fixture();
    [$loop] = $this->loop($page, $slot);
    $loop->update(['settings' => ['content_collection' => [...$loop->setting('content_collection'), 'source' => 'targets::legacy']]]);
    $ids = $this->headingIds($this->render($page, 'en'));
    $this->assertCount(3, $ids);
    $this->assertCount(3, array_unique($ids));
    $this->assertSame($ids, $this->headingIds($this->render($page->fresh(), 'en')));
  }

  #[Test]
  public function record_targets_survive_pagination_filtering_and_empty_template_fallback(): void
  {
    [$page, $slot] = $this->fixture();
    [$loop, , $header] = $this->loop($page, $slot);
    $all = $this->headings($this->render($page, 'en'));
    $configuration = $loop->setting('content_collection');
    $loop->update(['settings' => ['content_collection' => [...$configuration, 'paginate' => true, 'per_page' => 1]]]);
    request()->query->set('wb_collection_'.$loop->id.'_page', 2);
    $window = $this->headings($this->render($page->fresh(), 'en'));
    $this->assertSame($all['Release release:two en'], $window['Release release:two en']);
    $loop->update(['settings' => ['content_collection' => [...$configuration, 'filter_field' => 'title', 'filter_value' => 'Release release:two en']]]);
    $filtered = $this->headings($this->render($page->fresh(), 'en'));
    $this->assertCount(1, $filtered);
    $this->assertSame($window, $filtered);
    CollectionTargetRecords::$keys = [];
    $loop->update(['settings' => ['content_collection' => [...$configuration, 'empty_behavior' => 'keep_template']]]);
    $this->assertSame([$header->fresh()->headerAnchor()], $this->headingIds($this->render($page->fresh(), 'en')));
  }

  #[Test]
  public function stored_explicit_targets_remain_reserved_when_they_match_a_rendered_item(): void
  {
    [$page, $slot] = $this->fixture();
    $this->loop($page, $slot);
    $generated = $this->headingIds($this->render($page, 'en'))[0];
    $this->block($page, $slot, 'header', settings: ['anchor' => $generated]);
    $html = $this->render($page->fresh(), 'en');
    $ids = $this->headingIds($html);
    $this->assertCount(4, array_unique($ids));
    $this->assertSame($generated, $this->headings($html)['Editorial']);
  }

  #[Test]
  #[DataProvider('paginationLocales')]
  public function public_and_private_native_render_use_page_locale_for_pagination(string $locale, array $copy): void
  {
    [$page, $slot] = $this->fixture();
    [$loop] = $this->loop($page, $slot);
    $loop->update(['settings' => ['content_collection' => [...$loop->setting('content_collection'), 'paginate' => true, 'per_page' => 1]]]);
    request()->query->add(['locale' => $locale, 'retained' => 'yes', 'wb_collection_'.$loop->id.'_page' => 2]);
    $adminLocale = $locale === 'en' ? 'tr' : 'en';
    app()->setLocale($adminLocale);
    foreach ([false, true] as $preview) {
      $html = $this->render($page->fresh(), $locale, $preview);
      $this->assertPaginationCopy($html, $copy);
      $head = $this->xpath($html);
      $canonical = $head->evaluate('string(//link[@rel="canonical"]/@href)');
      $this->assertSame($preview ? null : 'wb_collection_'.$loop->id.'_page=2', parse_url($canonical, PHP_URL_QUERY));
      $this->assertSame($canonical, $head->evaluate('string(//meta[@property="og:url"]/@content)'));
      foreach ($head->query('//link[@hreflang]') as $alternate) {
        $this->assertSame(parse_url($canonical, PHP_URL_QUERY), parse_url($alternate->getAttribute('href'), PHP_URL_QUERY));
      }
      $xpath = $this->xpath($html);
      $links = $xpath->query('//nav[@class="wb-pagination"]/a');
      $this->assertCount(2, $links);
      foreach ($links as $index => $link) {
        parse_str(parse_url($link->getAttribute('href'), PHP_URL_QUERY), $query);
        $this->assertSame([$locale, 'yes', (string) ($index === 0 ? 1 : 3)], [$query['locale'], $query['retained'], $query['wb_collection_'.$loop->id.'_page']]);
      }
      $this->assertSame($adminLocale, app()->getLocale());
    }
  }

  #[Test]
  public function canonical_excludes_unknown_non_paginated_and_invalid_windows(): void
  {
    [$page, $slot] = $this->fixture();
    [$loop] = $this->loop($page, $slot);
    [$other] = $this->loop($page, $slot);
    $loop->update(['settings' => ['content_collection' => [...$loop->setting('content_collection'), 'paginate' => true, 'per_page' => 1]]]);
    foreach ([1, 0, '2abc', -1, 999] as $requested) {
      request()->query->replace(['wb_collection_'.$loop->id.'_page' => $requested, 'wb_collection_'.$other->id.'_page' => 2,
        'wb_collection_999999_page' => 2, 'wba_service' => 3, 'utm_source' => 'example']);
      $head = $this->xpath($this->render($page->fresh(), 'es', false));
      $this->assertStringEndsWith('/es/releases', $head->evaluate('string(//link[@rel="canonical"]/@href)'));
    }
  }

  public static function paginationLocales(): array
  {
    return [
      'en' => ['en', ['Collection pagination', 'Previous', 'Next', 'Page 2 of 3']],
      'tr' => ['tr', ['Koleksiyon sayfalama', 'Önceki', 'Sonraki', 'Sayfa 2 / 3']],
      'de' => ['de', ['Sammlungsnavigation', 'Zurück', 'Weiter', 'Seite 2 von 3']],
      'es' => ['es', ['Paginación de la colección', 'Anterior', 'Siguiente', 'Página 2 de 3']],
      'it' => ['it', ['Paginazione raccolta', 'Precedente', 'Successivo', 'Pagina 2 di 3']],
      'fr' => ['fr', ['Pagination de la collection', 'Précédent', 'Suivant', 'Page 2 sur 3']],
    ];
  }

  #[Test]
  #[DataProvider('paginationLocales')]
  public function page_dynamic_authoring_and_automatic_previews_keep_their_render_language_and_admin_locale(string $locale, array $copy): void
  {
    [$page, $slot] = $this->fixture();
    [$loop] = $this->loop($page, $slot);
    $configuration = [...$loop->setting('content_collection'), 'paginate' => true, 'per_page' => 1];
    $loop->update(['settings' => ['content_collection' => $configuration]]);
    $adminLocale = $locale === 'en' ? 'tr' : 'en';
    $actor = $this->cmsActor((new User)->forceFill(['role' => 'super_admin', 'is_active' => true, 'admin_locale' => $adminLocale]));
    $this->actingAs($actor)->withoutMiddleware([RedirectIfNotInstalled::class]);
    app()->setLocale($adminLocale);
    $parameter = 'wb_collection_'.$loop->id.'_page';
    $before = $page->blocks()->get()->map->getAttributes()->all();

    $response = $this->get(route('admin.pages.preview', ['page' => $page, 'locale' => $locale, $parameter => 2]))->assertOk();
    $this->assertPaginationCopy($response->getContent(), $copy);
    $this->assertSame($adminLocale, app()->getLocale());

    $response = $this->post(route('admin.dynamic-content.preview', [$parameter => 2]), [
      'source' => 'targets::items', 'page_id' => $page->id, 'block_id' => $loop->id,
      'locale' => $locale, 'collection' => $configuration,
    ])->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    $this->assertPaginationCopy($response->getContent(), $copy);
    $this->assertStringContainsString('method="POST"', $response->getContent());
    $this->assertStringContainsString('name="locale" value="'.$locale.'"', $response->getContent());
    $this->assertStringContainsString('name="collection[per_page]" value="1"', $response->getContent());
    $this->assertSame($adminLocale, app()->getLocale());

    $rule = new AutomaticPageRule(['name' => 'Synthetic releases', 'site_id' => $page->site_id, 'source_handle' => 'targets::items', 'template_page_id' => $page->id, 'base_path' => '/releases']);
    $rule->id = 1;
    foreach ([false, true] as $public) {
      $html = app(AutomaticPagePreview::class)->render($rule, 'release-three', $locale, $actor, $public);
      $this->assertPaginationCopy($html, $copy);
      $this->assertSame($adminLocale, app()->getLocale());
    }
    $this->assertSame($before, $page->blocks()->get()->map->getAttributes()->all());
    $this->assertSame(1, Page::count());
    $this->assertSame(0, AutomaticPageRule::count());
  }

  private function assertPaginationCopy(string $html, array $copy): void
  {
    $nav = $this->xpath($html)->query('//nav[@class="wb-pagination"]')->item(0);
    $this->assertNotNull($nav);
    $this->assertSame($copy[0], $nav->getAttribute('aria-label'));
    foreach (array_slice($copy, 1) as $text) {
      $this->assertStringContainsString($text, $nav->textContent);
    }
  }

  private function fixture(): array
  {
    $site = Site::create(['name' => 'Synthetic studio', 'handle' => 'targets']);
    $page = Page::create(['site_id' => $site->id, 'slug' => 'releases', 'status' => 'published']);
    foreach (ContentSourceContract::languages() as $code) {
      $locale = Locale::firstOrCreate(['code' => $code], ['name' => $code, 'is_enabled' => true, 'is_default' => $code === 'en']);
      $site->locales()->syncWithoutDetaching([$locale->id => ['is_enabled' => true]]);
      $page->translations()->create(['site_id' => $site->id, 'locale_id' => $locale->id, 'name' => 'Releases', 'slug' => 'releases', 'path' => '/releases']);
    }
    $slot = SlotType::create(['name' => 'Main', 'slug' => 'main', 'status' => 'published']);
    PageSlot::create(['page_id' => $page->id, 'slot_type_id' => $slot->id, 'source_type' => 'page']);

    return [$page, $slot];
  }

  private function loop(Page $page, SlotType $slot, ?Block $parent = null): array
  {
    $loop = $this->block($page, $slot, 'stack', $parent);
    $card = $this->block($page, $slot, 'card', $loop);
    $body = $this->block($page, $slot, 'card_body', $card);
    $header = $this->block($page, $slot, 'header', $body, ['anchor' => 'template-target', 'content_bindings' => ['title' => ['source' => 'targets::items', 'record' => '@item', 'field' => 'title']]]);
    $loop->update(['settings' => ['content_collection' => ['source' => 'targets::items', 'template_block_id' => $card->id, 'limit' => 50]]]);

    return [$loop, $body, $header];
  }

  private function block(Page $page, SlotType $slot, string $type, ?Block $parent = null, array $settings = []): Block
  {
    $blockType = BlockType::firstOrCreate(['slug' => $type], ['name' => $type, 'category' => 'content', 'status' => 'published']);

    return Block::create(['page_id' => $page->id, 'slot_type_id' => $slot->id, 'block_type_id' => $blockType->id, 'parent_id' => $parent?->id, 'type' => $type, 'variant' => 'h2', 'title' => 'Editorial', 'settings' => $settings, 'status' => 'published']);
  }

  private function render(Page $page, string $locale, bool $preview = true): string
  {
    $presenter = app(PublicPagePresenter::class);
    $presenter->loadPreviewRelations($page);
    $page->setRelation('currentTranslation', $page->translations->first(fn ($translation) => $translation->locale->code === $locale));

    return view('webblocks-cms::public.pages.show', [...$presenter->present($page, $preview, $locale), 'previewMode' => $preview])->render();
  }

  private function xpath(string $html): DOMXPath
  {
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);

    return new DOMXPath($dom);
  }

  private function headings(string $html): array
  {
    $headings = [];
    foreach ($this->xpath($html)->query('//*[self::h2 or self::h3][@data-wb-public-block-type="header"]') as $heading) {
      $headings[$heading->textContent] = $heading->getAttribute('id');
    }

    return $headings;
  }

  private function headingIds(string $html): array
  {
    return array_map(fn ($node) => $node->getAttribute('id'), iterator_to_array($this->xpath($html)->query('//*[self::h2 or self::h3][@data-wb-public-block-type="header"]')));
  }
}

class CollectionTargetRecords implements ContentCollectionSourceResolver, ContentPublicationSource, ContentSourceResolver
{
  public static array $keys = [];

  public static string $copy = 'Release';

  public function resolveCollection(array $settings, ContentSourceContext $context): iterable
  {
    return array_map(fn ($key) => $this->resolve($key, $context), self::$keys);
  }

  public function resolve(string $recordKey, ContentSourceContext $context): ?array
  {
    return ['_locale' => $context->locale, 'identity' => ['key' => $recordKey], 'title' => self::$copy.' '.$recordKey.' '.$context->locale, 'slug' => 'release-'.(array_search($recordKey, self::$keys, true) + 1)];
  }

  public function options(ContentSourceContext $context): array
  {
    return array_combine(self::$keys, self::$keys);
  }

  public function publicationPage(?string $cursor, int $limit, ContentSourceContext $context): ContentPublicationPage
  {
    return new ContentPublicationPage(array_map(fn ($key) => ['key' => $key, 'label' => $key], self::$keys), null, count(self::$keys));
  }

  public function publicationRecord(string $key, ContentSourceContext $context): ContentPublicationRecord
  {
    return ContentPublicationRecord::available($this->resolve($key, $context));
  }
}

class CollectionTargetActor extends BaseUser
{
  use HasCmsAdminAccess;

  protected $table = 'users';

  public function getForeignKey()
  {
    return 'user_id';
  }
}

class CollectionLegacyTargetRecords implements ContentCollectionSourceResolver
{
  public function resolveCollection(array $settings, ContentSourceContext $context): iterable
  {
    return [['title' => 'First'], ['title' => 'Second'], ['title' => 'Third']];
  }
}
