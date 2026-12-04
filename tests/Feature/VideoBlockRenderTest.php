<?php

namespace WebBlocks\Cms\Tests\Feature;

use PHPUnit\Framework\Attributes\Test;
use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Models\Media;
use WebBlocks\Cms\Support\BlockTypes\BlockSettingsValidator;
use WebBlocks\Cms\Tests\TestCase;

/**
 * Regression: the video block's own documented contract (https://cms.webblocksui.com/docs/public-block-render-markup
 * and the block_contracts "video" entry) promises a native <video> for hosted media, safe
 * embeds for known providers, or an external link fallback for anything else. The renderer
 * used to compute $videoSource as $assetUrl ?: ($embedUrl ? null : $safeUrl), so any URL from
 * an unrecognized host absorbed into $videoSource and rendered a broken <video><source> tag
 * instead of ever reaching the "Open video" link fallback.
 */
class VideoBlockRenderTest extends TestCase
{
  protected function defineDatabaseMigrations(): void
  {
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
  }

  #[Test]
  public function an_unrecognized_provider_url_renders_the_link_fallback_not_a_broken_video_tag(): void
  {
    $html = $this->renderVideo(['url' => 'https://example.com/watch/some-clip']);

    $this->assertStringNotContainsString('<video', $html);
    $this->assertStringContainsString('<a href="https://example.com/watch/some-clip"', $html);
    $this->assertStringContainsString('Open video', $html);
  }

  #[Test]
  public function an_uploaded_media_asset_still_renders_a_native_video_tag(): void
  {
    $media = Media::query()->create([
      'disk' => 'public', 'path' => 'media/clip.mp4', 'filename' => 'clip.mp4',
      'mime_type' => 'video/mp4', 'kind' => Media::KIND_VIDEO, 'visibility' => 'public',
    ]);

    $html = $this->renderVideo(['media_id' => $media->id]);

    $this->assertStringContainsString('<video controls preload="metadata">', $html);
    $this->assertStringContainsString('media/clip.mp4', $html);
    $this->assertStringNotContainsString('Open video', $html);
    $this->assertStringNotContainsString('<track ', $html);
  }

  #[Test]
  public function a_youtube_url_renders_an_inert_consent_managed_embed(): void
  {
    $html = $this->renderVideo(['url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ']);

    $this->assertStringNotContainsString('<video', $html);
    $this->assertStringContainsString('<iframe', $html);
    $this->assertStringContainsString('data-src="https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ"', $html);
    $this->assertDoesNotMatchRegularExpression('/<iframe[^>]*\ssrc=/', $html);
  }

  #[Test]
  public function a_vimeo_url_still_renders_the_iframe_embed(): void
  {
    $html = $this->renderVideo(['url' => 'https://vimeo.com/76979871']);

    $this->assertStringNotContainsString('<video', $html);
    $this->assertStringContainsString('<iframe', $html);
    $this->assertStringContainsString('https://player.vimeo.com/video/76979871', $html);
  }

  #[Test]
  public function an_asset_wins_over_an_unrecognized_url_when_both_are_set(): void
  {
    $media = Media::query()->create([
      'disk' => 'public', 'path' => 'media/clip.mp4', 'filename' => 'clip.mp4',
      'mime_type' => 'video/mp4', 'kind' => Media::KIND_VIDEO, 'visibility' => 'public',
    ]);

    $html = $this->renderVideo(['media_id' => $media->id, 'url' => 'https://example.com/watch/some-clip']);

    $this->assertStringContainsString('media/clip.mp4', $html);
    $this->assertStringNotContainsString('example.com', $html);
  }

  #[Test]
  public function a_hosted_video_defaults_only_the_track_for_the_requested_language(): void
  {
    $media = Media::query()->create([
      'disk' => 'public', 'path' => 'media/clip.mp4', 'filename' => 'clip.mp4',
      'mime_type' => 'video/mp4', 'kind' => Media::KIND_VIDEO, 'visibility' => 'public',
    ]);
    $attributes = [
      'media_id' => $media->id,
      'settings' => ['caption_tracks' => [
        'en' => '/storage/media/documents/clip-en.vtt',
        'tr' => '/storage/media/documents/clip-tr.vtt',
        'de' => '/storage/media/documents/clip-de.vtt',
      ]],
    ];

    foreach (['en', 'tr', 'de'] as $locale) {
      $html = $this->renderVideo($attributes, $locale);
      $this->assertStringContainsString('media/clip.mp4', $html);
      $this->assertSame(1, substr_count($html, '<track '));
      $this->assertStringContainsString('<track kind="captions" src="/storage/media/documents/clip-'.$locale.'.vtt" srclang="'.$locale.'" default>', $html);
    }
    foreach (['fr', 'tr-tr', null] as $locale) {
      $this->assertStringNotContainsString('<track ', $this->renderVideo($attributes, $locale));
    }
  }

  #[Test]
  public function provider_embeds_and_external_links_do_not_receive_hosted_video_captions(): void
  {
    foreach (['https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'https://vimeo.com/76979871', 'https://example.com/watch/some-clip'] as $url) {
      $html = $this->renderVideo([
        'url' => $url,
        'settings' => ['caption_tracks' => ['tr' => '/storage/media/documents/clip-tr.vtt']],
      ], 'tr');

      $this->assertStringNotContainsString('<track ', $html);
    }
  }

  #[Test]
  public function an_unsafe_caption_path_is_not_rendered_even_for_the_requested_language(): void
  {
    $media = Media::query()->create([
      'disk' => 'public', 'path' => 'media/clip.mp4', 'filename' => 'clip.mp4',
      'mime_type' => 'video/mp4', 'kind' => Media::KIND_VIDEO, 'visibility' => 'public',
    ]);

    $html = $this->renderVideo([
      'media_id' => $media->id,
      'settings' => ['caption_tracks' => ['tr' => '//example.com/clip.vtt']],
    ], 'tr');

    $this->assertStringContainsString('<video controls preload="metadata">', $html);
    $this->assertStringNotContainsString('<track ', $html);
  }

  #[Test]
  public function caption_tracks_must_use_locale_codes_and_same_origin_paths(): void
  {
    $schema = app(BlockSettingsValidator::class);
    foreach ([['en' => '//example.com/clip.vtt'], ['_' => '/storage/media/documents/clip.vtt']] as $tracks) {
      $errors = [];
      $schema->normalize('video', ['caption_tracks' => $tracks], 'settings', $errors, 'patch');
      $this->assertSame('settings.caption_tracks', $errors[0]['path']);
    }
  }

  private function renderVideo(array $attributes, ?string $locale = null): string
  {
    $block = Block::query()->make($attributes + [
      'type' => 'video', 'source_type' => 'static', 'slot' => 'main',
      'sort_order' => 0, 'status' => 'published',
    ]);
    $block->setAttribute('requested_locale_code', $locale);

    $html = view('webblocks-cms::pages.partials.blocks.video', [
      'block' => $block,
    ])->render();

    $this->assertDoesNotMatchRegularExpression('/<video\\b[^>]*\\bautoplay\\b/i', $html);

    return $html;
  }
}
