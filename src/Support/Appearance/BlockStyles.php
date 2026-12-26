<?php

namespace WebBlocks\Cms\Support\Appearance;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Support\Blocks\NavbarLogo;
use WebBlocks\Cms\Support\PublicRendering\RequestMemo;
use WebBlocks\Cms\Support\PublicRendering\SiteAssetResolver;
use WebBlocks\Cms\Support\Sites\SiteAssetStore;
use WebBlocks\Cms\Support\Sites\SiteFontStore;
use WebBlocks\Cms\Support\Theme\BrandPalette;
use WebBlocks\Cms\Support\Theme\InstalledFonts;
use WebBlocks\Cms\Support\Theme\PublicThemes;

final class BlockStyles
{
  public function __construct(private readonly BlockStyleCatalog $catalog, private readonly RequestMemo $memo) {}

  public function revision(Site $site): int
  {
    return $this->catalog->ready() ? (int) DB::table('wbcms_site_style_state')->where('site_id', $site->id)->value('revision') : 0;
  }

  public function values(Site $site): Collection
  {
    return $this->memo->remember('block-styles.values', [$site->id], fn () => $this->catalog->ready()
      ? DB::table('wbcms_site_style_values')->where('site_id', $site->id)->get()->keyBy('context_id') : collect());
  }

  public function defaults(Site $site, ?int $themeVersionId = null): Collection
  {
    $connection = DB::connection();
    $rows = $this->memo->remember('block-styles.defaults', [
      $connection->getName(), $connection->getDatabaseName(), $connection->getTablePrefix(),
      $site->id, $themeVersionId, $site->resolvedPublicThemePreset(),
    ], fn () => DB::table('wbcms_style_defaults as defaults')
      ->join('wbcms_style_profiles as profiles', 'profiles.id', '=', 'defaults.profile_id')
      ->when($themeVersionId, fn ($query, $id) => $query->where('profiles.theme_version_id', $id), fn ($query) => $query->where('profiles.preset', $site->resolvedPublicThemePreset()))
      ->get(['defaults.*'])->keyBy('context_id'));

    return $rows->map(fn ($row) => clone $row);
  }

  public function dependencies(Site $site): string
  {
    $current = app(PublicThemes::class)->ready() ? app(PublicThemes::class)->current($site) : null;

    return hash('sha256', serialize([
      $this->revision($site), $current?->id, $current?->theme_version_id,
      app(SlotColors::class)->values($site), app(SlotColors::class)->slots($site)->map->only(['id', 'slug', 'name'])->all(),
      $site->resolvedPublicThemePreset(), $site->brandPalette(),
      app(SiteAssetResolver::class)->cssPathFor($site), $this->fonts($site),
      $this->fontChecksums($site),
      $this->catalog->fields()->all(),
      $this->catalog->ready() ? DB::table('wbcms_style_defaults')->orderBy('id')->get()->all() : [],
    ]));
  }

  public function retainedValues(Site $site, ?int $typeId = null): Collection
  {
    $fields = $this->catalog->fields();
    $unsupported = $this->values($site)->filter(fn ($row) => ! $fields->has($row->context_id) || $fields->get($row->context_id)->value_kind !== $row->value_kind)->keys();
    if ($unsupported->isEmpty()) {
      return collect();
    }

    return DB::table('wbcms_site_style_values as values')->join('wbcms_style_contexts as contexts', 'contexts.id', '=', 'values.context_id')
      ->join('wbcms_style_properties as properties', 'properties.id', '=', 'contexts.property_id')
      ->join('wbcms_block_types as types', 'types.id', '=', 'properties.block_type_id')
      ->where('values.site_id', $site->id)->whereIn('values.context_id', $unsupported->all())
      ->when($typeId, fn ($q) => $q->where('properties.block_type_id', $typeId))
      ->get(['values.*', 'properties.property_key', 'types.slug']);
  }

  private function fontChecksums(Site $site): array
  {
    return $this->memo->remember('block-styles.font-checksums', [$site->id], function () use ($site): array {
      $result = [];
      foreach (app(SiteFontStore::class)->all($site) as $font) {
        $result[$font['filename']] = @hash_file('sha256', public_path(ltrim($font['public_path'], '/')));
      }

      return $result;
    });
  }

