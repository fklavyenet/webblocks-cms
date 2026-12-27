<?php

namespace WebBlocks\Cms\Tests\Feature;

use DOMDocument;
use DOMXPath;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Models\BlockMedia;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Media;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Support\Blocks\BlockTranslationResolver;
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
    $this->assertSame(1, $xpath->query('//*[@autofocus and @tabindex="-1"]')->length);
    session()->flashInput(['block_id' => $form->id + 1]);
    $other = view('webblocks-cms::pages.partials.blocks.contact_form', ['block' => $resolved, 'page' => $page, 'errors' => $errors])->render();
    $this->assertStringNotContainsString('aria-invalid', $other);
    $this->assertStringNotContainsString('autofocus', $other);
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
    if ($fixture = getenv('WEBBLOCKS_ACCESSIBILITY_FIXTURE')) {
      $html = '<!doctype html><html lang="en"><body><a class="wb-cms-skip-link wb-btn wb-btn-primary" href="#fixture-main" data-fixture-bypass>Skip to main content</a><main id="fixture-main" tabindex="-1" class="wb-container wb-py-6"><h1>Synthetic CMS accessibility</h1><p id="accessibility-test-status" role="status">Running…</p>'.$contactHtml.$galleryHtml.'</main></body></html>';
      $html = preg_replace('~<input[^>]*name="_token"[^>]*>~', '', $html);
      file_put_contents($fixture, $html);
    }
  }
}
