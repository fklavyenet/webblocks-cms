<?php

declare(strict_types=1);

namespace WebBlocks\Cms\Support\System\Updates;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;
use WebBlocks\Cms\Models\SystemSetting;
use WebBlocks\Cms\Support\Plugins\PluginInventoryReader;
use WebBlocks\Cms\Support\Updates\ReleaseDefaults;

final class PluginInventoryTelemetry
{
  public const SEQUENCE_KEY = 'telemetry.plugin_inventory_sequence';

  public const MAX_SEQUENCE = 9007199254740991;

  /** Safe acknowledgement for this call only; never an installation identity. */
  public function afterCheck(object $result): array
  {
    $attempted = false;
    try {
      if ($result->product !== 'webblocks-cms' || $result->serverUrl !== ReleaseDefaults::SERVER_URL
        || ! in_array($result->state, ['up_to_date', 'update_available', 'local_newer', 'incompatible'], true)
        || ! $result->serverReachable || ! app(InstallationTelemetry::class)->enabled()
        || (! app()->runningInConsole() && ! request()->is('webadmin', 'webadmin/*'))) {
        return ['state' => 'not_sent', 'reason' => 'check_not_eligible'];
      }
      $id = app(InstallationTelemetry::class)->installationId();
      if ($id === null) {
        return ['state' => 'not_sent', 'reason' => 'identity_unavailable'];
      }
      // Do not wait behind another check or keep a SQL lock during HTTP.
      $lock = Cache::lock('webblocks-cms:plugin-inventory-report', 30);
      if (! $lock->get()) {
        return ['state' => 'not_sent', 'reason' => 'report_busy'];
      }
      try {
        $payload = $this->capture($id);
        if ($payload === null) {
          return ['state' => 'not_sent', 'reason' => 'sequence_exhausted'];
        }
        $attempted = true;
        $response = Http::acceptJson()->asJson()->connectTimeout(1)->timeout(2)->withoutRedirecting()
          ->withBody(json_encode($payload, JSON_THROW_ON_ERROR), 'application/json')
          ->post(ReleaseDefaults::SERVER_URL.'/api/telemetry/plugin-inventory');
        if ($response->status() === 200) {
          $body = $response->json();
          $data = is_array($body) ? ($body['data'] ?? null) : null;
          if (($body['status'] ?? null) === 'ok' && is_array($data) && ($data['schema_version'] ?? null) === 1
            && in_array($data['result'] ?? null, ['accepted', 'duplicate'], true)
            && ($data['sequence'] ?? null) === $payload['sequence'] && $this->validReceiptTime($data['accepted_at'] ?? null)) {
            return ['state' => $data['result'], 'sequence' => $data['sequence'], 'accepted_at' => $data['accepted_at']];
          }

          return ['state' => 'unconfirmed', 'http_status' => 200, 'reason' => 'invalid_acknowledgement'];
        }
        if ($response->status() === 409) {
          $data = $response->json('data');
          if (is_array($data) && in_array($data['code'] ?? null, ['stale_sequence', 'sequence_conflict'], true)
            && is_int($data['current_sequence'] ?? null) && $data['current_sequence'] >= $payload['sequence']
            && $data['current_sequence'] <= self::MAX_SEQUENCE
            && (($data['current_sequence'] === self::MAX_SEQUENCE && array_key_exists('next_sequence', $data) && $data['next_sequence'] === null)
              || (is_int($data['next_sequence'] ?? null) && $data['next_sequence'] === $data['current_sequence'] + 1))) {
            $this->raiseFloor($data['current_sequence']);
          }
        }

        return ['state' => 'unconfirmed', 'http_status' => $response->status()];
      } finally {
        $lock->release();
      }
    } catch (Throwable) {
      // Optional reporting never changes update delivery; do not log identities.
      return ['state' => $attempted ? 'unconfirmed' : 'not_sent', 'reason' => 'report_unavailable'];
    }
  }

  private function validReceiptTime(mixed $value): bool
  {
    if (! is_string($value) || strlen($value) !== 20) {
      return false;
    }
    $time = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', $value, new DateTimeZone('UTC'));

    return $time !== false && $time->format('Y-m-d\TH:i:s\Z') === $value;
  }

  private function capture(string $id): ?array
  {
    return $this->withCounter(function ($row) use ($id): ?array {
      $sequence = $this->counter($row->value);
      if ($sequence === self::MAX_SEQUENCE) {
        return null;
      }
      $payload = [
        'schema_version' => 1,
        'product_key' => 'webblocks-cms',
        'environment' => 'production',
        'installation_id' => $id,
        'sequence' => $sequence + 1,
        'generated_at' => now('UTC')->format('Y-m-d\TH:i:s\Z'),
        'plugins' => app(PluginInventoryReader::class)->read(),
      ];
      if (strlen(json_encode($payload, JSON_THROW_ON_ERROR)) > 65536) {
        throw new RuntimeException('Plugin inventory exceeds its bounds.');
      }
      $row->update(['value' => (string) $payload['sequence']]);

      return $payload;
    });
  }

  private function raiseFloor(int $floor): void
  {
    $this->withCounter(function ($row) use ($floor): void {
      $row->update(['value' => (string) max($this->counter($row->value), $floor)]);
    });
  }

  private function withCounter(callable $action): mixed
  {
    // Autocommit the unique-key admission before taking the exclusive lock.
    // Holding duplicate-insert shared locks until lockForUpdate deadlocks races.
    SystemSetting::query()->insertOrIgnore(['key' => self::SEQUENCE_KEY, 'value' => '0']);

    return (new SystemSetting)->getConnection()->transaction(function () use ($action) {
      $row = SystemSetting::query()->where('key', self::SEQUENCE_KEY)->lockForUpdate()->firstOrFail();

      return $action($row);
    }, 3);
  }

  private function counter(?string $value): int
  {
    if (! is_string($value) || ! preg_match('/\A(?:0|[1-9][0-9]{0,15})\z/', $value) || (int) $value > self::MAX_SEQUENCE) {
      throw new RuntimeException('Invalid inventory sequence.');
    }

    return (int) $value;
  }
}
