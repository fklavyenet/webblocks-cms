<?php

namespace WebBlocks\Cms\Support\Sites;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Support\System\MaintenanceCleanup;
use WebBlocks\Cms\Support\System\SystemSettings;

class SiteAssetStore
{
  public const TYPE_CSS = 'css';

  public const TYPE_JS = 'js';

  public const TYPES = [
    self::TYPE_CSS,
    self::TYPE_JS,
  ];

  public function __construct(
    private readonly SitePublicDirectoryManager $directories,
  ) {}

  public function read(Site $site, string $type): array
  {
    $type = $this->normalizeType($type);
    $path = $this->absolutePath($site, $type);
    $exists = is_file($path);
    $contents = $exists ? (string) file_get_contents($path) : '';

    return [
      'type' => $type,
      'label' => strtoupper($type),
      'relative_path' => $this->relativePath($site, $type),
      'public_path' => '/'.$this->relativePath($site, $type),
      'absolute_path' => $path,
      'exists' => $exists,
      'contents' => $contents,
      'checksum' => $exists ? hash('sha256', $contents) : null,
      'size' => $exists ? strlen($contents) : 0,
      'updated_at' => $exists ? filemtime($path) : null,
      'readiness' => $this->directories->readiness($site, $type),
    ];
  }

  public function write(Site $site, string $type, string $contents, ?string $expectedChecksum): array
  {
    return $this->mutate($site, fn () => $this->writeLocked($site, $type, $contents, $expectedChecksum));
  }

  public function mutate(Site $site, callable $operation): mixed
  {
    $directory = storage_path('app/cms/site-assets/'.(int) $site->id);
    File::ensureDirectoryExists($directory);
    $lock = @fopen($directory.'/.mutation.lock', 'c');
    if ($lock === false) {
      throw new RuntimeException(__('webblocks-cms::site-assets.lock_failed'));
    }
    try {
      if (! flock($lock, LOCK_EX)) {
        throw new RuntimeException(__('webblocks-cms::site-assets.lock_failed'));
      }

      return $operation();
    } finally {
      flock($lock, LOCK_UN);
      fclose($lock);
    }
  }

  private function writeLocked(Site $site, string $type, string $contents, ?string $expectedChecksum): array
  {
    $type = $this->normalizeType($type);
    $current = $this->read($site, $type);
    $currentChecksum = $current['checksum'];

    if ($expectedChecksum !== $currentChecksum) {
      throw new RuntimeException(__('webblocks-cms::admin-feedback.panel_copy.site_asset_stale'));
    }

    if (! ($current['readiness']['writable'] ?? false)) {
      throw $this->writeException($site, $type, new RuntimeException('Site asset is not writable.'));
    }

    if ($current['exists'] && $current['contents'] !== $contents) {
      $this->writeRevision($site, $type, $current['contents'], (string) $currentChecksum);
    }

    $path = $this->absolutePath($site, $type);

    try {
      File::ensureDirectoryExists(dirname($path));
      File::replace($path, $contents);
      $historyPruned = $this->pruneHistory($site, $type);
      $this->pruneRevisions();
    } catch (Throwable $exception) {
      throw $this->writeException($site, $type, $exception);
    }

    return [...$this->read($site, $type), 'history_cleanup_failed' => ! $historyPruned];
  }

  private function pruneRevisions(): void
  {
    try {
      app(MaintenanceCleanup::class)->run(MaintenanceCleanup::ASSET_REVISIONS);
    } catch (Throwable $exception) {
      Log::warning('Site asset revision cleanup did not complete.', ['message' => $exception->getMessage()]);
    }
  }

  public function relativePath(Site $site, string $type): string
  {
    $handle = SiteHandle::normalize((string) $site->handle);
    $type = $this->normalizeType($type);

    if ($handle === '') {
      throw new RuntimeException('Site handle is required before site assets can be managed.');
    }

    return 'site/'.$handle.'/'.($type === self::TYPE_CSS ? 'css/site.css' : 'js/site.js');
  }

  public function revisions(Site $site, string $type): array
  {
    $type = $this->normalizeType($type);
    $directory = $this->revisionDirectory($site, $type);
    $revisions = [];
    foreach (glob($directory.'/*.'.$type) ?: [] as $path) {
      $name = basename($path);
      if (is_link($path) || ! preg_match('/\A(\d{14})(?:\d{6})?-([a-f0-9]{64})\.'.preg_quote($type, '/').'\z/', $name, $match)) {
        continue;
      }
      $revisions[] = ['id' => $name, 'created_at' => $match[1], 'checksum' => $match[2], 'size' => filesize($path)];
    }
    usort($revisions, fn (array $a, array $b) => strcmp($b['id'], $a['id']));

    return $revisions;
  }

