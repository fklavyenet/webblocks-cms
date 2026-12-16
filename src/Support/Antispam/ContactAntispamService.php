<?php

namespace WebBlocks\Cms\Support\Antispam;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use WebBlocks\Cms\Models\AntispamSite;
use WebBlocks\Cms\Models\ContactAntispam;
use WebBlocks\Cms\Models\ContactMessage;
use WebBlocks\Cms\Support\PublicSubmissions\SubmissionDecision;

final class ContactAntispamService
{
  public function __construct(private readonly AntispamApi $api, private readonly AntispamInstallationSettings $installation) {}

  public function prepare(ContactMessage $message, ?int $elapsed = null, bool $preserveStatus = false): ?ContactAntispam
  {
    if (! $this->installation->centralEnabled() || ! Schema::hasTable('wbcms_antispam_sites')) {
    return null;
    }
    $siteId = $message->page?->site_id;
    $settings = $siteId ? AntispamSite::find($siteId) : null;
    if (! $settings?->enabled) {
    return null;
    }

    return ContactAntispam::firstOrCreate(['contact_message_id' => $message->id], [
      'site_id' => $siteId, 'reference' => (string) Str::uuid(),
      'binding_hash' => $this->binding($settings), 'input_hash' => $this->input($message),
      'elapsed_seconds' => $elapsed, 'local_score' => (int) $message->spam_score,
      'moderated_at' => $preserveStatus ? now() : null,
    ]);
  }

  // Run outside any enclosing retrying transaction. The remote operation is idempotent.
  public function sync(ContactMessage $message): bool
  {
    if (! $this->installation->centralEnabled() || ! Schema::hasTable('wbcms_contact_antispam') || ! ContactAntispam::find($message->id)) {
    return true;
    }

    return DB::transaction(function () use ($message): bool {
      $message = ContactMessage::whereKey($message->id)->lockForUpdate()->firstOrFail();
      $state = ContactAntispam::whereKey($message->id)->lockForUpdate()->firstOrFail();
      try {
        $settings = AntispamSite::find($state->site_id);
        if (! $settings?->enabled || (int) $message->page?->site_id !== (int) $state->site_id) {
          throw new AntispamUnavailable('not_configured');
        }
        if (! hash_equals($state->binding_hash, $this->binding($settings))) {
        throw new AntispamUnavailable('configuration_changed');
        }
        if (! hash_equals($state->input_hash, $this->input($message))) {
        throw new AntispamUnavailable('content_changed');
        }
        if (! $state->assessment_id) {
          $data = $this->api->assess($settings, [
            'site' => $settings->origin, 'client_reference' => 'cms-contact:'.$state->reference,
            'subject' => $message->subject ?? '', 'message' => $message->message,
            'surface' => 'contact-form', 'elapsed_seconds' => $state->elapsed_seconds,
          ]);
          $state->fill(array_intersect_key($data, array_flip(['assessment_id', 'decision', 'engine_version', 'model_version', 'feature_version', 'model_ready', 'test_mode'])));
          $state->remote_score = $data['score'];
          $state->save();
          $score = max($state->local_score, $data['score']);
          $decision = SubmissionDecision::forScore($score);
          if ($data['decision'] === 'spam') {
          $decision = SubmissionDecision::SPAM;
          } elseif ($data['decision'] === 'review' && $decision === SubmissionDecision::ALLOW) {
          $decision = SubmissionDecision::QUARANTINE;
          }
          $reasons = array_values(array_diff($message->spamReasonLabels(), ['antispam_pending']));
          $updates = ['spam_score' => $score, 'spam_reasons' => array_values(array_unique([...$reasons, 'webblocks_antispam']))];
          // Human moderation always wins; retry never sends historical email.
          if (! $state->moderated_at) {
            $updates['status'] = match ($decision) {
            SubmissionDecision::SPAM => 'spam', SubmissionDecision::QUARANTINE => 'quarantined', default => 'new'
            };
          }
          $message->update($updates);
        }
        if (! $this->installation->feedbackEnabled()) {
          $state->update(['error_code' => null]);

          return true;
        }
        $pending = DB::table('wbcms_antispam_feedback')->where('contact_message_id', $message->id)->whereNull('delivered_at')->orderBy('revision')->limit(10)->get();
        foreach ($pending as $feedback) {
          try {
            $this->api->feedback($settings, $state->assessment_id, $feedback->label, $feedback->revision);
          } catch (AntispamUnavailable $e) {
            DB::table('wbcms_antispam_feedback')->where('id', $feedback->id)->update(['error_code' => $e->reason, 'updated_at' => now()]);
            throw $e;
          }
          DB::table('wbcms_antispam_feedback')->where('id', $feedback->id)->update(['delivered_at' => now(), 'error_code' => null, 'updated_at' => now()]);
        }
        $state->update(['error_code' => null]);

        return ! DB::table('wbcms_antispam_feedback')->where('contact_message_id', $message->id)->whereNull('delivered_at')->exists();
      } catch (AntispamUnavailable $e) {
        $state->update(['error_code' => $e->reason]);
        if (! $state->assessment_id && ! $state->moderated_at) {
          $message->update(['status' => $state->local_score >= (int) config('public-submissions.spam_score', 60) ? 'spam' : 'quarantined',
            'spam_reasons' => array_values(array_unique([...$message->spamReasonLabels(), 'antispam_pending']))]);
        }

        return false;
      }
    });
  }

  // Called in the same SQL transaction as the human moderation change.
  public function recordFeedback(ContactMessage $message, string $label): ?bool
  {
    if (! $this->installation->feedbackEnabled() || ! Schema::hasTable('wbcms_contact_antispam')) {
    return null;
    }
    if (! AntispamSite::whereKey($message->page?->site_id)->where('enabled', true)->exists()) {
      return null;
    }
    $state = ContactAntispam::whereKey($message->id)->lockForUpdate()->first() ?? $this->prepare($message);
    if (! $state) {
    return null;
    }
    $last = DB::table('wbcms_antispam_feedback')->where('contact_message_id', $message->id)->orderByDesc('revision')->first();
    if ($last?->label === $label) {
    return false;
    }
    DB::table('wbcms_antispam_feedback')->insert(['contact_message_id' => $message->id, 'revision' => ($last?->revision ?? 0) + 1,
      'label' => $label, 'created_at' => now(), 'updated_at' => now()]);

    return true;
  }

  private function binding(AntispamSite $settings): string
  {
    return hash('sha256', rtrim((string) config('contact-antispam.url'), '/').'|'.$settings->origin);
  }

  private function input(ContactMessage $message): string
  {
    return hash_hmac('sha256', ($message->subject ?? '')."\0".$message->message, (string) config('app.key'));
  }
}
