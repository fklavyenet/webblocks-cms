<?php

namespace WebBlocks\Cms\Tests\Feature;

use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\ViewErrorBag;
use PHPUnit\Framework\Attributes\DataProvider;
use WebBlocks\Cms\Http\Controllers\InternalContentApi\InternalPageRenderController;
use WebBlocks\Cms\Http\Middleware\RedirectIfNotInstalled;
use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Models\BlockType;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Media;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\PageSlot;
use WebBlocks\Cms\Models\SharedSlot;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Models\SlotType;
use WebBlocks\Cms\Support\Blocks\BlockTranslationResolver;
use WebBlocks\Cms\Support\InternalApiTokens\CmsApiTokenIssuer;
use WebBlocks\Cms\Support\SharedSlots\SharedSlotSourcePageManager;
use WebBlocks\Cms\Tests\Support\MaintenanceTestUser;
use WebBlocks\Cms\Tests\TestCase;

class ImagePurposePersistenceTest extends TestCase
{
  private Page $page;

  private SlotType $slot;

  private BlockType $type;

  private Media $media;

  protected function defineDatabaseMigrations(): void
  {
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
  }

  protected function defineEnvironment($app): void
  {
    parent::defineEnvironment($app);
    $app['config']->set('webblocks-cms.routes.admin', true);
  }

  protected function setUp(): void
  {
    parent::setUp();
    if (! function_exists('imagecreatetruecolor')) {
      $this->markTestSkipped('GD is optional.');
    }
    if (! class_exists(User::class)) {
      class_alias(MaintenanceTestUser::class, User::class);
    }
    $this->withoutMiddleware(RedirectIfNotInstalled::class);
    $this->actingAs($this->cmsActor(new User(['role' => 'super_admin'])));
    $en = Locale::firstOrCreate(['code' => 'en'], ['name' => 'English', 'is_default' => true, 'is_enabled' => true]);
    $tr = Locale::firstOrCreate(['code' => 'tr'], ['name' => 'Turkish', 'is_default' => false, 'is_enabled' => true]);
    $site = Site::create(['name' => 'Synthetic studio', 'handle' => 'image-purpose', 'is_primary' => true]);
    $site->locales()->sync([$en->id => ['is_enabled' => true], $tr->id => ['is_enabled' => true]]);
    $this->page = Page::create(['site_id' => $site->id, 'slug' => 'image-purpose', 'title' => 'Image purpose', 'status' => 'draft']);
    $this->slot = SlotType::firstOrCreate(['slug' => 'main'], ['name' => 'Main', 'status' => 'published']);
    PageSlot::create(['page_id' => $this->page->id, 'slot_type_id' => $this->slot->id, 'source_type' => PageSlot::SOURCE_TYPE_PAGE]);
    $this->type = $this->blockType('image');
    Storage::fake('public');
    $this->media = $this->image('desktop');
  }

  public function test_admin_create_persists_logo_and_viewer_in_sql_reopens_and_renders_the_logo(): void
  {
    $original = Storage::disk('public')->get($this->media->path);
    $block = $this->createImage(['image_usage' => 'logo', 'image_viewer_enabled' => '1', 'image_viewer_group' => 'studio']);
    $this->assertSame('logo', $block->setting('image_usage'));
    $this->assertTrue($block->setting('viewer_enabled'));
    $this->assertSame('studio', $block->setting('viewer_group'));
    $documentId = DB::table('wbcms_setting_documents')->where('block_id', $block->id)->where('attribute', 'settings')->value('id');
    $this->assertDatabaseHas('wbcms_block_media_settings', ['document_id' => $documentId, 'image_usage' => 'logo', 'viewer_enabled' => 1, 'viewer_group' => 'studio']);
    $response = $this->get(route('admin.pages.slots.blocks', ['page' => $this->page, 'slot' => $this->page->slots()->firstOrFail(), 'edit' => $block->id]))->assertOk();
    $dom = new DOMDocument;
    @$dom->loadHTML($response->getContent());
    $selected = (new DOMXPath($dom))->query('//select[@name="image_usage"]/option[@selected]');
    $this->assertSame(1, $selected->length);
    $this->assertSame('logo', $selected->item(0)->getAttribute('value'));
    $resolved = app(BlockTranslationResolver::class)->resolve($block, 'en');
    $html = view('webblocks-cms::pages.partials.blocks.image', ['block' => $resolved])->render();
    $this->assertStringContainsString('/logo-large.png', $html);
    $this->assertStringContainsString('href="'.$this->media->url().'"', $html);
    $this->assertStringContainsString('data-wb-gallery-full="'.$this->media->url().'"', $html);
    $this->assertStringContainsString('alt="Blue synthetic rectangle"', $html);
    $this->assertStringContainsString('Synthetic caption', $html);
    if (function_exists('imagewebp')) {
      $this->assertStringContainsString('type="image/webp"', $html);
    }
    $this->assertSame($original, Storage::disk('public')->get($this->media->path));
    $this->assertSame('draft', $this->page->fresh()->status);
  }

