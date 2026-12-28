<?php

namespace WebBlocks\Cms\Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpException;
use WebBlocks\Cms\Actions\Sites\SaveSiteBlockStyles;
use WebBlocks\Cms\Http\Middleware\EnsureInstalled;
use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Models\BlockType;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Support\Appearance\AppearanceSchema;
use WebBlocks\Cms\Support\Appearance\BlockStyleCatalog;
use WebBlocks\Cms\Support\Appearance\BlockStylePreviewBuilder;
use WebBlocks\Cms\Support\Appearance\BlockStyles;
use WebBlocks\Cms\Support\Appearance\SiteAppearanceTransfer;
use WebBlocks\Cms\Support\Blocks\CoreBlockTypeCatalogSyncer;
use WebBlocks\Cms\Support\InternalApiTokens\CmsApiTokenIssuer;
use WebBlocks\Cms\Support\PublicRendering\RequestMemo;
use WebBlocks\Cms\Support\Sites\SiteCloneOptions;
use WebBlocks\Cms\Support\Sites\SiteCloneService;
use WebBlocks\Cms\Support\WebBlocks;
use WebBlocks\Cms\Tests\Support\MaintenanceTestUser;
use WebBlocks\Cms\Tests\TestCase;

final class AppearanceTest extends TestCase
{
  protected function setUp(): void
  {
    parent::setUp();
    Locale::query()->firstOrCreate(['code' => 'en'], ['name' => 'English', 'is_enabled' => true, 'is_default' => true]);
  }

  protected function defineEnvironment($app): void
  {
    parent::defineEnvironment($app);
    $app['config']->set('webblocks-cms.routes.admin', true);
    $app['config']->set('webblocks-cms.routes.public', true);
  }

  protected function defineDatabaseMigrations(): void
  {
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
  }

  public function test_sidebar_brand_colours_override_the_default_link_in_each_mode(): void
  {
    app(CoreBlockTypeCatalogSyncer::class)->sync();
    AppearanceSchema::ensure();
    $site = Site::query()->create(['name' => 'Docs', 'handle' => 'docs']);
    $type = BlockType::query()->where('slug', 'sidebar-brand')->firstOrFail();
    $fields = app(BlockStyleCatalog::class)->fields($type->id);
    $values = [];
    foreach (['light' => '#118ab2', 'dark' => '#4cc9f0'] as $mode => $colour) {
      $field = $fields->first(fn ($r) => $r->property_key === 'root.text' && $r->mode === $mode && $r->state === 'normal' && $r->viewport === 'all');
      $values[$field->context_id] = $colour;
    }
    $styles = app(BlockStyles::class);
    app(SaveSiteBlockStyles::class)->execute($site, $type, $values, 0, $styles->dependencies($site), null);
    $css = $styles->css($site);
    foreach (['light' => '#118ab2', 'dark' => '#4cc9f0'] as $mode => $colour) {
      $this->assertStringContainsString('data-mode="'.$mode.'"', $css);
      $this->assertStringContainsString('prefers-color-scheme:'.$mode, $css);
      $this->assertStringContainsString('[data-wb-style="sidebar-brand.root"]{color:'.$colour, $css);
    }
    $public = file_get_contents(dirname(__DIR__, 2).'/public/cms/css/public.css');
    $this->assertStringContainsString(':not(.wb-sidebar-brand)', $public);
    $this->assertStringContainsString(':where(body[data-wb-public-theme], [data-wb-public-theme-preview]) a.wb-sidebar-brand', $public);
  }

