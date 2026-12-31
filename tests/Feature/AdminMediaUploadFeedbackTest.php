<?php

namespace WebBlocks\Cms\Tests\Feature;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use WebBlocks\Cms\Models\Media;
use WebBlocks\Cms\Tests\Support\MaintenanceTestUser;
use WebBlocks\Cms\Tests\TestCase;

class AdminMediaUploadFeedbackTest extends TestCase
{
  protected function defineDatabaseMigrations(): void
  {
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
  }

  protected function defineEnvironment($app): void
  {
    parent::defineEnvironment($app);
    $app['config']->set('webblocks-cms.routes.admin', true);
  }

  public function test_picker_receipt_confirms_a_stored_upload_and_native_form_still_redirects(): void
  {
    if (! class_exists(User::class)) {
      class_alias(MaintenanceTestUser::class, User::class);
    }
    $this->actingAs($this->cmsActor(new User(['role' => 'super_admin'])));
    $disk = Storage::fake('public');
    $url = route('admin.media.store');

    $this->post($url, [], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('file');
    $this->assertSame(0, Media::query()->count());

    $this->post($url, ['file' => UploadedFile::fake()->image('picker.png')], ['Accept' => 'application/json'])
      ->assertCreated()->assertJsonPath('uploaded', true)->assertJsonPath('media.original_name', 'picker.png')->assertJsonStructure(['media' => ['id', 'width', 'height', 'size', 'meta_label', 'url']]);
    $disk->assertExists(Media::query()->where('original_name', 'picker.png')->sole()->path);

    $this->post($url, ['file' => UploadedFile::fake()->image('library.png')])
      ->assertRedirectToRoute('admin.media.index')->assertSessionHas('status');
    $disk->assertExists(Media::query()->where('original_name', 'library.png')->sole()->path);

    $this->post($url, ['file' => UploadedFile::fake()->image('modal.png'), '_media_modal' => 'upload-asset'], ['Accept' => 'application/json'])
      ->assertCreated()->assertJsonPath('uploaded', true)->assertSessionHas('status', __('webblocks-cms::admin-feedback.media.uploaded'));
    $this->get(route('admin.media.index', ['modal' => 'upload-asset']))->assertOk()
      ->assertSee('data-wb-media-upload')->assertSee('error-413.webp')->assertSee('data-wb-upload-size-error');
  }

  public function test_webvtt_is_stored_as_a_public_document(): void
  {
    $this->actingAs($this->cmsActor(new MaintenanceTestUser(['role' => 'super_admin'])));
    $disk = Storage::fake('public');
    $file = UploadedFile::fake()->createWithContent('lesson.en.vtt', "WEBVTT\n\n00:00:00.000 --> 00:00:02.000\nHello.\n")
      ->mimeType('text/vtt');

    $this->post(route('admin.media.store'), ['file' => $file], ['Accept' => 'application/json'])->assertCreated();

    $media = Media::query()->where('original_name', 'lesson.en.vtt')->sole();
    $this->assertSame(Media::KIND_DOCUMENT, $media->kind);
    $this->assertSame('text/vtt', $media->mime_type);
    $this->assertStringStartsWith('media/documents/', $media->path);
    $this->assertStringEndsWith('.vtt', $media->path);
    $disk->assertExists($media->path);
  }

  public function test_file_details_copy_result_is_inside_the_active_modal(): void
  {
    if (! class_exists(User::class)) {
      class_alias(MaintenanceTestUser::class, User::class);
    }
    $this->actingAs($this->cmsActor(new User(['role' => 'super_admin'])));
    Storage::fake('public');
    $this->post(route('admin.media.store'), ['file' => UploadedFile::fake()->image('synthetic.png')], ['Accept' => 'application/json'])->assertCreated();
    $media = Media::query()->sole();
    $html = $this->get(route('admin.media.edit', ['media' => $media, 'modal' => 'file-details']))->assertOk()->getContent();
    $document = new \DOMDocument;
    @$document->loadHTML('<?xml encoding="UTF-8">'.$html);
    $xpath = new \DOMXPath($document);
    $modal = '//*[@id="media-file-details-modal-'.$media->id.'"]';

    $this->assertSame(1, $xpath->query($modal.'//*[@id="media-public-url-copy-status"][@role="status"]')->length);
    $this->assertSame(1, $xpath->query($modal.'//*[@data-wb-copy][@data-wb-target="#media-public-url"][@data-wb-copy-status="#media-public-url-copy-status"]')->length);
    $this->assertSame(1, $xpath->query($modal.'//*[@id="media-public-url"]')->length);
    $this->assertStringNotContainsString('cms/js/admin/media-copy.js', $html);
  }
}
