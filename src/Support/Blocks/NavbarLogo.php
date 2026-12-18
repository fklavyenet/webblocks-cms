<?php

namespace WebBlocks\Cms\Support\Blocks;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Support\Appearance\BlockStyleCatalog;
use WebBlocks\Cms\Support\Appearance\BlockStyles;
use WebBlocks\Cms\Support\PublicRendering\RequestMemo;
use WebBlocks\Cms\Support\Theme\PublicThemes;

/** Native logo measurements; placement remains owned by the navbar composition. */
final class NavbarLogo
{
  public const WIDTHS = ['logo_width' => [32, 1600], 'logo_mobile_width' => [32, 600]];

  public const POSITIONS = ['existing', 'left', 'center', 'right'];

  public const IMAGE_DECLARATIONS = 'height:auto;max-height:none;max-width:100%;object-fit:contain;';

  public static function width(Block $block, string $key): ?int
  {
    $value = filter_var($block->setting($key), FILTER_VALIDATE_INT);
    [$minimum, $maximum] = self::WIDTHS[$key];

    return $value !== false && $value >= $minimum && $value <= $maximum ? $value : null;
  }

  public static function media(string $key): string
  {
    return $key === 'logo_mobile_width' ? '(max-width:767px)' : '(min-width:768px)';
  }

  /** Only the already-presented block tree is inspected; no providers are run. */
  public function css(iterable $slots = [], ?Block $sample = null): string
  {
    $blocks = collect($slots)->flatMap(fn ($slot) => $slot['blocks'] ?? []);
    if ($sample) {
      $blocks->push($sample);
    }
    $rules = [];
    $walk = function (Collection $items) use (&$walk, &$rules): void {
      foreach ($items as $block) {
        if (! $block instanceof Block) {
          continue;
        }
        if ($block->typeSlug() === 'navbar-brand' && is_numeric($block->id)) {
          $target = '.wb-public-body [data-wb-cms-logo="'.(int) $block->id.'"]';
          foreach (self::WIDTHS as $key => $limits) {
            if (($width = self::width($block, $key)) !== null) {
              $rules[$block->id.':'.$key] = '@media'.self::media($key).'{'.$target.'{min-width:0;max-width:100%;}'.$target.' picture{max-width:100%;}'.$target.' img{width:'.$width.'px;'.self::IMAGE_DECLARATIONS.'}}';
            }
          }
        }
        if ($block->relationLoaded('children')) {
          $walk(collect($block->getRelation('children')));
        }
      }
    };
    $walk($blocks);

    return implode('', $rules);
  }

  public function hasSizing(Block $block, array $candidate = []): bool
  {
    foreach (self::WIDTHS as $key => $limits) {
      if (self::width($block, $key) !== null) {
        return true;
      }
    }
    $site = $block->renderSite();
    if (! $site) {
      return false;
    }
    $fields = app(BlockStyleCatalog::class)->fields($block->block_type_id)->whereIn('binding_key', array_keys(self::WIDTHS));
    $values = app(BlockStyles::class)->values($site);
    foreach ($fields as $id => $field) {
      if (array_key_exists($id, $candidate) ? $candidate[$id] !== null : $values->has($id)) {
        return true;
      }
      if ($this->defaults($block)->has($id)) {
        return true;
      }
    }

    return false;
  }

  public function position(Block $block, array $candidate = []): string
  {
    $explicit = $block->setting('logo_position');
    if (in_array($explicit, self::POSITIONS, true)) {
      return $explicit;
    }
    $site = $block->renderSite();
    if (! $site) {
      return 'existing';
    }
    $field = app(BlockStyleCatalog::class)->fields($block->block_type_id)->firstWhere('binding_key', 'logo_position');
    if (! $field) {
      return 'existing';
    }
    $styles = app(BlockStyles::class);
    $value = array_key_exists($field->context_id, $candidate)
      ? $candidate[$field->context_id] : $styles->values($site)->get($field->context_id);
    $value ??= $this->defaults($block)->get($field->context_id);
    $position = $styles->value(is_array($value) ? (object) $value : $value);

    return in_array($position, self::POSITIONS, true) ? $position : 'existing';
  }

  /** One direct brand and its siblings form an opt-in navbar composition. */
  public function composition(Collection $children, array $candidate = []): ?array
  {
    $brands = $children->filter(fn ($child) => $child->typeSlug() === 'navbar-brand');
    if ($brands->count() !== 1) {
      return null;
    }
    $brand = $brands->first();
    $position = $this->position($brand, $candidate);
    if ($position === 'existing') {
      return null;
    }

    return ['brand' => $brand, 'position' => $position,
      'others' => $children->reject(fn ($child) => $child === $brand)->values()];
  }

  private function defaults(Block $block): Collection
  {
    $site = $block->renderSite();
    if (! $site || ! app(BlockStyleCatalog::class)->ready()) {
      return collect();
    }
    $theme = app(PublicThemes::class)->render($site, $block->renderPage());

    return app(RequestMemo::class)->remember('navbar-logo.defaults', [$site->id, $theme['version_id'] ?? null, $site->resolvedPublicThemePreset()], fn () => DB::table('wbcms_style_defaults as defaults')
      ->join('wbcms_style_profiles as profiles', 'profiles.id', '=', 'defaults.profile_id')
      ->when($theme['version_id'] ?? null, fn ($query, $id) => $query->where('profiles.theme_version_id', $id), fn ($query) => $query->where('profiles.preset', $site->resolvedPublicThemePreset()))
      ->get(['defaults.*'])->keyBy('context_id'));
  }
}
