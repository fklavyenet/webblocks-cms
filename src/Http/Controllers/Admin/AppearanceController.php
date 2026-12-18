<?php

namespace WebBlocks\Cms\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use WebBlocks\Cms\Actions\Sites\SaveSiteAppearance;
use WebBlocks\Cms\Actions\Sites\SaveSiteBlockStyles;
use WebBlocks\Cms\Http\Requests\Admin\AppearanceRequest;
use WebBlocks\Cms\Models\BlockType;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Policies\AppearancePolicy;
use WebBlocks\Cms\Queries\AppearanceQuery;
use WebBlocks\Cms\Support\Access\CmsAuthorization;
use WebBlocks\Cms\Support\Appearance\BlockStyleCatalog;
use WebBlocks\Cms\Support\Appearance\BlockStylePreviewBuilder;
use WebBlocks\Cms\Support\Appearance\BlockStyles;
use WebBlocks\Cms\Support\Appearance\SlotColors;
use WebBlocks\Cms\Support\Theme\BrandPalette;
use WebBlocks\Cms\Support\Theme\PublicThemes;

final class AppearanceController
{
  public function __construct(private readonly AppearanceQuery $query, private readonly BlockStyleCatalog $catalog, private readonly BlockStyles $styles) {}

  public function index(Request $request): View
  {
    $sites = $this->query->sites($request);
    $site = $sites->firstWhere('id', $request->integer('site')) ?? $sites->first();
    abort_if($request->filled('site') && ! $sites->contains('id', $request->integer('site')), 403);
    $types = $this->query->types();
    $type = $types->firstWhere('id', $request->integer('block_type_id'));
    abort_if($request->filled('block_type_id') && ! $type, 404);
    $mode = in_array($request->query('edit_mode'), ['light', 'dark'], true) ? $request->query('edit_mode') : 'all';
    $state = in_array($request->query('state'), ['hover', 'focus-visible', 'active', 'disabled'], true) ? $request->query('state') : 'normal';
    $variants = $type ? $this->catalog->fields($type->id)->pluck('variant')->unique()->values() : collect(['all']);
    $variant = $request->query('variant') ?: ($type?->slug === 'header' ? 'h2' : 'all');
    abort_unless($variant === 'all' || $variants->contains($variant), 422);
    abort_unless(preg_match('/\A[a-z0-9-]{1,32}\z/', $variant), 422);
    $section = $type || $request->boolean('picker') ? 'blocks' : $request->query('section', 'site');
    $slots = $site ? app(SlotColors::class)->slots($site) : collect();
    if (! $type && ! $request->boolean('picker') && $request->hasSession()) {
      $oldSection = $request->old('appearance_section');
      if (is_string($oldSection)) {
        $section = str_replace('appearance-section-', '', $oldSection);
      }
      foreach ($request->session()->get('errors')?->getBag('default')->keys() ?? [] as $key) {
        if (str_starts_with($key, 'brand_') || $key === 'public_theme_preset') {
          $section = 'site';
          break;
        }
        if (preg_match('/\Aslot_colors\.(\d+)\./', $key, $matches)) {
          $slug = $slots->firstWhere('id', (int) $matches[1])?->slug;
          $section = in_array($slug, ['header', 'footer'], true) ? $slug : 'site';
          break;
        }
      }
    }
    $section = in_array($section, ['site', 'header', 'footer', 'blocks'], true) ? $section : 'site';

    return view('webblocks-cms::admin.appearance.index', [
      'sites' => $sites, 'site' => $site, 'types' => $types, 'type' => $type,
      'section' => $section,
      'regions' => $site ? $this->query->regions($request, $site) : [],
      'canManageTheme' => $site && app(CmsAuthorization::class)->allows($request->user(), 'cms.site-settings.update', $site->id),
      'canReadNavigation' => $site && app(CmsAuthorization::class)->allows($request->user(), 'cms.navigation.read', $site->id),
      'fields' => $type ? $this->catalog->fields($type->id)->where('mode', $mode)->where('state', $state)->where('viewport', 'all')
        ->groupBy('id')->map(fn ($rows) => $rows->firstWhere('variant', $variant) ?? $rows->firstWhere('variant', 'all'))->filter()->keyBy('context_id') : collect(),
      'mode' => $mode, 'state' => $state, 'variant' => $variant, 'variants' => $variants,
      'revision' => $site ? $this->styles->revision($site) : 0,
      'dependencies' => $site ? $this->styles->dependencies($site) : '',
      'values' => $site ? $this->styles->values($site) : collect(),
      'fonts' => $site ? $this->styles->fonts($site) : [],
      'currentTheme' => $site ? app(PublicThemes::class)->current($site) : null,
      'slotColors' => $site ? app(SlotColors::class)->values($site) : [],
      'appearanceSlots' => $slots,
      'slotColorsReady' => app(SlotColors::class)->ready(),
      'styles' => $this->styles,
      'previewSupported' => ! $type || (bool) $type->appearance_supported,
      'retainedValues' => $site ? $this->styles->retainedValues($site, $type?->id) : collect(),
      'canWrite' => $site && (! $type || $type->appearance_supported) && app(AppearancePolicy::class)->allows($request, $site, true),
    ]);
  }

