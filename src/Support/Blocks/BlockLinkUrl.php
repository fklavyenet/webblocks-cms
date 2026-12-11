<?php

namespace WebBlocks\Cms\Support\Blocks;

use WebBlocks\Cms\Models\Block;

/** Input contract for editorial links; renderers retain their legacy read fallback. */
final class BlockLinkUrl
{
  public const SETTING_TYPES = ['button_link', 'image', 'file', 'download', 'video', 'audio', 'column_item', 'feature-item', 'link-list-item', 'navbar-brand', 'sidebar-brand', 'sidebar-nav-item', 'stat-card'];

  public static function normalize(mixed $value): ?string
  {
    return trim((string) $value) !== '' ? trim((string) $value) : null;
  }

  public static function accepts(mixed $value): bool
  {
    $url = is_string($value) ? self::normalize($value) : null;

    return $url !== null && mb_strlen($url) <= 2048
      && ! str_contains($url, '\\') && preg_match('/[[:cntrl:]]/', $url) !== 1
      && preg_match('/^(\/(?!\/)|#|https?:\/\/|mailto:|tel:)/i', $url) === 1
      && Block::safePublicUrl($url) !== null;
  }
}
