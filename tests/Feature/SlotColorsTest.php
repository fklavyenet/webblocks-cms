<?php

namespace WebBlocks\Cms\Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpException;
use WebBlocks\Cms\Actions\Sites\SaveSiteAppearance;
use WebBlocks\Cms\Http\Middleware\EnsureInstalled;
use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Models\BlockType;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\PageSlot;
use WebBlocks\Cms\Models\SharedSlot;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Models\SlotType;
use WebBlocks\Cms\Support\Appearance\AppearanceSchema;
use WebBlocks\Cms\Support\Appearance\BlockStylePreviewBuilder;
use WebBlocks\Cms\Support\Appearance\BlockStyles;
use WebBlocks\Cms\Support\Appearance\SiteAppearanceTransfer;
use WebBlocks\Cms\Support\Appearance\SlotColors;
use WebBlocks\Cms\Support\Appearance\SlotColorSchema;
use WebBlocks\Cms\Support\Blocks\CoreBlockTypeCatalogSyncer;
use WebBlocks\Cms\Support\InternalApiTokens\CmsApiTokenIssuer;
use WebBlocks\Cms\Support\Pages\PublicPagePresenter;
use WebBlocks\Cms\Support\PublicRendering\RequestMemo;
use WebBlocks\Cms\Support\SharedSlots\SharedSlotSourcePageManager;
use WebBlocks\Cms\Support\Sites\SiteCloneOptions;
use WebBlocks\Cms\Support\Sites\SiteCloneService;
use WebBlocks\Cms\Tests\Support\MaintenanceTestUser;
use WebBlocks\Cms\Tests\TestCase;

class SlotColorsTest extends TestCase
{
  protected function defineDatabaseMigrations(): void
  {
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
  }

  protected function setUp(): void
  {
    parent::setUp();
    $this->withoutMiddleware(EnsureInstalled::class);
    Locale::query()->firstOrCreate(['code' => 'en'], ['name' => 'English', 'is_enabled' => true, 'is_default' => true]);
    app(CoreBlockTypeCatalogSyncer::class)->sync();
    AppearanceSchema::ensure();
  }

  private function site(string $handle = 'studio', array $slugs = ['header', 'main', 'footer', 'custom-band']): Site
  {
    $site = Site::query()->create(['name' => 'Northstar Studio', 'handle' => $handle]);
    $page = Page::query()->create(['site_id' => $site->id, 'slug' => 'sample', 'title' => 'Sample', 'status' => 'draft']);
    foreach ($slugs as $slug) {
      $type = SlotType::query()->firstOrCreate(['slug' => $slug], ['name' => ucfirst($slug), 'status' => 'published']);
      PageSlot::query()->create(['page_id' => $page->id, 'slot_type_id' => $type->id]);
    }
    app(RequestMemo::class)->clear();

    return $site;
  }

  private function save(Site $site, array $values, array $settings = []): int
  {
    $site->refresh();
    $styles = app(BlockStyles::class);

    return app(SaveSiteAppearance::class)->execute($site, $settings, $styles->revision($site), $styles->dependencies($site), null, $values);
  }

  private function actor(): User
  {
    if (! class_exists(User::class)) {
      class_alias(MaintenanceTestUser::class, User::class);
    }

    return $this->cmsActor((new User)->forceFill(['role' => 'super_admin', 'name' => 'Fixture operator', 'is_active' => true]));
  }

