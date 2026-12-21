<?php

namespace WebBlocks\Cms\Support\Sites\ExportImport;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;
use WebBlocks\Cms\Support\Pages\PageAssetPathValidator;
use ZipArchive;

class ExportArchiveBuilder
{
  public function __construct(
    private readonly SiteTransferPathGuard $pathGuard,
    private readonly PageAssetPathValidator $pageAssetPathValidator,
  ) {}

  public function build(string $archivePath, array $manifest, array $payload, bool $includesMedia, array &$output = []): int
  {
    File::ensureDirectoryExists(dirname($archivePath));

    $archive = new ZipArchive;
    $result = $archive->open($archivePath, ZipArchive::CREATE | ZipArchive::OVERWRITE);

    if ($result !== true) {
      throw new RuntimeException('Could not create export package archive.');
    }

    $temporaryFiles = [];
    try {
      $archive->addEmptyDir('data');
      $this->addJson($archive, 'manifest.json', $manifest, $temporaryFiles);

      foreach (SiteTransferPackage::ALL_DATA_FILES as $file) {
        $key = pathinfo($file, PATHINFO_FILENAME);
        $this->addJson($archive, $file, $payload[$key] ?? [], $temporaryFiles);
      }

      $fileCount = 0;

      if ($includesMedia) {
        foreach ($payload['media'] as $asset) {
          $sourcePath = (string) ($asset['path'] ?? '');
          $diskName = (string) ($asset['disk'] ?? 'public');

          $this->pathGuard->assertSafeRelativePath($sourcePath, 'Asset path');

          $disk = Storage::disk($diskName);

          if (! $disk->exists($sourcePath)) {
            throw new RuntimeException('Asset file is missing for export: '.$sourcePath);
          }

          $archiveEntry = 'files/'.$diskName.'/'.$sourcePath;
          $this->pathGuard->assertSafeRelativePath($archiveEntry, 'Archive file path');
          $archive->addFile($disk->path($sourcePath), $archiveEntry);
          $fileCount++;
        }

        foreach ($payload['page_assets'] ?? [] as $pageAsset) {
          $sourcePath = $this->pageAssetPathValidator->relativePublicPath((string) ($pageAsset['path'] ?? ''));
          $absolutePath = public_path($sourcePath);

          if (! is_file($absolutePath)) {
            $output[] = SiteTransferLog::entry('export_missing_page_asset', ['path' => $sourcePath]);

            continue;
          }

          $archiveEntry = 'files/public/'.$sourcePath;
          $this->pathGuard->assertSafeRelativePath($archiveEntry, 'Archive file path');
          $archive->addFile($absolutePath, $archiveEntry);
          $fileCount++;
        }

      }

      foreach ($payload['site_public_assets'] ?? [] as $sitePublicAsset) {
        $sourcePath = $this->canonicalSitePublicAssetPath($sitePublicAsset);
        $absolutePath = public_path($sourcePath);

        if (! is_file($absolutePath)) {
          $output[] = SiteTransferLog::entry('export_missing_site_asset', ['path' => $sourcePath]);

          continue;
        }

        $archiveEntry = 'files/public/'.$sourcePath;
        $this->pathGuard->assertSafeRelativePath($archiveEntry, 'Archive file path');
        $archive->addFile($absolutePath, $archiveEntry);
        $fileCount++;
      }

      if (! $archive->close()) {
        throw new RuntimeException(__('webblocks-cms::admin-feedback.panel_validation.transfer_io_failed'));
      }
      $output[] = SiteTransferLog::entry('export_archive_created', ['file' => basename($archivePath)]);
      $output[] = SiteTransferLog::entry('export_manifests');

      if ($includesMedia) {
        $output[] = SiteTransferLog::entry('export_media', ['count' => $fileCount]);
      }

      $size = filesize($archivePath);

      return $size === false ? 0 : $size;
    } catch (Throwable $throwable) {
      try {
        $archive->close();
      } catch (Throwable) {
        // close() may itself have failed; retain the original failure.
      }
      @unlink($archivePath);
      throw $throwable;
    } finally {
      foreach ($temporaryFiles as $stream) {
        fclose($stream);
      }
    }
  }

  private function addJson(ZipArchive $archive, string $path, mixed $value, array &$temporaryFiles): void
  {
    $stream = tmpfile();
    if (! is_resource($stream)) {
      throw new RuntimeException(__('webblocks-cms::admin-feedback.panel_validation.transfer_io_failed'));
    }
    $temporaryFiles[] = $stream;
    TransferJson::write($stream, $value);
    TransferJson::put($stream, PHP_EOL);
    fflush($stream);
    if (! $archive->addFile(stream_get_meta_data($stream)['uri'], $path)) {
      throw new RuntimeException(__('webblocks-cms::admin-feedback.panel_validation.transfer_io_failed'));
    }
  }

  private function canonicalSitePublicAssetPath(array $sitePublicAsset): string
  {
    $relativePath = ltrim((string) ($sitePublicAsset['relative_path'] ?? $sitePublicAsset['path'] ?? ''), '/');
    $type = (string) ($sitePublicAsset['type'] ?? '');

    $this->pathGuard->assertSafeRelativePath($relativePath, 'Site public asset path');

    // Any file under the site's own directory travels; the path-safety check
    // above is what keeps an entry from escaping it. This used to name the two
    // canonical filenames, which is the third place that list was written down
    // and the one that rejected a site's fonts outright.
    if (! preg_match('#^site/[a-z0-9]+(?:-[a-z0-9]+)*/.+$#', $relativePath)) {
      throw new RuntimeException('Site public asset path is invalid.');
    }

    // `type` is only set on the two canonical entries, and when it is set it
    // still has to agree with the path it claims to describe.
    if (($type === 'css' && ! str_ends_with($relativePath, '/css/site.css'))
      || ($type === 'js' && ! str_ends_with($relativePath, '/js/site.js'))) {
      throw new RuntimeException('Site public asset type does not match its path.');
    }

    return $relativePath;
  }
}
