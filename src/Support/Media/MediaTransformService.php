<?php

namespace WebBlocks\Cms\Support\Media;

use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\Local\LocalFilesystemAdapter;
use Throwable;
use WebBlocks\Cms\Models\Media;

class MediaTransformService
{
  public function url(Media $media, string $variant): ?string
  {
    return $this->result($media, $variant)->url;
  }

  public function result(Media $media, string $variant): MediaTransformResult
  {
    $original = $this->originalResult($media);

    if (! $media->isImage() || $media->visibility !== 'public') {
      return $original;
    }

    $definition = config('media_transforms.variants.'.$variant);

    if (! is_array($definition) || ! $this->supports($media, $definition)) {
      return $original;
    }

    if (($definition['fit'] ?? 'contain') === 'contain'
      && ! isset($definition['format'])
      && $this->outputDimensions($media, $definition) === [(int) $media->width, (int) $media->height]) {
      return $original;
    }

    $path = $this->path($media, $variant, $definition);
    $disk = Storage::disk($media->disk);

    if (! $disk->exists($path)) {
      // Serialize all variants of this source. A busy renderer keeps the original.
      $lock = null;
      $acquired = false;
      try {
        $lock = Cache::lock('wbcms:media-transform:'.hash('sha256', $media->disk.'|'.$media->path), 180);
        if (! ($acquired = $lock->get())) {
          return $original;
        }
        if (! $disk->exists($path)) {
          return $this->generate($media, $path, $definition) ?? $original;
        }
      } catch (Throwable) {
        return $original;
      } finally {
        if ($acquired) {
          try {
            $lock->release();
          } catch (Throwable) {
            // Expiry releases an unavailable cache backend; keep the image response.
          }
        }
      }
    }

    $dimensions = $this->outputDimensions($media, $definition);

    return new MediaTransformResult($disk->url($path), $dimensions[0], $dimensions[1], true, 'reused');
  }

  public function responsiveCandidates(Media $media, array $variants): array
  {
    return collect($variants)
      ->map(fn (string $variant) => $this->result($media, $variant))
      ->filter(fn (MediaTransformResult $result) => $result->url && $result->width && $result->height)
      ->unique(fn (MediaTransformResult $result) => $result->url)
      ->sortBy('width')
      ->values()
      ->all();
  }

  public function variants(Media $media, bool $generate = false): array
  {
    return collect(config('media_transforms.variants', []))
      ->map(function (array $definition, string $name) use ($media, $generate) {
        $result = $generate ? $this->result($media, $name) : $this->existingResult($media, $name, $definition);

        return [
          'name' => $name,
          'width' => $definition['width'] ?? null,
          'height' => $definition['height'] ?? null,
          'fit' => $definition['fit'] ?? 'contain',
          'url' => $result?->url,
          'available' => $result !== null,
        ];
      })->values()->all();
  }

  public function regenerate(Media $media): array
  {
    $this->clear($media);
    $counts = ['generated' => 0, 'reused' => 0, 'skipped' => 0, 'fallback' => 0, 'failed' => 0];

    foreach (array_keys(config('media_transforms.variants', [])) as $variant) {
      $result = $this->result($media, $variant);
      $key = array_key_exists($result->status, $counts) ? $result->status : 'failed';
      $counts[$key]++;
    }

    return $counts;
  }

  public function clear(Media $media): bool
  {
    return Storage::disk($media->disk)->deleteDirectory('media/transforms/'.$media->getKey());
  }

  public function fingerprint(Media $media, array $definition): string
  {
    return hash('sha256', implode('|', [
      $media->disk,
      $media->path,
      $media->size,
      $media->mime_type,
      $media->width,
      $media->height,
      $media->focal_point_x ?? 0.5,
      $media->focal_point_y ?? 0.5,
      json_encode($definition, JSON_THROW_ON_ERROR),
    ]));
  }

  public function prune(Media $media): int
  {
    return $this->pruneWithResult($media)['deleted'];
  }

  /** @return array{deleted: int, bytes: int, failures: array, busy?: bool} */
  public function pruneWithResult(Media $media, int $minimumAgeSeconds = 0): array
  {
    $lock = Cache::lock('wbcms:media-transform:'.hash('sha256', $media->disk.'|'.$media->path), 180);
    if (! $lock->get()) {
      return ['deleted' => 0, 'bytes' => 0, 'failures' => [], 'busy' => true];
    }
    try {
      $current = $media->fresh();
      if (! $current || $current->disk !== $media->disk || $current->path !== $media->path) {
        return ['deleted' => 0, 'bytes' => 0, 'failures' => [], 'busy' => true];
      }

      return $this->pruneUnlocked($current, $minimumAgeSeconds, $lock);
    } finally {
      $lock->release();
    }
  }

