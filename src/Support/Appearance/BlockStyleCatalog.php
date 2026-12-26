<?php

namespace WebBlocks\Cms\Support\Appearance;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use WebBlocks\Cms\Models\Block;
use WebBlocks\Cms\Models\BlockType;
use WebBlocks\Cms\Support\Blocks\CoreBlockTypeCatalogSyncer;
use WebBlocks\Cms\Support\Database\RequestSchema;
use WebBlocks\Cms\Support\Plugins\PluginBlockCatalog;
use WebBlocks\Cms\Support\PublicRendering\RequestMemo;
use WebBlocks\Cms\Support\Translations\AdminLocaleResolver;
use WebBlocks\Cms\Support\Translations\CmsTranslator;

/** SQL controls presentation; this registry bounds executable renderer capabilities. */
final class BlockStyleCatalog
{
  public const BINDINGS = [
    'background' => ['background-color', 'colour', '', null, null],
    'text' => ['color', 'colour', '', null, null],
    'border_colour' => ['border-color', 'colour', '', null, null],
    'border_width' => ['border-width', 'number', 'px', 0, 20],
    'border_style' => ['border-style', 'option', '', null, null],
    'radius' => ['border-radius', 'number', 'px', 0, 100],
    'padding' => ['padding', 'number', 'px', 0, 160],
    'font' => ['font-family', 'font', '', null, null],
    'font_size' => ['font-size', 'number', 'px', 8, 160],
    'line_height' => ['line-height', 'number', '', 0.8, 3],
    'alignment' => ['text-align', 'option', '', null, null],
    'gap' => ['gap', 'number', 'px', 0, 120],
    'opacity' => ['opacity', 'number', '', 0, 1],
    // Available to SQL-defined fields without changing the form, validator or renderer.
    'font_weight' => ['font-weight', 'option', '', null, null],
    'letter_spacing' => ['letter-spacing', 'number', 'px', -2, 20],
    'word_spacing' => ['word-spacing', 'number', 'px', 0, 40],
    'max_width' => ['max-width', 'number', 'px', 16, 2400],
    'min_height' => ['min-height', 'number', 'px', 0, 1200],
    'padding_inline' => ['padding-inline', 'number', 'px', 0, 160],
    'padding_block' => ['padding-block', 'number', 'px', 0, 160],
    'margin_block' => ['margin-block', 'number', 'px', 0, 160],
    'row_gap' => ['row-gap', 'number', 'px', 0, 120],
    'column_gap' => ['column-gap', 'number', 'px', 0, 120],
    'border_top_width' => ['border-top-width', 'number', 'px', 0, 20],
    'border_bottom_width' => ['border-bottom-width', 'number', 'px', 0, 20],
    'logo_position' => ['--wb-cms-logo-position', 'option', '', null, null],
    'logo_width' => ['width', 'number', 'px', 32, 1600],
    'logo_mobile_width' => ['width', 'number', 'px', 32, 600],
    'text_decoration' => ['text-decoration', 'option', '', null, null],
  ];

  public const DEFAULT_BINDINGS = ['background', 'text', 'border_colour', 'border_width', 'border_style', 'radius', 'padding', 'font', 'font_size', 'line_height', 'alignment', 'gap', 'opacity'];

  public const OPTIONS = [
    'logo_position' => ['existing', 'left', 'center', 'right'],
    'alignment' => ['start', 'center', 'end', 'justify'],
    'border_style' => ['none', 'solid', 'dashed', 'dotted'],
    'font_weight' => ['100', '200', '300', '400', '500', '600', '700', '800', '900'],
    'text_decoration' => ['none', 'underline', 'overline', 'line-through'],
  ];

  public function ready(): bool
  {
    return app(RequestMemo::class)->remember('block-styles.schema', [], fn () => app(RequestSchema::class)->hasTable('wbcms_site_style_events')
      && app(RequestSchema::class)->hasTable('wbcms_style_option_labels') && Schema::hasColumn('wbcms_style_properties', 'group_order'));
  }

