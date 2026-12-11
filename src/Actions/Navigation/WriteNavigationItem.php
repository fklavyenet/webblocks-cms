<?php

namespace WebBlocks\Cms\Actions\Navigation;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\NavigationItem;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Support\Navigation\NavigationItemRules;

final class WriteNavigationItem
{
  public function __construct(private readonly NavigationItemRules $rules) {}

  /** Adapters normalize full forms or partial payloads and authorize both sites. */
  public function save(array $data, ?NavigationItem $item = null, ?Locale $translationLocale = null, bool $writeTitle = true): NavigationItem
  {
    return DB::transaction(function () use ($data, $item, $translationLocale, $writeTitle): NavigationItem {
      $siteIds = array_unique(array_filter([$item?->site_id, $data['site_id'] ?? null]));
      Site::query()->whereKey($siteIds)->orderBy('id')->lockForUpdate()->get();
      $record = $item ? NavigationItem::query()->lockForUpdate()->findOrFail($item->id) : new NavigationItem;
      $creating = ! $record->exists;
      $title = $data['title'] ?? null;
      if (! $creating && $translationLocale && $writeTitle) {
        unset($data['title']);
      }
      $record->fill($data);
      if ($record->link_type === NavigationItem::LINK_CUSTOM_URL && ! $this->rules->isSafeUrl(trim((string) $record->url))) {
        throw ValidationException::withMessages(['url' => __('webblocks-cms::admin-feedback.validation.navigation_url_safe')]);
      }
      // Untouched legacy parentage is preserved by PATCH and full forms alike.
      if ($record->parent_id && ($creating || $record->isDirty(['parent_id', 'site_id', 'menu_key']))) {
        $parent = NavigationItem::query()->with('parent')->lockForUpdate()->find($record->parent_id);
        if ($issue = $this->rules->placementIssue($parent, (int) $record->site_id, $record->menu_key, $creating ? null : $record)) {
          throw ValidationException::withMessages(['parent_id' => $this->rules->placementMessage($issue)]);
        }
      }
      $record->save();
      if ($translationLocale && $writeTitle) {
        $record->translations()->updateOrCreate(['locale_id' => $translationLocale->id], ['title' => trim((string) $title) ?: null]);
      }

      return $record;
    });
  }
}
