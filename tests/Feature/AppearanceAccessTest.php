<?php

namespace WebBlocks\Cms\Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use WebBlocks\Cms\Http\Middleware\EnsureInstalled;
use WebBlocks\Cms\Models\BlockType;
use WebBlocks\Cms\Models\CmsRole;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\PageSlot;
use WebBlocks\Cms\Models\SharedSlot;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Models\SlotType;
use WebBlocks\Cms\Queries\AppearanceQuery;
use WebBlocks\Cms\Support\Access\CmsAuthorization;
use WebBlocks\Cms\Support\Appearance\AppearanceSchema;
use WebBlocks\Cms\Support\Appearance\BlockStyles;
use WebBlocks\Cms\Support\Blocks\CoreBlockTypeCatalogSyncer;
use WebBlocks\Cms\Tests\Support\MaintenanceTestUser;
use WebBlocks\Cms\Tests\TestCase;

class AppearanceAccessTest extends TestCase
{
  private Site $site;

  private Site $other;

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
    if (! class_exists(User::class)) {
      class_alias(MaintenanceTestUser::class, User::class);
    }
    parent::setUp();
    $this->withoutMiddleware(EnsureInstalled::class);
    Locale::firstOrCreate(['code' => 'en'], ['name' => 'English', 'is_enabled' => true, 'is_default' => true]);
    app(CoreBlockTypeCatalogSyncer::class)->sync();
    AppearanceSchema::ensure();
    $this->site = Site::create(['name' => 'Northstar Studio', 'handle' => 'northstar', 'brand_accent' => '#123456']);
    $this->other = Site::create(['name' => 'Foreign studio', 'handle' => 'foreign']);
  }

  private function actor(string $role = 'editor'): User
  {
    return $this->cmsActor((new User)->forceFill(['role' => $role, 'is_active' => true]), [$this->site->id]);
  }

  private function payload(): array
  {
    $styles = app(BlockStyles::class);

    return ['expected_revision' => $styles->revision($this->site), 'dependencies' => $styles->dependencies($this->site->fresh())];
  }

  public static function siteRoles(): array
  {
    return [['editor'], ['site_admin']];
  }

  #[DataProvider('siteRoles')]
  public function test_standard_site_roles_can_open_preview_and_save_only_their_sites(string $role): void
  {
    $this->actingAs($actor = $this->actor($role));
    $this->get(route('admin.appearance.index'))->assertOk()->assertSee('Northstar Studio')->assertDontSee('Foreign studio');
    $this->get(route('admin.appearance.index', ['site' => $this->other->id]))->assertForbidden();
    $this->postJson(route('admin.appearance.preview', $this->site), $this->payload())->assertOk()->assertJsonStructure(['current', 'candidate']);
    $this->patch(route('admin.appearance.update', $this->site), $this->payload() + ['brand_accent' => '#abcdef', 'appearance_section' => 'appearance-section-header'])
      ->assertRedirect(route('admin.appearance.index', ['site' => $this->site->id, 'section' => 'header']));
    $this->assertSame('#abcdef', $this->site->fresh()->brand_accent);
    $this->patchJson(route('admin.appearance.update', $this->other), $this->payload())->assertForbidden();
    $type = BlockType::where('slug', 'navbar-brand')->firstOrFail();
    $args = ['site' => $this->site, 'blockType' => $type];
    $this->get(route('admin.appearance.index', ['site' => $this->site->id, 'block_type_id' => $type->id]))->assertOk()->assertSee('picker=1', false)->assertSee($type->displayName());
    $this->postJson(route('admin.appearance.types.preview', $args), $this->payload())->assertOk();
    $this->patchJson(route('admin.appearance.types.update', $args), $this->payload() + ['values' => []])->assertOk();
    if ($role === 'editor') {
      $this->assertFalse(app(CmsAuthorization::class)->allows($actor, 'cms.site-settings.update', $this->site->id));
      $this->putJson(route('admin.sites.update', $this->site), ['name' => 'Forbidden'])->assertForbidden();
    }
  }

  public function test_read_only_custom_roles_and_revocations_are_enforced_by_every_panel_entry_point(): void
  {
    $actor = $this->actor();
    $role = CmsRole::create(['handle' => 'design-reader', 'name' => 'Design reader']);
    foreach (['cms.panel.access', 'cms.appearance.read'] as $permission) {
      DB::table('wbcms_acl_role_permissions')->insert(['role_id' => $role->id, 'permission' => $permission]);
    }
    DB::table('wbcms_site_user')->where('user_id', $actor->id)->update(['role_id' => $role->id]);
    $this->actingAs($actor);
    $args = ['site' => $this->site, 'blockType' => BlockType::where('slug', 'card')->firstOrFail()];
    $this->get(route('admin.appearance.index'))->assertOk()->assertSee('cannot save changes');
    $this->postJson(route('admin.appearance.preview', $this->site), $this->payload())->assertOk();
    $this->postJson(route('admin.appearance.types.preview', $args), $this->payload())->assertOk();
    $this->patchJson(route('admin.appearance.update', $this->site), $this->payload())->assertForbidden();
    $this->patchJson(route('admin.appearance.types.update', $args), $this->payload())->assertForbidden();
    DB::table('wbcms_acl_role_permissions')->where('role_id', $role->id)->where('permission', 'cms.appearance.read')->delete();
    $this->get(route('admin.appearance.index'))->assertForbidden();
    $this->postJson(route('admin.appearance.preview', $this->site), $this->payload())->assertForbidden();
    $this->get('/webadmin')->assertOk()->assertDontSee('href="'.route('admin.appearance.index').'"', false);
  }

  public function test_inactive_accounts_and_missing_membership_cannot_edit_appearance(): void
  {
    $actor = $this->actor();
    $this->actingAs($actor);
    DB::table('wbcms_site_user')->where('user_id', $actor->id)->delete();
    $this->get(route('admin.appearance.index'))->assertForbidden();
    $this->patchJson(route('admin.appearance.update', $this->site), $this->payload())->assertForbidden();
    $actor = $this->actor();
    $actor->is_active = false;
    DB::table('users')->where('id', $actor->id)->update(['is_active' => false]);
    $this->actingAs($actor);
    $this->get(route('admin.appearance.index'))->assertStatus(403);
  }

  public function test_regions_keep_all_site_controls_and_use_actual_shared_sources_without_writes(): void
  {
    $this->actingAs($this->actor());
    $source = $this->regionSources();
    $before = DB::table('wbcms_page_slots')->get()->toArray();
    $response = $this->get(route('admin.appearance.index', ['site' => $this->site->id, 'section' => 'header']))->assertOk()
      ->assertSee('Bound generic source')->assertSee('Alternate header')->assertDontSee('Private foreign source')
      ->assertSee(route('admin.shared-slots.blocks.edit', $source), false);
    foreach (['public_theme_preset', 'brand_accent', 'brand_accent_secondary', 'brand_surface', 'brand_text', 'brand_font_heading', 'brand_font_body'] as $field) {
      $response->assertSee('name="'.$field.'"', false);
    }
    foreach (['site', 'header', 'footer', 'blocks'] as $tab) {
      $response->assertSee('id="appearance-section-'.$tab.'"', false);
    }
    $document = new \DOMDocument;
    @$document->loadHTML($response->getContent());
    $ids = [];
    foreach ((new \DOMXPath($document))->query('//*[@data-wb-appearance]//*[@id]') as $node) {
      $ids[] = $node->getAttribute('id');
    }
    $this->assertSame(count($ids), count(array_unique($ids)), 'Appearance controls and panels need unique IDs.');
    if ($path = getenv('WEBBLOCKS_APPEARANCE_SITE_USER_FIXTURE')) {
      file_put_contents($path, $response->getContent());
    }
    $this->assertEquals($before, DB::table('wbcms_page_slots')->get()->toArray());
    $this->assertSame(1, app(AppearanceQuery::class)->regions(request(), $this->site)['header']['sources']->firstWhere('id', $source->id)->usage_count);
    $footer = SlotType::where('slug', 'footer')->firstOrFail();
    $this->patch(route('admin.appearance.update', $this->site), $this->payload() + ['appearance_section' => 'appearance-section-footer', 'slot_colors' => [$footer->id => ['dark' => ['background' => '#123456']]]])
      ->assertRedirect(route('admin.appearance.index', ['site' => $this->site->id, 'section' => 'footer']));
    $this->assertSame('#123456', $this->site->fresh()->brand_accent);
    $this->assertEquals($before, DB::table('wbcms_page_slots')->get()->toArray());
  }

  public function test_context_controls_share_the_settings_form_and_keep_site_scope(): void
  {
    $this->actingAs($this->cmsActor((new User)->forceFill(['role' => 'site_admin', 'name' => 'Fixture operator', 'is_active' => true]), [$this->site->id, $this->other->id]));
    $this->other->update(['name' => 'Northstar Journal', 'handle' => 'northstar-journal']);
    $this->regionSources();
    $html = $this->get(route('admin.appearance.index', ['site' => $this->site->id]))->assertOk()->getContent();
    $document = new \DOMDocument;
    @$document->loadHTML($html);
    $xpath = new \DOMXPath($document);
    $this->assertSame(1, $xpath->query('//select[@name="public_theme_preset"][@form="appearance-design-form"]')->length);
    $this->assertSame(0, $xpath->query('//form[@id="appearance-design-form"]//select[@name="public_theme_preset"]')->length);
    $this->assertSame(2, $xpath->query('//form[@id="appearance-design-form"]//section[contains(@class,"wb-appearance-settings")]//button[@type="submit"]')->length);
    $this->assertSame(2, $xpath->query('//*[@data-appearance-cancel]')->length);
    $this->assertSame(0, $xpath->query('//form[@data-appearance-site-form]//button[not(ancestor::noscript)]')->length);
    $this->assertSame(2, $xpath->query('//*[@data-appearance-preview-trigger][@aria-label][@data-wb-tooltip]')->length);
    $this->assertSame(2, $xpath->query('//*[@role="menuitemradio"][@aria-checked="true"]')->length);
    $this->assertSame(0, $xpath->query('//*[contains(@class,"wb-appearance-actions")]')->length);
    $this->assertSame(1, $xpath->query('//*[contains(@class,"wb-page-actions")]//a[@data-appearance-navigation]')->length);
    $this->assertSame(0, $xpath->query('//*[contains(@class,"wb-appearance-context")]//*[text()="Theme:"]')->length);
    $this->assertSame(1, $xpath->query('//dialog[@id="appearance-contrast"][contains(@class,"wb-modal")]')->length);
    $this->assertSame(0, $xpath->query('//form[@id="appearance-design-form"]//dialog')->length);
    $this->assertSame(1, $xpath->query('//section[@id="appearance-preview"]//button[@data-wb-target="#appearance-values"]')->length);
    $this->assertSame(1, $xpath->query('//section[@id="appearance-preview"]//button[@data-wb-target="#appearance-contrast"][following-sibling::*[@data-appearance-preview-control="mode"]]')->length);
    $fieldCount = $xpath->query('//*[@data-appearance-field]')->length;
    $this->assertSame($fieldCount + 1, $xpath->query('//dialog[@id="appearance-values"]//tr[@data-appearance-row]')->length);
    foreach ($xpath->query('//*[@data-appearance-field]//*[@data-appearance-value]') as $control) {
      $this->assertSame(1, $xpath->query('//dialog[@id="appearance-values"]//tr[@data-appearance-row="'.$control->getAttribute('id').'"]')->length);
    }
    $this->assertSame($fieldCount + 1, $xpath->query('//dialog[@id="appearance-values"]//*[@data-appearance-change-status]')->length);
    if ($path = getenv('WEBBLOCKS_APPEARANCE_SITE_USER_FIXTURE')) {
      file_put_contents($path, $html);
    }
    $before = DB::table('wbcms_page_slots')->get()->toArray();
    $this->patch(route('admin.appearance.update', $this->site), $this->payload() + ['public_theme_preset' => 'atlas', 'appearance_section' => 'appearance-section-site'])->assertRedirect();
    $this->assertSame('atlas', $this->site->fresh()->public_theme_preset);
    $this->assertSame('#123456', $this->site->fresh()->brand_accent);
    $this->assertSame('canvas', $this->other->fresh()->resolvedPublicThemePreset());
    $this->assertEquals($before, DB::table('wbcms_page_slots')->get()->toArray());
  }

  private function regionSources(): SharedSlot
  {
    $page = Page::create(['site_id' => $this->site->id, 'slug' => 'sample', 'title' => 'Sample', 'status' => 'draft']);
    $source = SharedSlot::create(['site_id' => $this->site->id, 'name' => 'Bound generic source', 'handle' => 'generic', 'is_active' => true]);
    SharedSlot::create(['site_id' => $this->site->id, 'name' => 'Alternate header', 'handle' => 'alternate', 'slot_name' => 'header', 'public_shell' => 'docs', 'is_active' => true]);
    SharedSlot::create(['site_id' => $this->other->id, 'name' => 'Private foreign source', 'handle' => 'private', 'slot_name' => 'header', 'is_active' => true]);
    foreach (['header', 'footer', 'main', 'custom-band'] as $slug) {
      $slot = SlotType::firstOrCreate(['slug' => $slug], ['name' => ucfirst($slug), 'status' => 'published']);
      PageSlot::create(['page_id' => $page->id, 'slot_type_id' => $slot->id, 'source_type' => $slug === 'header' ? 'shared_slot' : 'page', 'shared_slot_id' => $slug === 'header' ? $source->id : null]);
    }

    return $source;
  }

  public function test_site_user_browser_preview_response(): void
  {
    $path = getenv('WEBBLOCKS_SITE_USER_PREVIEW_OUTPUT');
    if (! $path) {
      $this->assertTrue(true);

      return;
    }
    $this->actingAs($this->actor());
    $this->regionSources();
    $data = json_decode(getenv('WEBBLOCKS_SITE_USER_PREVIEW_INPUT'), true, flags: JSON_THROW_ON_ERROR);
    $response = $this->postJson(route('admin.appearance.preview', $this->site), $data);
    $this->assertContains($response->status(), [200, 409, 422]);
    $this->assertDatabaseCount('wbcms_site_slot_colors', 0);
    file_put_contents($path, json_encode(['status' => $response->status(), 'data' => $response->json()], JSON_THROW_ON_ERROR));
  }

  public function test_validation_keeps_the_selected_region_and_existing_site_values(): void
  {
    $this->actingAs($this->actor());
    $this->regionSources();
    $footer = SlotType::where('slug', 'footer')->firstOrFail();
    $url = route('admin.appearance.index', ['site' => $this->site->id, 'section' => 'footer']);
    $this->from($url)->patch(route('admin.appearance.update', $this->site), $this->payload() + [
      'appearance_section' => 'appearance-section-footer', 'slot_colors' => [$footer->id => ['all' => ['background' => 'invalid']]],
    ])->assertRedirect($url)->assertSessionHasErrors('slot_colors.'.$footer->id.'.all.background');
    $this->get($url)->assertOk()->assertSee('class="wb-tabs-panel is-active" id="appearance-section-footer"', false);
    $this->assertSame('#123456', $this->site->fresh()->brand_accent);
    $this->from($url)->patch(route('admin.appearance.update', $this->site), $this->payload() + [
      'appearance_section' => 'appearance-section-footer', 'brand_accent' => 'invalid',
    ])->assertRedirect($url)->assertSessionHasErrors('brand_accent');
    $this->get($url)->assertOk()->assertSee('class="wb-tabs-panel is-active" id="appearance-section-site"', false);
  }

  public function test_upgrade_adopts_existing_scopes_once_and_preserves_partial_grants_and_later_revocations(): void
  {
    DB::table('wbcms_acl_locks')->where('id', 4)->delete();
    DB::table('wbcms_acl_role_permissions')->where('permission', 'like', 'cms.appearance.%')->delete();
    $reader = CmsRole::create(['handle' => 'old-reader', 'name' => 'Old reader']);
    $writer = CmsRole::create(['handle' => 'old-writer', 'name' => 'Old writer']);
    $none = CmsRole::create(['handle' => 'no-design', 'name' => 'No design']);
    foreach ([$reader->id => ['cms.site-settings.read'], $writer->id => ['cms.site-settings.read', 'cms.site-settings.update', 'cms.appearance.read']] as $id => $permissions) {
      foreach ($permissions as $permission) {
        DB::table('wbcms_acl_role_permissions')->insert(['role_id' => $id, 'permission' => $permission]);
      }
    }
    $migration = require dirname(__DIR__, 2).'/database/migrations/updates/2026_12_18_180000_grant_appearance_permissions.php';
    $migration->up();
    $grants = fn ($role) => DB::table('wbcms_acl_role_permissions')->where('role_id', $role->id)->where('permission', 'like', 'cms.appearance.%')->orderBy('permission')->pluck('permission')->all();
    $this->assertSame(['cms.appearance.read'], $grants($reader));
    $this->assertSame(['cms.appearance.read', 'cms.appearance.update'], $grants($writer));
    $this->assertSame([], $grants($none));
    $this->assertSame(2, $writer->fresh()->version);
    $editor = CmsRole::where('handle', 'editor')->firstOrFail();
    $this->assertSame(['cms.appearance.read', 'cms.appearance.update'], $grants($editor));
    DB::table('wbcms_acl_role_permissions')->where('role_id', $editor->id)->where('permission', 'cms.appearance.update')->delete();
    $migration->up();
    $this->assertSame(['cms.appearance.read'], $grants($editor));
    $this->assertSame(2, $writer->fresh()->version);
  }
}