  public function capabilities(string $slug): array
  {
    return app(RequestMemo::class)->remember('block-styles.capabilities', [$slug], fn () => $this->declaredParts($slug));
  }

  /** Native renderers emit a bounded set of explicit-setting markers. Custom
   * renderers retain the conservative per-property guards from the public API. */
  public function guardedBindings(string $slug): array
  {
    return app(RequestMemo::class)->remember('block-styles.guards', [$slug], function () use ($slug): array {
      $native = collect((new CoreBlockTypeCatalogSyncer)->definitions())->contains('slug', $slug);
      $views = dirname(__DIR__, 3).'/resources/views';
      $view = 'webblocks-cms::pages.partials.blocks.'.$slug;
      if (! $native || ! View::exists($view) || realpath(View::getFinder()->find($view)) !== realpath($views.'/pages/partials/blocks/'.$slug.'.blade.php')) {
        return array_keys(self::BINDINGS);
      }
      // A host may override a delegated block partial without replacing its root.
      foreach (View::getFinder()->getHints()['webblocks-cms'] ?? [] as $hint) {
        if (realpath($hint) !== realpath($views) && is_dir($hint.'/pages/partials/blocks')) {
          return array_keys(self::BINDINGS);
        }
      }

      return [...Block::PUBLIC_STYLE_EXPLICIT_BINDINGS, ...($slug === 'navbar-brand' ? ['logo_width', 'logo_mobile_width', 'logo_position'] : [])];
    });
  }

  private function declaredParts(string $slug): array
  {
    $definition = collect((new CoreBlockTypeCatalogSyncer)->definitions())->firstWhere('slug', $slug);
    if (! $definition || $definition['status'] !== 'published') {
      return app(PluginBlockCatalog::class)->enabledDefinitionForCatalogSlug($slug)?->appearanceParts() ?? [];
    }
    $parts = $slug === 'navbar-brand' ? ['root', 'logo'] : ['root'];
    if (in_array($slug, ['card', 'quote', 'hero', 'cta', 'content_header', 'stat-card', 'alert', 'contact_form', 'comments', 'rating', 'column_item', 'feature-item'], true)) {
      $parts = [...$parts, 'title', 'body'];
    }

    return $parts;
  }

