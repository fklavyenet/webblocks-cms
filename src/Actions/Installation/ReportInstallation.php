<?php

namespace WebBlocks\Cms\Actions\Installation;

use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;
use WebBlocks\Cms\Support\Installation\InstallationIdentityRepository;
use WebBlocks\Cms\Support\Plugins\PluginInventoryReader;
use WebBlocks\Cms\Support\System\Updates\InstallationTelemetry;
use WebBlocks\Cms\Support\System\Updates\InstallationTelemetryDetails;
use WebBlocks\Cms\Support\Updates\ReleaseDefaults;

final class ReportInstallation
{
  public function afterCheck(object $result, bool $force = false): array
  {
    $attempted = false;
    try {
      $identity = app(InstallationIdentityRepository::class);
      if ($result->product !== 'webblocks-cms' || $result->serverUrl !== ReleaseDefaults::SERVER_URL
        || ! in_array($result->state, ['up_to_date', 'update_available', 'local_newer', 'incompatible'], true)
        || ! $result->serverReachable || ! app(InstallationTelemetry::class)->enabled()
        || (! app()->runningInConsole() && ! request()->is('webadmin', 'webadmin/*'))) {
        return ['state' => 'not_sent', 'reason' => 'check_not_eligible'];
      }
      if (! $identity->mayReport()) {
        return ['state' => 'not_sent', 'reason' => $identity->environmentState()];
      }
      $uuid = $identity->id();
      $key = 'webblocks-cms:installation-report:'.$uuid;
      $lock = Cache::lock('webblocks-cms:canonical-installation-report', 30);
      if (! $lock->get()) {
        return ['state' => 'not_sent', 'reason' => 'report_busy'];
      }
      try {
        // This cache is disposable. Publisher supplies the next sequence after cache loss.
        $cached = Cache::get($key, []);
        if (! $force && ($cached['version'] ?? null) === $result->installedVersion
          && ($cached['accepted_at'] ?? 0) > now()->subDay()->timestamp) {
          return ['state' => 'not_sent', 'reason' => 'recently_accepted'];
        }
        $previous = $cached['sequence'] ?? 0;
        if (! is_int($previous) || $previous < 0 || $previous >= 9007199254740991) {
          return ['state' => 'not_sent', 'reason' => 'sequence_exhausted'];
        }
        $payload = ['schema_version' => 3, 'product_key' => 'webblocks-cms', 'installation_id' => $uuid,
          'environment' => 'production', 'channel' => $result->channel, 'installed_version' => $result->installedVersion,
          'generated_at' => now('UTC')->format('Y-m-d\TH:i:s\Z'),
          'php_version' => PHP_VERSION, 'laravel_version' => Application::VERSION,
          ...app(InstallationTelemetryDetails::class)->payload()];
        try {
          $payload['plugins'] = app(PluginInventoryReader::class)->read();
        } catch (Throwable) {
          // A missing full observation is not an empty inventory.
        }
        $sequence = $previous + 1;
        for ($attempt = 0; $attempt < 2; $attempt++) {
          $body = json_encode([...$payload, 'sequence' => $sequence], JSON_THROW_ON_ERROR);
          if (strlen($body) > 65536) {
            return ['state' => 'not_sent', 'reason' => 'report_too_large'];
          }
          Cache::put($key, ['sequence' => $sequence], now()->addDays(2));
          $attempted = true;
          $response = Http::acceptJson()->asJson()->connectTimeout(1)->timeout(2)->withoutRedirecting()
            ->withBody($body, 'application/json')->post(ReleaseDefaults::SERVER_URL.'/api/telemetry/installations');
          $data = $response->json('data');
          if ($identity->id() !== $uuid || ! $identity->mayReport()) {
            return ['state' => 'unconfirmed', 'reason' => 'identity_changed_during_report'];
          }
          if ($response->status() === 200 && $response->json('status') === 'ok' && is_array($data)
            && ($data['schema_version'] ?? null) === 3 && in_array($data['result'] ?? null, ['accepted', 'duplicate'], true)
            && ($data['sequence'] ?? null) === $sequence && $this->validTime($data['accepted_at'] ?? null)) {
            Cache::put($key, ['sequence' => $sequence, 'version' => $result->installedVersion, 'accepted_at' => (new \DateTimeImmutable($data['accepted_at']))->getTimestamp()], now()->addDays(2));

            return ['state' => $data['result'], 'sequence' => $sequence, 'accepted_at' => $data['accepted_at']];
          }
          if ($response->status() === 409 && is_array($data) && ($data['code'] ?? null) === 'sequence_conflict'
            && is_int($data['next_sequence'] ?? null) && $data['next_sequence'] > $sequence && $data['next_sequence'] <= 9007199254740991) {
            $sequence = $data['next_sequence'];
            Cache::put($key, ['sequence' => $sequence - 1], now()->addDays(2));

            continue;
          }
          if ($response->status() === 409 && is_array($data) && ($data['code'] ?? null) === 'sequence_exhausted'
            && ($data['current_sequence'] ?? null) === 9007199254740991) {
            Cache::put($key, ['sequence' => 9007199254740991], now()->addDays(2));
          }
          break;
        }

        return ['state' => 'unconfirmed', 'http_status' => $response->status(),
          ...($response->status() === 200 ? ['reason' => 'invalid_acknowledgement'] : [])];
      } finally {
        $lock->release();
      }
    } catch (Throwable) {
      return ['state' => $attempted ? 'unconfirmed' : 'not_sent', 'reason' => 'report_unavailable'];
    }
  }

  private function validTime(mixed $value): bool
  {
    if (! is_string($value)) {
      return false;
    }
    $date = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', $value);

    return $date && $date->format('Y-m-d\TH:i:s\Z') === $value;
  }
}
