<?php

namespace WebBlocks\Cms\Support\Sites;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;
use WebBlocks\Cms\Models\Site;

/** Immutable binary assets in the same site directory already used by export/backup. */
final class SiteFontStore
{
  public const MAX_BYTES = 2097152;

  public function all(Site $site): array
  {
    $directory = $this->directory($site);
    $fonts = [];
    foreach (glob($directory.'/*.woff2') ?: [] as $path) {
      if (! is_link($path) && preg_match('/\A[a-z0-9-]+-[a-f0-9]{64}\.woff2\z/', basename($path))) {
        $fonts[] = $this->present($site, basename($path), filesize($path));
      }
    }

    return $fonts;
  }

  public function upload(Site $site, UploadedFile $file): array
  {
    return app(SiteAssetStore::class)->mutate($site, fn () => $this->uploadLocked($site, $file));
  }

  private function uploadLocked(Site $site, UploadedFile $file): array
  {
    $contents = (string) file_get_contents($file->getRealPath());
    if (strtolower($file->getClientOriginalExtension()) !== 'woff2' || ! $this->valid($contents)) {
      throw new RuntimeException(__('webblocks-cms::site-assets.invalid_font'));
    }
    $checksum = hash('sha256', $contents);
    foreach ($this->all($site) as $existing) {
      if (hash_equals($existing['checksum'], $checksum)) {
        if (! hash_equals($checksum, (string) hash_file('sha256', public_path(ltrim($existing['public_path'], '/'))))) {
          throw new RuntimeException(__('webblocks-cms::site-assets.font_write_failed'));
        }

        return $existing;
      }
    }
    $label = Str::limit(Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)), 50, '') ?: 'font';
    $name = $label.'-'.$checksum.'.woff2';
    $directory = $this->directory($site);
    try {
      File::ensureDirectoryExists($directory);
    } catch (Throwable $exception) {
      throw new RuntimeException(__('webblocks-cms::site-assets.font_write_failed'), previous: $exception);
    }
    $path = $directory.'/'.$name;
    if (file_exists($path)) {
      if (is_link($path) || ! hash_equals($checksum, (string) hash_file('sha256', $path))) {
        throw new RuntimeException(__('webblocks-cms::site-assets.font_write_failed'));
      }
    } else {
      $stream = @fopen($path, 'x+b');
      if ($stream === false) {
        throw new RuntimeException(__('webblocks-cms::site-assets.font_write_failed'));
      }
      try {
        if (fwrite($stream, $contents) !== strlen($contents) || ! fflush($stream)) {
          throw new RuntimeException(__('webblocks-cms::site-assets.font_write_failed'));
        }
      } catch (Throwable $exception) {
        fclose($stream);
        @unlink($path);
        throw new RuntimeException(__('webblocks-cms::site-assets.font_write_failed'), previous: $exception);
      } finally {
        if (is_resource($stream)) {
          fclose($stream);
        }
      }
    }

    return $this->present($site, $name, strlen($contents));
  }

  public function delete(Site $site, string $filename, string $expectedChecksum): void
  {
    abort_unless(preg_match('/\A[a-z0-9-]+-[a-f0-9]{64}\.woff2\z/', $filename), 404);
    $path = $this->directory($site).'/'.$filename;
    abort_unless(is_file($path) && ! is_link($path), 404);
    if (! hash_equals($expectedChecksum, (string) hash_file('sha256', $path))
      || ! hash_equals(substr($filename, -70, 64), $expectedChecksum)) {
      throw new RuntimeException(__('webblocks-cms::site-assets.font_delete_failed'));
    }
    if (! @unlink($path)) {
      throw new RuntimeException(__('webblocks-cms::site-assets.font_delete_failed'));
    }
  }

  private function directory(Site $site): string
  {
    $handle = SiteHandle::normalize((string) $site->handle);
    if ($handle === '') {
      throw new RuntimeException(__('webblocks-cms::site-assets.font_write_failed'));
    }
    $root = public_path();
    foreach (['site', 'site/'.$handle, 'site/'.$handle.'/fonts'] as $relative) {
      if (is_link($root.'/'.$relative)) {
        throw new RuntimeException(__('webblocks-cms::site-assets.font_write_failed'));
      }
    }

    return $root.'/site/'.$handle.'/fonts';
  }

  private function present(Site $site, string $name, int $size): array
  {
    return [
      'filename' => $name,
      'checksum' => substr($name, -70, 64),
      'size' => $size,
      'public_path' => '/site/'.SiteHandle::normalize((string) $site->handle).'/fonts/'.$name,
      // Relative to css/site.css, so imported/renamed sites keep their font.
      'css_url' => '../fonts/'.$name,
    ];
  }

  private function valid(string $contents): bool
  {
    $size = strlen($contents);
    if ($size < 49 || $size > self::MAX_BYTES || substr($contents, 0, 4) !== 'wOF2') {
      return false;
    }
    $header = unpack('Nflavor/Nlength/ntables/nreserved/Nsfnt/Ncompressed/nmajor/nminor/NmetaOffset/NmetaLength/NmetaOriginal/NprivateOffset/NprivateLength', substr($contents, 4, 44));
    if (! in_array($header['flavor'], [0x00010000, 0x4F54544F], true)
      || $header['length'] !== $size || $header['reserved'] !== 0
      || $header['tables'] < 1 || $header['tables'] > 128
      || $header['sfnt'] < 12 + 16 * $header['tables'] || $header['sfnt'] > 16777216
      || $header['compressed'] < 1 || $header['compressed'] > $size - 48) {
      return false;
    }
    foreach (['meta', 'private'] as $part) {
      $offset = $header[$part.'Offset'];
      $length = $header[$part.'Length'];
      if (($offset === 0) !== ($length === 0) || ($offset !== 0 && ($offset < 48 || $offset + $length > $size))) {
        return false;
      }
    }

    return true;
  }
}
