<?php

namespace App\Models {

  use Illuminate\Foundation\Auth\User as Authenticatable;
  use WebBlocks\Cms\Models\Concerns\HasCmsAdminAccess;

  class User extends Authenticatable
  {
    use HasCmsAdminAccess;

    protected $guarded = [];
  }
}

namespace WebBlocks\Cms\Tests\Feature {

  use App\Models\User;
  use DOMDocument;
  use DOMElement;
  use DOMXPath;
  use Illuminate\Support\Facades\DB;
  use Illuminate\Testing\TestResponse;
  use PHPUnit\Framework\Attributes\DataProvider;
  use PHPUnit\Framework\Attributes\Test;
  use WebBlocks\Cms\Models\Block;
  use WebBlocks\Cms\Models\BlockImageTranslation;
  use WebBlocks\Cms\Models\BlockTextTranslation;
  use WebBlocks\Cms\Models\BlockType;
  use WebBlocks\Cms\Models\Locale;
  use WebBlocks\Cms\Models\Media;
  use WebBlocks\Cms\Models\Page;
  use WebBlocks\Cms\Models\PageSlot;
  use WebBlocks\Cms\Models\SharedSlot;
  use WebBlocks\Cms\Models\Site;
  use WebBlocks\Cms\Models\SlotType;
  use WebBlocks\Cms\Support\Blocks\CardMedia;
  use WebBlocks\Cms\Support\Blocks\CoreBlockTypeCatalogSyncer;
use WebBlocks\Cms\Support\SharedSlots\SharedSlotSourcePageManager;
use WebBlocks\Cms\Tests\TestCase;

  class SlotBlockEditorFragmentSafetyTest extends TestCase
  {
    protected function defineEnvironment($app): void
    {
      parent::defineEnvironment($app);

      $app['config']->set('auth.providers.users.model', User::class);
      $app['config']->set('webblocks-cms.routes.admin', true);
    }

    protected function defineDatabaseMigrations(): void
    {
      $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
    }

    protected function setUp(): void
    {
      parent::setUp();

      $this->app->usePublicPath(dirname(__DIR__, 2).'/public');

      $user = new User;
      $user->forceFill([
        'name' => 'Fragment Safety Admin',
        'email' => 'fragment-safety@example.test',
        'password' => 'unused',
        'role' => User::ROLE_SUPER_ADMIN,
        'is_active' => true,
      ])->save();

      $this->actingAs($user);
    }

    #[Test]
    #[DataProvider('imageSummaryEditors')]
    public function block_type_names_use_the_panel_language_in_lists_pickers_and_editors(bool $shared): void
    {
      if ($shared) {
        [$sharedSlot, $page, $slot, $block] = $this->seedSharedSlotBlockContext();
        $routeName = 'admin.shared-slots.blocks.edit';
        $parameters = ['shared_slot' => $sharedSlot];
      } else {
        [$page, $slot, $block] = $this->seedPageBlockContext();
        $routeName = 'admin.pages.slots.blocks';
        $parameters = ['page' => $page, 'slot' => $slot];
      }

      auth()->user()->forceFill(['admin_locale' => 'de'])->save();
      app(CoreBlockTypeCatalogSyncer::class)->sync();
      $block->update(['block_type_id' => BlockType::where('slug', 'section')->value('id')]);

      $response = $this->get(route($routeName, $parameters))->assertOk();
      $xpath = $this->formXPath($response);
      $row = '//tr[@id="slot-block-row-'.$block->id.'"]';
      $this->assertSame('Abschnitt', trim($xpath->query($row.'//span[@class="wb-admin-slot-block-type"]/strong')->item(0)->textContent));
      $search = $xpath->query($row)->item(0)->getAttribute('data-wb-slot-block-search-text');
      $this->assertStringContainsString('abschnitt', $search);
      $this->assertStringContainsString('section', $search);

      $picker = $this->get(route($routeName, $parameters + ['picker' => 1, 'block_type_search' => 'ÜBERSCHRIFT']))->assertOk();
      $pickerXPath = $this->formXPath($picker);
      $this->assertGreaterThan(0, $pickerXPath->query('//*[@id="slot-block-picker-modal"]//strong[normalize-space(.)="Überschrift"]')->length);
      $descriptions = require dirname(__DIR__, 2).'/resources/lang/de/admin.php';
      $description = $descriptions['page_slot_block_picker']['block_types']['image']['description'];
      $localizedSearch = $this->get(route($routeName, $parameters + ['picker' => 1, 'block_type_search' => 'Alternativtext']))->assertOk();
      $this->assertSame(1, $this->formXPath($localizedSearch)->query('//*[@data-wb-slot-block-picker-results]//a[@data-block-type-slug="image" and not(@hidden)]')->length);
      $localizedSearch->assertSee($description);

      BlockType::where('slug', 'image')->update(['description' => 'Eigene Bildbeschreibung']);
      $customSearch = $this->get(route($routeName, $parameters + ['picker' => 1, 'block_type_search' => 'Eigene Bildbeschreibung']))->assertOk();
      $this->assertSame(1, $this->formXPath($customSearch)->query('//*[@data-wb-slot-block-picker-results]//a[@data-block-type-slug="image" and not(@hidden)]')->length);
      $customSearch->assertSee('Eigene Bildbeschreibung')->assertDontSee($description);
      $this->getFragment(route($routeName, $parameters + ['edit' => $block->id]))
        ->assertOk()->assertSee('Abschnitt');
      $this->assertSame('Section', $block->fresh()->blockType->name);
      $catalog = $this->get(route('admin.block-types.index', ['search' => 'ÜBERSCHRIFT']))->assertOk();
      $this->assertGreaterThan(0, $this->formXPath($catalog)->query('//table//a[normalize-space(.)="Überschrift"]')->length);
      $index = $this->get(route('admin.blocks.index', ['search' => 'ABSCHNITT']))->assertOk();
      $this->assertGreaterThan(0, $this->formXPath($index)->query('//table//td[normalize-space(.)="Abschnitt"]')->length);
    }