  public function sync(): void
  {
    DB::transaction(function (): void {
      $properties = [];
      foreach (BlockType::query()->where('status', 'published')->get() as $type) {
        foreach ($this->capabilities($type->slug) as $groupOrder => $part) {
          foreach ($part === 'logo' ? ['logo_width', 'logo_mobile_width', 'logo_position'] : self::DEFAULT_BINDINGS as $binding) {
            [$css, $kind, $unit, $minimum, $maximum] = self::BINDINGS[$binding];
            if (($type->slug === 'application' && in_array($binding, ['text', 'font', 'font_size', 'line_height', 'alignment'], true))
              || (! in_array($part, ['root', 'logo'], true) && ! in_array($binding, ['text', 'font', 'font_size', 'line_height', 'alignment'], true))
              || ($binding === 'gap' && ! $type->is_container)) {
              continue;
            }
            $properties[] = [
              'block_type_id' => $type->id, 'property_key' => $part.'.'.$binding, 'part_key' => $part,
              'binding_key' => $binding, 'control_key' => $kind, 'value_kind' => $kind,
              'label_key' => $part === 'logo' ? 'navbar-logo.'.match ($binding) {
              'logo_width' => 'desktop_width', 'logo_mobile_width' => 'mobile_width', default => 'position'
              } : 'appearance.fields.'.$binding, 'group_key' => $part, 'group_order' => $groupOrder,
              'minimum' => $minimum, 'maximum' => $maximum, 'step' => in_array($binding, ['line_height', 'opacity'], true) ? 0.1 : 1,
              'unit' => $unit, 'sort_order' => array_search($binding, array_keys(self::BINDINGS), true),
              'owner' => 'core', 'schema_version' => 1, 'is_enabled' => true,
            ];
          }
        }
      }
      foreach (array_chunk($properties, 40) as $chunk) {
        DB::table('wbcms_style_properties')->insertOrIgnore($chunk);
      }
      $ids = DB::table('wbcms_style_properties')->get()->keyBy(fn ($row) => $row->block_type_id.':'.$row->property_key);
      $slugs = BlockType::query()->pluck('slug', 'id');
      $contexts = $options = [];
      foreach ($properties as $property) {
        $id = $ids->get($property['block_type_id'].':'.$property['property_key'])->id;
        $slug = $slugs->get($property['block_type_id']);
        $variants = match ($slug) {
          'header' => $property['binding_key'] === 'font_size' ? ['h1', 'h2', 'h3', 'h4', 'h5', 'h6'] : ['all'],
          'button_link' => ['all', 'primary', 'secondary'],
          default => ['all'],
        };
        foreach ($variants as $variant) {
          foreach ($property['binding_key'] === 'logo_position' ? ['all'] : ['all', 'light', 'dark'] as $mode) {
            foreach ($property['value_kind'] === 'colour' ? ['normal', 'hover', 'focus-visible', 'active'] : ['normal'] as $state) {
              $contexts[] = ['property_id' => $id, 'variant' => $variant, 'mode' => $mode, 'state' => $state, 'viewport' => 'all'];
            }
          }
        }
        foreach (self::OPTIONS[$property['binding_key']] ?? [] as $order => $option) {
          $options[] = ['property_id' => $id, 'value' => $option, 'label_key' => $property['binding_key'] === 'logo_position' ? 'navbar-logo.positions.'.$option : 'appearance.options.'.$option, 'sort_order' => $order];
        }
      }
      foreach (array_chunk($contexts, 100) as $chunk) {
        DB::table('wbcms_style_contexts')->insertOrIgnore($chunk);
      }
      foreach (array_chunk($options, 100) as $chunk) {
        DB::table('wbcms_style_options')->insertOrIgnore($chunk);
      }
    });
    app(RequestMemo::class)->clear();
  }

  public function fields(?int $typeId = null): Collection
  {
    if (! $this->ready()) {
      return collect();
    }

    return app(RequestMemo::class)->remember('block-styles.fields', [], function (): Collection {
      $options = DB::table('wbcms_style_options')->orderBy('sort_order')->get()->groupBy('property_id');
      $labels = DB::table('wbcms_style_labels')->get()->groupBy('property_id');
      $optionLabels = DB::table('wbcms_style_option_labels')->get()->groupBy('option_id');

      return DB::table('wbcms_style_contexts as contexts')->join('wbcms_style_properties as properties', 'properties.id', '=', 'contexts.property_id')
        ->join('wbcms_block_types as types', 'types.id', '=', 'properties.block_type_id')->where('properties.is_enabled', true)->where('types.status', 'published')
        ->orderBy('properties.group_order')->orderBy('properties.group_key')->orderBy('properties.sort_order')->orderBy('contexts.id')
        ->get(['properties.*', 'contexts.id as context_id', 'contexts.mode', 'contexts.state', 'contexts.variant', 'contexts.viewport', 'types.slug'])
        ->filter(fn ($row) => $this->supported($row))
        ->map(function ($row) use ($options, $labels, $optionLabels) {
          $row->options = ($options[$row->id] ?? collect())->map(function ($option) use ($optionLabels) {
            $option->labels = ($optionLabels[$option->id] ?? collect())->all();

            return $option;
          })->all();
          $row->labels = ($labels[$row->id] ?? collect())->all();

          return $row;
        })->keyBy('context_id');
    })->when($typeId !== null, fn ($rows) => $rows->where('block_type_id', $typeId));
  }