  public function test_update_can_change_purpose_and_viewer_group_and_turn_the_viewer_off(): void
  {
    $block = $this->createImage();
    $this->assertSame('content', $block->setting('image_usage', 'content'));
    $this->updateImage($block, ['image_usage' => 'logo', 'image_viewer_enabled' => '1', 'image_viewer_group' => 'first']);
    $this->assertSame('logo', $block->fresh()->setting('image_usage'));
    $this->assertSame('first', $block->fresh()->setting('viewer_group'));
    $this->updateImage($block, ['image_usage' => 'logo', 'image_viewer_enabled' => '1', 'image_viewer_group' => 'second']);
    $this->assertSame('second', $block->fresh()->setting('viewer_group'));
    $this->updateImage($block, ['image_usage' => 'content', 'image_viewer_enabled' => '0', 'image_viewer_group' => 'second']);
    $this->assertSame('content', $block->fresh()->setting('image_usage'));
    $this->assertFalse((bool) $block->fresh()->setting('viewer_enabled', false));
    $this->assertNull($block->fresh()->setting('viewer_group'));
    $this->assertSame($this->media->id, $block->fresh()->media_id);
  }

  public function test_translation_edit_keeps_common_settings_and_separate_locale_metadata(): void
  {
    $block = $this->createImage(['image_usage' => 'logo', 'image_viewer_enabled' => '1', 'image_viewer_group' => 'studio', 'url' => '/about']);
    $this->assertSame('logo', $block->setting('image_usage'));
    $before = $block->decodedSettings();
    $this->updateImage($block, ['locale' => 'tr', 'title' => 'Sentetik başlık', 'subtitle' => 'Mavi sentetik dikdörtgen', 'image_usage' => 'content', 'image_viewer_enabled' => '0', 'image_viewer_group' => 'other', 'url' => '/other']);
    $this->assertSame($before, $block->fresh()->decodedSettings());
    $this->assertSame('/about', $block->fresh()->url);
    $rows = $block->fresh()->imageTranslations()->with('locale')->get()->keyBy('locale.code');
    $this->assertSame('Synthetic caption', $rows['en']->caption);
    $this->assertSame('Blue synthetic rectangle', $rows['en']->alt_text);
    $this->assertSame('Sentetik başlık', $rows['tr']->caption);
    $this->assertSame('Mavi sentetik dikdörtgen', $rows['tr']->alt_text);
  }

  #[DataProvider('imagePurposes')]
  public function test_shared_slot_source_create_and_update_keep_purpose_and_ownership(string $purpose): void
  {
    $shared = SharedSlot::create(['site_id' => $this->page->site_id, 'name' => 'Synthetic shared region', 'handle' => 'synthetic-region', 'slot_name' => 'main', 'is_active' => true]);
    $consumer = $this->page->slots()->firstOrFail();
    $consumer->update(['source_type' => PageSlot::SOURCE_TYPE_SHARED_SLOT, 'shared_slot_id' => $shared->id]);
    $this->page = app(SharedSlotSourcePageManager::class)->ensureFor($shared);
    $this->slot = $this->page->slots()->with('slotType')->firstOrFail()->slotType;
    $block = $this->createImage(['shared_slot_id' => $shared->id, 'image_usage' => $purpose, 'image_viewer_enabled' => '1', 'image_viewer_group' => 'shared']);
    $this->assertSame($purpose, $block->setting('image_usage'));
    $this->updateImage($block, ['shared_slot_id' => $shared->id, 'locale' => 'tr', 'title' => 'Ortak başlık']);
    $this->assertSame($purpose, $block->fresh()->setting('image_usage'));
    $this->assertTrue($block->fresh()->setting('viewer_enabled'));
    $this->assertSame('shared', $block->fresh()->setting('viewer_group'));
    $this->assertTrue($shared->blocks()->whereKey($block->id)->exists());
    $this->assertSame(PageSlot::SOURCE_TYPE_SHARED_SLOT, $consumer->fresh()->source_type);
    $this->assertSame($shared->id, $consumer->fresh()->shared_slot_id);
  }

