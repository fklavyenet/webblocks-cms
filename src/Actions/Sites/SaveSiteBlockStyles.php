<?php

namespace WebBlocks\Cms\Actions\Sites;

use Illuminate\Support\Facades\DB;
use WebBlocks\Cms\Models\BlockType;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Support\Appearance\BlockStyleCatalog;
use WebBlocks\Cms\Support\Appearance\BlockStyles;
use WebBlocks\Cms\Support\PublicRendering\RequestMemo;
use WebBlocks\Cms\Support\Sites\SiteAssetStore;

final class SaveSiteBlockStyles
{
  public function execute(Site $site, BlockType $type, array $values, int $expected, string $dependencies, ?int $actorId, bool $resetType = false): int
  {
    return app(SiteAssetStore::class)->mutate($site, fn () => DB::transaction(function () use ($site, $type, $values, $expected, $dependencies, $actorId, $resetType): int {
      $site = Site::query()->lockForUpdate()->findOrFail($site->id);
      app(RequestMemo::class)->clear();
      $styles = app(BlockStyles::class);
      abort_unless($styles->revision($site) === $expected && hash_equals($styles->dependencies($site), $dependencies), 409, __('webblocks-cms::appearance.stale'));
      $fields = app(BlockStyleCatalog::class)->fields($type->id);
      abort_if($fields->isEmpty() && ! $resetType, 422);
      $validated = $styles->validate($site, $fields, $values);
      if ($resetType) {
        $owned = DB::table('wbcms_style_contexts as contexts')->join('wbcms_style_properties as properties', 'properties.id', '=', 'contexts.property_id')
          ->where('properties.block_type_id', $type->id)->pluck('contexts.id')->all();
        $validated = array_replace(array_fill_keys($owned, null), $validated);
      }
      $old = $styles->values($site);
      $changed = array_filter($validated, fn ($row, $id) => $styles->value($old->get($id)) !== $styles->value($row ? (object) $row : null), ARRAY_FILTER_USE_BOTH);
      if ($changed === []) {
        return $expected;
      }
      $revision = $expected + 1;
      DB::table('wbcms_site_style_state')->updateOrInsert(['site_id' => $site->id], ['revision' => $revision, 'updated_by' => $actorId, 'updated_at' => now()]);
      foreach ($changed as $id => $row) {
        $query = DB::table('wbcms_site_style_values')->where('site_id', $site->id)->where('context_id', $id);
        if ($row === null) {
          $query->delete();
        } else {
          DB::table('wbcms_site_style_values')->updateOrInsert(['site_id' => $site->id, 'context_id' => $id], $row + ['revision' => $revision]);
        }
      }
      DB::table('wbcms_site_style_events')->insert(['site_id' => $site->id, 'revision' => $revision, 'block_type' => $type->slug, 'actor_id' => $actorId, 'changed_count' => count($changed), 'dependencies' => $dependencies, 'created_at' => now()]);
      app(RequestMemo::class)->clear();

      return $revision;
    }, 3));
  }
}
