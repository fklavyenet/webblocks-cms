<?php

namespace WebBlocks\Cms\Queries;

use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use WebBlocks\Cms\Models\BlockType;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Policies\AppearancePolicy;
use WebBlocks\Cms\Support\Appearance\BlockStyleCatalog;

final class AppearanceQuery
{
  public function sites(Request $request): Collection
  {
    return Site::query()->primaryFirst()->orderBy('name')
      ->get()->filter(fn ($site) => app(AppearancePolicy::class)->allows($request, $site))->values();
  }

  public function types(): Collection
  {
    $catalog = app(BlockStyleCatalog::class);

    return BlockType::query()->where('status', 'published')->orderBy('name')->get()
      ->map(function ($type) use ($catalog) {
        $type->setAttribute('appearance_supported', $catalog->capabilities($type->slug) !== []);

        return $type;
      })->values();
  }
}