  public function fonts(Site $site): array
  {
    return $this->memo->remember('block-styles.fonts', [$site->id], function () use ($site): array {
      $css = app(SiteAssetStore::class)->read($site, 'css')['contents'];
      $theme = app(PublicThemes::class)->ready() ? app(PublicThemes::class)->current($site) : null;
      if ($theme?->theme_version_id) {
        $css .= "\n".DB::table('wbcms_theme_assets')->where('theme_version_id', $theme->theme_version_id)->where('path', 'theme.css')->value('contents');
      }

      return InstalledFonts::options($css, systemLabels: [
        InstalledFonts::SYSTEM_SANS => __('webblocks-cms::admin-feedback.panel_copy.font_sans'),
        InstalledFonts::SYSTEM_SERIF => __('webblocks-cms::admin-feedback.panel_copy.font_serif'),
        InstalledFonts::SYSTEM_MONOSPACE => __('webblocks-cms::admin-feedback.panel_copy.font_monospace'),
      ]);
    });
  }

  public function validate(Site $site, Collection $fields, array $values): array
  {
    if (count($values) > 1000) {
      $this->invalid('values');
    }
    $result = [];
    foreach ($values as $id => $value) {
      $field = $fields->get($id);
      if (! $field || (! is_string($value) && ! is_numeric($value) && $value !== null)) {
        $this->invalid('values.'.$id);
      }
      if ($value === null || $value === '') {
        $result[(int) $id] = null;

        continue;
      }
      $retained = $this->values($site)->get($id);
      $retainedFont = $field->value_kind === 'font' && $retained?->value_kind === 'font' && $this->value($retained) === $value;
      $result[(int) $id] = $this->typed($retainedFont ? null : $site, $field, $value, 'values.'.$id);
    }

    return $result;
  }

  public function typed(?Site $site, object $field, mixed $value, string $error = 'values'): array
  {
    $row = ['value_kind' => $field->value_kind, 'colour_value' => null, 'number_value' => null, 'text_value' => null, 'boolean_value' => null];
    switch ($field->value_kind) {
      case 'colour':
        if (! is_string($value) || ! preg_match('/\A#[0-9a-fA-F]{6}\z/', $value)) {
          $this->invalid($error);
        }
        $row['colour_value'] = strtolower($value);
        break;
      case 'number':
        [$css, $kind, $unit, $hardMin, $hardMax] = BlockStyleCatalog::BINDINGS[$field->binding_key];
        if (! is_numeric($value) || ! is_finite((float) $value)
          || (float) $value < max($hardMin, $field->minimum ?? $hardMin)
          || (float) $value > min($hardMax, $field->maximum ?? $hardMax)) {
          $this->invalid($error);
        }
        $step = (float) ($field->step ?? 0.001);
        if ($step > 0 && abs(((float) $value - (float) ($field->minimum ?? $hardMin)) / $step - round(((float) $value - (float) ($field->minimum ?? $hardMin)) / $step)) > 0.00001) {
          $this->invalid($error);
        }
        $row['number_value'] = round((float) $value, 3);
        break;
      case 'font':
        if (! is_string($value) || mb_strlen($value) > 180 || BrandPalette::normalizeFontStack($value) !== $value
          || ($site && ! array_key_exists($value, $this->fonts($site)))) {
          $this->invalid($error);
        }
        $row['text_value'] = $value;
        break;
      case 'option':
        $allowed = BlockStyleCatalog::OPTIONS[$field->binding_key] ?? [];
        if (! in_array($value, $allowed, true) || ! in_array($value, array_column($field->options, 'value'), true)) {
          $this->invalid($error);
        }
        $row['text_value'] = $value;
        break;
      default:
        $this->invalid($error);
    }

    return $row;
  }

  public function value(?object $row): ?string
  {
    if (! $row) {
      return null;
    }

    return match ($row->value_kind) {
      'colour' => $row->colour_value,
      'number' => rtrim(rtrim(number_format((float) $row->number_value, 3, '.', ''), '0'), '.'),
      default => $row->text_value,
    };
  }

