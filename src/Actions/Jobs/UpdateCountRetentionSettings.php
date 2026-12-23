<?php

namespace WebBlocks\Cms\Actions\Jobs;

use Illuminate\Support\Facades\DB;
use WebBlocks\Cms\Support\Revisions\RevisionRetention;
use WebBlocks\Cms\Support\System\CountRetentionSettings;
use WebBlocks\Cms\Support\System\SystemSettings;

final class UpdateCountRetentionSettings
{
  public function execute(int $backups, int $revisions): void
  {
    DB::transaction(fn () => app(SystemSettings::class)->save([
      CountRetentionSettings::BACKUPS => $backups,
      CountRetentionSettings::REVISIONS => $revisions,
      SystemSettings::CLEANUP_KEEP_LATEST_PAGE_REVISIONS => $revisions,
      SystemSettings::CLEANUP_KEEP_LATEST_SHARED_SLOT_REVISIONS => $revisions,
      SystemSettings::CLEANUP_KEEP_LATEST_ASSET_REVISIONS => $revisions,
      SystemSettings::SITE_ASSET_HISTORY_LIMIT => $revisions,
      RevisionRetention::MODE_KEYS['page'] => RevisionRetention::COUNT,
      RevisionRetention::MODE_KEYS['shared_slot'] => RevisionRetention::COUNT,
    ]));
  }
}
