<?php

namespace WebBlocks\Cms\Support\Applications;

use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\File;
use WebBlocks\Cms\Support\Plugins\Catalog\PrivateCatalogException;
use ZipArchive;

/** Immutable private ZIPs. No package member is ever extracted into the web root. */
final class ApplicationArchive
{
  private const TYPES = [
    'html' => 'text/html', 'css' => 'text/css', 'js' => 'text/javascript', 'mjs' => 'text/javascript',
    'json' => 'application/json', 'txt' => 'text/plain', 'md' => 'text/plain', 'xml' => 'application/xml', 'webmanifest' => 'application/manifest+json',
    'wasm' => 'application/wasm', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg',
    'webp' => 'image/webp', 'gif' => 'image/gif', 'svg' => 'image/svg+xml', 'avif' => 'image/avif', 'ico' => 'image/x-icon',
    'woff' => 'font/woff', 'woff2' => 'font/woff2', 'ttf' => 'font/ttf', 'otf' => 'font/otf',
    'mp3' => 'audio/mpeg', 'wav' => 'audio/wav', 'ogg' => 'audio/ogg', 'm4a' => 'audio/mp4',
    'mp4' => 'video/mp4', 'webm' => 'video/webm', 'vtt' => 'text/vtt',
  ];

  public function path(string $sha): string
  {
    if (! preg_match('/^[a-f0-9]{64}$/D', $sha)) {
      throw new PrivateCatalogException('invalid_archive');
    }

    return storage_path('app/private/webblocks/embedded-apps/'.$sha.'.zip');
  }

  public function store(ApplicationCatalog $catalog, array $release): void
  {
    $target = $this->path($release['sha256']);
    File::ensureDirectoryExists(dirname($target), 0700);
    $temporary = $target.'.'.bin2hex(random_bytes(12));
    try {
      $catalog->download($release, $temporary);
      $this->validate($temporary, $release['sha256'], $release['size_bytes']);
      if (! rename($temporary, $target)) {
        throw new PrivateCatalogException('invalid_archive');
      }
    } finally {
      File::delete($temporary);
    }
  }

  private function open(string $path, string $sha, int $size): ZipArchive
  {
    clearstatcache(true, $path);
    $zip = new ZipArchive;
    if ($size < 1 || $size > ApplicationCatalog::MAX_BYTES || ! is_file($path) || is_link($path)
      || filesize($path) !== $size || ! hash_equals($sha, hash_file('sha256', $path))
      || $zip->open($path, ZipArchive::CHECKCONS | ZipArchive::RDONLY) !== true) {
      throw new PrivateCatalogException('invalid_archive');
    }

    return $zip;
  }

  public function validate(string $path, string $sha, int $size): void
  {
    $zip = $this->open($path, $sha, $size);
    try {
      if ($zip->numFiles > ApplicationPackageStore::MAX_FILES) {
        throw new PrivateCatalogException('invalid_archive');
      }
      $files = $directories = [];
      $total = 0;
      $entry = false;
      for ($i = 0; $i < $zip->numFiles; $i++) {
        $stat = $zip->statIndex($i);
        $name = $stat['name'] ?? '';
        $key = strtolower($name);
        if (! isset(self::TYPES[pathinfo($key, PATHINFO_EXTENSION)])
          || (str_ends_with($key, '.md') && ! in_array($name, ['LICENSE.md', 'TRANSLATIONS.md'], true))
          || ! $zip->getExternalAttributesIndex($i, $os, $mode)
          || ! in_array(($mode >> 16) & 0170000, [0, 0100000], true)
          || ($stat['encryption_method'] ?? -1) !== ZipArchive::EM_NONE
          || ! in_array($stat['comp_method'], [ZipArchive::CM_STORE, ZipArchive::CM_DEFLATE], true)
          || $stat['size'] > ApplicationPackageStore::MAX_FILE_BYTES
          || ($total += $stat['size']) > ApplicationPackageStore::MAX_TOTAL_BYTES) {
          throw new PrivateCatalogException('invalid_archive');
        }
        $parts = explode('/', $key);
        $prefix = '';
        foreach ($parts as $part) {
          if (! preg_match('/^[a-z0-9][a-z0-9._@+ -]{0,127}$/D', $part) || rtrim($part, ' .') !== $part
            || preg_match('/\.(?:php\d*|phtml|phar|cgi|pl|py|rb|sh|htaccess|aspx?|jsp|exe|cmd|bat)(?:\.|$)/', $part)) {
            throw new PrivateCatalogException('invalid_archive');
          }
          if ($prefix !== '') {
            $directories[$prefix] = true;
          }
          $prefix = ltrim($prefix.'/'.$part, '/');
          if (isset($files[$prefix])) {
            throw new PrivateCatalogException('invalid_archive');
          }
        }
        if (isset($directories[$key])) {
          throw new PrivateCatalogException('invalid_archive');
        }
        $files[$key] = $name;
        $entry = $entry || ($name === 'index.html' && $stat['size'] > 0);
        $stream = $zip->getStreamIndex($i);
        if (! is_resource($stream)) {
          throw new PrivateCatalogException('invalid_archive');
        }
        try {
          $crc = hash_init('crc32b');
          if (@hash_update_stream($crc, $stream, $stat['size'] + 1) !== $stat['size']
            || hash_final($crc) !== sprintf('%08x', $stat['crc'])) {
            throw new PrivateCatalogException('invalid_archive');
          }
        } finally {
          fclose($stream);
        }
        if (str_ends_with($key, '.md')) {
          $text = $zip->getFromIndex($i);
          if ($text === false || str_contains($text, "\0") || ! mb_check_encoding($text, 'UTF-8')) {
            throw new PrivateCatalogException('invalid_archive');
          }
          unset($text);
        }
      }
      if (! $entry || trim($html = (string) $zip->getFromName('index.html')) === '') {
        throw new PrivateCatalogException('invalid_archive');
      }
      // DOMDocument and XPath are available on both supported PHP branches.
      $document = new DOMDocument('1.0', 'UTF-8');
      if (str_contains($html, "\0") || ! mb_check_encoding($html, 'UTF-8')
        || ! $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
        throw new PrivateCatalogException('invalid_archive');
      }
      $xpath = new DOMXPath($document);
      if ($xpath->query('//base[@href]')->length) {
        throw new PrivateCatalogException('invalid_archive');
      }
      foreach ($xpath->query('//@src | //link/@href | //video/@poster | //object/@data') as $attribute) {
        $reference = trim($attribute->value);
        $member = preg_replace('~^(?:\./)+~', '', rawurldecode(preg_split('/[?#]/', $reference, 2)[0]));
        if (($files[strtolower($member)] ?? null) !== $member) {
          throw new PrivateCatalogException('invalid_archive');
        }
      }
    } finally {
      $zip->close();
    }
  }

  public function member(object $release, string $name): array
  {
    $zip = $this->open($this->path($release->sha256), $release->sha256, $release->size_bytes);
    try {
      $type = self::TYPES[strtolower(pathinfo($name, PATHINFO_EXTENSION))] ?? null;
      if (! $type || str_contains($name, "\0") || ($data = $zip->getFromName($name)) === false) {
        throw new PrivateCatalogException('invalid_archive');
      }

      return [$data, $type];
    } finally {
      $zip->close();
    }
  }
}
