<?php

namespace WebBlocks\Cms\Actions\Pages;

use App\Models\User;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Page;
use WebBlocks\Cms\Models\PageTranslation;
use WebBlocks\Cms\Support\Pages\StagedPageTranslations;

final class SavePageTranslation
{
  public function add(Page $page, Locale $locale, array $data, ?User $actor = null, string $source = 'admin', bool $upsert = false): PageTranslation
  {
    return app(MutatePage::class)->execute($page, fn (Page $owner) => $upsert
      ? $owner->translations()->updateOrCreate(['locale_id' => $locale->id], $data)
      : $owner->translations()->create(['locale_id' => $locale->id] + $data),
      $actor, $source, label: 'Translation added');
  }

  public function update(Page $page, PageTranslation $translation, array $data, ?User $actor = null, string $source = 'admin', bool $trackOnlyChangedMetadata = false): void
  {
    app(MutatePage::class)->execute($page, function (Page $owner) use ($translation, $data, $trackOnlyChangedMetadata): void {
      $translation = $owner->translations()->lockForUpdate()->findOrFail($translation->id);
      app(StagedPageTranslations::class)->updateExisting($owner, $translation, $data, $trackOnlyChangedMetadata);
    }, $actor, $source, label: 'Translation updated');
  }

  public function stage(Page $draft, Locale $locale, array $data, User $actor): void
  {
    app(MutatePage::class)->execute($draft, function (Page $owner) use ($locale, $data): void {
      $translation = $owner->translations()->where('locale_id', $locale->id)->lockForUpdate()->first();
      app(StagedPageTranslations::class)->save($owner, $locale, $translation, $data);
    }, $actor, 'mcp', label: 'Translation updated');
  }
}