  public function test_slot_values_are_partial_atomic_site_scoped_and_reset_to_inheritance(): void
  {
    $site = $this->site();
    $other = $this->site('other', ['main']);
    $id = SlotType::where('slug', 'header')->value('id');
    $values = [$id => ['all' => ['background' => '#AABBCC', 'text' => '#123456'], 'dark' => ['text' => '#FFFFFF']]];
    $styles = app(BlockStyles::class);
    $before = $styles->dependencies($site);
    $this->assertSame(1, $this->save($site, $values, ['brand_accent' => '#ff0000']));
    $this->assertSame('#ff0000', $site->fresh()->brand_accent);
    $this->assertSame(1, $this->save($site, $values));
    $this->assertSame([], app(SlotColors::class)->values($other));
    $this->assertDatabaseCount(SlotColorSchema::TABLE, 2);
    try {
      app(SaveSiteAppearance::class)->execute($site, ['brand_accent' => '#00ff00'], 0, $before, null, $values);
      $this->fail('Stale save accepted.');
    } catch (HttpException $error) {
      $this->assertSame(409, $error->getStatusCode());
    }
    $this->assertSame(2, $this->save($site, [$id => ['all' => ['background' => null]]]));
    $this->assertDatabaseHas(SlotColorSchema::TABLE, ['site_id' => $site->id, 'slot_type_id' => $id, 'mode' => 'all', 'background' => null, 'text' => '#123456']);
    $this->assertSame(3, $this->save($site, [$id => ['all' => ['text' => ''], 'dark' => ['text' => null]]]));
    $this->assertDatabaseCount(SlotColorSchema::TABLE, 0);
    $this->assertDatabaseCount('wbcms_site_style_events', 3);
  }

  public function test_used_custom_slots_and_temporarily_unused_settings_remain_editable(): void
  {
    $site = $this->site();
    $other = $this->site('other', ['other-only']);
    $colors = app(SlotColors::class);
    $this->assertSame(['header', 'main', 'footer', 'custom-band'], $colors->slots($site)->pluck('slug')->all());
    $id = SlotType::where('slug', 'custom-band')->value('id');
    $this->save($site, [$id => ['all' => ['background' => '#123456']]]);
    DB::table('wbcms_page_slots')->where('slot_type_id', $id)->delete();
    app(RequestMemo::class)->clear();
    $this->assertContains($id, $colors->slots($site)->pluck('id'));
    $this->assertNotContains($id, $colors->slots($other)->pluck('id'));
    $this->assertSame(2, $this->save($site, [$id => ['all' => ['background' => null]]]));
    $this->assertNotContains($id, $colors->slots($site)->pluck('id'));
  }

  public function test_api_validates_scope_keys_modes_colours_and_private_preview_without_writes(): void
  {
    $site = $this->site();
    $other = $this->site('other', ['other-only']);
    $id = SlotType::where('slug', 'header')->value('id');
    $unused = SlotType::where('slug', 'other-only')->value('id');
    $token = app(CmsApiTokenIssuer::class)->issue('Slot colours', $this->actor(), ['site-settings.write'], allowedSiteIds: [$site->id])->plainToken;
    $this->withToken($token);
    $endpoint = '/webadmin/api/sites/'.$site->id.'/appearance';
    $state = $this->getJson($endpoint)->assertOk()->json();
    $this->getJson('/webadmin/api/sites/'.$other->id.'/appearance')->assertForbidden();
    $data = ['expected_revision' => 0, 'dependencies' => $state['dependencies'], 'slot_colors' => [$id => ['all' => ['background' => '#112233', 'text' => '#ffffff']]]];
    $preview = $this->postJson($endpoint.'/preview', $data)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    $this->assertStringContainsString('data-wb-slot="custom-band"', $preview->json('candidate'));
    $this->assertStringContainsString('background-color:#112233;', $this->css($preview->json('candidate')));
    $this->assertStringNotContainsString('background-color:#112233;', $this->css($preview->json('current')));
    $this->assertStringContainsString("script-src 'none'", $preview->json('candidate'));
    $this->assertStringNotContainsString('<script', $preview->json('candidate'));
    $this->assertDatabaseCount(SlotColorSchema::TABLE, 0);
    foreach ([[$unused => ['all' => ['text' => '#ffffff']]], [$id => ['auto' => ['text' => '#ffffff']]], [$id => ['all' => ['border' => '#ffffff']]], [$id => ['all' => ['text' => 'red;display:none']]], [$id => ['all' => ['text' => ['#ffffff']]]]] as $invalid) {
      $this->patchJson($endpoint, array_replace($data, ['brand_text' => '#ff0000', 'slot_colors' => $invalid]))->assertUnprocessable();
    }
    $this->assertNull($site->fresh()->brand_text);
    $this->patchJson($endpoint, $data)->assertOk()->assertJsonPath('revision', 1);
    $this->patchJson($endpoint, $data)->assertConflict();
    $this->getJson($endpoint)->assertOk()->assertJsonPath('slot_colors.'.$id.'.all.background', '#112233');
    $blockType = BlockType::where('slug', 'card')->value('id');
    $data['expected_revision'] = 1;
    $data['dependencies'] = app(BlockStyles::class)->dependencies($site);
    $this->patchJson($endpoint.'/block-types/'.$blockType, $data)->assertUnprocessable()->assertJsonValidationErrors('slot_colors');
  }

