<?php

namespace WebBlocks\Cms\Support\Seo;

/** Explicit language intent never overrides missing, unpublished or protected targets. */
final class SeoLinkIntent
{
  public static function classify(array $result, array $link): array
  {
    if ($result['state'] !== 'wrong_locale') {
      return $result;
    }
    $target = strtolower(str_replace('_', '-', (string) $result['target_locale']));
    $declared = strtolower(str_replace('_', '-', trim((string) ($link['hreflang'] ?? ''))));
    $label = trim((string) ($link['text'] ?? ''));
    // A trailing locale code is an explicit label convention, not language detection.
    $labelDeclaresTarget = preg_match('/\(([a-z]{2,3}(?:[-_][a-z0-9]{2,8})*)\)\s*$/iu', $label, $match)
      && strtolower(str_replace('_', '-', $match[1])) === $target;
    if ($target !== '' && ($declared === $target || $labelDeclaresTarget)) {
      return [...$result, 'state' => 'language_transition', 'suggested_url' => null];
    }

    return $result;
  }
}