    #[Test]
    #[DataProvider('imageSummaryEditors')]
    public function visual_picker_cards_keep_native_links_accessible_labels_and_the_owning_context(bool $shared): void
    {
      if ($shared) {
        [$sharedSlot, $page, $slot, $parent] = $this->seedSharedSlotBlockContext();
        $routeName = 'admin.shared-slots.blocks.edit';
        $parameters = ['shared_slot' => $sharedSlot];
      } else {
        [$page, $slot, $parent] = $this->seedPageBlockContext();
        $routeName = 'admin.pages.slots.blocks';
        $parameters = ['page' => $page, 'slot' => $slot];
      }

      app(CoreBlockTypeCatalogSyncer::class)->sync();
      $parent->update(['block_type_id' => BlockType::where('slug', 'section')->value('id')]);
      $german = Locale::query()->create(['code' => 'de', 'name' => 'German', 'is_default' => false, 'is_enabled' => true]);
      $page->site->locales()->syncWithoutDetaching([$german->id => ['is_enabled' => true]]);
      $parameters += ['picker' => 1, 'parent_id' => $parent->id, 'locale' => 'de'];
      $response = $this->get(route($routeName, $parameters))->assertOk();
      $xpath = $this->formXPath($response);
      $cards = $xpath->query('//*[@data-wb-slot-block-picker-tabs]//a[@data-block-type-slug]');
      $this->assertGreaterThan(0, $cards->length);
      $this->assertSame(0, $xpath->query('//*[@id="slot-block-picker-modal"]//table')->length);
      $this->assertSame(0, $xpath->query('//*[@id="slot-block-picker-modal"]//a[@data-block-type-slug]//*[self::a or self::button or self::input]')->length);
      $ids = [];
      foreach ($xpath->query('//*[@id="slot-block-picker-modal"]//*[@id]') as $element) {
        $ids[] = $element->getAttribute('id');
      }
      $this->assertSame(count($ids), count(array_unique($ids)));

      foreach ($cards as $card) {
        if (in_array($card->getAttribute('data-block-type-slug'), ['accordion', 'accordion-item'], true)) {
          $this->assertSame(1, $xpath->query('.//div[@aria-hidden="true" and @inert]//div[@class="wb-accordion"]', $card)->length);
        } else {
        $this->assertSame(1, $xpath->query('.//div[@aria-hidden="true" and @data-block-preview]/img[@alt="" and @loading="lazy" and @decoding="async"]', $card)->length);
        }
        $nameId = $card->getAttribute('aria-labelledby');
        $descriptionId = $card->getAttribute('aria-describedby');
        $this->assertSame(1, $xpath->query('//*[@id="'.$nameId.'"]')->length);
        $this->assertSame(1, $xpath->query('//*[@id="'.$descriptionId.'"]')->length);
        parse_str(parse_url($card->getAttribute('href'), PHP_URL_QUERY) ?? '', $query);
        $this->assertSame((string) $parent->id, $query['parent_id']);
        $this->assertSame('de', $query['locale']);
        $this->assertSame((string) BlockType::where('slug', $card->getAttribute('data-block-type-slug'))->value('id'), $query['block_type_id']);
        $panel = $xpath->query('ancestor::*[contains(concat(" ", normalize-space(@class), " "), " wb-tabs-panel ")]', $card)->item(0);
        $tab = str_replace('slot-block-picker-panel-', '', $panel->getAttribute('id'));
        $this->assertSame($tab, $query['block_type_tab'] ?? 'common');
      }

      $search = $this->get(route($routeName, $parameters + ['block_type_search' => 'rich-text']))->assertOk();
      $searchXPath = $this->formXPath($search);
      $searchCards = $searchXPath->query('//*[@data-wb-slot-block-picker-results]//a[@data-block-type-slug and not(@hidden)]');
      $this->assertSame(1, $searchCards->length);
      $this->assertSame('rich-text', $searchCards->item(0)->getAttribute('data-block-type-slug'));
      parse_str(parse_url($searchCards->item(0)->getAttribute('href'), PHP_URL_QUERY), $searchQuery);
      $this->assertSame('rich-text', $searchQuery['block_type_search']);

      $allResults = $searchXPath->query('//*[@data-wb-slot-block-picker-results]//a[@data-wb-slot-block-picker-search-text]');
      $total = $allResults->length;
      $this->assertGreaterThan(1, $total, 'A prefilled search must retain the full eligible catalog for clearing and further searches.');
      $count = $searchXPath->query('//*[@data-slot-block-picker-count]')->item(0);
      $this->assertSame((string) $total, $count->getAttribute('data-total'));
      $this->assertSame('1/'.$total, trim($searchXPath->query('.//*[@data-wb-slot-block-picker-count-value]', $count)->item(0)->textContent));
      $this->assertSame(1, $searchXPath->query('//*[@data-slot-block-picker-count]')->length);
      $this->assertSame(0, $searchXPath->query('//*[@data-wb-slot-block-picker-search-form]//button')->length);
      $this->assertSame(1, $searchXPath->query('//*[@data-wb-slot-block-picker-search-form]//input[@type="search" and @name="block_type_search"]')->length);
      $this->assertSame(1, $searchXPath->query('//*[@data-wb-slot-block-picker-search-form]//input[@name="parent_id" and @value="'.$parent->id.'"]')->length);
      $this->assertSame(1, $searchXPath->query('//*[@data-wb-slot-block-picker-search-form]//input[@name="locale" and @value="de"]')->length);
      $this->assertSame(1, $searchXPath->query('//*[@data-wb-slot-block-picker-tabs and @hidden]')->length);
      $this->assertSame($total, count(array_unique(array_map(static fn ($card) => $card->getAttribute('data-block-type-slug'), iterator_to_array($allResults)))));
      $search->assertDontSee('Showing matches across the full eligible catalog.');

      $missing = $this->get(route($routeName, $parameters + ['block_type_search' => 'no-such-block-xyz', 'block_type_tab' => 'layout']))->assertOk();
      $missingXPath = $this->formXPath($missing);
      $this->assertSame('0/'.$total, trim($missingXPath->query('//*[@data-wb-slot-block-picker-count-value]')->item(0)->textContent));
      $this->assertSame(1, $missingXPath->query('//*[@data-wb-slot-block-picker-empty and not(@hidden)]')->length);
      $this->assertSame(1, $missingXPath->query('//*[@data-wb-slot-block-picker-tab-input and @value="layout"]')->length);
      $this->assertSame(1, $missingXPath->query('//*[@id="slot-block-picker-panel-layout" and @aria-hidden="false"]')->length);
      $this->getFragment($searchCards->item(0)->getAttribute('href'))->assertOk()->assertSee('id="slot-block-editor-form"', false);
    }