  public function test_sidebar_credit_is_opt_in_localized_and_uses_the_bundled_ui_version(): void
  {
    $block = new Block;
    $block->forceFill(['type' => 'sidebar-footer', 'title' => 'Notice', 'content' => 'Details', 'subtitle' => '{{ webblocks.ui_credit }}']);
    $render = fn () => view('webblocks-cms::pages.partials.blocks.sidebar-footer', ['block' => $block])->render();
    foreach (['en' => 'Developed by', 'tr' => 'tarafından geliştirilmiştir', 'es' => 'Desarrollado por', 'fr' => 'Développé par', 'de' => 'Entwickelt von', 'it' => 'Sviluppato da'] as $locale => $label) {
      $block->requested_locale_code = $locale;
      $html = $render();
      $this->assertStringContainsString('WebBlocks UI '.WebBlocks::UI_VERSION, $html);
      $this->assertStringContainsString('href="https://fklavye.net" target="_blank" rel="noopener noreferrer"', $html);
      $this->assertStringContainsString($label, $html);
      $this->assertStringContainsString('Notice', $html);
      $this->assertStringContainsString('Details', $html);
      $this->assertStringNotContainsString(':company', $html);
    }
    $block->subtitle = '<b>Other</b> {{ webblocks.ui_credit }}';
    $this->assertStringContainsString('&lt;b&gt;Other&lt;/b&gt; {{ webblocks.ui_credit }}', $render());
    $this->assertStringNotContainsString('fklavye.net', $render());
  }

  public function test_catalog_is_relational_retryable_and_passive_reads_do_not_write(): void
  {
    app(CoreBlockTypeCatalogSyncer::class)->sync();
    AppearanceSchema::ensure();
    $catalog = app(BlockStyleCatalog::class);
    $this->assertCount(60, $catalog->fields()->pluck('block_type_id')->unique());
    $count = DB::table('wbcms_style_contexts')->count();
    AppearanceSchema::ensure();
    $this->assertSame($count, DB::table('wbcms_style_contexts')->count());
    $site = Site::query()->create(['name' => 'Studio', 'handle' => 'studio']);
    $this->assertSame('', app(BlockStyles::class)->css($site));
    $this->assertSame(0, app(BlockStyles::class)->revision($site));
    $this->assertDatabaseCount('wbcms_site_style_state', 0);
    $this->assertDatabaseCount('wbcms_site_style_events', 0);
    AppearanceSchema::rollbackUnused();
    $this->assertFalse(Schema::hasTable('wbcms_style_properties'));
  }

  public function test_save_reset_is_site_scoped_atomic_and_rejects_stale_forms(): void
  {
    app(CoreBlockTypeCatalogSyncer::class)->sync();
    AppearanceSchema::ensure();
    $site = Site::query()->create(['name' => 'One', 'handle' => 'one']);
    $other = Site::query()->create(['name' => 'Two', 'handle' => 'two']);
    $type = BlockType::query()->where('slug', 'card')->firstOrFail();
    $fields = app(BlockStyleCatalog::class)->fields($type->id);
    $field = $fields->first(fn ($r) => $r->property_key === 'root.background' && $r->mode === 'all' && $r->state === 'normal');
    $styles = app(BlockStyles::class);
    $hash = $styles->dependencies($site);
    $save = app(SaveSiteBlockStyles::class);
    $this->assertSame(1, $save->execute($site, $type, [$field->context_id => '#aabbcc'], 0, $hash, null));
    $this->assertStringContainsString('background-color:#aabbcc', $styles->css($site));
    $this->assertSame('', $styles->css($other));
    $this->assertSame(1, $save->execute($site, $type, [$field->context_id => '#aabbcc'], 1, $styles->dependencies($site), null));
    try {
      $save->execute($site, $type, [$field->context_id => '#ffffff'], 0, $hash, null);
      $this->fail('Stale save accepted');
    } catch (HttpException $e) {
      $this->assertSame(409, $e->getStatusCode());
    }
    $this->assertSame(2, $save->execute($site, $type, [$field->context_id => null], 1, $styles->dependencies($site), null));
    $this->assertSame('', $styles->css($site));
    $this->assertDatabaseCount('wbcms_site_style_events', 2);
    try {
      AppearanceSchema::rollbackUnused();
      $this->fail('Saved appearance history was removed.');
    } catch (\RuntimeException) {
      $this->assertDatabaseCount('wbcms_site_style_events', 2);
    }
  }