  /** Only known renderer bindings are emitted. Invalid retained data remains inert. */
  public function css(?Site $site, array $candidate = [], ?array $theme = null, ?string $previewState = null): string
  {
    if (! $site || ! $this->catalog->ready()) {
      return '';
    }
    $values = $this->values($site)->all();
    $defaults = $this->defaults($site, $theme['version_id'] ?? null)->all();
    foreach ($candidate as $id => $value) {
      if ($value === null) {
        unset($values[$id]);
      } else {
        $values[$id] = (object) $value;
      }
    }
    if ($defaults === [] && $values === []) {
      return '';
    }
    $fields = $this->catalog->renderFields();
    $css = '';
    $records = [];
    $rules = [];
    foreach ([$defaults, $values] as $layer => $rows) {
      uksort($rows, function ($left, $right) use ($fields): int {
        $rank = static fn ($field) => [$field?->mode !== 'all', $field?->variant !== 'all', $field?->viewport !== 'all', $field?->state !== 'normal', (int) $field?->context_id];

        return $rank($fields->get($left)) <=> $rank($fields->get($right));
      });
      foreach ($rows as $id => $row) {
        $records[] = [$id, $row, $layer];
      }
    }
    foreach ($records as [$id, $row, $layer]) {
      $field = $fields->get($id);
      if (! $field || $row->value_kind !== $field->value_kind) {
        continue;
      }
      try {
        $validated = $this->typed($layer === 0 ? null : $site, $field, $this->value($row));
      } catch (ValidationException) {
        continue;
      }
      $value = $this->value((object) $validated).$field->unit;
      $target = '[data-wb-style="'.$field->slug.'.'.$field->part_key.'"]';
      if ($field->variant !== 'all') {
        $target .= '[data-wb-style-variant="'.$field->variant.'"]';
      }
      if (in_array($field->binding_key, $this->catalog->guardedBindings($field->slug), true)) {
        $target .= ':not([data-wb-style-explicit~="'.$field->binding_key.'"])';
      }
      $target .= match ($field->state === $previewState ? 'normal' : $field->state) {
        'normal' => '', 'disabled' => ':is(:disabled,[aria-disabled="true"])',
        default => ':'.$field->state,
      };
      $property = BlockStyleCatalog::BINDINGS[$field->binding_key][0];
      $selector = '.wb-public-body '.$target;
      $prefix = '';
      $suffix = '';
      if ($field->mode !== 'all') {
        $selector = ':where(html[data-mode="'.$field->mode.'"]) '.$selector;
      }
      if ($field->viewport !== 'all') {
        $prefix = '@media('.($field->viewport === 'narrow' ? 'max-width:767px' : 'min-width:768px').'){';
        $suffix = '}';
      }
      $auto = $field->mode === 'all' ? null : [$prefix.'@media(prefers-color-scheme:'.$field->mode.'){', ':where(html[data-mode="auto"]) .wb-public-body '.$target, '}'.$suffix];
      if (array_key_exists($field->binding_key, NavbarLogo::WIDTHS)) {
        $logoMedia = '@media'.NavbarLogo::media($field->binding_key).'{';
        $prefix = $logoMedia.$prefix;
        $suffix .= '}';
        $value .= ';'.NavbarLogo::IMAGE_DECLARATIONS;
        if ($auto) {
          $auto = [$logoMedia.$auto[0], $auto[1], $auto[2].'}'];
        }
      }
      $rules[] = [$prefix, $selector, $suffix, $property, $value, $layer, $auto];
    }

    // Merge only adjacent equivalent selector/media/layer contexts. Preserve
    // cascade order, duplicate declarations and shorthand/longhand ordering.
    $previous = null;
    $declarations = '';
    $flush = static function () use (&$css, &$previous, &$declarations): void {
      if ($previous !== null) {
        [$before, $selector, $after, $layer, $auto] = $previous;
        $css .= $before.$selector.'{'.$declarations.'}'.$after."\n";
        if ($auto !== null) {
          $css .= $auto[0].$auto[1].'{'.$declarations.'}'.$auto[2]."\n";
        }
      }
    };
    foreach ($rules as [$before, $selector, $after, $property, $value, $layer, $auto]) {
      $key = [$before, $selector, $after, $layer, $auto];
      if ($key !== $previous) {
        $flush();
        $previous = $key;
        $declarations = '';
      }
      $declarations .= $property.':'.$value.';';
    }
    $flush();

    return $css;
  }

  private function invalid(string $field): never
  {
    throw ValidationException::withMessages([$field => __('webblocks-cms::appearance.invalid_value')]);
  }
}