  public function show(AppearanceRequest $request, Site $site, ?BlockType $blockType = null): JsonResponse
  {
    return response()->json(['revision' => $this->styles->revision($site), 'dependencies' => $this->styles->dependencies($site),
      'fields' => $this->catalog->fields($blockType?->id)->values(),
      'values' => $this->styles->values($site)->filter(fn ($row) => $this->catalog->fields($blockType?->id)->has($row->context_id))->values(),
      'retained_values' => $this->styles->retainedValues($site, $blockType?->id),
      'site_settings' => $site->only(SaveSiteAppearance::FIELDS),
      'slots' => app(SlotColors::class)->slots($site)->map->only(['id', 'slug', 'name'])->values(),
      'slot_colors' => (object) app(SlotColors::class)->values($site),
      'theme' => app(PublicThemes::class)->current($site), 'fonts' => $this->styles->fonts($site),
    ])->header('Cache-Control', 'private, no-store');
  }

  public function update(AppearanceRequest $request, Site $site, ?BlockType $blockType = null): RedirectResponse|JsonResponse
  {
    $data = $request->validated();
    $revision = $blockType
      ? app(SaveSiteBlockStyles::class)->execute($site, $blockType, $request->validated('values', []), (int) $data['expected_revision'], $data['dependencies'], $request->user()?->id, $request->boolean('reset_type'))
      : app(SaveSiteAppearance::class)->execute($site, $this->baseValues($site, $data), (int) $data['expected_revision'], $data['dependencies'], $request->user()?->id, $request->validated('slot_colors', []));
    if ($request->expectsJson()) {
      return response()->json(['revision' => $revision, 'dependencies' => $this->styles->dependencies($site->fresh())]);
    }

    $section = str_replace('appearance-section-', '', $request->validated('appearance_section', 'site'));

    return redirect()->route('admin.appearance.index', ['site' => $site->id, 'block_type_id' => $blockType?->id, 'section' => $section, 'edit_mode' => $request->query('edit_mode'), 'state' => $request->query('state'), 'variant' => $request->query('variant')])->with('status', __('webblocks-cms::appearance.saved'));
  }

  public function preview(AppearanceRequest $request, Site $site, ?BlockType $blockType = null): JsonResponse
  {
    abort_unless($this->styles->revision($site) === $request->integer('expected_revision') && hash_equals($this->styles->dependencies($site), $request->validated('dependencies')), 409, __('webblocks-cms::appearance.stale'));
    $builder = app(BlockStylePreviewBuilder::class);
    $type = $blockType;
    $values = [];
    if ($type) {
      $fields = $this->catalog->fields($type->id);
      abort_if($fields->isEmpty(), 422);
      $values = $this->styles->validate($site, $fields, $this->submittedValues($request, $type));
    }
    $candidateSite = clone $site;
    if (! $blockType) {
      $candidateSite->fill($this->baseValues($site, $request->validated()));
    }
    $slotColors = $blockType ? [] : app(SlotColors::class)->validate($site, $request->validated('slot_colors', []));
    $mode = $request->validated('mode', 'light');
    if (! $blockType) {
      return response()->json([
        'current' => $builder->renderSite($site, [], $mode),
        'candidate' => $builder->renderSite($candidateSite, $slotColors, $mode),
      ])->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow');
    }
    $variant = $request->validated('variant', $type->slug === 'header' ? 'h2' : 'default');

    return response()->json([
      'current' => $builder->render($site, $type, [], $mode, $variant, $request->validated('sample_state', 'normal')),
      'candidate' => $builder->render($candidateSite, $type, $values, $mode, $variant, $request->validated('sample_state', 'normal')),
    ])->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow');
  }

  private function baseValues(Site $site, array $data): array
  {
    $data = Arr::only($data, SaveSiteAppearance::FIELDS);
    foreach ($data as $key => &$value) {
      if (str_starts_with($key, 'brand_font_')) {
        if ($value !== null && $value !== '' && ! array_key_exists($value, $this->styles->fonts($site)) && $value !== $site->{$key}) {
          throw ValidationException::withMessages([$key => __('webblocks-cms::appearance.invalid_value')]);
        }
        $value = BrandPalette::normalizeFontStack($value);
      } elseif (str_starts_with($key, 'brand_')) {
        $value = $value === '' ? null : BrandPalette::normalizeColour($value);
      }
    }

    return $data;
  }

  private function submittedValues(AppearanceRequest $request, BlockType $type): array
  {
    $values = $request->validated('values', []);
    if ($request->boolean('reset_type')) {
      $values = array_replace($this->catalog->fields($type->id)->mapWithKeys(fn ($field) => [$field->context_id => null])->all(), $values);
    }

    return $values;
  }
}
