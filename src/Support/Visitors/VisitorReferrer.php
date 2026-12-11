<?php

namespace WebBlocks\Cms\Support\Visitors;

class VisitorReferrer
{
  /** Extract a syntactically valid host without retaining URL paths or queries. */
  public static function host(?string $value): ?string
  {
    $value = trim((string) $value, ' ');

    if ($value === '' || preg_match('/[\s\p{C}]/u', $value) !== 0) {
      return null;
    }

    if (filter_var($value, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
      return '['.strtolower($value).']';
    }

    if (str_starts_with($value, '//') || preg_match('~^https?://~i', $value)) {
      $url = $value;
    } else {
      // Bare hosts (optionally with a port) are supported for historical rows.
      if (strpbrk($value, '/?#@') !== false) {
        return null;
      }
      $url = '//'.$value;
    }

    // Protect UTF-8 bytes that parse_url may replace as control characters.
    $url = preg_replace_callback('/[^\x00-\x7f]+/u', fn ($match) => rawurlencode($match[0]), $url);
    $parts = parse_url($url);
    $host = is_array($parts) ? ($parts['host'] ?? null) : null;

    if (! is_string($host) || $host === '') {
      return null;
    }

    $host = mb_strtolower(rawurldecode($host));
    if (str_starts_with($host, '[') && str_ends_with($host, ']')) {
      return filter_var(substr($host, 1, -1), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? $host : null;
    }

    $host = str_ends_with($host, '.') ? substr($host, 0, -1) : $host;
    $ascii = $host;
    if (function_exists('idn_to_ascii')) {
      $ascii = idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
      if ($ascii === false) {
        return null;
      }
    }

    if (mb_strlen($ascii) > 253) {
      return null;
    }

    foreach (explode('.', $ascii) as $label) {
      if (mb_strlen($label) > 63 || ! preg_match('/^[\p{L}\p{N}](?:[\p{L}\p{N}\p{M}-]*[\p{L}\p{N}\p{M}])?$/uD', $label)) {
        return null;
      }
    }

    return $host;
  }
}
