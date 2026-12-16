<?php

namespace WebBlocks\Cms\Actions\ContactMessages;

use Illuminate\Support\Facades\DB;
use WebBlocks\Cms\Models\ContactAntispam;
use WebBlocks\Cms\Models\ContactMessage;
use WebBlocks\Cms\Support\Antispam\ContactAntispamService;
use WebBlocks\Cms\Support\PublicSubmissions\PublicSubmissionProtection;

final class ModerateContactMessage
{
  public function execute(ContactMessage $message, string $status, ?string $label = null): bool
  {
    DB::transaction(function () use ($message, $status, $label): void {
      $locked = ContactMessage::whereKey($message->id)->lockForUpdate()->firstOrFail();
      $outcome = $label ?? match (true) {
        $status === 'spam' && $locked->status !== 'spam' => 'spam',
        in_array($locked->status, ['spam', 'quarantined'], true) && in_array($status, ['new', 'read', 'replied'], true) => 'ham',
        default => null,
      };
      $locked->update(['status' => $status]);
      ContactAntispam::whereKey($locked->id)->update(['moderated_at' => now()]);
      if ($outcome) {
        $changed = app(ContactAntispamService::class)->recordFeedback($locked, $outcome);
        if ($changed !== false) {
          app(PublicSubmissionProtection::class)->recordOutcome((int) $locked->page?->site_id, ['subject' => $locked->subject, 'message' => $locked->message], $outcome);
        }
        ContactAntispam::whereKey($locked->id)->update(['moderated_at' => now()]);
      }
    });

    return app(ContactAntispamService::class)->sync($message);
  }
}