  public function test_every_published_core_type_uses_a_real_private_preview_without_writes(): void
  {
    (require dirname(__DIR__, 2).'/database/migrations/updates/2026_07_12_140000_ensure_prefixed_engagement_tables.php')->up();
    app(CoreBlockTypeCatalogSyncer::class)->sync();
    AppearanceSchema::ensure();
    $site = Site::query()->create(['name' => 'Preview', 'handle' => 'preview']);
    $builder = app(BlockStylePreviewBuilder::class);
    $issues = [];
    foreach (BlockType::query()->where('status', 'published')->get() as $type) {
      try {
        $html = $builder->render($site, $type, [], 'light', $type->slug === 'header' ? 'h2' : 'default');
        if (! str_contains($html, 'data-wb-style-type="'.$type->slug.'"')) {
          $issues[] = $type->slug.': root absent';
        }
        foreach (app(BlockStyleCatalog::class)->capabilities($type->slug) as $part) {
          if (! str_contains($html, 'data-wb-style-type="'.$type->slug.'" data-wb-style-part="'.$part.'"')) {
            $issues[] = $type->slug.': missing part '.$part;
          }
        }
        $this->assertStringContainsString("script-src 'none'", $html);
        $this->assertStringNotContainsString('<script', $html);
      } catch (\Throwable $e) {
        $issues[] = $type->slug.': '.$e->getMessage();
      }
    }
    $this->assertSame([], $issues);
    $this->assertDatabaseCount('wbcms_site_style_values', 0);
    $this->assertDatabaseCount('wbcms_blocks', 0);
    $this->assertDatabaseCount('wbcms_site_style_events', 0);
  }

  public function test_workspace_is_site_scoped_and_reuses_the_block_type_picker(): void
  {
    $this->withoutMiddleware(EnsureInstalled::class);
    if (! class_exists(User::class)) {
      class_alias(MaintenanceTestUser::class, User::class);
    }
    $actor = new User;
    $actor->forceFill(['id' => 77, 'role' => 'super_admin', 'name' => 'Operator', 'is_active' => true]);
    $actor = $this->cmsActor($actor);
    $this->actingAs($actor);
    $site = Site::query()->create(['name' => 'Studio', 'handle' => 'studio']);
    app(CoreBlockTypeCatalogSyncer::class)->sync();
    AppearanceSchema::ensure();
    $this->get(route('admin.appearance.index'))->assertOk()->assertSee('Studio')->assertDontSee('id="appearance-site"', false);
    $this->get(route('admin.appearance.index', ['site' => $site->id, 'picker' => 1]))->assertOk()->assertSee('data-wb-slot-block-picker-search', false)->assertSee('data-block-preview=', false);
    $type = BlockType::query()->where('slug', 'card')->firstOrFail();
    $this->get(route('admin.appearance.index', ['site' => $site->id, 'block_type_id' => $type->id]))->assertOk()->assertSee('Current appearance')->assertSee('Edited appearance')->assertSee('name="expected_revision"', false);
  }

