<?php

namespace WebBlocks\Cms\Queries;

use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use WebBlocks\Cms\Models\BlockType;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\PageSlot;
use WebBlocks\Cms\Models\SharedSlot;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Policies\AppearancePolicy;
use WebBlocks\Cms\Support\Access\CmsAuthorization;
use WebBlocks\Cms\Support\Appearance\BlockStyleCatalog;
use WebBlocks\Cms\Support\SharedSlots\SharedSlotSchema;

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

  public function regions(Request $request, Site $site): array
  {
    $acl = app(CmsAuthorization::class);
    $canRead = $acl->allows($request->user(), 'cms.shared-slots.read', $site->id);
    $canEdit = $canRead && $acl->allows($request->user(), 'cms.shared-slots.update-content', $site->id);
    $schema = app(SharedSlotSchema::class);
    $result = [];
    foreach (['header', 'footer'] as $name) {
      $sources = collect();
      if ($canRead && $schema->sharedSlotsTableExists()) {
        $sources = SharedSlot::query()->where('site_id', $site->id)
          ->where(function ($query) use ($site, $name): void {
            $query->where('slot_name', $name)->orWhereHas('pageSlots', fn ($slots) => $slots
              ->where('source_type', PageSlot::SOURCE_TYPE_SHARED_SLOT)
              ->whereHas('slotType', fn ($types) => $types->where('slug', $name))
              ->whereHas('page', fn ($pages) => $pages->where('site_id', $site->id)->where('page_type', '!=', Page::TYPE_SHARED_SLOT_SOURCE)));
          })->withCount(['pageSlots as usage_count' => fn ($slots) => $slots
            ->where('source_type', PageSlot::SOURCE_TYPE_SHARED_SLOT)
            ->whereHas('slotType', fn ($types) => $types->where('slug', $name))
            ->whereHas('page', fn ($pages) => $pages->where('site_id', $site->id)->where('page_type', '!=', Page::TYPE_SHARED_SLOT_SOURCE))])
          ->orderByDesc('is_active')->orderBy('name')->orderBy('id')->get();
      }
      $result[$name] = ['sources' => $sources, 'canRead' => $canRead, 'canEdit' => $canEdit];
    }

    return $result;
  }
}