  public function test_css_has_mode_precedence_auto_mode_and_no_rules_without_settings(): void
  {
    $site = $this->site();
    $colors = app(SlotColors::class);
    $this->assertSame('', $colors->css($site));
    $id = SlotType::where('slug', 'main')->value('id');
    $this->save($site, [$id => ['all' => ['text' => '#112233'], 'light' => ['background' => '#fefefe'], 'dark' => ['background' => '#010203', 'text' => '#ffffff']]]);
    $css = $colors->css($site);
    $this->assertStringContainsString('.wb-public-body [data-wb-slot="main"]{--wb-public-text:#112233;--wb-text:#112233;color:#112233;}', $css);
    $this->assertStringContainsString(':where(html[data-mode="dark"]) .wb-public-body [data-wb-slot="main"]{background-color:#010203;', $css);
    $this->assertStringContainsString('@media(prefers-color-scheme:light){:where(html[data-mode="auto"])', $css);
    $this->assertStringContainsString('@media(prefers-color-scheme:dark){:where(html[data-mode="auto"])', $css);
    $this->assertStringNotContainsString('[data-wb-slot="footer"]', $css);
    $html = app(BlockStylePreviewBuilder::class)->renderSite($site, [], 'dark');
    $this->assertStringContainsString($css, $this->css($html));
    $this->assertSame('', $colors->css($site, [$id => ['all' => ['text' => null], 'light' => ['background' => null], 'dark' => ['background' => null, 'text' => null]]]));
  }

  public function test_shared_slot_and_promoted_navbar_keep_their_ownership_in_all_public_shells(): void
  {
    $site = $this->site();
    $page = $site->pages()->firstOrFail();
    $header = SlotType::where('slug', 'header')->firstOrFail();
    $shared = SharedSlot::create(['site_id' => $site->id, 'name' => 'Header fixture', 'handle' => 'header-fixture', 'slot_name' => 'header', 'is_active' => true]);
    $source = app(SharedSlotSourcePageManager::class)->ensureFor($shared);
    $navbarType = BlockType::where('slug', 'sticky-navbar')->firstOrFail();
    $navbar = Block::create(['page_id' => $source->id, 'slot_type_id' => $header->id, 'type' => $navbarType->slug, 'block_type_id' => $navbarType->id, 'status' => 'published']);
    $shared->slotBlocks()->create(['block_id' => $navbar->id, 'sort_order' => 0]);
    PageSlot::where('page_id', $page->id)->where('slot_type_id', $header->id)->firstOrFail()->update(['source_type' => 'shared_slot', 'shared_slot_id' => $shared->id]);
    $before = DB::table('wbcms_page_slots')->get()->toArray();
    $blocks = DB::table('wbcms_blocks')->get()->toArray();
    app(RequestMemo::class)->clear();
    $this->save($site, [$header->id => ['all' => ['background' => '#112233', 'text' => '#ffffff']]]);
    foreach (['default', 'docs', 'columns'] as $shell) {
      $page = $page->fresh();
      $page->settings = ['public_shell' => $shell];
      $data = app(PublicPagePresenter::class)->present($page, preview: true, locale: 'en');
      $slot = collect($data['slots'])->firstWhere('slug', 'header');
      $this->assertSame('header', $slot['wrapper']['attributes']['data-wb-slot']);
      $this->assertSame('nav', $slot['wrapper']['element']);
      $html = view('webblocks-cms::public.pages.show', $data + ['appearancePreview' => true])->render();
      $this->assertStringContainsString('data-wb-slot="header"', $html);
      $this->assertStringContainsString('background-color:#112233', $this->css($html));
    }
    $this->assertEquals($before, DB::table('wbcms_page_slots')->get()->toArray());
    $this->assertEquals($blocks, DB::table('wbcms_blocks')->get()->toArray());
    $this->assertDatabaseHas('wbcms_page_slots', ['page_id' => $page->id, 'slot_type_id' => $header->id, 'source_type' => 'shared_slot', 'shared_slot_id' => $shared->id]);
  }