  public function test_a_new_sql_defined_property_uses_the_existing_form_validation_and_renderer(): void
  {
    app(CoreBlockTypeCatalogSyncer::class)->sync();
    AppearanceSchema::ensure();
    $site = Site::query()->create(['name' => 'SQL property', 'handle' => 'sql-property']);
    $type = BlockType::query()->where('slug', 'card')->firstOrFail();
    $property = DB::table('wbcms_style_properties')->insertGetId(['block_type_id' => $type->id, 'property_key' => 'title.weight', 'part_key' => 'title', 'binding_key' => 'font_weight', 'control_key' => 'option', 'value_kind' => 'option', 'label_key' => '', 'group_key' => 'title', 'group_order' => 1, 'owner' => 'installation']);
    DB::table('wbcms_style_labels')->insert(['property_id' => $property, 'locale' => 'en', 'label' => 'Heading weight']);
    $option = DB::table('wbcms_style_options')->insertGetId(['property_id' => $property, 'value' => '400', 'label_key' => '']);
    DB::table('wbcms_style_option_labels')->insert(['option_id' => $option, 'locale' => 'en', 'label' => 'Regular']);
    $context = DB::table('wbcms_style_contexts')->insertGetId(['property_id' => $property]);
    app(RequestMemo::class)->clear();
    $field = app(BlockStyleCatalog::class)->fields($type->id)->get($context);
    $this->assertSame('Heading weight', app(BlockStyleCatalog::class)->label($field));
    $this->assertSame('Regular', app(BlockStyleCatalog::class)->label($field->options[0]));
    $styles = app(BlockStyles::class);
    app(SaveSiteBlockStyles::class)->execute($site, $type, [$context => '400'], 0, $styles->dependencies($site), null);
    $this->assertStringContainsString('[data-wb-style="card.title"]{font-weight:400;}', $styles->css($site));
    app(BlockStyleCatalog::class)->sync();
    $this->assertDatabaseHas('wbcms_style_properties', ['id' => $property, 'owner' => 'installation']);
    $this->assertDatabaseHas('wbcms_site_style_values', ['context_id' => $context, 'text_value' => '400']);
  }

  public function test_api_scope_preview_validation_save_and_reset_share_one_contract(): void
  {
    $this->withoutMiddleware(EnsureInstalled::class);
    if (! class_exists(User::class)) {
      class_alias(MaintenanceTestUser::class, User::class);
    }
    $actor = $this->cmsActor((new User)->forceFill(['role' => 'super_admin', 'name' => 'Operator', 'is_active' => true]));
    $site = Site::query()->create(['name' => 'One', 'handle' => 'one']);
    $other = Site::query()->create(['name' => 'Two', 'handle' => 'two']);
    app(CoreBlockTypeCatalogSyncer::class)->sync();
    AppearanceSchema::ensure();
    $type = BlockType::query()->where('slug', 'card')->firstOrFail();
    $field = app(BlockStyleCatalog::class)->fields($type->id)->first(fn ($r) => $r->property_key === 'root.background' && $r->mode === 'all' && $r->state === 'normal');
    $token = app(CmsApiTokenIssuer::class)->issue('Appearance', $actor, ['site-settings.write'], allowedSiteIds: [$site->id])->plainToken;
    $this->withToken($token);
    $endpoint = '/webadmin/api/sites/'.$site->id.'/appearance/block-types/'.$type->id;
    $this->getJson('/webadmin/api/sites/'.$other->id.'/appearance')->assertForbidden();
    $state = $this->getJson($endpoint)->assertOk()->json();
    $data = ['expected_revision' => 0, 'dependencies' => $state['dependencies'], 'values' => [$field->context_id => '#aabbcc']];
    $preview = $this->postJson($endpoint.'/preview', $data)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    $this->assertStringContainsString('background-color:#aabbcc', $this->previewCss($preview->json('candidate')));
    $this->assertStringNotContainsString('background-color:#aabbcc', $this->previewCss($preview->json('current')));
    $this->assertDatabaseCount('wbcms_site_style_values', 0);
    $this->assertDatabaseCount('wbcms_blocks', 0);
    $this->patchJson($endpoint, array_replace($data, ['values' => [$field->context_id => 'red;display:none']]))->assertUnprocessable()->assertJsonValidationErrors('values.'.$field->context_id);
    $this->patchJson($endpoint, $data)->assertOk()->assertJsonPath('revision', 1);
    $this->patchJson($endpoint, $data)->assertConflict();
    $state = $this->getJson($endpoint)->assertOk()->json();
    $this->patchJson($endpoint, ['expected_revision' => 1, 'dependencies' => $state['dependencies'], 'reset_type' => true])->assertOk()->assertJsonPath('revision', 2);
    $this->assertDatabaseCount('wbcms_site_style_values', 0);
    $this->assertDatabaseCount('wbcms_site_style_events', 2);
  }