  /** Renderer contracts need values and supported contexts, not editor labels. */
  public function renderFields(?int $typeId = null): Collection
  {
    if (! $this->ready()) {
      return collect();
    }
    $memo = app(RequestMemo::class);
    if ($memo->has('block-styles.fields', [])) {
      return $this->fields($typeId);
    }

    $connection = DB::connection();

    return $memo->remember('block-styles.render-fields', [
      $connection->getName(), $connection->getDatabaseName(), $connection->getTablePrefix(), $typeId,
    ], function () use ($typeId): Collection {
      $rows = DB::table('wbcms_style_contexts as contexts')->join('wbcms_style_properties as properties', 'properties.id', '=', 'contexts.property_id')
        ->join('wbcms_block_types as types', 'types.id', '=', 'properties.block_type_id')->where('properties.is_enabled', true)->where('types.status', 'published')
        ->when($typeId !== null, fn ($query) => $query->where('properties.block_type_id', $typeId))
        ->orderBy('properties.group_order')->orderBy('properties.group_key')->orderBy('properties.sort_order')->orderBy('contexts.id')
        ->get(['properties.*', 'contexts.id as context_id', 'contexts.mode', 'contexts.state', 'contexts.variant', 'contexts.viewport', 'types.slug'])
        ->filter(fn ($row) => $this->supported($row));
      $optionIds = $rows->where('value_kind', 'option')->pluck('id')->unique()->all();
      $options = $optionIds === [] ? collect() : DB::table('wbcms_style_options')->whereIn('property_id', $optionIds)
        ->orderBy('sort_order')->get()->groupBy('property_id');

      return $rows->map(function ($row) use ($options) {
        $row->options = ($options[$row->id] ?? collect())->all();
        $row->labels = [];

        return $row;
      })->keyBy('context_id');
    });
  }

  public function supported(object $row): bool
  {
    if (isset(self::BINDINGS[$row->binding_key]) && $row->value_kind === 'number') {
      $minimum = self::BINDINGS[$row->binding_key][3];
      $maximum = self::BINDINGS[$row->binding_key][4];
      if (($row->minimum !== null && (float) $row->minimum < $minimum)
        || ($row->maximum !== null && (float) $row->maximum > $maximum)
        || (float) ($row->minimum ?? $minimum) > (float) ($row->maximum ?? $maximum)
        || ($row->step !== null && (float) $row->step <= 0)) {
        return false;
      }
    }

    return isset(self::BINDINGS[$row->binding_key]) && self::BINDINGS[$row->binding_key][1] === $row->value_kind
      && $row->control_key === $row->value_kind
      && self::BINDINGS[$row->binding_key][2] === $row->unit
      && in_array($row->part_key, $this->capabilities($row->slug), true)
      && ($row->binding_key !== 'logo_position' || ($row->mode === 'all' && $row->state === 'normal' && $row->viewport === 'all' && $row->variant === 'all'))
      && (! str_starts_with($row->binding_key, 'logo_') || ($row->slug === 'navbar-brand' && $row->part_key === 'logo'))
      && in_array($row->mode, ['all', 'light', 'dark'], true)
      && in_array($row->state, ['normal', 'hover', 'focus-visible', 'active', 'disabled'], true)
      && in_array($row->viewport, ['all', 'narrow', 'wide'], true)
      && preg_match('/\A(?:all|[a-z0-9-]{1,32})\z/', $row->variant) === 1;
  }

  public function label(object $record, ?string $locale = null): string
  {
    $locale ??= app(AdminLocaleResolver::class)->locale();
    $translated = collect($record->labels ?? [])->firstWhere('locale', $locale) ?? collect($record->labels ?? [])->firstWhere('locale', 'en');

    return $translated?->label ?? app(CmsTranslator::class)->get($record->label_key, $locale);
  }
}