    #[Test]
    public function block_index_search_reads_relational_metadata_and_preserves_locale_filters(): void
    {
      [$page, $slot, $block] = $this->seedPageBlockContext();
      $block->update(['meta' => 'Unique scalar metadata']);
      $this->get(route('admin.blocks.index', ['search' => 'Unique scalar metadata']))
        ->assertOk()->assertViewHas('blocks', fn ($blocks) => $blocks->contains('id', $block->id));
      $block->update(['meta' => json_encode(['Unique list metadata'])]);
      $this->get(route('admin.blocks.index', ['search' => 'Unique list metadata']))
        ->assertOk()->assertViewHas('blocks', fn ($blocks) => $blocks->contains('id', $block->id));

      $german = Locale::query()->create(['code' => 'de', 'name' => 'German', 'is_default' => false, 'is_enabled' => true]);
      $page->site->locales()->syncWithoutDetaching([$german->id => ['is_enabled' => true]]);
      BlockTextTranslation::query()->updateOrCreate(['block_id' => $block->id, 'locale_id' => $german->id], [
        'title' => 'German heading', 'meta' => json_encode(['Unique translated metadata']),
      ]);
      $this->get(route('admin.blocks.index', ['search' => 'Unique translated metadata', 'locale' => 'de']))
        ->assertOk()->assertViewHas('blocks', fn ($blocks) => $blocks->contains('id', $block->id));
      $this->get(route('admin.blocks.index', ['search' => 'Unique translated metadata', 'locale' => 'en']))
        ->assertOk()->assertViewHas('blocks', fn ($blocks) => $blocks->isEmpty());
      $this->get(route('admin.blocks.index', ['search' => 'No matching metadata']))
        ->assertOk()->assertViewHas('blocks', fn ($blocks) => $blocks->isEmpty());
    }

    #[Test]
    public function page_fragment_and_full_editor_keep_the_same_form_contract(): void
    {
      [$page, $slot, $block] = $this->seedPageBlockContext();
      $url = route('admin.pages.slots.blocks', [
        'page' => $page,
        'slot' => $slot,
        'edit' => $block->id,
      ]);

      $fullPage = $this->get($url)->assertOk();
      $fragment = $this->getFragment($url)->assertOk();

      $this->assertSame($this->formContract($fullPage), $this->formContract($fragment));
      $fragment->assertSee('id="slot-block-editor-form"', false);
      $fragment->assertSee('#'.$block->id);
      $fragment->assertSee('data-wb-slot-block-fragment-overlays', false);
      $fragment->assertDontSee('data-wb-slot-block-list', false);
    }

    #[Test]
    #[DataProvider('slotPageNameCases')]
    public function page_slot_breadcrumb_identifies_the_page_with_a_concise_heading(bool $english, bool $german, string $locale, string $pageName): void
    {
      [$page, $slot] = $this->seedPageBlockContext();
      $de = Locale::query()->create([
        'code' => 'de', 'name' => 'German', 'is_default' => false, 'is_enabled' => true,
      ]);
      $page->site->locales()->syncWithoutDetaching([$de->id => ['is_enabled' => true]]);

      if ($german) {
        $page->translations()->create(['locale_id' => $de->id, 'name' => 'Deutsche Seite', 'slug' => 'deutsche-seite']);
      }
      if (! $english) {
        $page->translations()->where('locale_id', Page::defaultLocaleId())->delete();
      }
      $pageName = $pageName === '#id' ? '#'.$page->id : $pageName;
      $response = $this->get(route('admin.pages.slots.blocks', [
        'page' => $page, 'slot' => $slot, 'locale' => $locale,
      ]))->assertOk();
      $xpath = $this->formXPath($response);
      $title = 'Page blocks: '.$pageName.' — Main';
      $this->assertSame($title, trim($xpath->evaluate('string(//h1)')));
      $this->assertSame($title, trim($xpath->evaluate('string(//header//span[@aria-current="page"])')));
      $pageLink = $xpath->query('//header//nav[contains(@class, "wb-breadcrumb")]//a')->item(2);
      $this->assertSame($pageName, trim($pageLink->textContent));
      $this->assertSame(route('admin.pages.edit', ['page' => $page, 'return_url' => route('admin.pages.index', ['site' => $page->site_id])]), $pageLink->getAttribute('href'));
      $this->assertSame($title.' - WebBlocks CMS', $xpath->evaluate('string(//title)'));
    }

    public static function slotPageNameCases(): array
    {
      return [
        'selected translation' => [true, true, 'de', 'Deutsche Seite'],
        'missing default translation' => [false, true, 'en', 'Deutsche Seite'],
        'missing selected translation' => [true, false, 'de', 'Fragment Safety Page'],
        'no translations' => [false, false, 'en', '#id'],
      ];
    }

    #[Test]
    public function page_slot_editor_preloads_rich_text_assets_for_dynamically_fetched_modals(): void
    {
      [$page, $slot] = $this->seedPageBlockContext();
      view()->flushState();

      $response = $this->get(route('admin.pages.slots.blocks', [
        'page' => $page,
        'slot' => $slot,
      ]))->assertOk();

      foreach (['rich-text-editor', 'table-editor', 'asset-picker', 'gallery-items', 'icon-picker', 'builder-items', 'inline-block-builder'] as $script) {
        $response->assertSee('cms/js/admin/'.$script.'.js', false);
      }
      $xpath = $this->formXPath($response);
      $this->assertSame(0.0, $xpath->evaluate('count(//body/@*[starts-with(name(), "data-wb-i18n-")])'));
      foreach (['asset-picker' => 'select', 'gallery-items' => 'selected-image', 'builder-items' => 'new-item', 'inline-block-builder' => 'heading-text', 'slot-block-tree' => 'collapse-children'] as $script => $label) {
        $this->assertSame(1.0, $xpath->evaluate('count(//script[contains(@src, "cms/js/admin/'.$script.'.js") and @data-wb-i18n-'.$label.'])'));
      }
      $response->assertSee('data-wb-rich-text-link-modal', false);
    }

