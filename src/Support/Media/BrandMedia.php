<?php

namespace WebBlocks\Cms\Support\Media;

use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Models\Media;
use WebBlocks\Cms\Support\Blocks\DarkLogo;
use WebBlocks\Cms\Support\Users\AdminAuthorization;

/** Derived files only: original media records and editorial bindings never change. */
final class BrandMedia
{
  public const PURPOSES = ['logo', 'logo-large', 'favicon'];

  public function __construct(private readonly MediaTransformService $transforms) {}

  public function prepare(Media $media, string $purpose): array
  {
    if (! in_array($purpose, self::PURPOSES, true) || ! $media->isImage() || $media->visibility !== 'public' || ! $media->url()) {
      $this->fail();
    }
    $disk = Storage::disk($media->disk);
    if (! $disk->exists($media->path)) {
      $this->fail();
    }
    // Existing public vectors stay vectors; this does not enable SVG uploading.
    if (strtolower((string) $media->extension) === 'svg') {
      return ['purpose' => $purpose, 'original' => $this->original($media), 'outputs' => [
        ['name' => 'original', 'url' => $media->url(), 'width' => $media->width, 'height' => $media->height, 'size' => $media->size, 'type' => 'image/svg+xml'],
      ], 'vector' => true, 'small' => false];
    }
    if (! in_array(strtolower((string) $media->extension), ['png', 'jpg', 'jpeg', 'webp'], true)
      || (int) $media->width < 1 || (int) $media->height < 1
      || (int) $media->width * (int) $media->height > 16000000) {
      $this->fail();
    }
    $variants = $purpose === 'favicon'
      ? ['favicon-16', 'favicon-32', 'favicon-48', 'apple-touch-icon']
      : [$purpose];
    if ($purpose !== 'favicon' && function_exists('imagewebp')) {
      $variants[] = $purpose.'-webp';
    }
    $needsGeneration = false;
    foreach ($variants as $variant) {
      $definition = config('media_transforms.variants.'.$variant);
      if (! is_array($definition)) {
      $this->fail();
      }
      $needsGeneration = $needsGeneration || ! $disk->exists($this->path($media, $variant, $definition));
    }
    if ($needsGeneration) {
      $info = MediaImageSource::dimensions($media);
      if (! $info || $info[0] * $info[1] > 16000000) {
      $this->fail();
      }
    }
    $outputs = [];
    foreach ($variants as $variant) {
      $result = $this->transforms->result($media, $variant);
      // A small original already fitting a contain box is a valid result.
      $definition = config('media_transforms.variants.'.$variant, []);
      $fitsOriginal = ! isset($definition['format']) && ($definition['fit'] ?? '') === 'contain'
        && $media->width <= $definition['width'] && $media->height <= $definition['height'];
      if (! $result->url || (! $result->generated && ! $fitsOriginal)) {
        $this->fail();
      }
      $path = $result->generated
        ? $this->path($media, $variant, $definition)
        : $media->path;
      $outputs[] = ['name' => $variant, 'url' => $result->url, 'width' => $result->width, 'height' => $result->height,
        'size' => $disk->size($path), 'type' => match ($definition['format'] ?? $media->extension) {
          'png' => 'image/png', 'webp' => 'image/webp', default => 'image/jpeg',
        }];
    }

    return ['purpose' => $purpose, 'original' => $this->original($media), 'outputs' => $outputs, 'vector' => false,
      'small' => $purpose === 'favicon' ? min((int) $media->width, (int) $media->height) < 180 : (int) $media->height < ($purpose === 'logo' ? 64 : 266)];
  }

  public function icons(?Media $media): array
  {
    if (! $media) {
      return [];
    }
    try {
      return $this->prepare($media, 'favicon')['outputs'];
    } catch (\Throwable) {
      // Existing public pages retain their historical fallback on legacy hosts.
      return [];
    }
  }

  public static function selectionRules(?User $actor): array
  {
    return ['sometimes', 'bail', 'nullable', 'integer', static function ($attribute, $value, $fail) use ($actor): void {
      $query = Media::query()->where('kind', Media::KIND_IMAGE)->where('visibility', 'public');
      if ($actor) {
        $query = app(AdminAuthorization::class)->scopeMediaForUser($query, $actor);
      }
      if (! $query->whereKey($value)->exists()) {
        $fail(__('webblocks-cms::brand-media.failed'));
      }
    }];
  }

  public function validateSelection(?Media $media, string $purpose, string $field): void
  {
    if (! $media) {
      return;
    }
    try {
      $this->prepare($media, $purpose);
    } catch (\Throwable) {
      throw ValidationException::withMessages([$field => __('webblocks-cms::brand-media.failed')]);
    }
  }

  public function validateBlock(Block $block, ?Block $before): void
  {
    $purpose = match ($block->typeSlug()) {
      'navbar-brand', 'sidebar-brand' => 'logo',
      'image' => $block->setting('image_usage', 'content') === 'logo' ? 'logo-large' : null,
      default => null,
    };
    if ($purpose && $block->media_id && (! $before || (int) $before->media_id !== (int) $block->media_id
      || $before->setting('image_usage', 'content') !== $block->setting('image_usage', 'content'))) {
      $this->validateSelection(Media::find($block->media_id), $purpose, 'asset_id');
    }
    if ($block->exists && DarkLogo::supports($block->typeSlug())) {
      $darkLogo = $block->fresh()->darkLogoMedia();
      if ($darkLogo && $before?->darkLogoMedia()?->id !== $darkLogo->id) {
        $this->validateSelection($darkLogo, 'logo', 'dark_logo_media_id');
      }
    }
    if ($purpose && $block->exists && $block->supportsMobileMedia()) {
      $mobile = $block->fresh()->mobileMedia();
      if ($mobile && (! $before || $before->mobileMedia()?->id !== $mobile->id || $before->setting('image_usage', 'content') !== $block->setting('image_usage', 'content'))) {
        $this->validateSelection($mobile, $purpose, 'mobile_media_id');
      }
    }
  }

  private function path(Media $media, string $variant, array $definition): string
  {
    return 'media/transforms/'.$media->id.'/'.substr($this->transforms->fingerprint($media, $definition), 0, 16).'/'.$variant.'.'.($definition['format'] ?? strtolower((string) $media->extension));
  }

  private function original(Media $media): array
  {
    return ['width' => $media->width, 'height' => $media->height, 'size' => $media->size];
  }

  private function fail(): never
  {
    throw ValidationException::withMessages(['media' => __('webblocks-cms::brand-media.failed')]);
  }
}
