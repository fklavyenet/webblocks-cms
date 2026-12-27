<?php

namespace WebBlocks\Cms\Tests\Feature;

use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\File;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use WebBlocks\Cms\Http\Middleware\EnsureInstalled;
use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Models\BlockMedia;
use WebBlocks\Cms\Models\ContactMessage;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Media;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\PageSlot;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Models\SlotType;
use WebBlocks\Cms\Support\Blocks\BlockTranslationResolver;
use WebBlocks\Cms\Support\Contact\ContactFormCheck;
use WebBlocks\Cms\Support\Translations\CmsTranslator;
use WebBlocks\Cms\Tests\TestCase;

class AccessibilityAuthoringTest extends TestCase
{
  protected function defineDatabaseMigrations(): void
  {
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
  }

  public function test_gallery_controls_and_contact_errors_have_names_targets_and_isolation(): void
  {
    $locale = Locale::firstOrCreate(['code' => 'en'], ['name' => 'English', 'is_default' => true, 'is_enabled' => true]);
    $site = Site::create(['name' => 'Synthetic studio', 'handle' => 'accessibility-fixture', 'is_primary' => true]);
    $site->locales()->sync([$locale->id => ['is_enabled' => true]]);
    $page = Page::create(['site_id' => $site->id, 'slug' => 'accessibility', 'title' => 'Accessibility', 'status' => 'draft']);
    $gallery = Block::create(['page_id' => $page->id, 'type' => 'gallery', 'status' => 'draft']);
    $assets = collect();
    foreach (['Blue rectangle', 'Red rectangle', 'Green rectangle'] as $index => $title) {
      $media = Media::create(['disk' => 'public', 'path' => 'synthetic-'.($index + 1).'.svg', 'filename' => 'synthetic-'.($index + 1).'.svg', 'mime_type' => 'image/svg+xml', 'size' => 100, 'width' => 400, 'height' => 200, 'title' => $title]);
      BlockMedia::create(['block_id' => $gallery->id, 'media_id' => $media->id, 'role' => 'gallery_item', 'position' => $index]);
      $assets->push($media);
    }
    $galleryHtml = '';
    foreach ([null, 'blocks[9]'] as $prefix) {
      $galleryHtml .= '<form>'.view('webblocks-cms::admin.blocks.types.partials.gallery-items-editor', ['block' => $gallery->fresh(), 'selectedGalleryAssets' => $assets, 'inputPrefix' => $prefix])->render().'</form>';
    }
    $form = Block::create(['page_id' => $page->id, 'type' => 'contact_form', 'status' => 'draft', 'settings' => ['consent_required' => true]]);
    $form->contactFormTranslations()->create(['locale_id' => $locale->id, 'title' => 'Contact', 'consent_label' => 'I agree.']);
    $resolved = app(BlockTranslationResolver::class)->resolve($form, 'en');
    request()->setLaravelSession(session()->driver());
    session()->flashInput(['block_id' => $form->id, 'email' => 'invalid']);
    $errors = (new ViewErrorBag)->put('default', new MessageBag(['email' => ['Enter a valid email address.'], 'message' => ['Enter your message.'], 'consent' => ['Accept the consent notice.']]));
    $contactHtml = view('webblocks-cms::pages.partials.blocks.contact_form', ['block' => $resolved, 'page' => $page, 'errors' => $errors])->render();
    $dom = new DOMDocument;
    @$dom->loadHTML($contactHtml);
    $xpath = new DOMXPath($dom);
    foreach (['email', 'message', 'consent'] as $field) {
      $control = $xpath->query('//*[@name="'.$field.'"]')->item(0);
      $this->assertSame('true', $control->getAttribute('aria-invalid'));
      $this->assertSame(1, $xpath->query('//*[@id="'.$control->getAttribute('aria-describedby').'"]')->length);
      $this->assertSame(1, $xpath->query('//a[@href="#'.$control->getAttribute('id').'"]')->length);
    }
    $this->assertSame(1, $xpath->query('//*[@data-wb-contact-error-summary and @tabindex="-1"]')->length);
    session()->flashInput(['block_id' => $form->id + 1]);
    $other = view('webblocks-cms::pages.partials.blocks.contact_form', ['block' => $resolved, 'page' => $page, 'errors' => $errors])->render();
    $this->assertStringNotContainsString('aria-invalid', $other);
    $this->assertStringNotContainsString('data-wb-contact-error-summary', $other);
    $dom = new DOMDocument;
    @$dom->loadHTML($galleryHtml);
    $xpath = new DOMXPath($dom);
    $this->assertSame(12, $xpath->query('//tr[@data-wb-gallery-item-row and not(ancestor::template)]//button[@data-wb-gallery-item-move]')->length);
    foreach ($xpath->query('//button[@data-wb-gallery-item-move]') as $button) {
      $this->assertNotSame('', $button->getAttribute('aria-label'));
    }
    $slider = Block::create(['page_id' => $page->id, 'type' => 'slider', 'status' => 'draft']);
    foreach (['en', 'tr', 'de', 'es', 'fr', 'it'] as $code) {
      $slider->setAttribute('resolved_locale_code', $code);
      $sliderHtml = view('webblocks-cms::pages.partials.blocks.slider', ['block' => $slider])->render();
      $dom = new DOMDocument;
      @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$sliderHtml);
      $label = (new DOMXPath($dom))->query('//*[@data-wb-slider]')->item(0)->getAttribute('data-wb-slider-label');
      $this->assertSame(app(CmsTranslator::class)->get('accessibility.slide_label', $code), $label);
      $this->assertStringContainsString('{index}', $label);
      $this->assertStringContainsString('{count}', $label);
    }
    $comparison = Block::create(['page_id' => $page->id, 'type' => 'contact_form', 'status' => 'draft']);
    $comparisonHtml = view('webblocks-cms::pages.partials.blocks.contact_form', ['block' => app(BlockTranslationResolver::class)->resolve($comparison, 'en'), 'page' => $page, 'errors' => $errors])->render();
    $searchHtml = view('webblocks-cms::search.partials.modal', ['publicLocaleCode' => 'en'])->render();
    $searchDom = new DOMDocument;
    @$searchDom->loadHTML($searchHtml);
    $searchXpath = new DOMXPath($searchDom);
    $this->assertSame(1, $searchXpath->query('//*[@data-wb-dismiss="modal"]')->length);
    $this->assertSame(0, $searchXpath->query('//*[@id="wb-public-search-modal" and @hidden]')->length);
    $this->assertStringNotContainsString('wb-overlay-layer', $searchHtml);
    if ($fixture = getenv('WEBBLOCKS_ACCESSIBILITY_FIXTURE')) {
      $html = '<!doctype html><html lang="en"><body><a class="wb-cms-skip-link wb-btn wb-btn-primary" href="#fixture-main" data-fixture-bypass>Skip to main content</a><main id="fixture-main" tabindex="-1" class="wb-container wb-py-6"><h1>Synthetic CMS accessibility</h1><p id="accessibility-test-status" role="status">Running…</p>'.$contactHtml.$comparisonHtml.$galleryHtml.'<button id="fixture-search-open" data-wb-public-search-open>Open search</button><button id="fixture-search-second" data-wb-public-search-open>Second search opener</button><form data-wb-public-search-inline><label>Inline query<input name="q"></label><button id="fixture-inline-submit" type="submit">Find</button></form></main><div id="wb-overlay-root" class="wb-overlay-root">'.$searchHtml.'</div></body></html>';
      $html = preg_replace('~<input[^>]*name="_token"[^>]*>~', '', $html);
      file_put_contents($fixture, $html);
    }
  }

  public function test_real_validation_redirect_marks_only_the_submitted_forms_summary(): void
  {
    $publicPath = sys_get_temp_dir().'/cms-contact-focus-'.bin2hex(random_bytes(8));
    $this->app->usePublicPath($publicPath);
    File::ensureDirectoryExists(public_path('cms/js/public'));
    File::copy(dirname(__DIR__, 2).'/public/cms/js/public/contact-form.js', public_path('cms/js/public/contact-form.js'));
    $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($publicPath));
    $this->withoutMiddleware(EnsureInstalled::class);
    config(['cms.multisite.unknown_host_fallback' => true]);
    $locale = Locale::firstOrCreate(['code' => 'en'], ['name' => 'English', 'is_default' => true, 'is_enabled' => true]);
    $site = Site::create(['name' => 'Synthetic focus site', 'handle' => 'focus-site', 'is_primary' => true]);
    $site->locales()->sync([$locale->id => ['is_enabled' => true]]);
    $page = Page::create(['site_id' => $site->id, 'slug' => 'focus', 'status' => 'published']);
    $page->translations()->create(['locale_id' => $locale->id, 'name' => 'Focus', 'slug' => 'focus', 'path' => '/focus']);
    $main = SlotType::firstOrCreate(['slug' => 'main'], ['name' => 'Main', 'status' => 'published']);
    PageSlot::create(['page_id' => $page->id, 'slot_type_id' => $main->id]);
    $forms = collect([0, 1])->map(fn () => Block::create(['page_id' => $page->id, 'slot_type_id' => $main->id, 'type' => 'contact_form', 'status' => 'published']));
    $form = $forms->first();
    $this->get('/focus')->assertOk()->assertDontSee('data-wb-contact-error-summary', false);
    $this->post('/contact-messages', [
      'block_id' => $form->id, 'page_id' => $page->id, 'source_url' => '/focus#old-location',
      'name' => '   ', 'email' => 'synthetic@example.test', 'message' => '   ',
      '_form_stamp' => app(ContactFormCheck::class)->issueStamp($form),
    ])->assertRedirect('/focus#contact-form-'.$form->id)->assertSessionHasErrors(['name', 'message']);
    $html = $this->get('/focus')->assertOk()->assertSee('cms/js/public/contact-form.js', false)->getContent();
    $dom = new DOMDocument;
    @$dom->loadHTML($html);
    $xpath = new DOMXPath($dom);
    $summaries = $xpath->query('//*[@data-wb-contact-error-summary]');
    $this->assertCount(1, $summaries);
    $this->assertSame('contact-errors-'.$form->id, $summaries->item(0)->getAttribute('id'));
    $this->assertSame('0', (string) $xpath->query('//*[@id="contact-form-'.$forms->last()->id.'"]//*[@aria-invalid]')->length);
    $this->assertSame(0, ContactMessage::count());
    $this->get('/focus')->assertOk()->assertDontSee('data-wb-contact-error-summary', false);
  }
}
