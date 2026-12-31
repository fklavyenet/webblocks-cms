<?php

namespace WebBlocks\Cms\Tests\Feature;

use App\Models\User;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use WebBlocks\Cms\Models\Media;
use WebBlocks\Cms\Support\InternalContentApi\MediaContractRegistry;
use WebBlocks\Cms\Support\Media\MediaUploadLimits;
use WebBlocks\Cms\Support\Media\MediaUploadRules;
use WebBlocks\Cms\Support\System\SystemSettings;
use WebBlocks\Cms\Tests\Support\MaintenanceTestUser;
use WebBlocks\Cms\Tests\TestCase;

class MediaUploadLimitsTest extends TestCase
{
  private const CUSTOM = ['image' => 1, 'document' => 12, 'audio' => 24, 'video' => 64];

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
    if (! class_exists(User::class)) {
      class_alias(MaintenanceTestUser::class, User::class);
    }
    $this->actingAs($this->cmsActor(new User(['role' => 'super_admin'])));
    Storage::fake('public');
  }

  public function test_defaults_use_detected_type_and_accept_the_exact_byte_limit(): void
  {
    foreach ([
      ['image/jpeg', 'movie.mp4', 8],
      ['application/pdf', 'paper.pdf', 16],
      ['application/zip', 'archive.zip', 16],
      ['text/plain', 'readme.txt', 16],
      ['audio/mpeg', 'song.mp3', 32],
      ['audio/ogg', 'song.ogg', 32],
      ['audio/x-wav', 'song.wav', 32],
      ['video/mp4', 'movie.mp4', 32],
    ] as [$mime, $name, $limit]) {
      $file = UploadedFile::fake()->create($name, $limit * 1024, $mime);
      $rules = ['file' => MediaUploadRules::file()];
      $this->assertTrue(Validator::make(['file' => $file], $rules)->passes(), $mime);
      $file->sizeToReport++;
      $errors = Validator::make(['file' => $file], $rules)->errors();
      $this->assertStringContainsString($limit.' MiB', $errors->first('file'), $mime);
    }

    $this->postJson(route('admin.media.store'), ['file' => UploadedFile::fake()->create('unknown.mp3', 1, 'application/octet-stream')])
      ->assertUnprocessable()->assertJsonValidationErrors('file');
    $this->postJson(route('admin.media.store'), ['file' => UploadedFile::fake()->create('track.pdf', 32 * 1024, 'audio/mpeg')])
      ->assertCreated();
    $audio = Media::query()->sole();
    $this->assertSame(Media::KIND_OTHER, $audio->kind);
    $this->assertStringEndsWith('.mp3', $audio->path);
  }

  public function test_panel_saves_independent_limits_and_the_library_and_api_use_them_immediately(): void
  {
    $edit = route('admin.system.settings.edit', ['tab' => 'media']);
    $this->get($edit)->assertOk()->assertSee('id="media-limit-image"', false)->assertSee('value="8"', false);
    $this->put(route('admin.system.settings.update'), ['section' => 'media', 'project_name' => 'Ignored'] + self::CUSTOM)
      ->assertRedirect($edit)->assertSessionHasNoErrors();
    $this->assertDatabaseMissing('wbcms_system_settings', ['key' => SystemSettings::PROJECT_NAME, 'value' => 'Ignored']);
    foreach (MediaUploadLimits::KEYS as $type => $key) {
      $this->assertDatabaseHas('wbcms_system_settings', ['key' => $key, 'value' => (string) self::CUSTOM[$type]]);
    }
    $this->assertSame(self::CUSTOM, app(MediaContractRegistry::class)->section()['upload_limits_mib']);
    $this->get(route('admin.media.index', ['modal' => 'upload-asset']))->assertOk()
      ->assertSeeInOrder(['≤ 1 MiB', '≤ 12 MiB', '≤ 24 MiB', '≤ 64 MiB']);
    foreach ([['image/png', 'image.png', 1], ['application/pdf', 'file.pdf', 12], ['audio/mpeg', 'audio.mp3', 24]] as [$mime, $name, $limit]) {
      $this->postJson(route('admin.media.store'), ['file' => UploadedFile::fake()->create($name, $limit * 1024 + 1, $mime)])
        ->assertUnprocessable()->assertJsonValidationErrors('file')->assertSee($limit.' MiB');
    }
    $this->assertDatabaseEmpty('wbcms_media');
    $this->assertSame([], Storage::disk('public')->allFiles());
    $this->postJson(route('admin.media.store'), ['file' => UploadedFile::fake()->create('movie.mp4', 64 * 1024, 'video/mp4')])
      ->assertCreated();
  }

  public function test_both_picker_layouts_show_the_relevant_configured_limit(): void
  {
    app(SystemSettings::class)->save([MediaUploadLimits::KEYS['audio'] => 11]);
    foreach (['inline', 'overlay'] as $mode) {
      $html = Blade::render(<<<'BLADE'
@include('webblocks-cms::admin.media.asset-picker-panel', ['name' => 'track', 'panelMode' => $layout, 'accept' => 'audio', 'showUpload' => true])
@stack('overlays')
BLADE, ['layout' => $mode]);
      $this->assertStringContainsString('aria-describedby="track_limits"', $html);
      $this->assertStringContainsString('Audio ≤ 11 MiB', $html);
      $this->assertStringNotContainsString('≤ 8 MiB', $html);
    }
  }

  public function test_invalid_or_unauthorized_settings_never_partially_apply(): void
  {
    $url = route('admin.system.settings.update');
    $edit = route('admin.system.settings.edit', ['tab' => 'media']);
    $this->from($edit)->put($url, ['section' => 'media', 'image' => 0, 'document' => 65, 'audio' => 1.5])
      ->assertRedirect($edit)->assertSessionHasErrors(['image', 'document', 'audio', 'video']);
    $this->get($edit)->assertOk()->assertSee('is-active" id="system-settings-media-panel"', false)->assertSee('aria-invalid="true"', false);
    $this->putJson($url, ['section' => 'media', 'audio' => [3]] + self::CUSTOM)->assertUnprocessable()->assertJsonValidationErrors('audio');
    $this->actingAs($this->cmsActor(new User(['role' => 'editor'])))
      ->putJson($url, ['section' => 'media'] + self::CUSTOM)->assertForbidden();
    $this->assertSame(MediaUploadLimits::DEFAULTS, app(MediaUploadLimits::class)->values());
  }

  public function test_php_upload_size_failure_reports_the_server_limit_separately(): void
  {
    $file = new UploadedFile('', 'large.mp4', 'video/mp4', UPLOAD_ERR_INI_SIZE, true);
    $this->postJson(route('admin.media.store'), ['file' => $file])
      ->assertUnprocessable()->assertJsonPath('errors.file.0', __('webblocks-cms::modal-submit.upload_too_large'));
    $this->assertDatabaseEmpty('wbcms_media');
  }

  public function test_library_and_picker_receive_size_errors_even_when_the_host_redirects_web_validation(): void
  {
    app(ExceptionHandler::class)->shouldRenderJsonWhen(fn ($request) => $request->is('api/*'));
    app(SystemSettings::class)->save([MediaUploadLimits::KEYS['image'] => 3, SystemSettings::ADMIN_LOCALE => 'tr']);
    $form = route('admin.media.index', ['modal' => 'upload-asset']);
    $url = route('admin.media.store');
    $message = trans('webblocks-cms::admin.media_index.too_large', ['limit' => 3], 'tr');
    $file = UploadedFile::fake()->create('oversize.png', 3072, 'image/png');
    $file->sizeToReport++;

    foreach ([['_media_modal' => 'upload-asset'], ['picker_kind' => 'image']] as $fields) {
      $this->from($form)->post($url, ['file' => $file, 'title' => 'Keep me'] + $fields, ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertHeaderMissing('Location')
        ->assertJsonPath('errors.file.0', $message)
        ->assertSessionMissing('errors')->assertSessionMissing('_old_input');
    }

    $this->assertDatabaseEmpty('wbcms_media');
    $this->assertSame([], Storage::disk('public')->allFiles());
    $this->from($form)->post($url, ['file' => $file, '_media_modal' => 'upload-asset', 'title' => 'Keep me'])
      ->assertRedirect($form)->assertSessionHasErrors(['file' => $message])->assertSessionHasInput('title', 'Keep me');
  }

  public function test_remote_import_allows_a_valid_file_and_keeps_a_lower_transport_limit(): void
  {
    $png = UploadedFile::fake()->image('photo.png')->get();
    Http::fake(['*' => Http::sequence()
      ->push($png, 200, ['Content-Type' => 'image/png'])
      ->push(str_pad($png, 1025, "\0"), 200, ['Content-Type' => 'image/png'])]);
    config(['webblocks-cms.media.remote_fetch.max_kilobytes' => 1]);
    $url = route('admin.media.fetch');
    $payload = ['source_url' => 'https://93.184.216.34/photo.png'];
    $this->post($url, $payload)->assertSessionHasNoErrors();
    $this->post($url, $payload)->assertSessionHasErrors('source_url');
    $this->assertSame('image/png', Media::query()->sole()->mime_type);
    $this->assertCount(1, Storage::disk('public')->allFiles());
  }

  public function test_remote_import_checks_downloaded_bytes_even_with_a_misleading_content_type(): void
  {
    app(SystemSettings::class)->save([MediaUploadLimits::KEYS['image'] => 1]);
    $png = UploadedFile::fake()->image('photo.png')->get();
    Http::fake(['*' => Http::response(str_pad($png, 1048577, "\0"), 200, ['Content-Type' => 'video/mp4'])]);
    $this->post(route('admin.media.fetch'), ['source_url' => 'https://93.184.216.34/clip.mp4'])
      ->assertSessionHasErrors(['source_url' => __('webblocks-cms::admin.media_index.too_large', ['limit' => 1])]);
    $this->assertDatabaseEmpty('wbcms_media');
    $this->assertSame([], Storage::disk('public')->allFiles());
  }
}
