<?php

namespace WebBlocks\Cms\Support\Locales;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\PageTranslation;
use WebBlocks\Cms\Models\Site;

final class SiteLocaleAssignments
{
  public function withDefault(iterable $ids): Collection
  {
    $ids = collect($ids)->map(fn ($id): int => (int) $id);
    $default = (int) Locale::query()->where('is_default', true)->value('id');

    if ($default > 0) {
      $ids->push($default);
    }

    return $ids->unique()->values();
  }

  public function sync(Site $site, iterable $ids): void
  {
    $site->locales()->sync(collect($ids)->mapWithKeys(fn (int $id) => [$id => ['is_enabled' => true]])->all());
  }

  public function replace(Site $site, iterable $ids, SiteLocaleSelection $selection): void
  {
    DB::transaction(function () use ($site, $ids, $selection): void {
      Locale::query()->orderBy('id')->lockForUpdate()->get(['id']);
      $site = Site::query()->lockForUpdate()->findOrFail($site->id);
      $ids = $this->withDefault($ids);
      $current = $site->locales()->pluck((new Locale)->qualifyColumn('id'))->map(fn ($id) => (int) $id);
      if (Locale::query()->whereIn('id', $ids)->count() !== $ids->count()) {
        throw ValidationException::withMessages(['locale_ids' => __('validation.exists', ['attribute' => 'locale_ids'])]);
      }
      $disabled = Locale::query()->whereIn('id', $ids)->where('is_enabled', false)
        ->when($selection === SiteLocaleSelection::Interactive, fn ($query) => $query->whereNotIn('id', $current))->pluck('code');
      if ($disabled->isNotEmpty()) {
        if ($selection === SiteLocaleSelection::Interactive) {
          throw ValidationException::withMessages(['locale_ids' => __('validation.exists', ['attribute' => 'locale_ids'])]);
        }
        throw ValidationException::withMessages(['locale_ids' => $disabled->map(fn ($code) => 'Locale '.$code.' is globally disabled. Enable it with PATCH /webadmin/api/locales/{locale} first.')->all()]);
      }
      if ($selection === SiteLocaleSelection::Automated) {
        $blocked = [];
        foreach ($current->diff($ids) as $id) {
          $count = PageTranslation::query()->where('site_id', $site->id)->where('locale_id', $id)->count();
          if ($count > 0) {
            $blocked[] = 'Locale '.Locale::query()->whereKey($id)->value('code').' still has '.$count.' page translation(s) on this site. Delete or move them in the browser admin before removing the locale.';
          }
        }
        if ($blocked !== []) {
          throw ValidationException::withMessages(['locale_ids' => $blocked]);
        }
      }
      $this->sync($site, $ids);
    });
  }
}
