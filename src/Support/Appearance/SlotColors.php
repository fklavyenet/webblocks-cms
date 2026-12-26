<?php

namespace WebBlocks\Cms\Support\Appearance;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Models\SlotType;
use WebBlocks\Cms\Support\Database\RequestSchema;
use WebBlocks\Cms\Support\Pages\LayoutMarkup;
use WebBlocks\Cms\Support\PublicRendering\RequestMemo;

/** Fixed, typed slot colours; selectors and CSS behavior are code-owned. */
final class SlotColors
{
  public const MODES = ['all', 'light', 'dark'];

  public const PROPERTIES = ['background' => 'background-color', 'text' => 'color'];

  public function ready(): bool
  {
    return app(RequestMemo::class)->remember('slot-colors.schema', [], fn () => app(RequestSchema::class)->hasTable(SlotColorSchema::TABLE));
  }

  public function values(Site $site): array
  {
    return app(RequestMemo::class)->remember('slot-colors.values', [$site->id], function () use ($site): array {
      $values = [];
      if ($this->ready()) {
        foreach (DB::table(SlotColorSchema::TABLE)->where('site_id', $site->id)->orderBy('slot_type_id')->orderBy('mode')->get() as $row) {
          $values[$row->slot_type_id][$row->mode] = ['background' => $row->background, 'text' => $row->text];
        }
      }

      return $values;
    });
  }

  public function slots(Site $site): Collection
  {
    return app(RequestMemo::class)->remember('slot-colors.slots', [$site->id], fn () => SlotType::query()
      ->where(function ($query) use ($site): void {
        $query->whereIn('id', DB::table('wbcms_page_slots as slots')->join('wbcms_pages as pages', 'pages.id', '=', 'slots.page_id')->where('pages.site_id', $site->id)->where('pages.page_type', '!=', Page::TYPE_SHARED_SLOT_SOURCE)->select('slots.slot_type_id'));
        if ($this->ready()) {
          // Retain access to settings when a slot is temporarily unused.
          $query->orWhereIn('id', DB::table(SlotColorSchema::TABLE)->where('site_id', $site->id)->select('slot_type_id'));
        }
      })->orderBy('sort_order')->orderBy('id')->get()->filter(fn ($slot) => LayoutMarkup::hasValidSlotName($slot->slug))->values());
  }

  public function validate(Site $site, array $input): array
  {
    if ($input === []) {
      return [];
    }
    if (! $this->ready() || count($input) > 500) {
      $this->invalid('slot_colors');
    }
    $slots = $this->slots($site)->keyBy('id');
    $result = [];
    foreach ($input as $id => $modes) {
      if (! ctype_digit((string) $id) || ! $slots->has($id) || ! is_array($modes) || array_diff(array_keys($modes), self::MODES)) {
        $this->invalid('slot_colors.'.$id);
      }
      foreach ($modes as $mode => $properties) {
        if (! is_array($properties) || array_diff(array_keys($properties), array_keys(self::PROPERTIES))) {
          $this->invalid('slot_colors.'.$id.'.'.$mode);
        }
        foreach ($properties as $property => $value) {
          if ($value !== null && $value !== '' && (! is_string($value) || ! preg_match('/\A#[0-9a-fA-F]{6}\z/', $value))) {
            $this->invalid('slot_colors.'.$id.'.'.$mode.'.'.$property);
          }
          $result[$id][$mode][$property] = $value === null || $value === '' ? null : strtolower($value);
        }
      }
    }

    return $result;
  }

  public function merged(Site $site, array $candidate): array
  {
    return array_replace_recursive($this->values($site), $candidate);
  }

  public function css(?Site $site, array $candidate = []): string
  {
    if (! $site) {
      return '';
    }
    $values = $this->merged($site, $candidate);
    if ($values === []) {
      return '';
    }
    $types = SlotType::query()->whereIn('id', array_keys($values))->get()->keyBy('id');
    $css = '';
    foreach (self::MODES as $mode) {
      foreach ($values as $id => $modes) {
        $slug = $types->get($id)?->slug;
        if (! $slug || ! LayoutMarkup::hasValidSlotName($slug)) {
          continue;
        }
        $declarations = '';
        foreach (self::PROPERTIES as $property => $binding) {
          $value = $modes[$mode][$property] ?? null;
          if (! is_string($value) || ! preg_match('/\A#[0-9a-fA-F]{6}\z/', $value)) {
            continue;
          }
          // Remap inherited semantic text without recolouring explicit block surfaces.
          if ($property === 'text') {
            $declarations .= '--wb-cms-slot-text:'.$value.';--wb-public-text:'.$value.';--wb-text:'.$value.';';
          }
          if ($property === 'background') {
            $declarations .= '--wb-cms-slot-background:'.$value.';';
          }
          $declarations .= $binding.':'.$value.';';
        }
        if ($declarations === '') {
          continue;
        }
        $target = '.wb-public-body [data-wb-slot="'.$slug.'"]';
        // Drawers are siblings of the navbar under the pinned UI contract.
        // Their surface hook carries render ownership without creating a second slot.
        $surface = '.wb-public-body [data-wb-slot-surface="'.$slug.'"]';
        $rules = [$target => $declarations, $surface => $declarations];
        $text = $modes[$mode]['text'] ?? null;
        if (is_string($text) && preg_match('/\A#[0-9a-fA-F]{6}\z/', $text)) {
          // Normal menu labels use muted UI text; follow the navigation's own
          // inherited foreground so explicit block foregrounds still take priority.
          $rules[':where('.$target.') .wb-navbar-link'] = 'color:inherit;';
          $rules[$surface] .= '--wb-primary-soft:color-mix(in srgb,currentColor 10%,transparent);--wb-surface-2:color-mix(in srgb,currentColor 10%,transparent);';
          $rules[':where('.$target.') .wb-navbar-toggle:is(:hover,:focus-visible)'] = 'background-color:color-mix(in srgb,currentColor 10%,transparent);';
        }
        $background = $modes[$mode]['background'] ?? null;
        if (is_string($background) && preg_match('/\A#[0-9a-fA-F]{6}\z/', $background)) {
          // A non-promoted navbar paints its own surface inside the slot. Keep
          // this adapter weaker than block type defaults and explicit settings.
          $rules[':where('.$target.') [data-wb-style="sticky-navbar.root"]'] = 'background-color:'.$background.';';
        }
        foreach ($rules as $selector => $declaration) {
          $css .= ($mode === 'all' ? '' : ':where(html[data-mode="'.$mode.'"]) ').$selector.'{'.$declaration.'}';
          if ($mode !== 'all') {
            $css .= '@media(prefers-color-scheme:'.$mode.'){:where(html[data-mode="auto"]) '.$selector.'{'.$declaration.'}}';
          }
        }
      }
    }

    return $css;
  }

  private function invalid(string $field): never
  {
    throw ValidationException::withMessages([$field => __('webblocks-cms::appearance.invalid_value')]);
  }
}