  private function pruneUnlocked(Media $media, int $minimumAgeSeconds, Lock $lease): array
  {
    $disk = Storage::disk($media->disk);
    $root = 'media/transforms/'.$media->getKey();
    if ($disk->getAdapter() instanceof LocalFilesystemAdapter) {
      foreach (['media', 'media/transforms', $root] as $ancestor) {
        if (is_link($disk->path($ancestor))) {
          return ['deleted' => 0, 'bytes' => 0, 'failures' => [['code' => 'unsafe_path']]];
        }
      }
    }
    $active = collect(config('media_transforms.variants', []))
      ->map(fn (array $definition) => substr($this->fingerprint($media, $definition), 0, 16))
      ->unique()->all();
    $result = ['deleted' => 0, 'bytes' => 0, 'failures' => []];

    foreach ($disk->directories($root) as $directory) {
      if (in_array(basename($directory), $active, true)) {
        continue;
      }
      try {
        $bytes = 0;
        $recent = false;
        foreach ($disk->listContents($directory, true) as $entry) {
          if ($entry->isFile()) {
            $bytes += $entry->fileSize() ?? (int) $disk->size($entry->path());
            if ($minimumAgeSeconds > 0 && ($entry->lastModified() ?? $disk->lastModified($entry->path())) >= now()->timestamp - $minimumAgeSeconds) {
              $recent = true;
            }
          }
        }
        if ($recent) {
          continue;
        }
        if (! $lease->isOwnedByCurrentProcess()) {
          return [...$result, 'busy' => true];
        }
        if (! $disk->deleteDirectory($directory)) {
          $result['failures'][] = 'Variant directory could not be deleted.';

          continue;
        }
        $result['deleted']++;
        $result['bytes'] += $bytes;
      } catch (Throwable) {
        $result['failures'][] = 'Variant directory could not be deleted.';
      }
    }

    return $result;
  }

  private function supports(Media $media, array $definition): bool
  {
    $extension = strtolower((string) $media->extension);
    if (! in_array($extension, ['png', 'webp', 'jpg', 'jpeg'], true)) {
      return false;
    }
    $extension = $definition['format'] ?? $extension;
    $writer = match ($extension) {
      'png' => 'imagepng',
      'webp' => 'imagewebp',
      'jpg', 'jpeg' => 'imagejpeg',
      default => null,
    };

    return function_exists('imagecreatefromstring') && $writer !== null && function_exists($writer);
  }

  private function path(Media $media, string $variant, array $definition): string
  {
    return 'media/transforms/'.$media->getKey().'/'.substr($this->fingerprint($media, $definition), 0, 16).'/'.$variant.'.'.($definition['format'] ?? strtolower((string) $media->extension));
  }

  private function existingResult(Media $media, string $variant, array $definition): ?MediaTransformResult
  {
    if (! $this->supports($media, $definition)) {
      return null;
    }

    $path = $this->path($media, $variant, $definition);
    $disk = Storage::disk($media->disk);

    if (! $disk->exists($path)) {
      return null;
    }

    $dimensions = $this->outputDimensions($media, $definition);

    return new MediaTransformResult($disk->url($path), $dimensions[0], $dimensions[1], true, 'reused');
  }

  private function originalResult(Media $media): MediaTransformResult
  {
    return new MediaTransformResult($media->url(), $media->width, $media->height, false, 'fallback');
  }

  private function outputDimensions(Media $media, array $definition): array
  {
    $sourceWidth = max(1, (int) $media->width);
    $sourceHeight = max(1, (int) $media->height);
    $configuredWidth = max(1, (int) ($definition['width'] ?? $sourceWidth));
    $configuredHeight = isset($definition['height']) ? max(1, (int) $definition['height']) : null;

    if (($definition['fit'] ?? 'contain') === 'pad' && $configuredHeight) {
      return [$configuredWidth, $configuredHeight];
    }

    if (($definition['fit'] ?? 'contain') === 'crop' && $configuredHeight) {
      $scale = min(1, $sourceWidth / $configuredWidth, $sourceHeight / $configuredHeight);

      return [max(1, (int) floor($configuredWidth * $scale)), max(1, (int) floor($configuredHeight * $scale))];
    }

    $scale = min(1, $configuredWidth / $sourceWidth, $configuredHeight !== null ? $configuredHeight / $sourceHeight : 1);

    return [max(1, (int) round($sourceWidth * $scale)), max(1, (int) round($sourceHeight * $scale))];
  }

  private function fitsMemoryBudget(int $width, int $height, int $targetWidth, int $targetHeight): bool
  {
    $pixels = (float) $width * $height;
    if ($pixels > max(1, (int) config('media_transforms.limits.source_pixels', 64000000))) {
      return false;
    }
    // Allow decoder/resampling overhead, in addition to the two pixel buffers.
    $needed = ($pixels + (float) $targetWidth * $targetHeight) * 8 + 16777216;
    $budget = max(1, (int) config('media_transforms.limits.memory_bytes', 268435456));
    $limit = ini_parse_quantity((string) ini_get('memory_limit'));
    if ($limit > 0) {
      $budget = min($budget, max(0, $limit - memory_get_usage(true) - 16777216));
    }

    return $needed <= $budget;
  }