  public function test_appearance_transfer_remaps_contexts_and_preserves_site_isolation(): void
  {
    app(CoreBlockTypeCatalogSyncer::class)->sync();
    AppearanceSchema::ensure();
    $site = Site::query()->create(['name' => 'One', 'handle' => 'one']);
    $other = Site::query()->create(['name' => 'Two', 'handle' => 'two']);
    $type = BlockType::query()->where('slug', 'card')->firstOrFail();
    $field = app(BlockStyleCatalog::class)->fields($type->id)->first(fn ($r) => $r->property_key === 'root.padding' && $r->mode === 'all' && $r->state === 'normal');
    $styles = app(BlockStyles::class);
    app(SaveSiteBlockStyles::class)->execute($site, $type, [$field->context_id => '24'], 0, $styles->dependencies($site), null);
    $transfer = app(SiteAppearanceTransfer::class);
    $payload = $transfer->export($site);
    $this->assertArrayNotHasKey('context_id', $payload['values'][0]);
    $transfer->import($other, $payload);
    $this->assertSame($styles->css($site), $styles->css($other));
    $this->assertDatabaseHas('wbcms_site_style_values', ['site_id' => $site->id, 'context_id' => $field->context_id]);
    $this->assertDatabaseHas('wbcms_site_style_values', ['site_id' => $other->id, 'context_id' => $field->context_id]);
  }

  public function test_unavailable_fonts_are_retained_and_retired_values_can_be_reset(): void
  {
    app(CoreBlockTypeCatalogSyncer::class)->sync();
    AppearanceSchema::ensure();
    $site = Site::query()->create(['name' => 'Retained', 'handle' => 'retained']);
    $type = BlockType::query()->where('slug', 'card')->firstOrFail();
    $fields = app(BlockStyleCatalog::class)->fields($type->id);
    $font = $fields->first(fn ($r) => $r->property_key === 'root.font' && $r->mode === 'all' && $r->state === 'normal');
    DB::table('wbcms_site_style_values')->insert(['site_id' => $site->id, 'context_id' => $font->context_id, 'value_kind' => 'font', 'text_value' => 'Removed Font, sans-serif', 'revision' => 0]);
    app(RequestMemo::class)->clear();
    $styles = app(BlockStyles::class);
    $save = app(SaveSiteBlockStyles::class);
    $this->assertSame(0, $save->execute($site, $type, [$font->context_id => 'Removed Font, sans-serif'], 0, $styles->dependencies($site), null));
    $this->assertStringNotContainsString('Removed Font', $styles->css($site));
    DB::table('wbcms_style_properties')->where('id', $font->id)->update(['is_enabled' => false]);
    app(RequestMemo::class)->clear();
    $this->assertCount(1, $styles->retainedValues($site));
    $save->execute($site, $type, [], 0, $styles->dependencies($site), null, resetType: true);
    $this->assertDatabaseCount('wbcms_site_style_values', 0);
  }

  public function test_new_site_clone_copies_appearance_but_existing_target_preserves_it_by_default(): void
  {
    app(CoreBlockTypeCatalogSyncer::class)->sync();
    AppearanceSchema::ensure();
    $site = Site::query()->create(['name' => 'Source', 'handle' => 'source', 'brand_accent' => '#aabbcc']);
    $other = Site::query()->create(['name' => 'Target', 'handle' => 'target', 'brand_accent' => '#112233']);
    $type = BlockType::query()->where('slug', 'card')->firstOrFail();
    $field = app(BlockStyleCatalog::class)->fields($type->id)->first(fn ($r) => $r->property_key === 'root.padding' && $r->mode === 'all' && $r->state === 'normal');
    $styles = app(BlockStyles::class);
    app(SaveSiteBlockStyles::class)->execute($site, $type, [$field->context_id => '24'], 0, $styles->dependencies($site), null);
    $clone = app(SiteCloneService::class);
    $new = $clone->clone($site->id, 'new-target', new SiteCloneOptions);
    $this->assertSame('#aabbcc', $new->targetSite->brand_accent);
    $this->assertSame($styles->css($site), $styles->css($new->targetSite));
    $clone->clone($site->id, $other->id, new SiteCloneOptions);
    $this->assertSame('#112233', $other->fresh()->brand_accent);
    $this->assertSame('', $styles->css($other));
    $clone->clone($site->id, $other->id, new SiteCloneOptions(withAppearance: true));
    $this->assertSame('#aabbcc', $other->fresh()->brand_accent);
    $this->assertSame($styles->css($site), $styles->css($other));
  }

