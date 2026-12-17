<?php

namespace WebBlocks\Cms\Support\PublicSubmissions;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class PublicSubmissionProtection
{
  public function __construct(private readonly SubmissionFingerprint $fingerprint) {}

  private const COMMERCIAL_PATTERNS = [
    'backlink', 'casino', 'content marketing', 'crypto', 'digital marketing',
    'guest post', 'increase your traffic', 'lead generation', 'link building',
    'marketing agency', 'rank higher', 'sales outreach', 'sponsored content',
    'virtual assistant', 'we can help you grow', 'we noticed your website',
  ];

  /**
   * @param  array<string, mixed>  $answers
   * @return array{score: int, reasons: list<string>, decision: string, is_spam: bool}
   */
  public function inspect(int $siteId, string $surface, string|int $form, array $answers, ?string $ip, ?int $elapsedSeconds): array
  {
    $text = $this->normalize($answers);
    $score = 0;
    $reasons = [];
    $links = $this->countLinks($text);

    if ($links >= 3) {
      $score += 40;
      $reasons[] = 'high_link_density';
    } elseif ($links >= 2) {
      $score += 25;
      $reasons[] = 'multiple_links';
    }

    if ($surface === 'comment' && $links > 0) {
      $score += 50;
      $reasons[] = 'links_not_allowed';
    }

    if ($surface === 'comment' && preg_match('/\b[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}\b/i', $text) === 1) {
      $score += 40;
      $reasons[] = 'contact_details';
    }

    if ($surface === 'comment' && preg_match('/(?:\+?\d[\s().-]?){7,}/', $text) === 1) {
      $score += 40;
      $reasons[] = 'contact_details';
    }

    if (preg_match('/\[url[=\]]|<a\s+href/i', $text) === 1) {
      $score += 60;
      $reasons[] = 'markup_links';
    }

    if ($this->containsAny($text, self::COMMERCIAL_PATTERNS)) {
      $score += 40;
      $reasons[] = 'commercial_language';
    }

    if (preg_match('/\S{100,}/u', $text) === 1) {
      $score += 20;
      $reasons[] = 'unbroken_run';
    }

    if ($elapsedSeconds !== null && $elapsedSeconds < 8) {
      $score += 10;
      $reasons[] = 'fast_submit';
    }

    $scope = 'wbcms:submission:'.$siteId.':';
    $fingerprintText = preg_replace('/\b[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}\b/i', '', $text) ?? $text;
    $fingerprintText = trim(preg_replace('/\s+/u', ' ', $fingerprintText) ?? '');
    $storedSignal = $this->storedFingerprintSignal($siteId, $fingerprintText);

    if ($storedSignal > 0) {
      $score += $storedSignal;
      $reasons[] = $storedSignal >= 50 ? 'known_spam_fingerprint' : 'similar_spam_fingerprint';
    } elseif ($storedSignal < 0) {
      $score = max(0, $score + $storedSignal);
      $reasons[] = 'known_legitimate_fingerprint';
    }
    $contentCount = $fingerprintText === '' ? 0 : $this->increment(
      $scope.'content:'.$this->hash($fingerprintText),
      (int) config('public-submissions.fingerprint_window_seconds', 86400),
    );

    if ($fingerprintText !== '' && $contentCount >= 2 && $storedSignal >= 0) {
      $score += $contentCount >= 4 ? 60 : 30;
      $reasons[] = 'repeated_content';
    }

    if ($ip) {
      $sourceCount = $this->increment($scope.'source:'.$this->hash($ip), (int) config('public-submissions.source_window_seconds', 3600));

      if ($sourceCount >= 4) {
        $score += $sourceCount >= 8 ? 40 : 20;
        $reasons[] = 'source_burst';
      }

      $network = $this->networkPrefix($ip);

      if ($network !== null) {
        $networkCount = $this->increment($scope.'network:'.$this->hash($network), (int) config('public-submissions.network_window_seconds', 3600));
        $networkQuarantine = (int) config('public-submissions.network_quarantine_count', 12);
        $networkSpam = (int) config('public-submissions.network_spam_count', 30);

        if ($networkCount >= $networkQuarantine) {
          $score += $networkCount >= $networkSpam ? 40 : 20;
          $reasons[] = 'network_burst';
        }
      }
    }

    foreach ($this->emailAddresses($answers) as $email) {
      $emailCount = $this->increment($scope.'email:'.$this->hash($email), (int) config('public-submissions.email_window_seconds', 86400));
      $emailQuarantine = (int) config('public-submissions.email_quarantine_count', 4);
      $emailSpam = (int) config('public-submissions.email_spam_count', 8);

      if ($emailCount >= $emailQuarantine) {
        $score += $emailCount >= $emailSpam ? 40 : 20;
        $reasons[] = 'sender_burst';
        break;
      }
    }

    $formCount = $this->increment($scope.'form:'.$surface.':'.$this->hash((string) $form), 60);

    if ($formCount >= 8) {
      $score += 20;
      $reasons[] = 'form_burst';
    }

    $score = min(100, $score);
    $decision = SubmissionDecision::forScore($score);
    $this->recordDecision($siteId, $surface, $decision);

    return [
      'score' => $score,
      'reasons' => array_values(array_unique($reasons)),
      'decision' => $decision,
      'is_spam' => $decision === SubmissionDecision::SPAM,
    ];
  }

