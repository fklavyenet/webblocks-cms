<?php

namespace WebBlocks\Cms\Actions\Sites;

use Illuminate\Support\Facades\DB;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Support\Appearance\BlockStyles;
use WebBlocks\Cms\Support\Appearance\SlotColors;
use WebBlocks\Cms\Support\Appearance\SlotColorSchema;
use WebBlocks\Cms\Support\PublicRendering\RequestMemo;
use WebBlocks\Cms\Support\Sites\SiteAssetStore;

final class SaveSiteAppearance
{
  public const FIELDS = ['public_theme_preset', 'brand_accent', 'brand_accent_secondary', 'brand_surface', 'brand_text', 'brand_font_heading', 'brand_font_body'];

  public function execute(Site $site, array $data, int $expected, string $dependencies, ?int $actorId, array $slotColors = []): int
  {
    return app(SiteAssetStore::class)->mutate($site, fn () => DB::transaction(function () use ($site, $data, $expected, $dependencies, $actorId, $slotColors): int {
      $site = Site::query()->lockForUpdate()->findOrFail($site->id);
      app(RequestMemo::class)->clear();
      $styles = app(BlockStyles::class);
      abort_unless($styles->revision($site) === $expected && hash_equals($styles->dependencies($site), $dependencies), 409, __('webblocks-cms::appearance.stale'));
      $colors = app(SlotColors::class);
      $validated = $colors->validate($site, $slotColors);
      $old = $colors->values($site);
      $changed = [];
      foreach ($validated as $id => $modes) {
        foreach ($modes as $mode => $properties) {
          $before = $old[$id][$mode] ?? ['background' => null, 'text' => null];
          $after = array_replace($before, $properties);
          if ($before !== $after) {
            $changed[$id][$mode] = $after;
          }
        }
      }
      $site->fill(array_intersect_key($data, array_flip(self::FIELDS)));
      if (! $site->isDirty() && $changed === []) {
        return $expected;
      }
      $count = count($site->getDirty()) + array_sum(array_map('count', $changed));
      app(SaveSite::class)->execute($site->getDirty(), $site);
      $revision = $expected + 1;
      foreach ($changed as $id => $modes) {
        foreach ($modes as $mode => $properties) {
          $key = ['site_id' => $site->id, 'slot_type_id' => $id, 'mode' => $mode];
          if ($properties['background'] === null && $properties['text'] === null) {
            DB::table(SlotColorSchema::TABLE)->where($key)->delete();
          } else {
            DB::table(SlotColorSchema::TABLE)->updateOrInsert($key, $properties + ['revision' => $revision]);
          }
        }
      }
      DB::table('wbcms_site_style_state')->updateOrInsert(['site_id' => $site->id], ['revision' => $revision, 'updated_by' => $actorId, 'updated_at' => now()]);
      DB::table('wbcms_site_style_events')->insert(['site_id' => $site->id, 'revision' => $revision, 'block_type' => 'site', 'actor_id' => $actorId, 'changed_count' => $count, 'dependencies' => $dependencies, 'created_at' => now()]);
      app(RequestMemo::class)->clear();

      return $revision;
    }, 3));
  }
}