  public function test_button_variants_remain_distinct_and_explicit_heading_alignment_is_preserved(): void
  {
    app(CoreBlockTypeCatalogSyncer::class)->sync();
    AppearanceSchema::ensure();
    $site = Site::query()->create(['name' => 'Variants', 'handle' => 'variants']);
    $button = BlockType::query()->where('slug', 'button_link')->firstOrFail();
    $fields = app(BlockStyleCatalog::class)->fields($button->id);
    $secondary = $fields->first(fn ($r) => $r->property_key === 'root.background' && $r->mode === 'all' && $r->state === 'normal' && $r->variant === 'secondary');
    $styles = app(BlockStyles::class);
    app(SaveSiteBlockStyles::class)->execute($site, $button, [$secondary->context_id => '#aabbcc'], 0, $styles->dependencies($site), null);
    $this->assertStringContainsString('[data-wb-style-variant="secondary"]', $styles->css($site));
    $builder = app(BlockStylePreviewBuilder::class);
    $this->assertStringContainsString('data-wb-style-variant="primary"', $builder->render($site, $button, [], 'light', 'primary'));
    $this->assertStringContainsString('data-wb-style-variant="secondary"', $builder->render($site, $button, [], 'dark', 'secondary'));
    $heading = BlockType::query()->where('slug', 'header')->firstOrFail();
    $block = $builder->block($site, $heading, 'h3');
    $block->sampleSettings['alignment'] = 'right';
    $this->assertSame('alignment', $block->publicStyleAttributeMap()['data-wb-style-explicit']);
    $this->assertSame('wb-text-right', $block->headerAlignmentClass());
  }

  public function test_site_edit_preserves_omitted_appearance_and_multisite_selection_is_visible(): void
  {
    $this->withoutMiddleware(EnsureInstalled::class);
    if (! class_exists(User::class)) {
      class_alias(MaintenanceTestUser::class, User::class);
    }
    $actor = $this->cmsActor((new User)->forceFill(['role' => 'super_admin', 'name' => 'Operator', 'is_active' => true]));
    $this->actingAs($actor);
    $site = Site::query()->create(['name' => 'Preserved', 'handle' => 'preserved', 'public_theme_preset' => 'atlas', 'brand_accent' => '#aabbcc', 'brand_font_body' => 'Georgia, serif']);
    $other = Site::query()->create(['name' => 'Other', 'handle' => 'other']);
    $site->locales()->sync(Locale::query()->pluck('id'));
    $this->put(route('admin.sites.update', $site), ['name' => 'Renamed', 'handle' => 'preserved', 'locale_ids' => $site->locales()->pluck('wbcms_locales.id')->all()])->assertRedirect();
    $this->assertSame('atlas', $site->fresh()->public_theme_preset);
    $this->assertSame('#aabbcc', $site->fresh()->brand_accent);
    $this->assertSame('Georgia, serif', $site->fresh()->brand_font_body);
    $this->get(route('admin.appearance.index', ['site' => $other->id]))->assertOk()->assertSee('id="appearance-site"', false)->assertSee('Other');
    $this->get(route('admin.sites.edit', $site))->assertOk()->assertDontSee('data-wb-tab="appearance"', false);
    app(CoreBlockTypeCatalogSyncer::class)->sync();
    AppearanceSchema::ensure();
    $button = BlockType::query()->where('slug', 'button_link')->firstOrFail();
    $workspace = $this->get(route('admin.appearance.index', ['site' => $site->id, 'block_type_id' => $button->id, 'variant' => 'secondary']))->assertOk();
    $contexts = $workspace->viewData('fields');
    $this->assertSame($contexts->count(), $contexts->pluck('property_key')->unique()->count());
    $this->assertSame(['secondary'], $contexts->pluck('variant')->unique()->values()->all());
  }

