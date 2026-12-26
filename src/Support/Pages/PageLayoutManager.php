<?php

namespace WebBlocks\Cms\Support\Pages;

use Illuminate\Support\Collection;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\PageLayout;
use WebBlocks\Cms\Models\PageLayoutSlot;
use WebBlocks\Cms\Models\SlotType;
use WebBlocks\Cms\Support\Database\RequestSchema;
use WebBlocks\Cms\Support\PublicRendering\RequestMemo;

class PageLayoutManager
{
  public function tableExists(): bool
  {
    return $this->tableAvailable(new PageLayout);
  }

  public function activeHandles(): array
  {
    if (! $this->tableExists()) {
      return collect(PageLayoutCatalog::definitions())->where('is_active', true)->pluck('handle')->all();
    }

    return PageLayout::query()
      ->where('is_active', true)
      ->where('handle', '!=', 'article')
      ->orderBy('sort_order')
      ->orderBy('name')
      ->pluck('handle')
      ->all();
  }

  public function findByHandle(?string $handle, bool $includeInactive = true): ?PageLayout
  {
    $normalized = Page::normalizePublicShellHandle($handle);

    if (! $this->tableExists()) {
      return null;
    }

    $layout = app(RequestMemo::class)->remember('layout.graph', [
      ...$this->connectionIdentity(new PageLayout), $normalized, $includeInactive,
    ], function () use ($normalized, $includeInactive): ?PageLayout {
      $layout = PageLayout::query()
        ->when($this->slotsTableExists(), fn ($query) => $query->with('layoutSlots'))
        ->when(! $includeInactive, fn ($query) => $query->where('is_active', true))
        ->where('handle', $normalized)->first();
      if ($layout?->relationLoaded('layoutSlots')) {
        app(SlotTypeLookup::class)->hydrate($layout->layoutSlots);
      }

      return $layout;
    });

    if ($layout === null) {
      return null;
    }

    // Preserve fresh-model semantics for callers that edit a returned graph.
    $copy = clone $layout;
    if ($layout->relationLoaded('layoutSlots')) {
      $copy->setRelation('layoutSlots', $layout->layoutSlots->map(function (PageLayoutSlot $slot) {
        $copy = clone $slot;
        if ($slot->relationLoaded('slotType')) {
          $copy->setRelation('slotType', $slot->slotType === null ? null : clone $slot->slotType);
        }

        return $copy;
      }));
    }

    return $copy;
  }

  public function handlesForPageSettings(?Page $page): array
  {
    $handles = array_values(array_unique(array_filter([
      ...$this->activeHandles(),
      $page?->publicShellPreset(),
    ], fn (?string $handle): bool => filled($handle) && $handle !== 'dashboard')));

    if (in_array('docs', $handles, true)) {
      $handles[] = 'dashboard';
    }

    return $handles;
  }

  public function layoutSettings(mixed $handle): array
  {
    return ['public_shell' => Page::normalizePublicShellHandle($handle)];
  }

  public function slotsTableExists(): bool
  {
    return $this->tableAvailable(new PageLayoutSlot);
  }

  private function connectionIdentity(PageLayout|PageLayoutSlot|SlotType $model): array
  {
    $connection = $model->getConnection();

    return [$connection->getName(), $connection->getDatabaseName(), $model->getTable()];
  }

  private function tableAvailable(PageLayout|PageLayoutSlot $model): bool
  {
    return app(RequestMemo::class)->remember('layout.schema', $this->connectionIdentity($model),
      fn () => app(RequestSchema::class)->hasTable($model->getTable(), $model->getConnection()));
  }

  private function slotTypeForSlug(string $slug): ?SlotType
  {
    $type = app(RequestMemo::class)->remember('layout.slot-type', [
      ...$this->connectionIdentity(new SlotType), $slug,
    ], fn () => SlotType::query()->where('slug', $slug)->first());

    return $type === null ? null : clone $type;
  }