  public function revision(Site $site, string $type, string $revision): array
  {
    $type = $this->normalizeType($type);
    abort_unless(preg_match('/\A\d{14}(?:\d{6})?-([a-f0-9]{64})\.'.preg_quote($type, '/').'\z/', $revision, $match), 404);
    $path = $this->revisionDirectory($site, $type).'/'.$revision;
    abort_unless(is_file($path) && ! is_link($path), 404);
    $contents = (string) file_get_contents($path);
    if (! hash_equals($match[1], hash('sha256', $contents))) {
      throw new RuntimeException(__('webblocks-cms::site-assets.corrupt_revision'));
    }

    return ['id' => $revision, 'contents' => $contents, 'checksum' => $match[1], 'size' => strlen($contents)];
  }

  public function restore(Site $site, string $type, string $revision, ?string $expectedChecksum): array
  {
    return $this->mutate($site, function () use ($site, $type, $revision, $expectedChecksum) {
      $snapshot = $this->revision($site, $type, $revision);

      return $this->writeLocked($site, $type, $snapshot['contents'], $expectedChecksum);
    });
  }

  public function deleteRevisions(Site $site, string $type, array $ids): int
  {
    return $this->mutate($site, fn () => $this->deleteRevisionsLocked($site, $type, $ids));
  }

  private function pruneHistory(Site $site, string $type): bool
  {
    $excess = array_slice($this->revisions($site, $type), app(SystemSettings::class)->siteAssetHistoryLimit());
    if ($excess !== []) {
      try {
        $this->deleteRevisionsLocked($site, $type, array_column($excess, 'id'));
      } catch (Throwable) {
        Log::warning('Site asset history limit cleanup did not complete.', ['site_id' => $site->id, 'type' => $type]);

        return false;
      }
    }

    return true;
  }

  private function deleteRevisionsLocked(Site $site, string $type, array $ids): int
  {
    $type = $this->normalizeType($type);
    $directory = storage_path('app/cms/site-assets');
    foreach (['', '/'.(int) $site->id, '/revisions', '/'.$type] as $segment) {
      $directory .= $segment;
      if (is_link($directory)) {
        throw new RuntimeException(__('webblocks-cms::site-assets.history_delete_failed'));
      }
    }
    $available = array_column($this->revisions($site, $type), 'id');
    // Validate the entire selection before removing anything. The current public
    // asset, fonts, other sites and other asset types are never candidates.
    foreach ($ids as $id) {
      abort_unless(is_string($id) && in_array($id, $available, true), 404);
    }
    foreach (array_unique($ids) as $id) {
      if (! File::delete($this->revisionDirectory($site, $type).'/'.$id)) {
        throw new RuntimeException(__('webblocks-cms::site-assets.history_delete_failed'));
      }
    }

    return count(array_unique($ids));
  }

  private function revisionDirectory(Site $site, string $type): string
  {
    return storage_path('app/cms/site-assets/'.(int) $site->id.'/revisions/'.$type);
  }

  private function absolutePath(Site $site, string $type): string
  {
    $path = public_path($this->relativePath($site, $type));
    $siteRoot = public_path('site').DIRECTORY_SEPARATOR;

    if (! str_starts_with($path, $siteRoot)) {
      throw new RuntimeException('Site asset path must stay under public/site.');
    }

    return $path;
  }

  private function writeRevision(Site $site, string $type, string $contents, string $checksum): void
  {
    $timestamp = now()->format('YmdHisu');
    $suffix = $type === self::TYPE_CSS ? 'css' : 'js';
    $filename = $timestamp.'-'.$checksum.'.'.$suffix;
    $path = $this->revisionDirectory($site, $type).'/'.$filename;

    try {
      File::ensureDirectoryExists(dirname($path));
      File::put($path, $contents);
    } catch (Throwable $exception) {
      throw new SiteAssetWriteException('CMS could not create a revision snapshot before replacing this site asset. Check storage/app/cms/site-assets permissions.', [], previous: $exception);
    }
  }

  private function normalizeType(string $type): string
  {
    $type = strtolower(trim($type));

    if (! in_array($type, self::TYPES, true)) {
      throw new RuntimeException('Unsupported site asset type ['.Str::limit($type, 40, '').'].');
    }

    return $type;
  }

  private function writeException(Site $site, string $type, Throwable $exception): SiteAssetWriteException
  {
    $relativePath = $this->relativePath($site, $type);
    $readiness = $this->directories->readiness($site, $type);
    $message = 'CMS could not create or write /'.$relativePath.'. Make sure public/site/'.SiteHandle::normalize((string) $site->handle).' is writable by the web server user or group.';

    if (is_string($readiness['problem'] ?? null) && $readiness['problem'] !== '') {
      $message .= ' '.$readiness['problem'];
    }

    return new SiteAssetWriteException($message, $readiness, previous: $exception);
  }
}