  public function test_empty_inherited_values_are_no_op_and_invalid_numeric_overrides_do_not_clear_settings(): void
  {
    $this->withoutMiddleware(EnsureInstalled::class);
    if (! class_exists(User::class)) {
      class_alias(MaintenanceTestUser::class, User::class);
    }
    $actor = $this->cmsActor((new User)->forceFill(['role' => 'super_admin', 'name' => 'Operator', 'is_active' => true]));
    $this->actingAs($actor);
    $site = Site::query()->create(['name' => 'Inheritance', 'handle' => 'inheritance']);
    app(CoreBlockTypeCatalogSyncer::class)->sync();
    AppearanceSchema::ensure();
    $type = BlockType::query()->where('slug', 'content_header')->firstOrFail();
    $field = app(BlockStyleCatalog::class)->fields($type->id)->first(fn ($f) => $f->property_key === 'title.font_size' && $f->mode === 'all' && $f->state === 'normal');
    $styles = app(BlockStyles::class);
    $endpoint = route('admin.appearance.types.update', ['site' => $site->id, 'blockType' => $type->id]);
    $data = ['expected_revision' => 0, 'dependencies' => $styles->dependencies($site), 'values' => [$field->context_id => '']];
    $this->patchJson($endpoint, $data)->assertOk()->assertJsonPath('revision', 0);
    $this->assertDatabaseCount('wbcms_site_style_values', 0);
    $this->assertDatabaseCount('wbcms_site_style_events', 0);
    $data['values'][$field->context_id] = '36';
    $this->patchJson($endpoint, $data)->assertOk()->assertJsonPath('revision', 1);
    $data = ['expected_revision' => 1, 'dependencies' => $styles->dependencies($site), 'values' => [$field->context_id => 'invalid']];
    $this->patchJson($endpoint, $data)->assertUnprocessable()->assertJsonValidationErrors('values.'.$field->context_id);
    $this->assertDatabaseHas('wbcms_site_style_values', ['site_id' => $site->id, 'context_id' => $field->context_id, 'number_value' => 36]);
    $this->assertDatabaseCount('wbcms_site_style_events', 1);
  }

  public function test_appearance_browser_fixture(): void
  {
    $this->withoutMiddleware(EnsureInstalled::class);
    if (! class_exists(User::class)) {
      class_alias(MaintenanceTestUser::class, User::class);
    }
    $actor = $this->cmsActor((new User)->forceFill(['role' => 'super_admin', 'name' => 'Fixture operator', 'is_active' => true]));
    $this->actingAs($actor);
    $site = Site::query()->create(['name' => 'Northstar Studio', 'handle' => 'northstar-studio']);
    app(CoreBlockTypeCatalogSyncer::class)->sync();
    AppearanceSchema::ensure();
    $type = BlockType::query()->where('slug', 'content_header')->firstOrFail();
    $html = $this->get(route('admin.appearance.index', ['site' => $site->id, 'block_type_id' => $type->id]))
      ->assertOk()->assertSee('wb-appearance-settings', false)->assertDontSee('data-appearance-status', false)->getContent();
    $this->assertStringContainsString('data-kind="number"', $html);
    if ($path = getenv('WEBBLOCKS_APPEARANCE_FIXTURE')) {
      $scene = app(BlockStylePreviewBuilder::class)->render($site, $type, [], 'light', 'default');
      $scene = str_replace('http://localhost/', '/', $scene);
      $payload = '<script type="application/json" id="appearance-fixture-scene">'.json_encode($scene, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT).'</script>';
      file_put_contents($path, str_replace('</body>', $payload.'</body>', $html));
    }
  }

  private function previewCss(string $html): string
  {
    preg_match('/href="data:text\/css;base64,([^" ]+)"/', $html, $match);

    return isset($match[1]) ? (string) base64_decode($match[1], true) : '';
  }
}
