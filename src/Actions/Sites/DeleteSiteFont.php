<?php

namespace WebBlocks\Cms\Actions\Sites;

use RuntimeException;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Support\Sites\SiteAssetStore;
use WebBlocks\Cms\Support\Sites\SiteFontStore;

final class DeleteSiteFont
{
  public function __construct(private readonly SiteAssetStore $assets, private readonly SiteFontStore $fonts) {}

  public function execute(Site $site, string $filename, string $expectedChecksum): void
  {
    abort_unless(preg_match('/\A[a-z0-9-]+-[a-f0-9]{64}\.woff2\z/', $filename), 404);
    $this->assets->mutate($site, function () use ($site, $filename, $expectedChecksum): void {
      foreach (['css', 'js'] as $type) {
        $this->assertUnreferenced($this->assets->read($site, $type)['contents'], $filename);
        foreach ($this->assets->revisions($site, $type) as $revision) {
          $this->assertUnreferenced($this->assets->revision($site, $type, $revision['id'])['contents'], $filename);
        }
      }
      $this->fonts->delete($site, $filename, $expectedChecksum);
    });
  }

  private function assertUnreferenced(string $contents, string $filename): void
  {
    $contents = rawurldecode($contents);
    $contents = preg_replace_callback('/\\\\([a-f0-9]{1,6})\s?|\\\\([^\r\n])/i', fn (array $match) => $match[1] !== '' ? mb_chr((int) hexdec($match[1])) : $match[2], $contents);
    if (str_contains($contents, $filename) || str_contains($contents, substr($filename, -70, 64))) {
      throw new RuntimeException(__('webblocks-cms::site-assets.font_in_use'));
    }
  }
}
