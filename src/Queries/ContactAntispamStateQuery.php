<?php

namespace WebBlocks\Cms\Queries;

use Illuminate\Support\Facades\DB;
use WebBlocks\Cms\Models\AntispamSite;
use WebBlocks\Cms\Models\ContactMessage;
use WebBlocks\Cms\Support\Antispam\AntispamInstallationSettings;

final class ContactAntispamStateQuery
{
  public function forMessage(ContactMessage $message): array
  {
    $rows = DB::table('wbcms_antispam_feedback')->where('contact_message_id', $message->id);

    $installation = app(AntispamInstallationSettings::class);

    return ['antispamFeedbackEnabled' => $installation->feedbackEnabled(),
      'antispamConnectionEnabled' => $installation->centralEnabled() && AntispamSite::whereKey($message->page?->site_id)->where('enabled', true)->exists(),
      'antispamFeedbackCount' => (clone $rows)->count(), 'antispamPendingFeedback' => $rows->whereNull('delivered_at')->count()];
  }
}
