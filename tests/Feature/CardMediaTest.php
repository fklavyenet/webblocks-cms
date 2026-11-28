<?php

namespace WebBlocks\Cms\Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use WebBlocks\Cms\Http\Controllers\InternalContentApi\InternalContentResourceController;
use WebBlocks\Cms\Http\Requests\Admin\BlockRequest;
use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Models\BlockType;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Media;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Models\SlotType;
use WebBlocks\Cms\Support\Blocks\BlockPayloadWriter;
use WebBlocks\Cms\Support\Blocks\BlockTranslationResolver;
use WebBlocks\Cms\Support\Blocks\CardMedia;
use WebBlocks\Cms\Support\Blocks\CoreBlockTypeCatalogSyncer;
use WebBlocks\Cms\Support\InternalContentApi\InternalContentApiOperations;
use WebBlocks\Cms\Support\Pages\PageRevisionManager;
use WebBlocks\Cms\Support\Users\AdminAuthorization;
use WebBlocks\Cms\Tests\TestCase;

class CardMediaTest extends TestCase
{
  protected function defineDatabaseMigrations(): void
  {
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
  }

  private function fixture(): array
  {
    $site = Site::create(['name' => 'Card fixture', 'handle' => 'card-fixture', 'is_primary' => true]);
    Locale::create(['code' => 'en', 'name' => 'English', 'is_default' => true, 'is_enabled' => true]);
    $slot = SlotType::create(['name' => 'Main', 'slug' => 'main', 'status' => 'published']);
    $page = Page::create(['site_id' => $site->id, 'slug' => 'cards', 'status' => 'draft']);
    $page->slots()->create(['slot_type_id' => $slot->id, 'sort_order' => 0]);
    app(CoreBlockTypeCatalogSyncer::class)->sync();
    $card = Block::create(['page_id' => $page->id, 'slot_type_id' => $slot->id, 'slot' => 'main', 'type' => 'card', 'block_type_id' => BlockType::where('slug', 'card')->value('id'), 'status' => 'draft']);
    $body = Block::create(['page_id' => $page->id, 'slot_type_id' => $slot->id, 'slot' => 'main', 'parent_id' => $card->id, 'type' => 'card_body', 'block_type_id' => BlockType::where('slug', 'card_body')->value('id'), 'status' => 'draft']);
    $image = Media::create(['disk' => 'public', 'path' => 'media/card.jpg', 'filename' => 'card.jpg', 'mime_type' => 'image/jpeg', 'kind' => Media::KIND_IMAGE, 'visibility' => 'public', 'width' => 600, 'height' => 900]);

    return [$page, $card, $body, $image];
  }

  private function media(Block $card, Media $image, string $layout): Block
  {
    return Block::create(['page_id' => $card->page_id, 'slot_type_id' => $card->slot_type_id, 'slot' => 'main', 'parent_id' => $card->id, 'type' => 'card_media', 'block_type_id' => BlockType::where('slug', 'card_media')->value('id'), 'status' => 'draft', 'media_id' => $image->id, 'settings' => ['card_media_layout' => $layout]]);
  }

  public static function layouts(): array
  {
    return array_map(fn ($layout) => [$layout], CardMedia::LAYOUTS);
  }

  #[Test]
  #[DataProvider('layouts')]
  public function changing_placement_preserves_identity_media_and_other_content(string $layout): void
  {
    [, $card, $body, $image] = $this->fixture();
    $media = $this->media($card, $image, 'top');
    $id = $media->id;
    $media->settings = ['card_media_layout' => $layout, 'card_media_focus_x' => 63, 'card_media_focus_y' => 16];
    $media->save();
    $saved = $media->fresh();
    $this->assertSame($id, $saved->id);
    $this->assertSame($image->id, $saved->media_id);
    $this->assertNotNull($body->fresh());
    $expected = ['header' => 'card_header', 'body' => 'card_body', 'footer' => 'card_footer'][$layout] ?? 'card';
    $this->assertSame($expected, $saved->parent->typeSlug());
    $this->assertSame(63, $saved->setting('card_media_focus_x'));
    $this->assertSame(16, $saved->setting('card_media_focus_y'));
    $this->assertGreaterThanOrEqual(0, $saved->sort_order);
  }

  #[Test]
  public function duplicate_media_is_rejected_without_leaving_an_extra_row(): void
  {
    [, $card, , $image] = $this->fixture();
    $first = $this->media($card, $image, 'body');
    try {
      $this->media($card, $image, 'top');
      $this->fail('Duplicate media must be rejected.');
    } catch (ValidationException) {
      $this->assertSame(1, Block::where('type', 'card_media')->count());
      $this->assertSame($first->id, CardMedia::media($card->fresh('children.children'))->id);
    }
  }

