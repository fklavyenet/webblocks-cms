<?php

namespace WebBlocks\Cms\Support\Appearance;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Support\PublicRendering\RequestMemo;
use WebBlocks\Cms\Support\Theme\PublicThemes;
use WebBlocks\Cms\Support\Theme\ThemePackage;

final class SiteAppearanceTransfer
{
  public function export(Site $site): array
  {
    $catalog = app(BlockStyleCatalog::class);
    $styles = app(BlockStyles::class);
    $fields = $catalog->fields();
    $values = [];
    // Include disabled/unknown fields explicitly: never silently export a partial appearance.
    foreach ($styles->values($site) as $row) {
      $field = $fields->get($row->context_id);
      if (! $field || $row->value_kind !== $field->value_kind) {
        throw new RuntimeException(__('webblocks-cms::appearance.transfer_unsupported'));
      }
      $values[] = ['type' => $field->slug, 'property' => $field->property_key, 'mode' => $field->mode,
        'state' => $field->state, 'variant' => $field->variant, 'viewport' => $field->viewport, 'value' => $styles->value($row)];
    }
    $current = app(PublicThemes::class)->ready() ? app(PublicThemes::class)->current($site) : null;
    $version = $current?->theme_version_id ? app(PublicThemes::class)->version($current->theme_version_id) : null;

    return ['schema_version' => 1, 'theme' => $version ? ['handle' => $version->handle, 'version' => $version->version, 'checksum' => $version->checksum, 'button_corners' => $current->button_corners] : null, 'values' => $values];
  }

  public function import(Site $site, array $data, bool $replace = false): void
  {
    if ($data === []) {
      return;
    }
    if (($data['schema_version'] ?? null) !== 1 || ! is_array($data['values'] ?? null) || ! array_is_list($data['values']) || count($data['values']) > 10000) {
      $this->invalid();
    }
    $fields = app(BlockStyleCatalog::class)->fields();
    $values = [];
    foreach ($data['values'] as $value) {
      if (! is_array($value) || array_diff(array_keys($value), ['type', 'property', 'mode', 'state', 'variant', 'viewport', 'value']) !== []) {
        $this->invalid();
      }
      $field = $fields->first(fn ($field) => $field->slug === ($value['type'] ?? null) && $field->property_key === ($value['property'] ?? null)
        && $field->mode === ($value['mode'] ?? null) && $field->state === ($value['state'] ?? null)
        && $field->variant === ($value['variant'] ?? null) && $field->viewport === ($value['viewport'] ?? null));
      if (! $field || isset($values[$field->context_id])) {
        $this->invalid();
      }
      try {
        // Files/fonts may be installed by a later import phase; validate the syntax here.
        $values[$field->context_id] = app(BlockStyles::class)->typed(null, $field, $value['value'] ?? null);
      } catch (ValidationException) {
        $this->invalid();
      }
    }
    $theme = $data['theme'] ?? null;
    $version = null;
    if ($theme !== null) {
      if (! is_array($theme) || ! in_array($theme['button_corners'] ?? null, PublicThemes::CORNERS, true)) {
        $this->invalid();
      }
      $version = DB::table('wbcms_theme_versions')->where('handle', $theme['handle'] ?? '')->where('version', $theme['version'] ?? '')->where('checksum', $theme['checksum'] ?? '')->first();
      if (! $version || ! ThemePackage::compatible($version) || ! app(PublicThemes::class)->intact($version)) {
        $this->invalid();
      }
      if (app(PublicThemes::class)->report($site, $version)['affected_pages'] !== []) {
        $this->invalid();
      }
    }
    DB::transaction(function () use ($site, $values, $version, $theme, $replace): void {
      Site::query()->lockForUpdate()->findOrFail($site->id);
      if (! $replace && DB::table('wbcms_site_style_values')->where('site_id', $site->id)->exists()) {
        $this->invalid();
      }
      if ($replace) {
        DB::table('wbcms_site_style_values')->where('site_id', $site->id)->delete();
      }
      $revision = app(BlockStyles::class)->revision($site) + 1;
      foreach ($values as $contextId => $value) {
        DB::table('wbcms_site_style_values')->updateOrInsert(['site_id' => $site->id, 'context_id' => $contextId], $value + ['revision' => $revision]);
      }
      DB::table('wbcms_site_style_state')->updateOrInsert(['site_id' => $site->id], ['revision' => $revision, 'updated_at' => now()]);
      DB::table('wbcms_site_style_events')->insert(['site_id' => $site->id, 'revision' => $revision, 'block_type' => 'transfer', 'changed_count' => count($values), 'dependencies' => hash('sha256', serialize([$version?->id, $values])), 'created_at' => now()]);
      if ($version || $replace) {
        DB::table('wbcms_site_theme_changes')->insert(['site_id' => $site->id, 'theme_version_id' => $version?->id, 'button_corners' => $theme['button_corners'] ?? 'default', 'created_at' => now()]);
      }
      app(RequestMemo::class)->clear();
    });
  }

  private function invalid(): never
  {
    throw new RuntimeException(__('webblocks-cms::appearance.transfer_unsupported'));
  }
}
