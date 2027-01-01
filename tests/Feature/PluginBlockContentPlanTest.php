<?php

namespace WebBlocks\Cms\Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;
use WebBlocks\Cms\Http\Controllers\Admin\PageController;
use WebBlocks\Cms\Http\Controllers\InternalContentApi\InternalContentResourceController;
use WebBlocks\Cms\Http\Controllers\InternalContentApi\InternalPageRenderController;
use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Models\BlockType;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\PageLayout;
use WebBlocks\Cms\Models\PageLayoutSlot;
use WebBlocks\Cms\Models\PageSlot;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Models\SlotType;
use WebBlocks\Cms\Support\Blocks\BlockTranslationRegistry;
use WebBlocks\Cms\Support\Blocks\CoreBlockTypeCatalogSyncer;
use WebBlocks\Cms\Support\BlockTypes\BlockTypeContractRegistry;
use WebBlocks\Cms\Support\InternalContentApi\InternalContentApiOperations;
use WebBlocks\Cms\Support\InternalContentApi\InternalContentPlanService;
use WebBlocks\Cms\Support\Pages\PublicPagePresenter;
use WebBlocks\Cms\Support\Plugins\InstalledPluginDefinitionFactory;
use WebBlocks\Cms\Support\Plugins\PluginBlockCatalog;
use WebBlocks\Cms\Support\Plugins\PluginBlockOwnership;
use WebBlocks\Cms\Support\Plugins\PluginBlockTypeCatalogSyncer;
use WebBlocks\Cms\Support\Plugins\PluginBlockTypeDefinition;
use WebBlocks\Cms\Support\Plugins\PluginDefinition;
use WebBlocks\Cms\Support\Plugins\PluginRegistry;
use WebBlocks\Cms\Tests\TestCase;

