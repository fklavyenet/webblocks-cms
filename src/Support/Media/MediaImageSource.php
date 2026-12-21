<?php

namespace WebBlocks\Cms\Support\Media;

use Illuminate\Support\Facades\Storage;
use Throwable;
use WebBlocks\Cms\Models\Media;

/** A bounded compressed source on temporary disk, never a full PHP string. */
final class MediaImageSource
{
  public static function open(Media $media)
  {
    $input = null;
    $temporary = null;
    try {
      $input = Storage::disk($media->disk)->readStream($media->path);
      $temporary = tmpfile();
      if (! is_resource($input) || ! is_resource($temporary)) {
        if (is_resource($temporary)) {
          fclose($temporary);
        }

        return null;
      }
      $maximum = max(1, (int) config('media_transforms.limits.source_bytes', 52428800));
      $copied = stream_copy_to_stream($input, $temporary, $maximum + 1);
      if ($copied === false || $copied > $maximum) {
        fclose($temporary);

        return null;
      }

      return $temporary;
    } catch (Throwable) {
      if (is_resource($temporary)) {
        fclose($temporary);
      }

      return null;
    } finally {
      if (is_resource($input)) {
        fclose($input);
      }
    }
  }

  public static function dimensions(Media $media): ?array
  {
    $source = self::open($media);
    if (! is_resource($source)) {
      return null;
    }
    try {
      return @getimagesize(stream_get_meta_data($source)['uri']) ?: null;
    } finally {
      fclose($source);
    }
  }
}