  /** @param iterable<int> $siteIds
   * @return array{days: int, total: int, allowed: int, quarantined: int, spam: int}
   */
  public function summary(iterable $siteIds, int $days = 30, ?string $surface = null): array
  {
    $days = max(1, min(365, $days));
    $empty = ['days' => $days, 'total' => 0, 'allowed' => 0, 'quarantined' => 0, 'spam' => 0];

    if (! Schema::hasTable('wbcms_submission_daily_totals')) {
      return $empty;
    }

    $ids = collect($siteIds)->map(fn ($id) => (int) $id)->filter()->unique()->values();

    if ($ids->isEmpty()) {
      return $empty;
    }

    $row = DB::table('wbcms_submission_daily_totals')
      ->whereIn('site_id', $ids)
      ->when($surface !== null, fn ($query) => $query->where('surface', $surface))
      ->where('date', '>=', now()->subDays($days - 1)->toDateString())
      ->selectRaw('SUM(allowed) as allowed, SUM(quarantined) as quarantined, SUM(spam) as spam')
      ->first();
    $allowed = (int) ($row->allowed ?? 0);
    $quarantined = (int) ($row->quarantined ?? 0);
    $spam = (int) ($row->spam ?? 0);

    return compact('days', 'allowed', 'quarantined', 'spam') + ['total' => $allowed + $quarantined + $spam];
  }

  /** @param array<string, mixed> $answers */
  public function recordOutcome(int $siteId, array $answers, string $outcome): void
  {
    if (! in_array($outcome, ['spam', 'ham'], true) || ! Schema::hasTable('wbcms_submission_fingerprints')) {
      return;
    }

    $text = $this->fingerprintText($this->normalize($answers));

    if ($text === '') {
      return;
    }

    $exact = $this->fingerprint->exact($text);
    $now = now();
    DB::table('wbcms_submission_fingerprints')->upsert([[
      'site_id' => $siteId,
      'exact_hash' => $exact,
      'simhash' => $this->fingerprint->similar($text),
      'occurrences' => 0,
      'spam_count' => 0,
      'ham_count' => 0,
      'last_seen_at' => $now,
      'created_at' => $now,
      'updated_at' => $now,
    ]], ['site_id', 'exact_hash'], ['simhash', 'last_seen_at', 'updated_at']);

    DB::table('wbcms_submission_fingerprints')
      ->where('site_id', $siteId)
      ->where('exact_hash', $exact)
      ->increment($outcome.'_count', 1, ['last_seen_at' => $now, 'updated_at' => $now]);
  }