  public function test_logo_keeps_primary_and_mobile_media_across_replacement_omission_and_clear(): void
  {
    $mobile = $this->image('mobile');
    $replacement = $this->image('replacement');
    $block = $this->createImage(['image_usage' => 'logo', 'mobile_media_id' => $mobile->id]);
    $this->assertSame($this->media->id, $block->media_id);
    $this->assertSame($mobile->id, $block->mobileMedia()?->id);
    $this->assertStringContainsString('/logo-large.png', $block->publicMobileMediaUrl('logo-large'));
    $this->updateImage($block, ['image_usage' => 'logo']);
    $this->assertSame($mobile->id, $block->fresh()->mobileMedia()?->id);
    $this->updateImage($block, ['image_usage' => 'logo', 'mobile_media_id' => $replacement->id]);
    $this->assertSame($replacement->id, $block->fresh()->mobileMedia()?->id);
    $this->updateImage($block, ['image_usage' => 'logo', 'mobile_media_id' => '']);
    $this->assertNull($block->fresh()->mobileMedia());
    $this->assertSame('logo', $block->fresh()->setting('image_usage'));
    $this->assertSame($this->media->id, $block->fresh()->media_id);
    $this->updateImage($block, ['image_usage' => 'content', 'asset_id' => '']);
    $this->assertNull($block->fresh()->media_id);
  }

  public static function invalidLogoSources(): array
  {
    return ['broken raster' => ['broken'], 'missing file' => ['missing'], 'private media' => ['private'], 'unsupported format' => ['unsupported']];
  }

  #[DataProvider('invalidLogoSources')]
  public function test_failed_logo_selection_rolls_back_text_settings_media_and_revision(string $failure): void
  {
    $block = $this->createImage();
    $bad = $this->image('bad');
    if ($failure === 'broken') {
      Storage::disk('public')->put($bad->path, 'broken raster');
    } elseif ($failure === 'missing') {
      Storage::disk('public')->delete($bad->path);
    } elseif ($failure === 'private') {
      $bad->update(['visibility' => 'private']);
    } else {
      $bad->update(['extension' => 'gif', 'mime_type' => 'image/gif']);
    }
    $before = $block->fresh()->decodedSettings();
    $revisions = DB::table('wbcms_page_revisions')->count();
    $this->putJson(route('admin.blocks.update', $block), $this->payload(['image_usage' => 'logo', 'asset_id' => $bad->id, 'title' => 'Must roll back']))->assertUnprocessable();
    $this->assertSame($before, $block->fresh()->decodedSettings());
    $this->assertSame($this->media->id, $block->fresh()->media_id);
    $this->assertSame('Synthetic caption', $block->fresh()->imageTranslations()->sole()->caption);
    $this->assertSame($revisions, DB::table('wbcms_page_revisions')->count());
    Storage::disk('public')->assertExists($this->media->path);
  }

  public function test_failed_mobile_logo_preparation_rolls_back_the_whole_admin_save(): void
  {
    $block = $this->createImage();
    $bad = $this->image('bad-mobile');
    Storage::disk('public')->put($bad->path, 'broken raster');
    $this->putJson(route('admin.blocks.update', $block), $this->payload(['image_usage' => 'logo', 'mobile_media_id' => $bad->id, 'title' => 'Must roll back']))->assertUnprocessable()->assertJsonValidationErrors('mobile_media_id');
    $this->assertSame('content', $block->fresh()->setting('image_usage', 'content'));
    $this->assertNull($block->fresh()->mobileMedia());
    $this->assertSame('Synthetic caption', $block->fresh()->imageTranslations()->sole()->caption);
  }

