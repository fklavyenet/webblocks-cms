<?php

namespace WebBlocks\Cms\Actions\Pages;

use App\Models\User;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\PageAsset;
use WebBlocks\Cms\Support\Pages\PageAssetPathValidator;

final class WritePageAsset
{
  public function save(Page $page, string $type, array $input, ?PageAsset $existing = null, ?User $actor = null, string $source = 'admin', bool $partial = false): PageAsset
  {
    return app(MutatePage::class)->execute($page, function (Page $owner) use ($type, $input, $existing, $partial): PageAsset {
      $asset = $existing ? $owner->pageAssets()->lockForUpdate()->findOrFail($existing->id) : $owner->pageAssets()->make();
      $validator = app(PageAssetPathValidator::class);
      $path = array_key_exists('path', $input) ? $input['path'] : $asset->path;
      $data = $validator->assetData($type, $path, $input, $partial ? $asset : null);
      $asset->fill($data)->save();

      return $asset;
    }, $actor, $source, label: $existing ? 'Page asset updated' : 'Page asset added');
  }

  public function delete(Page $page, PageAsset $asset, ?User $actor = null, string $source = 'admin'): void
  {
    app(MutatePage::class)->execute($page, function (Page $owner) use ($asset): void {
      $owner->pageAssets()->lockForUpdate()->findOrFail($asset->id)->delete();
    }, $actor, $source, label: 'Page asset deleted');
  }
}