  public function resolveShellType(?string $handle): string
  {
    $normalized = Page::normalizePublicShellHandle($handle);
    if ($normalized === 'columns') {
      return 'columns';
    }

    $layout = $this->findByHandle($normalized);

    if ($layout) {
      $managedShellType = $this->inferManagedShellType($this->managedSlotsForHandle($normalized));

      if ($managedShellType !== null) {
        return $managedShellType;
      }

      return Page::normalizePublicShellType($layout->shell_type);
    }

    $fallback = PageLayoutCatalog::fallback($normalized);

    if ($fallback) {
      return Page::normalizePublicShellType($fallback['shell_type'] ?? 'default');
    }

    return Page::normalizePublicShellType($normalized);
  }

  private function inferManagedShellType(Collection $slots): ?string
  {
    if ($slots->isEmpty()) {
      return null;
    }

    $hasDocsSidebar = $slots->contains(function (PageLayoutSlot $slot) {
      $slotName = LayoutMarkup::normalizeSlotName($slot->slot_name) ?? LayoutMarkup::normalizeSlotName($slot->slotType?->slug);
      $classes = LayoutMarkup::normalizeTokenList($slot->css_classes);

      return $slotName === 'sidebar'
        && ($slot->html_id === 'docsSidebar' || str_contains((string) $classes, 'wb-sidebar'));
    });

    $hasDocsMain = $slots->contains(function (PageLayoutSlot $slot) {
      $slotName = LayoutMarkup::normalizeSlotName($slot->slot_name) ?? LayoutMarkup::normalizeSlotName($slot->slotType?->slug);
      $classes = LayoutMarkup::normalizeTokenList($slot->css_classes);

      return $slotName === 'main'
        && str_contains((string) $classes, 'wb-dashboard-main');
    });

    return ($hasDocsSidebar || $hasDocsMain) ? 'docs' : 'default';
  }

  public function slotsInPublicOrder(Page $page, Collection $slots, callable $slug): Collection
  {
    $positions = array_flip($this->orderedSlotSlugsForHandle($page->publicShellPreset()));
    $shell = $page->resolvedPublicShellType();

    return $slots->sortBy(function ($slot) use ($slug, $positions, $shell) {
      $name = $slug($slot);
      $fixed = match ($shell) {
        'docs' => ['sidebar', 'header', 'main', 'footer'],
        'columns' => ['header', 'sidebar-left', 'main', 'sidebar-right', 'footer'],
        default => [],
      };

      if ($fixed !== []) {
        $order = array_search($name, $fixed, true);

        return sprintf('%010d-%010d-%s', $order === false ? 9999 : $order, $positions[$name] ?? 9999, $name);
      }

      return $positions === [] ? '' : sprintf('%010d-%s', $positions[$name] ?? 9999, $name);
    })->values();
  }

  public function bodyClassForHandle(?string $handle): ?string
  {
    $normalized = Page::normalizePublicShellHandle($handle);
    $layout = $this->findByHandle($normalized);

    if ($layout) {
      return LayoutMarkup::normalizeTokenList($layout->body_class);
    }

    return LayoutMarkup::normalizeTokenList(PageLayoutCatalog::fallback($normalized)['body_class'] ?? null);
  }

  public function managedSlotsForHandle(?string $handle, bool $includeInactive = false): Collection
  {
    $normalized = Page::normalizePublicShellHandle($handle);
    $layout = $this->findByHandle($normalized, includeInactive: true);

    if ($layout && $this->slotsTableExists()) {
      $slots = $layout->relationLoaded('layoutSlots')
        ? $layout->layoutSlots
        : $layout->layoutSlots()->with('slotType')->get();

      $resolvedSlots = $slots
        ->when(! $includeInactive, fn (Collection $collection) => $collection->where('is_active', true))
        ->sortBy(fn (PageLayoutSlot $slot) => sprintf('%010d-%s', (int) $slot->sort_order, $slot->slot_name))
        ->values();

      if ($resolvedSlots->isNotEmpty()) {
        return $resolvedSlots;
      }
    }

    $fallback = PageLayoutCatalog::fallback($normalized);

    $managedSlots = $fallback
      ? $this->managedSlotsFromDefinitions($fallback['managed_slots'] ?? [], $includeInactive)
      : collect();

    if ($managedSlots->isNotEmpty()) {
      return $managedSlots;
    }

    if ($layout) {
      $legacySlots = $this->syntheticSlotsFromSlugs($this->legacySlotSchemaForLayout($layout));

      if ($legacySlots->isNotEmpty()) {
        return $legacySlots;
      }
    }

    if (! $fallback) {
      return collect();
    }

    return $this->syntheticSlotsFromSlugs(array_values(array_filter($fallback['slot_schema'] ?? [])));
  }