  public function test_card_media_still_preserves_translated_settings_and_accepts_explicit_viewer_disable(): void
  {
    $cardType = $this->blockType('card');
    $parent = Block::create(['page_id' => $this->page->id, 'slot_type_id' => $this->slot->id, 'block_type_id' => $cardType->id, 'type' => 'card', 'status' => 'draft']);
    $type = $this->blockType('card_media');
    $common = ['block_type_id' => $type->id, 'parent_id' => $parent->id];
    $block = $this->createImage($common + ['card_media_fit' => 'contain', 'image_viewer_enabled' => '1', 'image_viewer_group' => 'cards']);
    $this->updateImage($block, $common + ['locale' => 'tr', 'title' => 'Kart başlığı']);
    $this->assertSame('contain', $block->fresh()->setting('card_media_fit'));
    $this->assertTrue($block->fresh()->setting('viewer_enabled'));
    $this->assertSame('cards', $block->fresh()->setting('viewer_group'));
    $this->updateImage($block, $common + ['image_viewer_enabled' => '0']);
    $this->assertFalse((bool) $block->fresh()->setting('viewer_enabled', false));
    $this->postJson(route('admin.blocks.store'), $this->payload($common + ['image_usage' => 'logo']))->assertUnprocessable()->assertJsonValidationErrors('image_usage');
  }

  public function test_preview_preserves_saved_logo_and_viewer_without_writing_content(): void
  {
    $block = $this->createImage(['image_usage' => 'logo', 'image_viewer_enabled' => '1', 'image_viewer_group' => 'preview']);
    $before = $block->decodedSettings();
    $revisions = DB::table('wbcms_page_revisions')->count();
    // image_usage is outside the preview/recovery allowlist; preview saved role only.
    $entries = [['name' => 'title', 'present' => true, 'value' => base64_encode('Unsaved caption')]];
    $response = $this->postJson(route('admin.pages.editor.preview', $this->page), ['locale' => 'en', 'form_locale' => 'en', 'block_id' => $block->id, 'entries' => $entries])->assertOk();
    $this->assertStringContainsString('/logo-large.png', $response->json('html'));
    $this->assertStringContainsString('data-wb-gallery-full', $response->json('html'));
    $this->assertStringContainsString('Unsaved caption', $response->json('html'));
    $this->assertSame($before, $block->fresh()->decodedSettings());
    $this->assertSame('Synthetic caption', $block->fresh()->imageTranslations()->sole()->caption);
    $this->assertSame($revisions, DB::table('wbcms_page_revisions')->count());
    $this->assertSame('draft', $this->page->fresh()->status);
  }

  public function test_api_logo_survives_an_admin_translation_save_and_read_only_tokens_cannot_change_it(): void
  {
    $token = app(CmsApiTokenIssuer::class)->issue('Synthetic writer', capabilities: ['content.read', 'content.apply'])->plainToken;
    $response = $this->withToken($token)->postJson(route('internal-content-api.pages.slots.blocks.store', [$this->page, 'main', 'locale' => 'en']), ['type' => 'image', 'media_id' => $this->media->id, 'settings' => ['image_usage' => 'logo', 'viewer_enabled' => true, 'viewer_group' => 'api'], 'translations' => ['title' => 'API caption', 'subtitle' => 'API description']])->assertCreated();
    $block = Block::findOrFail($response->json('block.id'));
    $this->patchJson(route('internal-content-api.blocks.update', $block), ['settings' => ['image_usage' => 'content']])->assertOk();
    $this->patchJson(route('internal-content-api.blocks.update', $block), ['settings' => ['image_usage' => 'logo']])->assertOk();
    $this->flushHeaders();
    $this->updateImage($block, ['locale' => 'tr', 'title' => 'API Türkçe başlık']);
    $this->assertSame('logo', $block->fresh()->setting('image_usage'));
    $this->assertSame('api', $block->fresh()->setting('viewer_group'));
    $reader = app(CmsApiTokenIssuer::class)->issue('Synthetic reader', capabilities: ['content.read'])->plainToken;
    $this->withToken($reader)->patchJson(route('internal-content-api.blocks.update', $block), ['settings' => ['image_usage' => 'content']])->assertForbidden();
    $this->assertSame('logo', $block->fresh()->setting('image_usage'));
  }

