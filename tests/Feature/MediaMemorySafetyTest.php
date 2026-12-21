<?php

namespace WebBlocks\Cms\Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use WebBlocks\Cms\Models\Media;
use WebBlocks\Cms\Support\Media\MediaTransformService;
use WebBlocks\Cms\Tests\TestCase;

class MediaMemorySafetyTest extends TestCase
{
  private function image(): Media
  {
    if (! function_exists('imagecreatetruecolor')) {
      $this->markTestSkipped('GD is optional.');
    }
    Storage::fake('public');
    $image = imagecreatetruecolor(400, 200);
    $file = tmpfile();
    imagepng($image, stream_get_meta_data($file)['uri']);
    imagedestroy($image);
    Storage::disk('public')->put('media/test.png', $file);
    fclose($file);
    $media = new Media(['disk' => 'public', 'path' => 'media/test.png', 'extension' => 'png', 'mime_type' => 'image/png', 'kind' => 'image', 'visibility' => 'public', 'width' => 400, 'height' => 200]);
    $media->id = 123;

    return $media;
  }

  public function test_budget_rejection_keeps_original_and_a_cached_derivative_stays_usable(): void
  {
    $media = $this->image();
    $original = Storage::disk('public')->get($media->path);
    $service = app(MediaTransformService::class);
    config(['media_transforms.limits.memory_bytes' => 1]);
    $this->assertSame($media->url(), $service->result($media, 'thumbnail')->url);
    $this->assertSame([$media->path], Storage::disk('public')->allFiles());
    config(['media_transforms.limits.memory_bytes' => 268435456]);
    $result = $service->result($media, 'thumbnail');
    $this->assertSame('generated', $result->status);
    config(['media_transforms.limits.memory_bytes' => 1]);
    $this->assertSame($result->url, $service->result($media, 'thumbnail')->url);
    $this->assertSame('reused', $service->result($media, 'thumbnail')->status);
    $this->assertSame($original, Storage::disk('public')->get($media->path));
  }

  public function test_busy_source_falls_back_without_releasing_another_owners_lock(): void
  {
    $media = $this->image();
    $key = 'wbcms:media-transform:'.hash('sha256', $media->disk.'|'.$media->path);
    $lock = Cache::lock($key, 180);
    $this->assertTrue($lock->get());
    $service = app(MediaTransformService::class);
    try {
      $this->assertSame('fallback', $service->result($media, 'thumbnail')->status);
      $this->assertFalse(Cache::lock($key, 180)->get());
      $this->assertSame([$media->path], Storage::disk('public')->allFiles());
    } finally {
      $lock->release();
    }
    $this->assertSame('generated', $service->result($media, 'thumbnail')->status);
  }

  public function test_actual_source_dimensions_and_size_are_checked_before_decoding(): void
  {
    $media = $this->image();
    $service = app(MediaTransformService::class);
    config(['media_transforms.limits.source_pixels' => 10]);
    $media->width = 1;
    $media->height = 1;
    $this->assertSame('fallback', $service->result($media, 'thumbnail')->status);
    config(['media_transforms.limits.source_pixels' => 64000000, 'media_transforms.limits.source_bytes' => 1]);
    $media->size = 1;
    $this->assertSame('fallback', $service->result($media, 'thumbnail')->status);
    $this->assertSame([$media->path], Storage::disk('public')->allFiles());
    config(['media_transforms.limits.source_bytes' => 52428800]);
    $media->width = 400;
    $media->height = 200;
    $this->assertSame('generated', $service->result($media, 'thumbnail')->status);
  }
}
