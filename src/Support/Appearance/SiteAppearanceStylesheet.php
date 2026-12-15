<?php

namespace WebBlocks\Cms\Support\Appearance;

use Illuminate\Support\Facades\File;
use WebBlocks\Cms\Models\Site;

/** Derived, content-addressed CSS; relational settings remain authoritative. */
final class SiteAppearanceStylesheet
{
  public function url(?Site $site, string $css): ?string
  {
    if (! $site?->id || $css === '') {
      return null;
    }
    $checksum = hash('sha256', $css);
    $path = $this->path((int) $site->id, $checksum);
    // Atomic replacement also repairs a damaged cache, without rewriting intact files.
    if (! is_file($path) || ! hash_equals($checksum, (string) hash_file('sha256', $path))) {
      File::ensureDirectoryExists(dirname($path));
      File::replace($path, $css);
    }

    return route('public-appearance-styles.show', ['site' => $site->id, 'checksum' => $checksum], false);
  }

  public function contents(int $site, string $checksum): ?string
  {
    if ($site < 1 || ! preg_match('/\A[a-f0-9]{64}\z/', $checksum)) {
      return null;
    }
    $path = $this->path($site, $checksum);
    if (! is_file($path)) {
      return null;
    }
    $css = File::get($path);

    return hash_equals($checksum, hash('sha256', $css)) ? $css : null;
  }

  private function path(int $site, string $checksum): string
  {
    return storage_path('app/cms/appearance/'.$site.'/'.$checksum.'/appearance.css');
  }
}