    #[Test]
    public function page_fragment_form_updates_only_its_target_and_captures_a_revision(): void
    {
      [$page, $slot, $block, $sibling] = $this->seedPageBlockContext(withSibling: true);
      $url = route('admin.pages.slots.blocks', [
        'page' => $page,
        'slot' => $slot,
        'edit' => $block->id,
      ]);
      $fragment = $this->getFragment($url)->assertOk();
      $payload = $this->fragmentUpdatePayload($fragment, 'Updated through the page fragment');
      $originalPlacement = $block->only(['page_id', 'parent_id', 'slot_type_id', 'sort_order']);
      $originalSibling = $sibling->only(['content', 'page_id', 'parent_id', 'slot_type_id', 'sort_order']);

      $this->put($this->formContract($fragment)['action'], $payload)
        ->assertRedirect(route('admin.pages.slots.blocks', ['page' => $page, 'slot' => $slot]));

      $this->assertDatabaseHas('wbcms_block_text_translations', [
        'block_id' => $block->id,
        'content' => 'Updated through the page fragment',
      ]);
      $this->assertSame($originalPlacement, $block->fresh()->only(array_keys($originalPlacement)));
      $this->assertSame($originalSibling, $sibling->fresh()->only(array_keys($originalSibling)));
      $this->assertDatabaseHas('wbcms_page_revisions', [
        'page_id' => $page->id,
        'event' => 'block_updated',
      ]);
    }

    #[Test]
    public function shared_slot_fragment_and_full_editor_keep_the_same_form_contract(): void
    {
      [$sharedSlot, , , $block] = $this->seedSharedSlotBlockContext();
      $url = route('admin.shared-slots.blocks.edit', [
        'shared_slot' => $sharedSlot,
        'edit' => $block->id,
      ]);

      $fullPage = $this->get($url)->assertOk();
      $fragment = $this->getFragment($url)->assertOk();

      $this->assertSame($this->formContract($fullPage), $this->formContract($fragment));
      $this->assertSame((string) $sharedSlot->id, $this->hiddenValues($fragment)['shared_slot_id']);
      $fragment->assertSee('id="slot-block-editor-form"', false);
      $fragment->assertSee('#'.$block->id);
      $fragment->assertSee('data-wb-slot-block-fragment-overlays', false);
      $fragment->assertDontSee('data-wb-slot-block-list', false);
    }

    #[Test]
    public function shared_slot_editor_preloads_rich_text_assets_for_dynamically_fetched_modals(): void
    {
      [$sharedSlot] = $this->seedSharedSlotBlockContext();
      view()->flushState();

      $response = $this->get(route('admin.shared-slots.blocks.edit', [
        'shared_slot' => $sharedSlot,
      ]))->assertOk();

      foreach (['rich-text-editor', 'table-editor', 'asset-picker', 'gallery-items', 'icon-picker', 'builder-items', 'inline-block-builder'] as $script) {
        $response->assertSee('cms/js/admin/'.$script.'.js', false);
      }
      $response->assertSee('data-wb-rich-text-link-modal', false);
    }

    #[Test]
    public function shared_slot_fragment_form_updates_only_its_target_and_captures_a_revision(): void
    {
      [$sharedSlot, $sourcePage, $slot, $block, $sibling] = $this->seedSharedSlotBlockContext(withSibling: true);
      $url = route('admin.shared-slots.blocks.edit', [
        'shared_slot' => $sharedSlot,
        'edit' => $block->id,
      ]);
      $fragment = $this->getFragment($url)->assertOk();
      $payload = $this->fragmentUpdatePayload($fragment, 'Updated through the Shared Slot fragment');
      $originalPlacement = $block->only(['page_id', 'parent_id', 'slot_type_id', 'sort_order']);
      $originalSibling = $sibling->only(['content', 'page_id', 'parent_id', 'slot_type_id', 'sort_order']);

      $this->put($this->formContract($fragment)['action'], $payload)
        ->assertRedirect(route('admin.shared-slots.blocks.edit', ['shared_slot' => $sharedSlot]));

      $this->assertDatabaseHas('wbcms_block_text_translations', [
        'block_id' => $block->id,
        'content' => 'Updated through the Shared Slot fragment',
      ]);
      $this->assertSame($originalPlacement, $block->fresh()->only(array_keys($originalPlacement)));
      $this->assertSame($originalSibling, $sibling->fresh()->only(array_keys($originalSibling)));
      $this->assertDatabaseHas('wbcms_shared_slot_blocks', [
        'shared_slot_id' => $sharedSlot->id,
        'block_id' => $block->id,
      ]);
      $this->assertDatabaseHas('wbcms_shared_slot_revisions', [
        'shared_slot_id' => $sharedSlot->id,
        'source_event' => 'block_updated',
      ]);
      $this->assertSame($sourcePage->id, $block->fresh()->page_id);
      $this->assertSame($slot->slot_type_id, $block->fresh()->slot_type_id);
    }

    #[Test]
    #[DataProvider('imageSummaryEditors')]
    public function slot_block_summary_opens_the_editor_without_an_id_column(bool $shared): void
    {
      if ($shared) {
        [$sharedSlot, $page, $slot, $block] = $this->seedSharedSlotBlockContext();
        $routeName = 'admin.shared-slots.blocks.edit';
        $parameters = ['shared_slot' => $sharedSlot];
      } else {
        [$page, $slot, $block] = $this->seedPageBlockContext();
        $routeName = 'admin.pages.slots.blocks';
        $parameters = ['page' => $page, 'slot' => $slot];
      }

      $type = BlockType::query()->firstOrCreate(['slug' => 'section'], [
        'name' => 'Section', 'category' => 'layout', 'source_type' => 'static',
        'is_system' => false, 'is_container' => true, 'sort_order' => 0, 'status' => 'published',
      ]);
      $block->update(['block_type_id' => $type->id]);

      $response = $this->get(route($routeName, $parameters))->assertOk();
      $xpath = $this->formXPath($response);
      $table = '//table[@data-wb-slot-block-table]';
      $row = $table.'//tr[@id="slot-block-row-'.$block->id.'"]';
      $columns = ['wb-admin-slot-block-type-cell', 'wb-admin-slot-block-summary-cell', 'wb-admin-slot-block-status-cell', 'wb-cms-block-children-cell', 'wb-admin-slot-block-actions-cell'];

      foreach ($columns as $index => $column) {
        $position = $index + 1;
        $this->assertSame(1, $xpath->query($table.'/thead/tr/th['.$position.'][contains(@class, "'.$column.'")]')->length);
        $this->assertSame(1, $xpath->query($row.'/td['.$position.'][contains(@class, "'.$column.'")]')->length);
      }

      $this->assertSame(count($columns), $xpath->query($table.'/thead/tr/th')->length);
      $this->assertSame(count($columns), $xpath->query($row.'/td')->length);
      $this->assertSame(1, $xpath->query($row.'[starts-with(@data-wb-slot-block-search-text, "'.$block->id.' ")]')->length);

      $searchForm = '//form[@data-wb-slot-block-search-form]';
      $this->assertSame(1, $xpath->query($searchForm.'//input[@type="search"]')->length);
      $this->assertSame(0, $xpath->query($searchForm.'//button')->length);

      $help = $xpath->query('//*[@data-wb-slot-block-locale-help]/button[@data-wb-toggle="popover"][@data-wb-tooltip][not(@title)]')->item(0);
      $this->assertInstanceOf(DOMElement::class, $help);
      $panel = $xpath->query('//*[@id="'.$help->getAttribute('popovertarget').'" and @popover]')->item(0);
      $this->assertInstanceOf(DOMElement::class, $panel);
      $this->assertSame($help->getAttribute('data-wb-tooltip'), trim($panel->textContent));

      $summary = $xpath->query($row.'/td[contains(@class, "wb-admin-slot-block-summary-cell")]/a[@data-wb-slot-block-link]')->item(0);
      $edit = $xpath->query($row.'//a[contains(@class, "wb-action-btn-edit")]')->item(0);
      $this->assertInstanceOf(DOMElement::class, $summary);
      $this->assertInstanceOf(DOMElement::class, $edit);
      $this->assertSame($type->name, trim($summary->textContent));
      $this->assertSame($edit->getAttribute('href'), $summary->getAttribute('href'));
      $this->assertSame($edit->getAttribute('data-base-url'), $summary->getAttribute('data-base-url'));
      $this->getFragment($summary->getAttribute('data-base-url'))->assertOk()->assertSee('id="slot-block-editor-form"', false);

      if ($fixtureRoot = getenv('WEBBLOCKS_SLOT_LAYOUT_FIXTURE')) {
        file_put_contents($fixtureRoot.($shared ? '/shared.html' : '/page.html'), $response->getContent());
      }
    }

