<?php

namespace WebBlocks\Cms\Actions\Sites;

use Illuminate\Support\Facades\DB;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Media;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Support\Locales\SiteLocaleAssignments;
use WebBlocks\Cms\Support\Locales\SiteLocaleSelection;
use WebBlocks\Cms\Support\Media\BrandMedia;
use WebBlocks\Cms\Support\SiteNotifications\SiteNotificationPolicy;

final class SaveSite
{
  /** Adapters authorize and validate fields; omitted locale ids leave assignments intact. */
  public function execute(array $data, ?Site $existing = null, ?iterable $localeIds = null, ?SiteLocaleSelection $selection = null): Site
  {
    if ($localeIds !== null && $selection === null) {
      throw new \LogicException('A locale selection policy is required.');
    }

    foreach (['favicon_media_id', 'dark_favicon_media_id'] as $field) {
      if (! empty($data[$field]) && (int) $data[$field] !== (int) $existing?->{$field}) {
        app(BrandMedia::class)->validateSelection(Media::find($data[$field]), 'favicon', $field);
      }
    }

    return DB::transaction(function () use ($data, $existing, $localeIds, $selection): Site {
      if ($localeIds !== null) {
        Locale::query()->orderBy('id')->lockForUpdate()->get(['id']);
      }
      $site = $existing ? Site::query()->lockForUpdate()->findOrFail($existing->id) : new Site;
      if ($existing && isset($data['notification_settings'])) {
        $data['notification_settings'] = SiteNotificationPolicy::withChanges($site, $data['notification_settings']);
      }
      if (! $existing || $data !== []) {
        $site->fill($data)->save();
      }
      if ($localeIds !== null) {
        app(SiteLocaleAssignments::class)->replace($site, $localeIds, $selection);
      }

      return $site->fresh();
    });
  }
}
