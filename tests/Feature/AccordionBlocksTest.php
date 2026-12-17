<?php

namespace WebBlocks\Cms\Tests\Feature;

use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\DB;
use ReflectionMethod;
use WebBlocks\Cms\Http\Controllers\Admin\PageController;
use WebBlocks\Cms\Http\Controllers\Admin\SharedSlotController;
use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Models\BlockType;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Media;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\PageLayout;
use WebBlocks\Cms\Models\PageSlot;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Models\SlotType;
use WebBlocks\Cms\Support\Blocks\BlockTranslationResolver;
use WebBlocks\Cms\Support\Blocks\CoreBlockTypeCatalogSyncer;
use WebBlocks\Cms\Support\Blocks\PageBlockStructure;
use WebBlocks\Cms\Support\BlockTypes\BlockTypeContractRegistry;
use WebBlocks\Cms\Support\InternalApiTokens\CmsApiTokenIssuer;
use WebBlocks\Cms\Support\InternalContentApi\InternalContentApiOperations;
use WebBlocks\Cms\Support\Pages\PageRevisionManager;
use WebBlocks\Cms\Tests\CmsSqlTestUser;
use WebBlocks\Cms\Tests\TestCase;

class AccordionBlocksTest extends TestCase
{
  private Page $page;

  private SlotType $slot;

  protected function defineEnvironment($app): void
  {
    parent::defineEnvironment($app);
    if (! class_exists(User::class)) {
      class_alias(CmsSqlTestUser::class, User::class);
    }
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
    $site = Site::create(['name' => 'Accordion studio', 'handle' => 'accordion-studio', 'is_primary' => true]);
    foreach (['en', 'tr'] as $code) {
      $locale = Locale::firstOrCreate(['code' => $code], ['name' => $code, 'is_default' => $code === 'en', 'is_enabled' => true]);
      $site->locales()->syncWithoutDetaching([$locale->id => ['is_enabled' => true]]);
    }
    $this->slot = SlotType::firstOrCreate(['slug' => 'main'], ['name' => 'Main', 'status' => 'published']);
    $layout = PageLayout::create(['name' => 'Default', 'handle' => 'default', 'is_active' => true]);
    $layout->layoutSlots()->create(['slot_type_id' => $this->slot->id, 'slot_name' => 'main', 'is_active' => true]);
    $this->page = Page::create(['site_id' => $site->id, 'page_layout_id' => $layout->id, 'slug' => 'contact', 'status' => 'draft']);
    $this->page->translations()->create(['locale_id' => Locale::where('code', 'en')->value('id'), 'name' => 'Contact', 'slug' => 'contact']);
    PageSlot::create(['page_id' => $this->page->id, 'slot_type_id' => $this->slot->id, 'sort_order' => 0]);
    app(CoreBlockTypeCatalogSyncer::class)->sync();
    $user = new User;
    $user->forceFill(['name' => 'Accordion editor', 'email' => 'accordion@example.test', 'password' => 'unused', 'role' => 'super_admin', 'is_active' => true])->save();
    $this->actingAs($this->cmsActor($user));
  }