    #[Test]
    #[DataProvider('imageSummaryEditors')]
    public function block_status_switch_reflects_saved_state_and_confirms_with_editor_context(bool $shared): void
    {
      if ($shared) {
        [$sharedSlot, $page, $slot, $block] = $this->seedSharedSlotBlockContext();
        $routeName = 'admin.shared-slots.blocks.edit';
        $parameters = ['shared_slot' => $sharedSlot];
      } else {
        [$page, $slot, $block] = $this->seedPageBlockContext();
        $routeName = 'admin.pages.slots.blocks';
        $parameters = ['page' => $page, 'slot' => $slot];
      }

      $german = Locale::query()->create(['code' => 'de', 'name' => 'German', 'is_default' => false, 'is_enabled' => true]);
      $page->site->locales()->syncWithoutDetaching([$german->id => ['is_enabled' => true]]);
      $returnUrl = route('admin.pages.index', ['site' => $page->site_id]);
      $parameters += ['locale' => 'de', 'return_url' => $returnUrl];

      foreach (['published', 'draft'] as $status) {
        $block->update(['status' => $status]);
        $response = $this->get(route($routeName, $parameters))->assertOk();
        $xpath = $this->formXPath($response);
        $cell = '//tr[@id="slot-block-row-'.$block->id.'"]/td[contains(@class, "wb-admin-slot-block-status-cell")]';
        $toggle = $xpath->query($cell.'/label[contains(@class, "wb-switch")]/input[@type="checkbox" and @role="switch"]')->item(0);
        $this->assertInstanceOf(DOMElement::class, $toggle);
        $this->assertSame($status === 'published', $toggle->hasAttribute('checked'));
        $this->assertSame('modal', $toggle->getAttribute('data-wb-toggle'));
        $this->assertStringContainsString($status === 'published' ? 'Disable block' : 'Enable block', $toggle->getAttribute('aria-label'));
        $this->assertFalse($toggle->hasAttribute('data-wb-block-status-toggle'));
        $this->assertSame(0, $xpath->query($cell.'//button | '.$cell.'//span[contains(@class, "wb-badge")]')->length);
        $dialog = '//*[@id="'.ltrim($toggle->getAttribute('data-wb-target'), '#').'" and self::dialog]';
        $form = $xpath->query($dialog.'//form')->item(0);
        $this->assertInstanceOf(DOMElement::class, $form);
        $this->assertSame(route('admin.blocks.status.update', $block), $form->getAttribute('action'));
        foreach (['_method' => 'PATCH', 'status' => $status === 'published' ? 'draft' : 'published', 'locale' => 'de', 'return_url' => $returnUrl] as $name => $value) {
          $input = $xpath->query($dialog.'//input[@name="'.$name.'"]')->item(0);
          $this->assertInstanceOf(DOMElement::class, $input);
          $this->assertSame($value, $input->getAttribute('value'));
        }
        $this->assertSame(1, $xpath->query($dialog.'//input[@name="_token"]')->length);
        if ($shared) {
          $this->assertSame((string) $sharedSlot->id, $xpath->query($dialog.'//input[@name="shared_slot_id"]')->item(0)->getAttribute('value'));
        }
        $this->assertSame($status, $block->fresh()->status);
        if ($fixtureRoot = getenv('WEBBLOCKS_SLOT_LAYOUT_FIXTURE')) {
          file_put_contents($fixtureRoot.'/'.($shared ? 'shared' : 'page').'-'.$status.'.html', $response->getContent());
        }
        $nextStatus = $status === 'published' ? 'draft' : 'published';
        $this->patch(route('admin.blocks.status.update', $block), [
          'status' => $nextStatus,
          'locale' => 'de',
          'return_url' => $returnUrl,
          ...($shared ? ['shared_slot_id' => $sharedSlot->id] : []),
        ])->assertRedirect(route($routeName, $parameters))->assertSessionHas('status');
        $this->assertSame($nextStatus, $block->fresh()->status);
      }
    }