  public function slotDefinitionForPageSlot(Page $page, string $slotSlug): ?PageLayoutSlot
  {
    $normalizedSlug = LayoutMarkup::normalizeSlotName($slotSlug);

    if (! $normalizedSlug) {
      return null;
    }

    return $this->managedSlotsForHandle($page->publicShellPreset())
      ->first(function (PageLayoutSlot $slot) use ($normalizedSlug) {
        return in_array($normalizedSlug, array_filter([
          LayoutMarkup::normalizeSlotName($slot->slot_name),
          LayoutMarkup::normalizeSlotName($slot->slotType?->slug),
        ]), true);
      });
  }

  public function orderedSlotSlugsForHandle(?string $handle): array
  {
    $managed = $this->managedSlotsForHandle($handle)
      ->map(fn (PageLayoutSlot $slot) => LayoutMarkup::normalizeSlotName($slot->slot_name) ?? LayoutMarkup::normalizeSlotName($slot->slotType?->slug))
      ->filter()
      ->values();

    if ($managed->isNotEmpty()) {
      return $managed->all();
    }

    $layout = $this->findByHandle(Page::normalizePublicShellHandle($handle), includeInactive: true);

    if ($layout) {
      return $this->legacySlotSchemaForLayout($layout);
    }

    return array_values(array_filter(PageLayoutCatalog::fallback(Page::normalizePublicShellHandle($handle))['slot_schema'] ?? []));
  }

  private function syntheticSlotsFromSlugs(array $slotSlugs): Collection
  {
    return collect($slotSlugs)
      ->values()
      ->map(function (mixed $slotSlug, int $index) {
        $normalizedSlotSlug = LayoutMarkup::normalizeSlotName($slotSlug);

        if (! $normalizedSlotSlug) {
          return null;
        }

        $slotType = $this->slotTypeForSlug($normalizedSlotSlug);
        $layoutSlot = new PageLayoutSlot([
          'slot_name' => $normalizedSlotSlug,
          'label' => $slotType?->name ?? str($normalizedSlotSlug)->headline()->toString(),
          'is_required' => false,
          'is_active' => true,
          'is_system' => true,
          'sort_order' => $index,
        ]);

        if ($slotType) {
          $layoutSlot->slot_type_id = $slotType->id;
          $layoutSlot->setRelation('slotType', $slotType);
        }

        return $layoutSlot;
      })
      ->filter()
      ->values();
  }

  private function legacySlotSchemaForLayout(PageLayout $layout): array
  {
    return array_values(array_filter(is_array($layout->slot_schema) ? $layout->slot_schema : []));
  }

  private function managedSlotsFromDefinitions(array $definitions, bool $includeInactive): Collection
  {
    return collect($definitions)
      ->filter(fn (array $slot) => $includeInactive || ($slot['is_active'] ?? true))
      ->map(function (array $slot) {
        $slotTypeSlug = $slot['slot_type_slug'] ?? $slot['slot_name'];
        $layoutSlot = new PageLayoutSlot([
          'slot_name' => $slot['slot_name'],
          'label' => $slot['label'] ?? null,
          'description' => $slot['description'] ?? null,
          'html_element' => $slot['html_element'] ?? 'div',
          'html_id' => $slot['html_id'] ?? null,
          'css_classes' => $slot['css_classes'] ?? null,
          'before_html' => $slot['before_html'] ?? null,
          'start_html' => $slot['start_html'] ?? null,
          'end_html' => $slot['end_html'] ?? null,
          'after_html' => $slot['after_html'] ?? null,
          'is_required' => (bool) ($slot['is_required'] ?? false),
          'is_active' => (bool) ($slot['is_active'] ?? true),
          'is_system' => (bool) ($slot['is_system'] ?? true),
          'sort_order' => (int) ($slot['sort_order'] ?? 0),
        ]);

        $layoutSlot->setRelation('slotType', $this->slotTypeForSlug($slotTypeSlug)
          ?? new SlotType([
            'slug' => $slotTypeSlug,
            'name' => $slot['label'] ?? str($slot['slot_name'] ?? 'main')->headline()->toString(),
          ]));

        return $layoutSlot;
      })
      ->values();
  }