  public function test_catalog_and_existing_page_and_shared_pickers_enforce_the_hierarchy(): void
  {
    $accordion = $this->block('accordion');
    $item = $this->block('accordion-item', $accordion, 'Question');
    $structure = app(PageBlockStructure::class);
    foreach (['accordion', 'accordion-item'] as $slug) {
      $type = BlockType::where('slug', $slug)->sole();
      $this->assertSame('published', $type->status);
      $this->assertTrue($type->is_container);
      $this->assertTrue(app(BlockTypeContractRegistry::class)->resolve($type)->documented);
    }
    $this->assertFalse($structure->allowsPlacement(null, 'accordion-item'));
    $this->assertFalse($structure->allowsPlacement($item, 'accordion-item'));
    $this->assertFalse($structure->allowsPlacement($accordion, 'image'));
    foreach (['header', 'plain_text', 'image', 'card', 'button_link', 'grid', 'slider', 'external-content', 'contact_form', 'application', 'accordion'] as $slug) {
      $this->assertTrue($structure->allowsPlacement($item, $slug), $slug);
    }
    foreach (['card_body', 'slide', 'column_item', 'feature-item', 'html', 'sticky-navbar', 'header-actions', 'sidebar-brand', 'toc', 'comments', 'rating'] as $slug) {
      $this->assertFalse($structure->allowsPlacement($item, $slug), $slug);
    }
    foreach ([PageController::class, SharedSlotController::class] as $controller) {
      $picker = new ReflectionMethod($controller, 'pickerBlockTypes');
      $types = BlockType::where('status', 'published')->get();
      $blocks = collect([$accordion, $item]);
      $this->assertNotContains('accordion-item', $picker->invoke(app($controller), $blocks, $types)->pluck('slug')->all());
      $this->assertSame(['accordion-item'], $picker->invoke(app($controller), $blocks, $types, $accordion->id)->pluck('slug')->all());
      $bodyTypes = $picker->invoke(app($controller), $blocks, $types, $item->id)->pluck('slug')->all();
      foreach (['grid', 'slider', 'external-content', 'contact_form', 'application'] as $slug) {
        $this->assertContains($slug, $bodyTypes);
      }
      foreach (['slide', 'card_body', 'sticky-navbar', 'html'] as $slug) {
        $this->assertNotContains($slug, $bodyTypes);
      }
    }
  }

  public function test_standard_admin_form_retains_three_tabs_and_saves_typed_settings_and_item_title(): void
  {
    $accordion = $this->block('accordion');
    $item = $this->block('accordion-item', $accordion, 'Question');
    foreach ([$accordion, $item] as $block) {
      $response = $this->get(route('admin.pages.slots.blocks', ['page' => $this->page, 'slot' => PageSlot::where('page_id', $this->page->id)->sole(), 'edit' => $block->id]))->assertOk();
      $doc = new DOMDocument;
      @$doc->loadHTML($response->getContent());
      $xpath = new DOMXPath($doc);
      $tabs = $xpath->query('//*[@data-wb-slot-block-tabs]//*[@role="tablist"]/button');
      $this->assertSame(['Block info', 'Block fields', 'Settings'], array_map(fn ($node) => trim($node->textContent), iterator_to_array($tabs)));
    }
    $this->post(route('admin.blocks.store'), $this->adminPayload('accordion-item', $accordion) + ['title' => ''])->assertSessionHasErrors('title');
    $this->post(route('admin.blocks.store'), $this->adminPayload('accordion-item', null) + ['title' => 'Orphan'])->assertSessionHasErrors('parent_id');
    $this->put(route('admin.blocks.update', $accordion), $this->adminPayload('accordion', null) + ['title' => 'FAQ', 'accordion_single_open' => '0'])->assertSessionHasNoErrors();
    $this->assertFalse($accordion->fresh()->setting('single_open'));
    $this->assertSame(0, DB::table('wbcms_block_navigation_settings')->whereNotNull('single_open')->value('single_open'));
    $this->post(route('admin.blocks.store'), $this->adminPayload('accordion-item', $accordion) + ['title' => 'Second question'])->assertRedirect()->assertSessionHasNoErrors();
    $this->assertSame(2, $accordion->children()->count());
    $created = $accordion->children()->reorder('id', 'desc')->firstOrFail();
    $this->assertSame('Second question', $created->textTranslations()->value('title'));
    $this->post(route('admin.blocks.store'), $this->adminPayload('plain_text', $created) + ['text' => 'Panel-authored body'])->assertSessionHasNoErrors();
    $this->assertSame('Panel-authored body', $created->children()->sole()->textTranslations()->value('content'));
  }