    #[Test]
    #[DataProvider('imageSummaryEditors')]
    public function slot_block_rows_show_distinct_searchable_role_badges(bool $shared): void
    {
      if ($shared) {
        [$sharedSlot, $page, $slot, $plain] = $this->seedSharedSlotBlockContext();
        $url = route('admin.shared-slots.blocks.edit', ['shared_slot' => $sharedSlot]);
      } else {
        [$page, $slot, $plain] = $this->seedPageBlockContext();
        $url = route('admin.pages.slots.blocks', ['page' => $page, 'slot' => $slot]);
      }

      $section = Block::query()->create(['type' => 'section', 'page_id' => $page->id, 'slot_type_id' => $slot->slot_type_id]);
      $grid = $section->children()->create(['type' => 'grid', 'page_id' => $page->id, 'slot_type_id' => $slot->slot_type_id]);
      $card = $grid->children()->create(['type' => 'card', 'page_id' => $page->id, 'slot_type_id' => $slot->slot_type_id]);
      $heading = $card->children()->create(['type' => 'header', 'page_id' => $page->id, 'slot_type_id' => $slot->slot_type_id]);
      $system = Block::query()->create(['type' => 'comments', 'is_system' => true, 'page_id' => $page->id, 'slot_type_id' => $slot->slot_type_id]);
      $grid->update(['settings' => ['content_collection' => ['source' => 'example::items', 'template_block_id' => $card->id]]]);
      $heading->update(['settings' => ['content_bindings' => ['title' => ['source' => 'example::items', 'record' => '@item', 'field' => 'title']]]]);
      if ($shared) {
        app(SharedSlotSourcePageManager::class)->rebuildAssignments($sharedSlot);
      }

      $xpath = $this->formXPath($this->get($url)->assertOk());
      $prefix = '//table[@data-wb-slot-block-table]//tr';
      foreach ([
        [$section, 'descendants', 'Dynamic children'],
        [$grid, 'loop', 'Loop'],
        [$card, 'template', 'Repeated template'],
        [$heading, 'binding', 'Data bound'],
        [$system, 'system', 'System block'],
      ] as [$block, $role, $label]) {
        $row = $prefix.'[@id="slot-block-row-'.$block->id.'"]';
        $badge = $xpath->query($row.'/td[contains(@class, "wb-admin-slot-block-type-cell")]//span[@data-wb-block-role="'.$role.'"]')->item(0);
        $this->assertInstanceOf(DOMElement::class, $badge);
        $this->assertSame($label, trim($badge->textContent));
        $this->assertSame(1, $xpath->query('.//i[@aria-hidden="true"]', $badge)->length);
        $this->assertSame(1, $xpath->query($row.'[contains(@data-wb-slot-block-search-text, "'.strtolower($label).'")]')->length);
        $this->assertSame(1, $xpath->query($row.'//span[@data-wb-block-role]')->length);
      }

      $this->assertSame(0, $xpath->query($prefix.'[@id="slot-block-row-'.$plain->id.'"]//*[@data-wb-block-role]')->length);
      $this->assertSame(1, $xpath->query($prefix.'[@id="slot-block-row-'.$heading->id.'"]/td[contains(@class, "wb-admin-slot-block-summary-cell")]//a[contains(., "Current loop record")]')->length);
    }

    #[Test]
    #[DataProvider('imageSummaryEditors')]
    public function image_rows_keep_media_summaries_and_localized_copy_without_loading_picker_images(bool $shared): void
    {
      if ($shared) {
        [$sharedSlot, $page, $slot] = $this->seedSharedSlotBlockContext();
        $routeName = 'admin.shared-slots.blocks.edit';
        $parameters = ['shared_slot' => $sharedSlot];
      } else {
        [$page, $slot] = $this->seedPageBlockContext();
        $routeName = 'admin.pages.slots.blocks';
        $parameters = ['page' => $page, 'slot' => $slot];
      }

      $german = Locale::query()->create([
        'code' => 'de', 'name' => 'German', 'is_default' => false, 'is_enabled' => true,
      ]);
      $page->site->locales()->syncWithoutDetaching([$german->id => ['is_enabled' => true]]);
      $imageType = BlockType::query()->firstOrCreate(['slug' => 'image'], [
        'name' => 'Image', 'category' => 'content', 'source_type' => 'static',
        'is_system' => false, 'is_container' => false, 'sort_order' => 0, 'status' => 'published',
      ]);
      $expected = [];

      foreach (['Gallery cover', null, 'Shared media title', 'Fallback media title'] as $index => $title) {
        $media = Media::query()->create([
          'disk' => 'public', 'path' => 'media/summary-'.$index.'.jpg',
          'filename' => 'summary-'.$index.'.jpg', 'original_name' => 'summary-'.$index.'.jpg',
          'kind' => Media::KIND_IMAGE, 'mime_type' => 'image/jpeg',
          'visibility' => 'public', 'title' => $title,
        ]);
        $image = $this->createBlock($page, $slot->slotType, $imageType, '', $index + 1);
        $image->update(['media_id' => $media->id]);

        if ($index === 2) {
          BlockImageTranslation::query()->create([
            'block_id' => $image->id, 'locale_id' => $german->id,
            'caption' => 'Lokale Bildunterschrift', 'alt_text' => 'Lokaler Alternativtext',
          ]);
        } elseif ($index === 3) {
          // A translated row with blank copy must still identify the media.
          BlockImageTranslation::query()->create([
            'block_id' => $image->id, 'locale_id' => $german->id,
            'caption' => '', 'alt_text' => '',
          ]);
        }

        $expected[$image->id] = $index === 2 ? 'Lokale Bildunterschrift' : ($title ?? $media->filename);
      }

      $mediaQueries = [];
      DB::listen(function ($query) use (&$mediaQueries): void {
        if (str_contains($query->sql, 'from "wbcms_media"')) {
          $mediaQueries[] = $query->sql;
        }
      });
      $response = $this->get(route($routeName, $parameters + ['locale' => 'de']))->assertOk();
      $document = new DOMDocument;
      @$document->loadHTML($response->getContent());
      $xpath = new DOMXPath($document);

      foreach ($expected as $id => $summary) {
        $cell = $xpath->query('//*[@id="slot-block-row-'.$id.'"]/td[contains(@class, "wb-admin-slot-block-summary-cell")]')->item(0);
        $this->assertInstanceOf(DOMElement::class, $cell);
        $this->assertSame($summary, trim($cell->textContent));
        $this->assertSame(1, $xpath->query('.//a[@data-wb-slot-block-link]', $cell)->length);
      }

      $this->assertCount(1, $mediaQueries, 'Image summaries must batch media reads instead of issuing one query per image.');
      $this->assertSame(0, $xpath->query('//img')->length, 'Listing image summaries must not download picker thumbnails.');
    }

    public static function imageSummaryEditors(): array
    {
      return ['page slot' => [false], 'shared slot' => [true]];
    }

