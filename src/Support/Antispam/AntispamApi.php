<?php

namespace WebBlocks\Cms\Support\Antispam;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use WebBlocks\Cms\Models\AntispamSite;

final class AntispamApi
{
  public function url(): string
  {
    $url = rtrim((string) config('contact-antispam.url'), '/');
    $parts = parse_url($url);
    if (! is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])
      || isset($parts['user']) || isset($parts['pass'])
      || isset($parts['query']) || isset($parts['fragment']) || (isset($parts['port']) && $parts['port'] !== 443)
      || ! in_array($parts['path'] ?? '', ['', '/'], true)) {
      throw new AntispamUnavailable('not_configured');
    }

    return $url;
  }

  public function assess(AntispamSite $settings, array $payload): array
  {
    if (! is_string($payload['message'] ?? null) || trim($payload['message']) === '') {
    throw new AntispamUnavailable('input_invalid');
    }
    if (mb_strlen($payload['message']) > 20000) {
    throw new AntispamUnavailable('input_too_large');
    }
    if (($payload['elapsed_seconds'] ?? 0) > 86400) {
    $payload['elapsed_seconds'] = null;
    }
    $data = $this->send($settings, 'POST', '/api/v1/assessments', $payload);
    if (! is_string($data['assessment_id'] ?? null) || ! Str::isUuid($data['assessment_id'])
      || ! is_int($data['score'] ?? null) || $data['score'] < 0 || $data['score'] > 100
      || ($data['decision'] ?? null) !== match (true) {
      $data['score'] >= 60 => 'spam', $data['score'] >= 20 => 'review', default => 'allow'
      }
      || ! is_bool($data['test_mode'] ?? null) || ! is_bool($data['model_ready'] ?? null)) {
      throw new AntispamUnavailable('invalid_response');
    }
    foreach (['engine_version', 'model_version', 'feature_version'] as $field) {
      if (! is_string($data[$field] ?? null) || $data[$field] === '' || strlen($data[$field]) > 100) {
        throw new AntispamUnavailable('invalid_response');
      }
    }
    if ($data['test_mode']) {
      throw new AntispamUnavailable('test_key');
    }

    return $data;
  }

  public function feedback(AntispamSite $settings, string $assessment, string $label, int $revision): void
  {
    $data = $this->send($settings, 'PUT', '/api/v1/assessments/'.$assessment.'/feedback', compact('label', 'revision'));
    if (($data['assessment_id'] ?? null) !== $assessment || ($data['label'] ?? null) !== $label || ($data['revision'] ?? null) !== $revision) {
      throw new AntispamUnavailable('invalid_response');
    }
  }

  private function send(AntispamSite $settings, string $method, string $path, array $payload): array
  {
    $url = $this->url();
    try {
      $response = Http::acceptJson()->asJson()->withHeaders(['Accept-Encoding' => 'identity'])->withToken($settings->api_key)
        ->connectTimeout(2)->timeout(5)->withoutRedirecting()->withOptions([
          'verify' => true, 'decode_content' => false,
          'on_headers' => function ($r): void {
          if ((int) $r->getHeaderLine('Content-Length') > 1048576) {
          throw new AntispamUnavailable('invalid_response');
          }
          },
          'progress' => function ($total, $downloaded): void {
          if ($downloaded > 1048576) {
          throw new AntispamUnavailable('invalid_response');
          }
          },
        ])->send($method, $url.$path, ['json' => $payload]);
    } catch (\Throwable) {
      throw new AntispamUnavailable;
    }
    if (! $response->successful()) {
      throw new AntispamUnavailable(match ($response->status()) {
      401, 403 => 'credentials_rejected', 409 => 'service_conflict', 429 => 'rate_limited', default => 'service_unavailable'
      });
    }
    if (strlen($response->body()) > 1048576) {
      throw new AntispamUnavailable('invalid_response');
    }
    $json = $response->json();
    if (! is_array($json) || ($json['ok'] ?? null) !== true || ! is_array($json['data'] ?? null)) {
      throw new AntispamUnavailable('invalid_response');
    }

    return $json['data'];
  }
}