  public function test_content_plans_validate_titles_and_nested_types_before_writing(): void
  {
    $operations = app(InternalContentApiOperations::class);
    $errors = $warnings = [];
    $tree = $operations->normalizeBlock($this->tree(), 'block', null, $errors, $warnings);
    $this->assertSame([], $errors);
    $this->assertSame('grid', $tree['children'][0]['children'][2]['type']);
    $bad = $this->tree();
    $bad['children'][0]['translations']['title'] = ' ';
    $bad['children'][0]['children'][] = ['type' => 'card_body', 'children' => [['type' => 'plain_text', 'translations' => ['content' => 'Invalid placement']]]];
    $operations->normalizeBlock($bad, 'block', null, $errors, $warnings);
    $this->assertContains('block.children.0.translations.title', array_column($errors, 'path'));
    $this->assertContains('block.children.0.children.3.type', array_column($errors, 'path'));
    $this->assertDatabaseEmpty('wbcms_blocks');
  }

  public function test_api_authors_nested_bodies_and_translations_and_refuses_empty_title_patch(): void
  {
    $this->api();
    $response = $this->postJson($this->appendUrl(), $this->tree())->assertCreated();
    $accordion = Block::findOrFail($response->json('block.id'));
    $item = $accordion->children()->sole();
    $this->patchJson('/webadmin/api/blocks/'.$item->id, ['locale' => 'tr', 'translations' => ['title' => 'Projemi nasıl anlatabilirim?']])->assertOk();
    $this->patchJson('/webadmin/api/blocks/'.$item->id, ['translations' => ['title' => ' ']])->assertUnprocessable();
    $this->patchJson('/webadmin/api/blocks/'.$item->id, ['translations' => ['content' => 'Not a body field']])->assertUnprocessable();
    $this->patchJson('/webadmin/api/blocks/'.$accordion->id, ['translations' => ['title' => ['invalid']]])->assertUnprocessable();
    $this->patchJson('/webadmin/api/blocks/'.$accordion->id, ['translations' => ['title' => str_repeat('a', 256)]])->assertUnprocessable();
    $this->patchJson('/webadmin/api/blocks/'.$accordion->id, ['settings' => ['single_open' => false]])->assertOk();
    $this->assertFalse($accordion->fresh()->setting('single_open'));
    $this->assertSame('Question', app(BlockTranslationResolver::class)->resolve($item->fresh(), 'en', $this->page->site)->title);
    $this->assertSame('Projemi nasıl anlatabilirim?', app(BlockTranslationResolver::class)->resolve($item->fresh(), 'tr', $this->page->site)->title);
    $this->postJson($this->appendUrl(), ['type' => 'image', 'parent_id' => $accordion->id])->assertUnprocessable();
    $this->postJson($this->appendUrl(), ['type' => 'accordion-item', 'translations' => ['title' => 'Orphan']])->assertUnprocessable();
  }