    #[Test]
    #[DataProvider('imageSummaryEditors')]
    public function full_and_fragment_parent_options_identify_repeated_localized_branches(bool $shared): void
    {
      if ($shared) {
        [$sharedSlot, $page, $slot, $edited] = $this->seedSharedSlotBlockContext();
        $routeName = 'admin.shared-slots.blocks.edit';
        $parameters = ['shared_slot' => $sharedSlot];
      } else {
        [$page, $slot, $edited] = $this->seedPageBlockContext();
        $routeName = 'admin.pages.slots.blocks';
        $parameters = ['page' => $page, 'slot' => $slot];
      }

      $german = Locale::query()->create([
        'code' => 'de', 'name' => 'German', 'is_default' => false, 'is_enabled' => true,
      ]);
      $page->site->locales()->syncWithoutDetaching([$german->id => ['is_enabled' => true]]);
      $types = collect(['section', 'card', 'card_body', 'stack', 'header'])->mapWithKeys(fn ($slug) => [$slug => BlockType::query()->firstOrCreate(['slug' => $slug], [
        'name' => str($slug)->replace('_', ' ')->title()->toString(), 'category' => 'layout',
        'source_type' => 'static', 'is_system' => false, 'is_container' => $slug !== 'header',
        'sort_order' => 0, 'status' => 'published',
      ])]);
      $root = $this->createBlock($page, $slot->slotType, $types['section'], '');
      $expectedIds = [$root->id];
      $stacks = [];

      foreach (['Beige · verstellbar', 'Schwarz · verstellbar'] as $index => $heading) {
        $card = $this->createBlock($page, $slot->slotType, $types['card'], '', $index);
        $card->update(['parent_id' => $root->id]);
        $body = $this->createBlock($page, $slot->slotType, $types['card_body'], '');
        $body->update(['parent_id' => $card->id]);
        $stack = $this->createBlock($page, $slot->slotType, $types['stack'], '');
        $stack->update(['parent_id' => $body->id]);
        $header = $this->createBlock($page, $slot->slotType, $types['header'], '', 1);
        $header->update(['parent_id' => $stack->id]);
        BlockTextTranslation::query()->create([
          'block_id' => $header->id, 'locale_id' => $german->id, 'title' => $heading,
        ]);
        $expectedIds = [...$expectedIds, $body->id, $stack->id];
        $stacks[] = $stack;
      }

      $edited->update(['parent_id' => $stacks[0]->id]);
      $url = route($routeName, $parameters + ['edit' => $edited->id, 'locale' => 'de']);
      $full = $this->get($url)->assertOk();
      $fragment = $this->getFragment($url)->assertOk();

      foreach ([$full, $fragment] as $response) {
        $xpath = $this->formXPath($response);
        $options = $xpath->query('//*[@id="parent_id"]/option[@value!=""]');
        $actualIds = [];
        $labels = [];

        foreach ($options as $option) {
          $id = (int) $option->getAttribute('value');
          $actualIds[] = $id;
          $labels[$id] = trim($option->textContent);
        }

        $this->assertSame($expectedIds, $actualIds);
        $this->assertStringContainsString('#'.$stacks[0]->id.' Stack — Beige · verstellbar', $labels[$stacks[0]->id]);
        $this->assertStringContainsString($types['card_body']->displayName().' #'.$stacks[0]->parent_id, $labels[$stacks[0]->id]);
        $this->assertStringContainsString('Schwarz · verstellbar', $labels[$stacks[1]->id]);
        $selected = $xpath->query('//*[@id="parent_id"]/option[@selected]')->item(0);
        $this->assertSame((string) $stacks[0]->id, $selected->getAttribute('value'));
      }

      if (! $shared && ($fixturePath = getenv('WEBBLOCKS_PARENT_FIXTURE'))) {
        file_put_contents($fixturePath, $fragment->getContent());
      }
    }

    #[Test]
    #[DataProvider('imageSummaryEditors')]
    public function card_media_add_link_keeps_parent_and_loads_media_through_create_and_edit(bool $shared): void
    {
      if ($shared) {
        [$sharedSlot, $page, $slot] = $this->seedSharedSlotBlockContext();
        $route = 'admin.shared-slots.blocks.edit';
        $parameters = ['shared_slot' => $sharedSlot];
      } else {
        [$page, $slot] = $this->seedPageBlockContext();
        $route = 'admin.pages.slots.blocks';
        $parameters = ['page' => $page, 'slot' => $slot];
      }
      app(CoreBlockTypeCatalogSyncer::class)->sync();
      $cardType = BlockType::where('slug', 'card')->firstOrFail();
      $mediaType = BlockType::where('slug', 'card_media')->firstOrFail();
      $card = $this->createBlock($page, $slot->slotType, $cardType, '');
      $asset = Media::create(['disk' => 'public', 'path' => 'showcase/card-cover.png', 'filename' => 'Card media picker fixture.png', 'mime_type' => 'image/png', 'kind' => 'image', 'visibility' => 'public']);
      $redirect = $this->get(route('admin.blocks.create', [
        'page_id' => $page->id, 'slot_type_id' => $slot->slot_type_id,
        'parent_id' => $card->id, 'block_type_id' => $mediaType->id,
      ]))->assertRedirect();
      $target = $redirect->headers->get('Location');
      parse_str(parse_url($target, PHP_URL_QUERY), $query);
      $this->assertSame((string) $card->id, $query['parent_id'] ?? null);
      $form = $this->get($target)->assertOk();
      $form->assertViewHas('assetPickerAssets', fn ($assets) => $assets->contains('id', $asset->id));
      $form->assertSee('Card media picker fixture.png')->assertSee('data-wb-asset-select', false);
      $xpath = $this->formXPath($form);
      $this->assertSame((string) $card->id, $xpath->evaluate('string(//select[@name="parent_id"]/option[@selected]/@value)'));
      $payload = array_replace($this->hiddenValues($form), [
        'page_id' => $page->id, 'slot_type_id' => $slot->slot_type_id,
        'block_type_id' => $mediaType->id, 'parent_id' => $card->id,
        'status' => 'published', 'source_type' => 'static', 'sort_order' => 0,
        'asset_id' => $asset->id, 'card_media_layout' => 'end',
        'card_media_fit' => 'contain', 'card_media_aspect' => 'portrait',
        'title' => 'Separate caption', 'subtitle' => 'A synthetic book cover',
      ]);
      // Browser form fields arrive as strings, including foreign-key IDs.
      $payload = array_map(fn ($value) => is_scalar($value) ? (string) $value : $value, $payload);
      $this->post($this->formContract($form)['action'], $payload)->assertSessionHasNoErrors()->assertRedirect();
      $managed = CardMedia::media($card->fresh('children.children'));
      $this->assertNotNull($managed);
      $this->assertSame($asset->id, $managed->media_id);
      $this->assertSame($card->id, $managed->parent_id);
      $fragment = $this->getFragment(route($route, $parameters + ['edit' => $managed->id]))->assertOk();
      $fragment->assertViewHas('assetPickerAssets', fn ($assets) => $assets->contains('id', $asset->id));
      $fragment->assertSee('data-wb-asset-select', false);
    }