  public function labelForHandle(?string $handle): string
  {
    $normalized = Page::normalizePublicShellHandle($handle);
    $layout = $this->findByHandle($normalized);

    if ($layout) {
      return $layout->name;
    }

    $fallback = PageLayoutCatalog::fallback($normalized);

    if ($fallback) {
      return $fallback['name'];
    }

    return 'Legacy Layout ('.$normalized.')';
  }

  public function pageSelectionOptions(?string $currentHandle = null): array
  {
    $currentHandle = Page::normalizePublicShellHandle($currentHandle);
    $layouts = $this->ordered(activeOnly: true)->reject(fn (array $layout) => $layout['handle'] === 'article')->map(fn (array $layout) => [
      'value' => $layout['handle'],
      'label' => $layout['name'],
      'description' => $layout['description'],
      'inactive' => false,
      'legacy' => false,
    ])->values();

    if ($currentHandle === '') {
      return $layouts->all();
    }

    if ($layouts->contains(fn (array $option) => $option['value'] === $currentHandle)) {
      return $layouts->all();
    }

    $matchedLayout = $this->layoutArray($currentHandle, includeInactive: true);

    if ($matchedLayout) {
      $layouts->push([
        'value' => $matchedLayout['handle'],
        'label' => $matchedLayout['name'].(! ($matchedLayout['is_active'] ?? true) ? ' (inactive)' : ''),
        'description' => $matchedLayout['description'] ?? null,
        'inactive' => ! ($matchedLayout['is_active'] ?? true),
        'legacy' => false,
      ]);

      return $layouts->all();
    }

    $layouts->push([
      'value' => $currentHandle,
      'label' => 'Current Legacy Layout ('.$currentHandle.')',
      'description' => 'This page still uses a layout handle that is not defined on this install.',
      'inactive' => false,
      'legacy' => true,
    ]);

    return $layouts->all();
  }

  public function sharedSlotSelectionOptions(?string $currentHandle = null): array
  {
    return $this->pageSelectionOptions($currentHandle);
  }

  public function ordered(bool $activeOnly = false, bool $includeInactiveCurrent = false): Collection
  {
    if (! $this->tableExists()) {
      return collect(PageLayoutCatalog::definitions())
        ->when($activeOnly, fn (Collection $collection) => $collection->where('is_active', true))
        ->sortBy(fn (array $layout) => sprintf('%010d-%s', (int) ($layout['sort_order'] ?? 0), $layout['name'] ?? ''))
        ->values();
    }

    return PageLayout::query()
      ->when($activeOnly, fn ($query) => $query->where('is_active', true))
      ->orderBy('sort_order')
      ->orderBy('name')
      ->get()
      ->map(fn (PageLayout $layout) => [
        'id' => $layout->id,
        'handle' => $layout->handle,
        'name' => $layout->name,
        'description' => $layout->description,
        'is_system' => $layout->is_system,
        'is_active' => $layout->is_active,
        'sort_order' => $layout->sort_order,
        'body_class' => $layout->body_class,
        'shell_type' => $layout->shell_type,
        'slot_schema' => $layout->slot_schema,
        'wrapper_schema' => $layout->wrapper_schema,
      ])
      ->values();
  }

  private function layoutArray(string $handle, bool $includeInactive = true): ?array
  {
    $layout = $this->findByHandle($handle, $includeInactive);

    if ($layout) {
      return [
        'id' => $layout->id,
        'handle' => $layout->handle,
        'name' => $layout->name,
        'description' => $layout->description,
        'is_system' => $layout->is_system,
        'is_active' => $layout->is_active,
        'sort_order' => $layout->sort_order,
        'body_class' => $layout->body_class,
        'shell_type' => $layout->shell_type,
        'slot_schema' => $layout->slot_schema,
        'wrapper_schema' => $layout->wrapper_schema,
      ];
    }

    return PageLayoutCatalog::fallback($handle);
  }
}