  public function test_transfer_uses_portable_slot_names_and_clone_obeys_appearance_options(): void
  {
    $site = $this->site();
    $other = $this->site('other', ['main']);
    $id = SlotType::where('slug', 'custom-band')->value('id');
    $this->save($site, [$id => ['dark' => ['background' => '#123456', 'text' => '#ffffff']]]);
    $transfer = app(SiteAppearanceTransfer::class);
    $data = $transfer->export($site);
    $this->assertSame(2, $data['schema_version']);
    $this->assertSame('custom-band', $data['slot_colors'][0]['slot']);
    $this->assertArrayNotHasKey('slot_type_id', $data['slot_colors'][0]);
    $transfer->import($other, $data);
    $this->assertSame(app(SlotColors::class)->css($site), app(SlotColors::class)->css($other));
    $cloned = app(SiteCloneService::class)->clone($site->id, 'cloned', new SiteCloneOptions);
    $this->assertSame(app(SlotColors::class)->css($site), app(SlotColors::class)->css($cloned->targetSite));
    $this->save($other, [$id => ['dark' => ['text' => '#abcdef']]]);
    app(SiteCloneService::class)->clone($site->id, $other->id, new SiteCloneOptions(overwriteTarget: true));
    $this->assertSame('#abcdef', app(SlotColors::class)->values($other)[$id]['dark']['text']);
    app(SiteCloneService::class)->clone($site->id, $other->id, new SiteCloneOptions(overwriteTarget: true, withAppearance: true));
    $this->assertSame('#ffffff', app(SlotColors::class)->values($other)[$id]['dark']['text']);
    // Legacy appearance packages still import, replacing overrides when requested.
    $transfer->import($other, ['schema_version' => 1, 'theme' => null, 'values' => []], replace: true);
    $this->assertSame([], app(SlotColors::class)->values($other));
  }