class PluginBlockContentPlanTest extends TestCase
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

    $plugin = PluginDefinition::make('webblocks-appointments')
      ->label('Appointments')
      ->version('0.10.1')
      ->blockTypes([
        PluginBlockTypeDefinition::make('webblocks-appointments::form')
          ->label('Appointments Form')
          ->publicView('appointments-test::appointments-form')
          ->translatedFields(['title', 'intro', 'submit_label']),
      ]);

    $registry = new PluginRegistry(['webblocks-appointments' => true]);
    $registry->register($plugin);
    $this->app->forgetInstance(PluginRegistry::class);
    $this->app->singleton(PluginRegistry::class, fn (): PluginRegistry => $registry);
    $this->app->forgetInstance(PluginBlockCatalog::class);
    $this->app->forgetInstance(BlockTranslationRegistry::class);
    $this->app->forgetInstance(BlockTypeContractRegistry::class);
    $this->app->make('view')->addNamespace('appointments-test', dirname(__DIR__).'/fixtures/plugin-blocks');

    $site = Site::query()->create(['name' => 'Default', 'handle' => 'default', 'is_primary' => true]);
    $english = Locale::query()->create(['code' => 'en', 'name' => 'English', 'is_default' => true, 'is_enabled' => true]);
    $german = Locale::query()->create(['code' => 'de', 'name' => 'Deutsch', 'is_default' => false, 'is_enabled' => true]);
    $site->locales()->syncWithoutDetaching([$english->id, $german->id]);

    $main = SlotType::query()->create(['name' => 'Main', 'slug' => 'main', 'status' => 'published', 'sort_order' => 0]);
    $layout = PageLayout::query()->create(['handle' => 'default', 'name' => 'Default', 'is_active' => true, 'is_system' => true]);
    PageLayoutSlot::query()->create([
      'page_layout_id' => $layout->id,
      'slot_type_id' => $main->id,
      'slot_name' => 'main',
      'label' => 'Main',
      'is_required' => true,
      'is_active' => true,
      'is_system' => true,
      'sort_order' => 0,
    ]);

    BlockType::query()->create([
      'name' => 'Appointments Form',
      'slug' => 'webblocks-appointments-form',
      'category' => 'content',
      'source_type' => 'static',
      'is_system' => false,
      'is_container' => false,
      'sort_order' => 0,
      'status' => 'published',
    ]);
  }

  #[Test]
  public function removal_hides_types_and_rejects_new_placements_without_changing_content(): void
  {
    $payload = $this->minimalPlan();
    $service = app(InternalContentPlanService::class);
    $this->assertTrue($service->apply($payload)->ok);
    $block = Block::query()->sole();
    $type = $block->blockType;
    $type->update(['sort_order' => 523]);
    $translations = $block->pluginTranslations()->pluck('id')->all();
    $original = app(PluginRegistry::class);
    PluginBlockOwnership::record($type->id, 'webblocks-appointments', '0.10.1', 'webblocks-appointments::form');
    $this->assertCount(2, PluginBlockOwnership::usage('webblocks-appointments'));
    $custom = BlockType::create(['name' => 'Custom', 'slug' => 'webblocks-appointments-other', 'source_type' => 'static']);
    foreach ([$original->get('webblocks-appointments'), null] as $disabled) {
      $plugins = new PluginRegistry;
      if ($disabled) {
        $plugins->register($disabled);
      }
      $this->app->instance(PluginRegistry::class, $plugins);
      $this->app->forgetInstance(PluginBlockCatalog::class);
      $catalog = app(PluginBlockCatalog::class);
      $this->assertSame([$custom->id], $catalog->filterDiscoverableBlockTypes(collect([$type, $custom]))->pluck('id')->all());
      $errors = $warnings = [];
      $this->assertNull(app(InternalContentApiOperations::class)
        ->normalizeBlock(['type' => $type->slug], 'block', null, $errors, $warnings));
      $this->assertNotEmpty($errors);
      $this->assertStringContainsString('provider-unavailable', $block->adminFormView());
      $this->assertSame('', trim(view($block->publicRenderView())->render()));
      try {
        $block->replicate()->save();
        $this->fail('A copied block cannot bypass the picker.');
      } catch (ValidationException $exception) {
        $this->assertArrayHasKey('block_type_id', $exception->errors());
      }
      $this->assertSame($translations, $block->fresh()->pluginTranslations()->pluck('id')->all());
    }
    $this->app->instance(PluginRegistry::class, $original);
    $this->app->forgetInstance(PluginBlockCatalog::class);
    app(PluginBlockTypeCatalogSyncer::class)->sync();
    $this->assertSame(523, $type->fresh()->sort_order);
    $this->assertSame($type->id, $block->fresh()->block_type_id);
    $this->assertTrue(app(PluginBlockCatalog::class)->isEnabledCatalogSlug($type->slug));
  }

  #[Test]
  public function validate_and_apply_can_create_a_plugin_block(): void
  {
    $payload = $this->minimalPlan();
    $service = app(InternalContentPlanService::class);

    $this->assertTrue($service->validate($payload)->ok);

    $result = $service->apply($payload);

    $this->assertTrue($result->ok, json_encode($result->errors, JSON_PRETTY_PRINT));
    $this->assertSame('webblocks-appointments-form', Block::query()->sole()->type);
    $this->assertCount(6, Block::query()->sole()->pluginTranslations);
    $this->assertSame(
      ['intro' => 'Wählen Sie einen verfügbaren Termin.', 'submit_label' => 'Termin verbindlich buchen', 'title' => 'Online-Termin buchen'],
      Block::query()->sole()->pluginTranslations()->whereHas('locale', fn ($query) => $query->where('code', 'de'))->pluck('value', 'field')->sortKeys()->all(),
    );
  }

  #[Test]
  public function an_enabled_content_plugin_can_be_placed_in_an_accordion_body(): void
  {
    app(CoreBlockTypeCatalogSyncer::class)->sync();
    $payload = $this->minimalPlan();
    $payload['plan']['slots']['main'] = [[
      'type' => 'accordion',
      'children' => [[
        'type' => 'accordion-item', 'translations' => ['title' => 'Termin buchen'],
        'children' => [$this->pluginBlockPayload()],
      ]],
    ]];
    $result = app(InternalContentPlanService::class)->apply($payload);
    $this->assertTrue($result->ok, json_encode($result->errors));
    $block = Block::where('type', 'webblocks-appointments-form')->sole();
    $this->assertSame('accordion-item', $block->parent->typeSlug());
    $this->assertSame('accordion', $block->parent->parent->typeSlug());
  }

  #[Test]
  public function plugin_copy_declared_for_creation_does_not_gain_patch_access(): void
  {
    $applied = app(InternalContentPlanService::class)->apply($this->minimalPlan());
    $this->assertTrue($applied->ok, json_encode($applied->errors));
    $block = Block::query()->sole();
    $request = Request::create('/webadmin/api/blocks/'.$block->id, 'PATCH', [
      'locale' => 'de', 'translations' => ['intro' => 'Unexpected replacement'],
    ]);

    $response = app(InternalContentResourceController::class)->updateBlock($request, $block);

    $this->assertSame(422, $response->getStatusCode());
    $this->assertSame('unsupported_block_translation_fields', $response->getData(true)['code']);
    $this->assertSame('Wählen Sie einen verfügbaren Termin.', $block->pluginTranslations()
      ->whereHas('locale', fn ($query) => $query->where('code', 'de'))->where('field', 'intro')->value('value'));
  }

  #[Test]
  public function direct_page_slot_post_creates_a_plugin_block_with_translations(): void
  {
    $site = Site::query()->where('handle', 'default')->sole();
    $main = SlotType::query()->where('slug', 'main')->sole();
    $page = Page::query()->create(['site_id' => $site->id, 'status' => Page::STATUS_DRAFT]);
    PageSlot::query()->create([
      'page_id' => $page->id,
      'slot_type_id' => $main->id,
      'source_type' => PageSlot::SOURCE_TYPE_PAGE,
      'sort_order' => 0,
    ]);

    $request = Request::create(
      '/webadmin/api/pages/'.$page->id.'/slots/main/blocks?locale=de',
      'POST',
      [],
      [],
      [],
      ['CONTENT_TYPE' => 'application/json'],
      json_encode($this->pluginBlockPayload(), JSON_THROW_ON_ERROR),
    );

    $response = app(InternalContentResourceController::class)->storeSlotBlock($request, $page, 'main');
    $payload = $response->getData(true);

    $this->assertSame(201, $response->getStatusCode());
    $this->assertTrue($payload['ok']);
    $this->assertSame('webblocks-appointments-form', $payload['block']['type']);
    $this->assertSame(
      ['intro' => 'Wählen Sie einen verfügbaren Termin.', 'submit_label' => 'Termin verbindlich buchen', 'title' => 'Online-Termin buchen'],
      Block::query()->sole()->pluginTranslations()->whereHas('locale', fn ($query) => $query->where('code', 'de'))->pluck('value', 'field')->sortKeys()->all(),
    );
  }

  #[Test]
  public function plugin_block_renders_through_api_and_browser_preview(): void
  {
    $applied = app(InternalContentPlanService::class)->apply($this->minimalPlan());
    $this->assertTrue($applied->ok, json_encode($applied->errors, JSON_PRETTY_PRINT));
    $page = Page::query()->findOrFail($applied->data['page']['id']);

    $renderRequest = Request::create('/webadmin/api/pages/'.$page->id.'/render', 'GET', ['format' => 'html', 'locale' => 'de']);
    $renderResponse = app(InternalPageRenderController::class)->show($renderRequest, $page);

    $this->assertSame(200, $renderResponse->getStatusCode());
    $this->assertStringContainsString('Online-Termin buchen', $renderResponse->getContent());
    $this->assertStringContainsString('name="service_id"', $renderResponse->getContent());
    $this->assertStringContainsString('name="resource_id"', $renderResponse->getContent());

    $previewRequest = Request::create('/webadmin/pages/'.$page->id.'/preview', 'GET');
    $previewRequest->attributes->set('cms_internal_preview', true);
    $this->app->instance('request', $previewRequest);
    $previewResponse = app(PageController::class)->preview($page->fresh(), app(PublicPagePresenter::class));

    $this->assertSame(200, $previewResponse->getStatusCode());
    $this->assertStringContainsString('name="service_id"', $previewResponse->getContent());
    $this->assertStringContainsString('name="resource_id"', $previewResponse->getContent());
  }

  #[Test]
  public function plugin_contract_publishes_its_authoring_metadata(): void
  {
    $contract = app(BlockTypeContractRegistry::class)
      ->resolve(BlockType::query()->where('slug', 'webblocks-appointments-form')->sole())
      ->toAuditArray();

    $this->assertTrue($contract['documented']);
    $this->assertSame('plugin', $contract['translation_family']);
    $this->assertSame(['title', 'intro', 'submit_label'], $contract['translatable_fields']);
    $this->assertSame('clear', $contract['current_contract_status']);
  }

  #[Test]
  public function manifest_fallback_keeps_plugin_translated_fields(): void
  {
    $plugin = app(InstalledPluginDefinitionFactory::class)->make([
      'handle' => 'webblocks-appointments',
      'label' => 'Appointments',
      'version' => '0.10.1',
      'block_types' => [[
        'handle' => 'webblocks-appointments::form',
        'label' => 'Appointments Form',
        'translated_fields' => ['title', 'intro', 'submit_label'],
      ]],
    ], sys_get_temp_dir().'/missing-webblocks-appointments', false);

    $definition = array_values($plugin->blockTypeDefinitions())[0];

    $this->assertSame(['title', 'intro', 'submit_label'], $definition->translatedFieldNames());
  }

  #[Test]
  public function apply_write_failures_return_a_stable_diagnostic_code(): void
  {
    Schema::drop('wbcms_block_plugin_translations');

    $result = app(InternalContentPlanService::class)->apply($this->minimalPlan());

    $this->assertFalse($result->ok);
    $this->assertSame('plan.apply', $result->errors[0]['path']);
    $this->assertSame(InternalContentPlanService::APPLY_WRITE_ERROR_CODE, $result->errors[0]['code']);
  }

  #[Test]
  public function repair_migration_restores_a_missing_plugin_translation_table(): void
  {
    Schema::drop('wbcms_block_plugin_translations');

    $migration = require dirname(__DIR__, 2).'/database/migrations/updates/2026_08_26_120000_repair_block_plugin_translations_table.php';
    $migration->up();
    $migration->up();

    $this->assertTrue(Schema::hasTable('wbcms_block_plugin_translations'));
  }

  private function minimalPlan(): array
  {
    return [
      'plan' => [
        'mode' => 'create_draft_page',
        'site' => 'default',
        'locale' => 'de',
        'layout' => 'default',
        'page' => [
          'title' => 'Appointments API Probe',
          'path' => '/appointments-api-probe',
          'status' => 'draft',
        ],
        'slots' => [
          'main' => [[
            ...$this->pluginBlockPayload(),
          ]],
        ],
      ],
    ];
  }

  private function pluginBlockPayload(): array
  {
    return [
      'type' => 'webblocks-appointments-form',
      'translations' => [
        'title' => 'Online-Termin buchen',
        'intro' => 'Wählen Sie einen verfügbaren Termin.',
        'submit_label' => 'Termin verbindlich buchen',
      ],
      'settings' => [],
    ];
  }
}