  public function test_renderer_uses_nested_renderers_native_groups_and_preserves_legacy_text(): void
  {
    $this->api();
    $media = Media::create(['disk' => 'public', 'path' => 'media/reference.svg', 'filename' => 'reference.svg', 'mime_type' => 'image/svg+xml', 'kind' => 'image', 'visibility' => 'public']);
    $tree = $this->tree();
    $tree['children'][0]['children'][] = ['type' => 'image', 'media_id' => $media->id, 'translations' => ['alt_text' => 'Reference shapes', 'caption' => 'Visual reference']];
    $this->postJson($this->appendUrl(), $tree)->assertCreated();
    $accordion = Block::where('type', 'accordion')->sole()->load('children.children.children.children.children');
    $resolved = app(BlockTranslationResolver::class)->resolve($accordion, 'en', $this->page->site);
    $html = view('webblocks-cms::pages.partials.blocks.accordion', ['block' => $resolved])->render();
    $this->assertStringContainsString('wb-accordion-trigger', $html);
    foreach (['header', 'grid', 'card'] as $slug) {
      $this->assertStringContainsString('data-wb-public-block-type="'.str_replace('_', '-', $slug).'"', $html);
    }
    $this->assertStringContainsString('alt="Reference shapes"', $html);
    $this->assertStringContainsString('<figcaption>Visual reference</figcaption>', $html);
    $this->assertStringContainsString('Card text', $html);
    $this->assertStringContainsString('>Contact</a>', $html);
    $doc = new DOMDocument;
    @$doc->loadHTML($html);
    $xpath = new DOMXPath($doc);
    $this->assertSame(1, $xpath->query('//details[@name and not(@open)]/summary')->length);
    $again = view('webblocks-cms::pages.partials.blocks.accordion', ['block' => $resolved])->render();
    preg_match('/<details[^>]*name="([^"]+)"/', $html, $first);
    $this->assertStringNotContainsString('name="'.$first[1].'"', $again);
    $resolved->settings = ['single_open' => false];
    $multiple = view('webblocks-cms::pages.partials.blocks.accordion', ['block' => $resolved])->render();
    $this->assertDoesNotMatchRegularExpression('/<details[^>]*name=/', $multiple);
    $legacy = (new Block(['type' => 'accordion']))->setRelation('children', collect([new Block(['type' => 'rich-text', 'title' => 'Legacy question', 'content' => '<b>literal</b>'])]));
    $legacyHtml = view('webblocks-cms::pages.partials.blocks.accordion', ['block' => $legacy])->render();
    $this->assertStringContainsString('Legacy question', $legacyHtml);
    $this->assertStringContainsString('&lt;b&gt;literal&lt;/b&gt;', $legacyHtml);
  }

  public function test_revision_restores_nested_body_and_typed_opening_behavior(): void
  {
    $this->api();
    $this->postJson($this->appendUrl(), $this->tree())->assertCreated();
    $accordion = Block::where('type', 'accordion')->sole();
    $item = $accordion->children()->sole();
    $item->textTranslations()->create(['locale_id' => Locale::where('code', 'tr')->value('id'), 'title' => 'Soru']);
    $revisions = app(PageRevisionManager::class);
    $revision = $revisions->capture($this->page, auth()->user(), 'Accordion baseline', force: true);
    $accordion->settings = ['single_open' => false];
    $accordion->save();
    $item->children()->delete();
    $revisions->restore($this->page, $revision, auth()->user());
    $restored = Block::where('type', 'accordion')->sole();
    $this->assertTrue($restored->setting('single_open'));
    $restoredItem = $restored->children()->sole();
    $this->assertSame(['header', 'plain_text', 'grid'], $restoredItem->children()->orderBy('sort_order')->pluck('type')->all());
    $this->assertSame('Soru', $restoredItem->textTranslations()->where('locale_id', Locale::where('code', 'tr')->value('id'))->value('title'));
  }

  private function block(string $type, ?Block $parent = null, ?string $title = null): Block
  {
    return Block::create(['page_id' => $this->page->id, 'slot_type_id' => $this->slot->id, 'slot' => 'main', 'block_type_id' => BlockType::where('slug', $type)->value('id'), 'type' => $type, 'parent_id' => $parent?->id, 'status' => 'published', 'title' => $title]);
  }