  public function test_site_scoped_editor_can_save_logo_but_an_unassigned_editor_cannot(): void
  {
    $editor = $this->cmsActor(new User(['role' => 'editor']), [$this->page->site_id]);
    $this->actingAs($editor);
    $block = $this->createImage(['image_usage' => 'logo']);
    $this->assertSame('logo', $block->setting('image_usage'));
    $unassigned = $this->cmsActor(new User(['role' => 'editor']), []);
    $this->actingAs($unassigned);
    $this->putJson(route('admin.blocks.update', $block), $this->payload(['image_usage' => 'content']))->assertForbidden();
    $this->assertSame('logo', $block->fresh()->setting('image_usage'));
  }

  public function test_invalid_purpose_is_rejected_without_changing_the_saved_block(): void
  {
    $block = $this->createImage();
    $this->putJson(route('admin.blocks.update', $block), $this->payload(['image_usage' => 'invalid']))->assertUnprocessable()->assertJsonValidationErrors('image_usage');
    $this->assertSame('content', $block->fresh()->setting('image_usage', 'content'));
    $this->assertSame($this->media->id, $block->fresh()->media_id);
  }

  public function test_decorative_purpose_persists_reopens_and_keeps_link_and_viewer_names(): void
  {
    $block = $this->createImage(['image_usage' => 'decorative']);
    $documentId = DB::table('wbcms_setting_documents')->where('block_id', $block->id)->where('attribute', 'settings')->value('id');
    $this->assertDatabaseHas('wbcms_block_media_settings', ['document_id' => $documentId, 'image_usage' => 'decorative']);
    $response = $this->get(route('admin.pages.slots.blocks', ['page' => $this->page, 'slot' => $this->page->slots()->firstOrFail(), 'edit' => $block->id]))->assertOk();
    $dom = new DOMDocument;
    @$dom->loadHTML($response->getContent());
    $xpath = new DOMXPath($dom);
    $this->assertSame('decorative', $xpath->query('//select[@name="image_usage"]/option[@selected]')->item(0)->getAttribute('value'));
    $this->assertSame(1, $xpath->query('//*[@id="image_viewer_enabled"]')->length);
    $this->assertSame('checkbox', $xpath->query('//*[@id="image_viewer_enabled"]')->item(0)->getAttribute('type'));
    $render = fn () => view('webblocks-cms::pages.partials.blocks.image', ['block' => app(BlockTranslationResolver::class)->resolve($block->fresh(), 'en')])->render();
    $this->assertStringContainsString('alt=""', $render());
    $this->updateImage($block, ['image_usage' => 'decorative', 'url' => '/studio', 'subtitle' => 'Visit the studio']);
    $html = $render();
    $this->assertStringContainsString('href="/studio"', $html);
    $this->assertStringContainsString('aria-label="Visit the studio"', $html);
    $this->assertStringContainsString('alt=""', $html);
    $this->updateImage($block, ['image_usage' => 'decorative', 'url' => '', 'image_viewer_enabled' => '1']);
    $this->assertStringContainsString('aria-label="View image: Blue synthetic rectangle"', $render());
    $this->assertSame('Blue synthetic rectangle', $block->fresh()->imageTranslations()->sole()->alt_text);
    $this->updateImage($block, ['locale' => 'tr', 'title' => 'Dekoratif görsel', 'image_usage' => 'content']);
    $this->assertSame('decorative', $block->fresh()->setting('image_usage'));
    $this->updateImage($block, ['image_usage' => 'content']);
    $this->assertStringContainsString('alt="Blue synthetic rectangle"', $render());
    $this->assertSame('draft', $this->page->fresh()->status);
  }