  public function test_transfer_remaps_slot_ids_and_rejects_missing_duplicate_or_invalid_rows_without_changes(): void
  {
    $site = $this->site();
    $other = $this->site('other', ['main']);
    $old = SlotType::where('slug', 'custom-band')->firstOrFail();
    $this->save($site, [$old->id => ['all' => ['background' => '#123456']]]);
    $transfer = app(SiteAppearanceTransfer::class);
    $payload = $transfer->export($site);
    // Simulate the different catalog IDs used on another installation.
    $old->update(['slug' => 'previous-band']);
    $new = SlotType::create(['slug' => 'custom-band', 'name' => 'Custom band', 'status' => 'published']);
    app(RequestMemo::class)->clear();
    $transfer->import($other, $payload);
    $this->assertDatabaseHas(SlotColorSchema::TABLE, ['site_id' => $other->id, 'slot_type_id' => $new->id, 'background' => '#123456']);
    $this->assertDatabaseMissing(SlotColorSchema::TABLE, ['site_id' => $other->id, 'slot_type_id' => $old->id]);
    $row = $payload['slot_colors'][0];
    $before = DB::table(SlotColorSchema::TABLE)->get()->toArray();
    $revision = app(BlockStyles::class)->revision($other);
    foreach ([[array_replace($row, ['slot' => 'missing-slot'])], [$row, $row], [array_replace($row, ['mode' => 'auto'])], [array_replace($row, ['text' => 'var(--wb-text)'])], [array_replace($row, ['background' => null, 'text' => null])]] as $rows) {
      try {
        $transfer->import($other, array_replace($payload, ['slot_colors' => $rows]), replace: true);
        $this->fail('Invalid slot colours were imported.');
      } catch (\RuntimeException) {
        $this->assertEquals($before, DB::table(SlotColorSchema::TABLE)->get()->toArray());
        $this->assertSame($revision, app(BlockStyles::class)->revision($other));
      }
    }
  }

  public function test_migration_retry_preserves_data_and_foreign_keys_cascade(): void
  {
    $site = $this->site();
    $id = SlotType::where('slug', 'main')->value('id');
    $this->save($site, [$id => ['all' => ['background' => '#123456']]]);
    $before = DB::table(SlotColorSchema::TABLE)->get()->toArray();
    SlotColorSchema::ensure();
    SlotColorSchema::ensure();
    $this->assertEquals($before, DB::table(SlotColorSchema::TABLE)->get()->toArray());
    try {
      SlotColorSchema::rollbackUnused();
      $this->fail('Rollback erased saved colours.');
    } catch (\RuntimeException $error) {
      $this->assertStringContainsString('saved data', $error->getMessage());
    }
    DB::table('wbcms_sites')->where('id', $site->id)->delete();
    $this->assertDatabaseCount(SlotColorSchema::TABLE, 0);
    SlotColorSchema::rollbackUnused();
    $this->assertFalse(Schema::hasTable(SlotColorSchema::TABLE));
    SlotColorSchema::ensure();
    $this->assertTrue(Schema::hasTable(SlotColorSchema::TABLE));
  }

  public function test_workspace_and_browser_fixture_show_only_the_sites_slots_and_keep_saved_values(): void
  {
    $site = $this->site();
    $this->actingAs($this->actor());
    $html = $this->get(route('admin.appearance.index', ['site' => $site->id]))->assertOk()->assertSee('Slot colours')->getContent();
    $this->assertStringContainsString('data-slot="custom-band"', $html);
    $this->assertStringContainsString('data-appearance-slot-contrast="header"', $html);
    $this->assertStringNotContainsString('<fieldset', $html);
    if ($path = getenv('WEBBLOCKS_SLOT_COLORS_FIXTURE')) {
      file_put_contents($path, $html);
    }
  }

  public function test_slot_preview_browser_response(): void
  {
    $path = getenv('WEBBLOCKS_SLOT_PREVIEW_OUTPUT');
    if (! $path) {
      $this->assertTrue(true);

      return;
    }
    $site = $this->site();
    $this->actingAs($this->actor());
    $data = json_decode(getenv('WEBBLOCKS_SLOT_PREVIEW_INPUT'), true, flags: JSON_THROW_ON_ERROR);
    $response = $this->postJson(route('admin.appearance.preview', $site), $data);
    $this->assertContains($response->status(), [200, 409, 422]);
    $this->assertDatabaseCount(SlotColorSchema::TABLE, 0);
    file_put_contents($path, json_encode(['status' => $response->status(), 'data' => $response->json()], JSON_THROW_ON_ERROR));
  }

  private function css(string $html): string
  {
    preg_match('/href="data:text\/css;base64,([^" ]+)"/', $html, $match);

    return isset($match[1]) ? (string) base64_decode($match[1], true) : '';
  }
}