  private function generate(Media $media, string $path, array $definition): ?MediaTransformResult
  {
    $disk = Storage::disk($media->disk);
    $source = null;
    $target = null;
    $sourceFile = null;
    $outputFile = null;

    try {
      $sourceFile = MediaImageSource::open($media);
      if (! is_resource($sourceFile)) {
        return null;
      }
      $sourcePath = stream_get_meta_data($sourceFile)['uri'];
      $size = @getimagesize($sourcePath);
      if (! $size || $size[0] < 1 || $size[1] < 1) {
        return null;
      }
      [$sourceWidth, $sourceHeight] = $size;
      $geometry = clone $media;
      $geometry->width = $sourceWidth;
      $geometry->height = $sourceHeight;
      [$targetWidth, $targetHeight] = $this->outputDimensions($geometry, $definition);
      if (! $this->fitsMemoryBudget($sourceWidth, $sourceHeight, $targetWidth, $targetHeight)) {
        return null;
      }
      $source = match ($size[2]) {
        IMAGETYPE_PNG => @imagecreatefrompng($sourcePath),
        IMAGETYPE_JPEG => @imagecreatefromjpeg($sourcePath),
        IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($sourcePath) : false,
        default => false,
      };
      if (! $source) {
        return null;
      }
      $copyWidth = $sourceWidth;
      $copyHeight = $sourceHeight;
      $sourceX = 0;
      $sourceY = 0;
      $crop = ($definition['fit'] ?? 'contain') === 'crop' && isset($definition['height']);

      if ($crop) {
        $targetRatio = ((int) $definition['width']) / ((int) $definition['height']);
        $sourceRatio = $sourceWidth / $sourceHeight;

        if ($sourceRatio > $targetRatio) {
          $copyWidth = max(1, (int) round($sourceHeight * $targetRatio));
          $sourceX = (int) round(($sourceWidth * (float) ($media->focal_point_x ?? 0.5)) - ($copyWidth / 2));
          $sourceX = max(0, min($sourceX, $sourceWidth - $copyWidth));
        } else {
          $copyHeight = max(1, (int) round($sourceWidth / $targetRatio));
          $sourceY = (int) round(($sourceHeight * (float) ($media->focal_point_y ?? 0.5)) - ($copyHeight / 2));
          $sourceY = max(0, min($sourceY, $sourceHeight - $copyHeight));
        }
      }

      $target = imagecreatetruecolor($targetWidth, $targetHeight);

      if (! $target) {
        return null;
      }

      $format = $definition['format'] ?? strtolower((string) $media->extension);
      if (in_array($format, ['png', 'webp'], true)) {
        imagealphablending($target, false);
        imagesavealpha($target, true);
      }

      $drawWidth = $targetWidth;
      $drawHeight = $targetHeight;
      $targetX = 0;
      $targetY = 0;
      if (($definition['fit'] ?? 'contain') === 'pad') {
        $scale = min(1, $targetWidth / $sourceWidth, $targetHeight / $sourceHeight);
        $drawWidth = max(1, (int) round($sourceWidth * $scale));
        $drawHeight = max(1, (int) round($sourceHeight * $scale));
        $targetX = (int) floor(($targetWidth - $drawWidth) / 2);
        $targetY = (int) floor(($targetHeight - $drawHeight) / 2);
        imagefill($target, 0, 0, imagecolorallocatealpha($target, 0, 0, 0, 127));
      }
      if (! imagecopyresampled($target, $source, $targetX, $targetY, $sourceX, $sourceY, $drawWidth, $drawHeight, $copyWidth, $copyHeight)) {
        return null;
      }

      // Encode and upload streams, keeping compressed input/output out of PHP strings.
      $outputFile = tmpfile();
      if (! is_resource($outputFile)) {
        return null;
      }
      $outputPath = stream_get_meta_data($outputFile)['uri'];
      $quality = (int) ($definition['quality'] ?? 85);
      $written = match ($format) {
        'png' => imagepng($target, $outputPath, 6),
        'webp' => imagewebp($target, $outputPath, $quality),
        default => imagejpeg($target, $outputPath, $quality),
      };
      if (! $written || filesize($outputPath) === 0 || ! $disk->put($path, $outputFile)) {
        $disk->delete($path);

        return null;
      }

      return new MediaTransformResult($disk->url($path), $targetWidth, $targetHeight, true, 'generated');
    } catch (Throwable) {
      $disk->delete($path);

      return null;
    } finally {
      foreach ([$sourceFile, $outputFile] as $stream) {
        if (is_resource($stream)) {
          fclose($stream);
        }
      }
      if ($source) {
        imagedestroy($source);
      }
      if ($target) {
        imagedestroy($target);
      }
    }
  }
}