  public function test_api_accepts_decorative_purpose_and_keeps_it_after_translation_edits(): void
  {
    $token = app(CmsApiTokenIssuer::class)->issue('Synthetic writer', capabilities: ['content.read', 'content.apply'])->plainToken;
    $response = $this->withToken($token)->postJson(route('internal-content-api.pages.slots.blocks.store', [$this->page, 'main', 'locale' => 'en']), ['type' => 'image', 'media_id' => $this->media->id, 'settings' => ['image_usage' => 'decorative'], 'translations' => ['subtitle' => 'Retained description']])->assertCreated();
    $block = Block::findOrFail($response->json('block.id'));
    $this->assertSame('decorative', $block->setting('image_usage'));
    $this->patchJson(route('internal-content-api.blocks.update', $block), ['locale' => 'tr', 'translations' => ['subtitle' => 'Korunan açıklama']])->assertOk();
    $this->assertSame('decorative', $block->fresh()->setting('image_usage'));
    $this->patchJson(route('internal-content-api.blocks.update', $block), ['settings' => ['image_usage' => 'content']])->assertOk();
    $this->assertSame('content', $block->fresh()->setting('image_usage'));
  }

  public static function imagePurposes(): array
  {
    return [['logo'], ['decorative']];
  }

  public function test_saved_decorative_preview_and_public_bypass_preserve_content(): void
  {
    $block = $this->createImage(['image_usage' => 'decorative']);
    $before = $block->decodedSettings();
    $preview = $this->postJson(route('admin.pages.editor.preview', $this->page), ['locale' => 'en', 'form_locale' => 'en', 'block_id' => $block->id, 'entries' => []])->assertOk();
    $this->assertStringContainsString('alt=""', $preview->json('html'));
    view()->share('errors', new ViewErrorBag);
    $request = Request::create('/', 'GET', ['format' => 'html', 'locale' => 'en']);
    $response = app(InternalPageRenderController::class)->show($request, $this->page);
    $this->assertSame(200, $response->getStatusCode());
    $dom = new DOMDocument;
    @$dom->loadHTML($response->getContent());
    $xpath = new DOMXPath($dom);
    $links = $xpath->query('//a[contains(@class, "wb-cms-skip-link")]');
    $this->assertSame(1, $links->length);
    $target = ltrim($links->item(0)->getAttribute('href'), '#');
    $this->assertNotSame('', $target);
    $this->assertSame(1, $xpath->query('//*[@id="'.$target.'" and @tabindex="-1"]')->length);
    $this->assertSame($before, $block->fresh()->decodedSettings());
  }

  private function payload(array $extra = []): array
  {
    return $extra + ['page_id' => $this->page->id, 'slot_type_id' => $this->slot->id, 'block_type_id' => $this->type->id, 'status' => 'draft', 'sort_order' => 0, 'asset_id' => $this->media->id, 'title' => 'Synthetic caption', 'subtitle' => 'Blue synthetic rectangle'];
  }

  private function createImage(array $extra = []): Block
  {
    $this->post(route('admin.blocks.store'), $this->payload($extra))->assertRedirect()->assertSessionHasNoErrors();

    return $this->page->blocks()->reorder()->latest('id')->firstOrFail()->fresh();
  }

  private function updateImage(Block $block, array $extra): void
  {
    $this->put(route('admin.blocks.update', $block), $this->payload($extra))->assertRedirect()->assertSessionHasNoErrors();
  }

  private function blockType(string $slug): BlockType
  {
    return BlockType::firstOrCreate(['slug' => $slug], ['name' => $slug, 'category' => 'content', 'source_type' => 'static', 'is_container' => $slug === 'card', 'status' => 'published']);
  }

  private function image(string $name): Media
  {
    $image = imagecreatetruecolor(1400, 600);
    imagefill($image, 0, 0, imagecolorallocate($image, 20, 120, 200));
    ob_start();
    imagepng($image);
    $bytes = ob_get_clean();
    imagedestroy($image);
    $path = 'media/'.$name.'.png';
    Storage::disk('public')->put($path, $bytes);

    return Media::create(['disk' => 'public', 'path' => $path, 'filename' => $name.'.png', 'extension' => 'png', 'mime_type' => 'image/png', 'kind' => 'image', 'visibility' => 'public', 'width' => 1400, 'height' => 600, 'size' => strlen($bytes)]);
  }
}