  public function test_browser_fixture_uses_real_editor_picker_and_public_renderer(): void
  {
    $this->api();
    $this->postJson($this->appendUrl(), $this->tree())->assertCreated();
    $this->flushHeaders();
    $accordion = Block::where('type', 'accordion')->sole()->load('children.children.children.children.children');
    $item = $accordion->children->sole();
    $slot = PageSlot::where('page_id', $this->page->id)->sole();
    $base = ['page' => $this->page, 'slot' => $slot];
    $editor = $this->get(route('admin.pages.slots.blocks', $base + ['edit' => $item->id]))->assertOk();
    $picker = $this->get(route('admin.pages.slots.blocks', $base + ['picker' => 1, 'parent_id' => $item->id]))->assertOk();
    $extract = function (string $html, string $query): string {
      $doc = new DOMDocument;
      @$doc->loadHTML('<?xml encoding="utf-8" ?>'.$html);
      $nodes = (new DOMXPath($doc))->query($query);
      $this->assertSame(1, $nodes->length);

      return $doc->saveHTML($nodes->item(0));
    };
    $tabs = $extract($editor->getContent(), '//*[@data-wb-slot-block-tabs]');
    $pickerHtml = $extract($picker->getContent(), '//*[@id="slot-block-picker-modal"]');
    // The exported fixture is read-only and must never navigate to the test app's origin.
    $pickerDoc = new DOMDocument;
    @$pickerDoc->loadHTML('<?xml encoding="utf-8" ?>'.$pickerHtml);
    foreach ($pickerDoc->getElementsByTagName('*') as $element) {
      foreach (['data-wb-admin-close-url', 'data-wb-admin-close-history', 'data-wb-admin-autoload-overlay', 'data-wb-slot-block-link', 'data-base-url'] as $attribute) {
        $element->removeAttribute($attribute);
      }
      if ($element->tagName === 'a') {
        $element->setAttribute('href', $element->hasAttribute('data-block-type-slug')
          ? '#selected-'.$element->getAttribute('data-block-type-slug') : '#');
        if (! $element->hasAttribute('data-block-type-slug')) {
          $element->setAttribute('data-wb-dismiss', 'modal');
        }
      }
    }
    $modal = $pickerDoc->getElementById('slot-block-picker-modal');
    $modal->setAttribute('class', str_replace('is-open', '', $modal->getAttribute('class')));
    $modal->setAttribute('hidden', '');
    $pickerHtml = $pickerDoc->saveHTML($modal);

    $resolved = app(BlockTranslationResolver::class)->resolve($accordion, 'en', $this->page->site);
    $public = view('webblocks-cms::pages.partials.blocks.accordion', ['block' => $resolved])->render();
    if ($path = getenv('WEBBLOCKS_ACCORDION_FIXTURE')) {
      file_put_contents($path, '<!doctype html><html lang="en"><body><main class="wb-container wb-container-md wb-section wb-stack wb-stack-6"><h1>Accordion item</h1>'.$tabs.'<div><button type="button" class="wb-btn wb-btn-primary" data-wb-toggle="modal" data-wb-target="#slot-block-picker-modal">Add body block</button></div><h2>Public preview</h2>'.$public.'</main><div id="wb-overlay-root" class="wb-overlay-root">'.$pickerHtml.'</div></body></html>');
    }
  }

  private function adminPayload(string $type, ?Block $parent): array
  {
    return ['page_id' => $this->page->id, 'slot_type_id' => $this->slot->id, 'block_type_id' => BlockType::where('slug', $type)->value('id'), 'parent_id' => $parent?->id, 'sort_order' => 0, 'status' => 'published'];
  }

  private function api(): void
  {
    $token = app(CmsApiTokenIssuer::class)->issue('Accordion tests', capabilities: ['content.apply', 'content.validate', 'shared-slots.write'])->plainToken;
    $this->withToken($token);
  }

  private function appendUrl(): string
  {
    return '/webadmin/api/pages/'.$this->page->id.'/slots/main/blocks';
  }

  private function tree(): array
  {
    return ['type' => 'accordion', 'translations' => ['title' => 'FAQ'], 'settings' => ['single_open' => true], 'children' => [
      ['type' => 'accordion-item', 'translations' => ['title' => 'Question'], 'children' => [
        ['type' => 'header', 'translations' => ['title' => 'Body heading']],
        ['type' => 'plain_text', 'translations' => ['content' => 'Body text']],
        ['type' => 'grid', 'children' => [
          ['type' => 'card', 'children' => [['type' => 'card_body', 'children' => [
            ['type' => 'plain_text', 'translations' => ['content' => 'Card text']],
            ['type' => 'button_link', 'translations' => ['title' => 'Contact'], 'settings' => ['url' => '/contact']],
          ]]]],
        ]],
      ]],
    ]];
  }
}