  private function countLinks(string $text): int
  {
    // Consume each address in full so its scheme, host and path cannot overlap.
    // Email addresses have their own comment signal and are not web links.
    return preg_match_all(<<<'REGEX'
      ~\b[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}\b(*SKIP)(*F)
      |(?<![\p{L}\p{N}_@.-])(?:
        https?://[^\s<>"'\[\]]+
        |www\.[^\s<>"'\[\]]+
        |[a-z0-9.-]+\.[a-z]{2,}\b(?:[/?\#][^\s<>"'\[\]]*)?
      )~ixu
      REGEX, $text) ?: 0;
  }

  private function normalize(array $answers): string
  {
    $parts = [];
    array_walk_recursive($answers, static function ($value) use (&$parts): void {
      if (is_scalar($value)) {
        $parts[] = (string) $value;
      }
    });

    return mb_strtolower(trim(preg_replace('/\s+/u', ' ', implode(' ', $parts)) ?? ''));
  }

  private function fingerprintText(string $text): string
  {
    $text = preg_replace('/\b[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}\b/i', '', $text) ?? $text;

    return trim(preg_replace('/\s+/u', ' ', $text) ?? '');
  }

  private function storedFingerprintSignal(int $siteId, string $text): int
  {
    if ($text === '' || ! Schema::hasTable('wbcms_submission_fingerprints')) {
      return 0;
    }

    $exact = $this->fingerprint->exact($text);
    $similar = $this->fingerprint->similar($text);
    $rows = DB::table('wbcms_submission_fingerprints')
      ->where('site_id', $siteId)
      ->where('last_seen_at', '>=', now()->subDays(90))
      ->orderByDesc('last_seen_at')
      ->limit(200)
      ->get();
    $signal = 0;
    $nearReputation = 0;

    foreach ($rows as $row) {
      $reputation = ((int) $row->spam_count) - ((int) $row->ham_count);

      if ($reputation === 0) {
        continue;
      }

      if ($row->exact_hash === $exact) {
        $signal = $reputation > 0 ? 60 : -40;
        break;
      }

      if ($this->fingerprint->distance($similar, (string) $row->simhash) <= (int) config('public-submissions.similarity_distance', 10)) {
        $nearReputation += $reputation;
      }
    }

    if ($signal === 0) {
      $signal = match (true) {
        $nearReputation > 0 => 35,
        $nearReputation < 0 => -20,
        default => 0,
      };
    }

    $now = now();
    DB::table('wbcms_submission_fingerprints')->upsert([[
      'site_id' => $siteId,
      'exact_hash' => $exact,
      'simhash' => $similar,
      'occurrences' => 0,
      'spam_count' => 0,
      'ham_count' => 0,
      'last_seen_at' => $now,
      'created_at' => $now,
      'updated_at' => $now,
    ]], ['site_id', 'exact_hash'], ['simhash', 'last_seen_at', 'updated_at']);

    DB::table('wbcms_submission_fingerprints')
      ->where('site_id', $siteId)
      ->where('exact_hash', $exact)
      ->increment('occurrences', 1, ['last_seen_at' => $now, 'updated_at' => $now]);

    return $signal;
  }

  private function containsAny(string $text, array $patterns): bool
  {
    foreach ($patterns as $pattern) {
      if (str_contains($text, $pattern)) {
        return true;
      }
    }

    return false;
  }

  /** @param array<string, mixed> $answers
   * @return list<string>
   */
  private function emailAddresses(array $answers): array
  {
    $values = [];
    array_walk_recursive($answers, static function ($value) use (&$values): void {
      if (is_scalar($value)) {
        preg_match_all('/\b[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}\b/i', (string) $value, $matches);
        array_push($values, ...array_map('mb_strtolower', $matches[0]));
      }
    });

    return array_values(array_unique($values));
  }

  private function networkPrefix(string $ip): ?string
  {
    $binary = @inet_pton($ip);

    if ($binary === false) {
      return null;
    }

    return strlen($binary) === 4
      ? '4:'.bin2hex(substr($binary, 0, 3))
      : '6:'.bin2hex(substr($binary, 0, 8));
  }

  private function recordDecision(int $siteId, string $surface, string $decision): void
  {
    if (! Schema::hasTable('wbcms_submission_daily_totals')) {
      return;
    }

    $column = match ($decision) {
      SubmissionDecision::ALLOW => 'allowed',
      SubmissionDecision::QUARANTINE => 'quarantined',
      default => 'spam',
    };
    $now = now();
    DB::table('wbcms_submission_daily_totals')->upsert([[
      'site_id' => $siteId,
      'date' => $now->toDateString(),
      'surface' => substr($surface, 0, 40),
      'allowed' => 0,
      'quarantined' => 0,
      'spam' => 0,
      'created_at' => $now,
      'updated_at' => $now,
    ]], ['site_id', 'date', 'surface'], ['updated_at']);
    DB::table('wbcms_submission_daily_totals')
      ->where('site_id', $siteId)
      ->where('date', $now->toDateString())
      ->where('surface', substr($surface, 0, 40))
      ->increment($column, 1, ['updated_at' => $now]);
  }

  private function increment(string $key, int $seconds): int
  {
    Cache::add($key, 0, now()->addSeconds($seconds));

    return (int) Cache::increment($key);
  }

  private function hash(string $value): string
  {
    return substr(hash_hmac('sha256', $value, (string) config('app.key')), 0, 32);
  }
}