  #[Test]
  public function a_linked_card_rejects_nested_viewer_and_media_links(): void
  {
    [, $card, , $image] = $this->fixture();
    $card->settings = ['url' => '/destination'];
    $card->save();
    $media = $this->media($card, $image, 'top');
    $media->url = '/image-link';
    $this->expectException(ValidationException::class);
    $media->save();
  }

  #[Test]
  public function enabled_media_renders_one_uncropped_caption_outside_the_viewport(): void
  {
    [, $card, , $image] = $this->fixture();
    $media = $this->media($card, $image, 'start');
    $media->imageTranslations()->create(['locale_id' => Locale::value('id'), 'alt_text' => 'A book cover', 'caption' => 'An independent caption']);
    $card = app(BlockTranslationResolver::class)->resolve($card->fresh(['children.children', 'children.imageTranslations']), 'en');
    $html = view('webblocks-cms::pages.partials.blocks.card', ['block' => $card])->render();
    $this->assertStringContainsString('wb-card--media-start', $html);
    $this->assertStringContainsString('wb-card-media-viewport', $html);
    $this->assertStringContainsString('wb-card-content', $html);
    $this->assertSame(1, substr_count($html, '<img'));
    $this->assertSame(1, substr_count($html, '<figcaption>'));
    $this->assertStringContainsString('A book cover', $html);
    $this->assertStringContainsString('An independent caption', $html);
  }

  #[Test]
  public function disabling_media_keeps_the_original_card_renderer_and_saved_media(): void
  {
    [, $card, , $image] = $this->fixture();
    $before = view('webblocks-cms::pages.partials.blocks.card', ['block' => $card->fresh('children.children')])->render();
    $media = $this->media($card, $image, 'none');
    $after = view('webblocks-cms::pages.partials.blocks.card', ['block' => $card->fresh('children.children')])->render();
    $this->assertSame(preg_replace('/\s+/', '', $before), preg_replace('/\s+/', '', $after));
    $this->assertSame($image->id, $media->fresh()->media_id);
  }

  #[Test]
  public function visual_editor_exposes_native_radios_and_all_layout_diagrams(): void
  {
    [, $card, , $image] = $this->fixture();
    $media = $this->media($card, $image, 'top');
    view()->share('errors', new ViewErrorBag);
    $html = view('webblocks-cms::admin.blocks.types.card_media', ['block' => $media, 'selectedAsset' => $image])->render();
    foreach (CardMedia::LAYOUTS as $layout) {
      $this->assertStringContainsString('value="'.$layout.'"', $html);
      $this->assertStringContainsString('data-layout="'.$layout.'"', $html);
    }
    $this->assertStringContainsString('role="radiogroup"', $html);
    $this->assertStringContainsString('data-card-media-preview', $html);
    if (getenv('CARD_MEDIA_QA_HTML')) {
      file_put_contents(getenv('CARD_MEDIA_QA_HTML'), $html);
    }
  }

  #[Test]
  public function admin_normalization_persists_new_typed_settings_and_the_image(): void
  {
    [$page, $card, , $image] = $this->fixture();
    $this->app->instance(AdminAuthorization::class, new class extends AdminAuthorization
    {
      public function normalizeAllowedMediaId($user, ?int $mediaId): ?int
      {
      return $mediaId;
      }

      public function filterAllowedMediaIds($user, array $mediaIds): array
      {
      return $mediaIds;
      }
    });
    $request = BlockRequest::create('/webadmin/blocks', 'POST', ['page_id' => $page->id, 'slot_type_id' => $card->slot_type_id, 'block_type_id' => BlockType::where('slug', 'card_media')->value('id'), 'parent_id' => $card->id, 'sort_order' => 0, 'status' => 'draft', 'asset_id' => $image->id, 'card_media_layout' => 'body', 'card_media_fit' => 'cover', 'card_media_focus_x' => 63, 'card_media_focus_y' => 16]);
    $request->setContainer($this->app);
    $request->setRouteResolver(fn () => null);
    $request->validateResolved();
    $saved = app(BlockPayloadWriter::class)->save(new Block, $page, $request->validatedData());
    $this->assertSame('body', $saved->fresh()->setting('card_media_layout'));
    $this->assertSame('cover', $saved->fresh()->setting('card_media_fit'));
    $this->assertSame($image->id, $saved->fresh()->media_id);
  }

