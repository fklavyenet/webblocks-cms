<?php

namespace WebBlocks\Cms\Support\Media;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;
use WebBlocks\Cms\Support\System\SystemSettings;

final class MediaUploadLimits implements ValidationRule
{
  public const DEFAULTS = ['image' => 8, 'document' => 16, 'audio' => 32, 'video' => 32];

  public const KEYS = [
    'image' => 'system.media_image_max_mib',
    'document' => 'system.media_document_max_mib',
    'audio' => 'system.media_audio_max_mib',
    'video' => 'system.media_video_max_mib',
  ];

  public const MIN_MIB = 1;

  public const MAX_MIB = 64;

  public const MIB = 1024 * 1024;

  public function __construct(private readonly SystemSettings $settings) {}

  public function values(): array
  {
    $values = self::DEFAULTS;
    foreach (self::KEYS as $type => $key) {
      $value = filter_var($this->settings->get($key), FILTER_VALIDATE_INT);
      if ($value >= self::MIN_MIB && $value <= self::MAX_MIB) {
        $values[$type] = $value;
      }
    }

    return $values;
  }

  public function validate(string $attribute, mixed $value, Closure $fail): void
  {
    if (! $value instanceof UploadedFile) {
      return;
    }

    $family = explode('/', (string) $value->getMimeType(), 2)[0];
    $type = in_array($family, ['image', 'audio', 'video'], true) ? $family : 'document';
    $limit = $this->values()[$type];
    if ($value->getSize() > $limit * self::MIB) {
      $fail(__('webblocks-cms::admin.media_index.too_large', ['limit' => $limit]));
    }
  }
}