    private function getFragment(string $url): TestResponse
    {
      return $this->withHeader('X-WebBlocks-Modal-Fragment', 'slot-block-editor')->get($url);
    }

    /**
     * @return array{action: string, method: string, fields: list<string>, hidden: array<string, string>}
     */
    private function formContract(TestResponse $response): array
    {
      $xpath = $this->formXPath($response);
      $form = $xpath->query('//*[@id="slot-block-editor-form"]')->item(0);

      $this->assertInstanceOf(DOMElement::class, $form);
      $fields = [];

      foreach ($xpath->query('.//*[@name]', $form) as $field) {
        $fields[] = $field->getAttribute('name');
      }

      sort($fields);

      return [
        'action' => $form->getAttribute('action'),
        'method' => strtoupper($form->getAttribute('method')),
        'fields' => array_values(array_unique($fields)),
        'hidden' => $this->hiddenValues($response),
      ];
    }

    /**
     * @return array<string, string>
     */
    private function hiddenValues(TestResponse $response): array
    {
      $xpath = $this->formXPath($response);
      $form = $xpath->query('//*[@id="slot-block-editor-form"]')->item(0);

      $this->assertInstanceOf(DOMElement::class, $form);
      $values = [];

      foreach ($xpath->query('.//input[@type="hidden"][@name]', $form) as $input) {
        $name = $input->getAttribute('name');

        if ($name !== '_token') {
          $values[$name] = $input->getAttribute('value');
        }
      }

      ksort($values);

      return $values;
    }

    /**
     * @return array<string, mixed>
     */
    private function fragmentUpdatePayload(TestResponse $fragment, string $text): array
    {
      $payload = $this->hiddenValues($fragment);
      unset($payload['_method'], $payload['_slot_block_tab']);

      return $payload + [
        'parent_id' => null,
        'sort_order' => 0,
        'status' => 'published',
        'text' => $text,
      ];
    }

    private function formXPath(TestResponse $response): DOMXPath
    {
      $document = new DOMDocument;
      @$document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());

      return new DOMXPath($document);
    }

    /**
     * @return array{0: Page, 1: PageSlot, 2: Block, 3?: Block}
     */
    private function seedPageBlockContext(bool $withSibling = false): array
    {
      [$site, $slotType, $blockType] = $this->seedCatalog();
      $page = Page::query()->create([
        'site_id' => $site->id,
        'title' => 'Fragment Safety Page',
        'slug' => 'fragment-safety-page',
        'status' => Page::STATUS_DRAFT,
      ]);
      $slot = PageSlot::query()->create([
        'page_id' => $page->id,
        'slot_type_id' => $slotType->id,
        'source_type' => PageSlot::SOURCE_TYPE_PAGE,
        'sort_order' => 0,
      ]);
      $block = $this->createBlock($page, $slotType, $blockType, 'Original target');
      $result = [$page, $slot, $block];

      if ($withSibling) {
        $result[] = $this->createBlock($page, $slotType, $blockType, 'Untouched sibling', 1);
      }

      return $result;
    }

    /**
     * @return array{0: SharedSlot, 1: Page, 2: PageSlot, 3: Block, 4?: Block}
     */
    private function seedSharedSlotBlockContext(bool $withSibling = false): array
    {
      [$site, , $blockType] = $this->seedCatalog();
      $sharedSlot = SharedSlot::query()->create([
        'site_id' => $site->id,
        'name' => 'Fragment Safety Header',
        'handle' => 'fragment-safety-header',
        'slot_name' => 'main',
        'is_active' => true,
      ]);
      $sourcePage = app(SharedSlotSourcePageManager::class)->ensureFor($sharedSlot);
      $slot = $sourcePage->slots()->with('slotType')->firstOrFail();
      $block = $this->createBlock($sourcePage, $slot->slotType, $blockType, 'Original shared target');
      $result = [$sharedSlot, $sourcePage, $slot, $block];

      if ($withSibling) {
        $result[] = $this->createBlock($sourcePage, $slot->slotType, $blockType, 'Untouched shared sibling', 1);
      }

      app(SharedSlotSourcePageManager::class)->rebuildAssignments($sharedSlot);

      return $result;
    }

    /**
     * @return array{0: Site, 1: SlotType, 2: BlockType}
     */
    private function seedCatalog(): array
    {
      $site = Site::query()->firstOrCreate(['handle' => 'fragment-safety'], [
        'name' => 'Fragment Safety',
        'is_primary' => true,
      ]);
      $locale = Locale::query()->firstOrCreate(['code' => 'en'], [
        'name' => 'English',
        'is_default' => true,
        'is_enabled' => true,
      ]);
      $site->locales()->syncWithoutDetaching([$locale->id => ['is_enabled' => true]]);
      $slotType = SlotType::query()->firstOrCreate(['slug' => 'main'], [
        'name' => 'Main',
        'status' => 'published',
        'sort_order' => 0,
      ]);
      $blockType = BlockType::query()->firstOrCreate(['slug' => 'plain_text'], [
        'name' => 'Plain Text',
        'category' => 'content',
        'source_type' => 'static',
        'is_system' => false,
        'is_container' => false,
        'sort_order' => 0,
        'status' => 'published',
      ]);

      return [$site, $slotType, $blockType];
    }

    private function createBlock(
      Page $page,
      SlotType $slotType,
      BlockType $blockType,
      string $content,
      int $sortOrder = 0,
    ): Block {
      return Block::query()->create([
        'page_id' => $page->id,
        'type' => $blockType->slug,
        'block_type_id' => $blockType->id,
        'source_type' => $blockType->source_type,
        'slot' => $slotType->slug,
        'slot_type_id' => $slotType->id,
        'sort_order' => $sortOrder,
        'content' => $content,
        'status' => 'published',
      ]);
    }
  }
}
