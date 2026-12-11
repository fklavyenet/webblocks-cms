<?php

namespace WebBlocks\Cms\Actions\Locales;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Support\Locales\LocaleLifecycleGuard;

final class SaveLocale
{
  public function execute(array $data, ?Locale $existing = null, bool $requireEnabledDefault = false): Locale
  {
    return DB::transaction(function () use ($data, $existing, $requireEnabledDefault): Locale {
      Locale::query()->orderBy('id')->lockForUpdate()->get(['id']);
      $locale = $existing ? Locale::query()->findOrFail($existing->id) : new Locale(['is_default' => false, 'is_enabled' => true]);
      $changes = array_intersect_key($data, array_flip(['code', 'name', 'is_default', 'is_enabled']));
      foreach (['is_default', 'is_enabled'] as $field) {
        if (array_key_exists($field, $changes)) {
          $changes[$field] = (bool) $changes[$field];
        }
      }
      if ($requireEnabledDefault && ($changes['is_default'] ?? $locale->is_default) && ! ($changes['is_enabled'] ?? $locale->is_enabled)) {
        throw ValidationException::withMessages(['is_enabled' => __('webblocks-cms::admin-feedback.locales.default_disable')]);
      }
      $locale->fill($changes)->save();

      return $locale->fresh();
    });
  }

  public function setEnabled(Locale $locale, bool $enabled): void
  {
    DB::transaction(function () use ($locale, $enabled): void {
      Locale::query()->orderBy('id')->lockForUpdate()->get(['id']);
      $locale = Locale::query()->findOrFail($locale->id);
      $report = app(LocaleLifecycleGuard::class)->inspect($locale);
      if ($enabled ? ! $report->canEnable() : ! $report->canDisable()) {
        $reason = $enabled
          ? __('webblocks-cms::admin-feedback.locales.'.($locale->is_default ? 'default_enable' : 'already_enabled'))
          : $report->disableBlockedReason();
        throw ValidationException::withMessages(['locale_lifecycle' => $reason]);
      }
      $this->execute(['is_enabled' => $enabled], $locale);
    });
  }

  public function delete(Locale $locale): void
  {
    DB::transaction(function () use ($locale): void {
      Locale::query()->orderBy('id')->lockForUpdate()->get(['id']);
      $locale = Locale::query()->findOrFail($locale->id);
      $report = app(LocaleLifecycleGuard::class)->inspect($locale);
      if (! $report->canDelete()) {
        throw ValidationException::withMessages(['locale_lifecycle' => $report->deleteBlockedReason()]);
      }
      $locale->delete();
    });
  }
}
