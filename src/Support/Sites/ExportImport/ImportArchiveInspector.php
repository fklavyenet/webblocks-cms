<?php

namespace WebBlocks\Cms\Support\Sites\ExportImport;

use RuntimeException;
use ZipArchive;

class ImportArchiveInspector
{
  public function __construct(
    private readonly SiteTransferPathGuard $pathGuard,
    private readonly ImportOrderValidator $orderValidator,
  ) {}

  public function inspect(string $archivePath): SiteImportInspection
  {
    $archive = new ZipArchive;
    $result = $archive->open($archivePath);

    if ($result !== true) {
      throw new RuntimeException(__('webblocks-cms::admin-feedback.panel_validation.import_archive_open_failed'));
    }

    try {
      for ($index = 0; $index < $archive->numFiles; $index++) {
        $name = $archive->getNameIndex($index);

        if (! is_string($name)) {
          continue;
        }

        $trimmed = rtrim($name, '/');

        if ($trimmed === '') {
          continue;
        }

        $this->pathGuard->assertSafeRelativePath($trimmed, 'Archive entry path');
      }

      $manifest = $this->decodeJsonFile($archive, 'manifest.json');

      if (($manifest['product'] ?? null) !== SiteTransferPackage::PRODUCT) {
        throw new RuntimeException(__('webblocks-cms::admin-feedback.panel_copy.site_import_product_unsupported'));
      }

      if (($manifest['package_type'] ?? null) !== SiteTransferPackage::PACKAGE_TYPE) {
        throw new RuntimeException(__('webblocks-cms::admin-feedback.panel_copy.site_import_type_unsupported'));
      }

      if (! in_array((int) ($manifest['format_version'] ?? 0), [1, SiteTransferPackage::FORMAT_VERSION], true)) {
        throw new RuntimeException(__('webblocks-cms::admin-feedback.panel_copy.site_import_format_unsupported'));
      }

      foreach (SiteTransferPackage::REQUIRED_DATA_FILES as $file) {
        $this->validateEntry($archive, $file);
      }
      if ((int) $manifest['format_version'] === 2) {
        $this->validateEntry($archive, 'data/appearance.json');
      }

      foreach (SiteTransferPackage::OPTIONAL_DATA_FILES as $file) {
        if ($this->resolveJsonPath($archive, $file) !== null) {
          $this->validateEntry($archive, $file);
        }
      }

      $includesMedia = (bool) ($manifest['includes_media'] ?? false);

      return new SiteImportInspection(
        manifest: $manifest,
        includesMedia: $includesMedia,
      );
    } finally {
      $archive->close();
    }
  }

  private function validateEntry(ZipArchive $archive, string $path): void
  {
    $rows = $this->readEntry($archive, $path);
    if ($rows instanceof TransferRows) {
      $this->orderValidator->validateEntry($this->resolveJsonPath($archive, $path) ?? $path, $rows);
      // Validation must exhaust even entries with no ordering column.
      count($rows);
    }
  }

  public function decodeJsonFile(ZipArchive $archive, string $path): array
  {
    $value = $this->readEntry($archive, $path);

    return $value instanceof TransferRows ? $value->all() : $value;
  }

  public function readEntry(ZipArchive $archive, string $path): array|TransferRows
  {
    $resolvedPath = $this->resolveJsonPath($archive, $path);
    if ($resolvedPath === null) {
      throw new RuntimeException(__('webblocks-cms::admin-feedback.panel_copy.site_import_entry_missing', ['path' => $path]));
    }
    $read = function () use ($archive, $resolvedPath) {
      $stream = $archive->getStream($resolvedPath);
      if (! is_resource($stream)) {
        throw new RuntimeException(__('webblocks-cms::admin-feedback.panel_copy.site_import_entry_missing', ['path' => $resolvedPath]));
      }
      try {
        foreach ((new TransferJson($stream))->rows() as $index => $row) {
          $this->orderValidator->validateEntry($resolvedPath, [$index => $row]);
          yield $index => $row;
        }
      } catch (\JsonException) {
        throw new RuntimeException(__('webblocks-cms::admin-feedback.panel_copy.site_import_entry_invalid_json', ['path' => $resolvedPath]));
      } finally {
        fclose($stream);
      }
    };
    if (! in_array($path, ['manifest.json', 'data/site.json', 'data/appearance.json'], true)) {
      return new TransferRows($read);
    }
    $stream = $archive->getStream($resolvedPath);
    if (! is_resource($stream)) {
      throw new RuntimeException(__('webblocks-cms::admin-feedback.panel_copy.site_import_entry_missing', ['path' => $resolvedPath]));
    }
    try {
      return TransferJson::document($stream);
    } catch (\JsonException) {
      throw new RuntimeException(__('webblocks-cms::admin-feedback.panel_copy.site_import_entry_invalid_json', ['path' => $resolvedPath]));
    } finally {
      fclose($stream);
    }
  }

  private function resolveJsonPath(ZipArchive $archive, string $path): ?string
  {
    if ($archive->locateName($path) !== false) {
      return $path;
    }

    foreach (SiteTransferPackage::DATA_FILE_ALIASES[$path] ?? [] as $alias) {
      if ($archive->locateName($alias) !== false) {
        return $alias;
      }
    }

    return null;
  }
}