  #[Test]
  public function api_creation_patch_and_revision_restore_keep_media_settings(): void
  {
    [$page, $card, , $image] = $this->fixture();
    $slot = SlotType::findOrFail($card->slot_type_id);
    $media = app(InternalContentApiOperations::class)->createPageSlotBlock($page, $slot, [
      'type' => 'card_media', 'translations' => ['alt_text' => 'Book cover', 'caption' => 'Separate caption'],
      'settings' => ['card_media_layout' => 'body', 'card_media_focus_x' => 63], 'children' => [], 'media_id' => $image->id,
    ], 'en', $card, 0);
    $controller = app(InternalContentResourceController::class);
    $response = $controller->updateBlock(Request::create('/', 'PATCH', ['locale' => 'en', 'settings' => ['card_media_layout' => 'end', 'card_media_focus_y' => 16]]), $media->fresh());
    $this->assertSame(200, $response->getStatusCode(), $response->getContent());
    $this->assertSame($card->id, $media->fresh()->parent_id);
    $manager = app(PageRevisionManager::class);
    $revision = $manager->capture($page->fresh());
    $candidate = Page::create(['site_id' => $page->site_id, 'slug' => 'candidate', 'status' => 'draft']);
    $manager->applySnapshotToCandidate($candidate, $revision->fresh()->snapshot, ['source_page_id' => $page->id, 'revision_id' => $revision->id]);
    $restored = $candidate->blocks()->where('type', 'card_media')->firstOrFail();
    $this->assertNotSame($media->id, $restored->id);
    $this->assertSame('end', $restored->setting('card_media_layout'));
    $this->assertSame(63, $restored->setting('card_media_focus_x'));
    $this->assertSame(16, $restored->setting('card_media_focus_y'));
    $this->assertSame($image->id, $restored->media_id);
    $this->assertSame('Book cover', $restored->imageTranslations->first()->alt_text);
  }

  #[Test]
  public function invalid_focus_rolls_back_and_keeps_the_existing_parent(): void
  {
    [, $card, , $image] = $this->fixture();
    $media = $this->media($card, $image, 'body');
    $parent = $media->parent_id;
    $media->settings = ['card_media_layout' => 'footer', 'card_media_focus_x' => 101];
    try {
      $media->save();
      $this->fail('Out-of-range focus must fail.');
    } catch (ValidationException) {
      $this->assertSame($parent, $media->fresh()->parent_id);
      $this->assertSame('body', $media->fresh()->setting('card_media_layout'));
    }
  }

  #[Test]
  public function upgrade_schema_is_repeatable_and_contains_live_and_snapshot_columns(): void
  {
    $this->fixture();
    $migration = require dirname(__DIR__, 2).'/database/migrations/updates/2026_11_28_200000_add_card_media.php';
    $migration->up();
    $migration->up();
    foreach (['block_media_settings', 'snapshot_block_media_settings'] as $table) {
      foreach (array_keys(CardMedia::rules()) as $field) {
        if (str_starts_with($field, 'card_media_')) {
          $this->assertTrue(Schema::hasColumn('wbcms_'.$table, $field), $table.'.'.$field);
        }
      }
    }
  }

  #[Test]
  public function legacy_copy_and_action_survive_enabling_moving_and_hiding_media(): void
  {
    [, $card, $body, $image] = $this->fixture();
    $body->delete();
    $card->title = 'Historical title';
    $card->subtitle = 'Historical header';
    $card->content = 'Historical description';
    $card->meta = 'Historical action';
    $card->settings = ['url' => '/historical'];
    $card->save();
    $legacyBefore = view('webblocks-cms::pages.partials.blocks.card', ['block' => $card->fresh('children.children')])->render();
    $media = $this->media($card, $image, 'body');
    foreach (['body', 'top', 'footer', 'overlay', 'none'] as $layout) {
      $media->settings = array_replace($media->decodedSettings(), ['card_media_layout' => $layout]);
      $media->save();
      $html = view('webblocks-cms::pages.partials.blocks.card', ['block' => $card->fresh('children.children')])->render();
      foreach (['Historical title', 'Historical header', 'Historical description', 'Historical action', '/historical'] as $copy) {
        $this->assertStringContainsString($copy, $html, $layout);
      }
      $this->assertSame($layout === 'none' ? 0 : 1, substr_count($html, '<img'));
      if ($layout === 'none') {
        $this->assertSame(preg_replace('/\s+/', '', $legacyBefore), preg_replace('/\s+/', '', $html));
      }
    }
    $media->delete();
    $html = view('webblocks-cms::pages.partials.blocks.card', ['block' => $card->fresh('children.children')])->render();
    $this->assertStringContainsString('Historical title', $html);
    $this->assertStringContainsString('Historical action', $html);
  }

  #[Test]
  public function zero_valued_legacy_text_is_not_treated_as_empty(): void
  {
    [, $card, $body, $image] = $this->fixture();
    $body->delete();
    $card->fill(['title' => '0', 'subtitle' => '0', 'content' => '0', 'meta' => '0', 'settings' => ['url' => '/zero']]);
    $card->save();
    $media = $this->media($card, $image, 'body');
    $html = view('webblocks-cms::pages.partials.blocks.card', ['block' => $card->fresh('children.children')])->render();
    $this->assertTrue((bool) $media->fresh()->setting('card_media_legacy_copy'));
    $this->assertStringContainsString('<strong>0</strong>', $html);
    $this->assertStringContainsString('>0</p>', $html);
    $this->assertStringContainsString('>0</a>', $html);
    $this->assertMatchesRegularExpression('/wb-card-header">\s*0\s*<\/div>/', $html);
  }
}
