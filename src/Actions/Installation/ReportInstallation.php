<?php

namespace WebBlocks\Cms\Actions\Installation;

use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;
use WebBlocks\Cms\Support\Installation\AutomaticInstallationContinuity;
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
      $lock = Cache::lock('webblocks-cms:canonical-installation-report', 30);
      if (! $lock->get()) {
        return ['state' => 'not_sent', 'reason' => 'report_busy'];
      }
      try {
        $stream = 'installation-v3';
        DB::table('wbcms_installation_deliveries')->insertOrIgnore(['stream' => $stream]);
        $delivery = DB::table('wbcms_installation_deliveries')->where('stream', $stream)->first();
        if (! $force && $delivery->installed_version === $result->installedVersion && $delivery->accepted_at !== null && $delivery->accepted_at > now('UTC')->subDay()->toDateTimeString()) {
          return ['state' => 'not_sent', 'reason' => 'recently_accepted'];
        }
        $sequence = DB::transaction(function () use ($stream): ?int {
          $row = DB::table('wbcms_installation_deliveries')->where('stream', $stream)->lockForUpdate()->first();
          if ($row->sequence < 0 || $row->sequence >= 9007199254740991) {
            return null;
          }
          $sequence = (int) $row->sequence + 1;
          DB::table('wbcms_installation_deliveries')->where('stream', $stream)->update(['sequence' => $sequence, 'attempted_at' => now('UTC'), 'state' => 'attempting']);

          return $sequence;
        }, 3);
        if ($sequence === null) {
          return ['state' => 'not_sent', 'reason' => 'sequence_exhausted'];
        }
        $payload = ['schema_version' => 3, 'product_key' => 'webblocks-cms', 'installation_id' => $identity->id(),
          'environment' => 'production', 'channel' => $result->channel, 'installed_version' => $result->installedVersion,
          'sequence' => $sequence, 'generated_at' => now('UTC')->format('Y-m-d\TH:i:s\Z'),
          'php_version' => PHP_VERSION, 'laravel_version' => Application::VERSION,
          ...app(InstallationTelemetryDetails::class)->payload()];
        $continuity = app(AutomaticInstallationContinuity::class);
        $claim = $continuity->claim();
        if ($claim !== null) {
          $payload['continuity'] = $claim;
        }
        try {
          $payload['plugins'] = app(PluginInventoryReader::class)->read();
        } catch (Throwable) {
          // A missing full observation is not an empty inventory.
        }
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        if (strlen($body) > 65536) {
          DB::table('wbcms_installation_deliveries')->where('stream', $stream)->where('sequence', $sequence)->update(['state' => 'unconfirmed']);

          return ['state' => 'not_sent', 'reason' => 'report_too_large'];
        }
        $attempted = true;
        $response = Http::acceptJson()->asJson()->connectTimeout(1)->timeout(2)->withoutRedirecting()
          ->withBody($body, 'application/json')->post(ReleaseDefaults::SERVER_URL.'/api/telemetry/installations');
        $data = $response->json('data');
        $digests = $claim === null ? [] : $continuity->verifiedDigests($claim, is_array($data) ? ($data['continuity'] ?? null) : null);
        if ($response->status() === 200 && $response->json('status') === 'ok' && is_array($data) && ($data['schema_version'] ?? null) === 3
          && in_array($data['result'] ?? null, ['accepted', 'duplicate'], true)
          && ($data['sequence'] ?? null) === $sequence && $this->validTime($data['accepted_at'] ?? null) && $digests !== null) {
          DB::transaction(function () use ($payload, $continuity, $digests, $stream, $sequence, $data, $result): void {
            $current = DB::table('wbcms_installations')->where('id', 1)->lockForUpdate()->first();
            if ($current?->installation_id !== $payload['installation_id']) {
              throw new \RuntimeException('identity_changed_during_report');
            }
            $continuity->acknowledge($digests);
            DB::table('wbcms_installation_deliveries')->where('stream', $stream)->update(['accepted_sequence' => $sequence,
              'accepted_at' => str_replace(['T', 'Z'], [' ', ''], $data['accepted_at']), 'state' => 'accepted', 'installed_version' => $result->installedVersion]);
          });

          return ['state' => $data['result'], 'sequence' => $sequence, 'accepted_at' => $data['accepted_at']];
        }
        if ($response->status() === 409 && is_array($data) && ($data['code'] ?? null) === 'sequence_conflict'
          && is_int($data['next_sequence'] ?? null) && $data['next_sequence'] > $sequence && $data['next_sequence'] <= 9007199254740991) {
          DB::table('wbcms_installation_deliveries')->where('stream', $stream)->update(['sequence' => $data['next_sequence'] - 1]);
        }
        if ($response->status() === 409 && is_array($data) && ($data['code'] ?? null) === 'sequence_exhausted' && ($data['current_sequence'] ?? null) === 9007199254740991) {
          DB::table('wbcms_installation_deliveries')->where('stream', $stream)->update(['sequence' => 9007199254740991]);
        }
        DB::table('wbcms_installation_deliveries')->where('stream', $stream)->update(['state' => 'unconfirmed']);

        return ['state' => 'unconfirmed', 'http_status' => $response->status(), ...($response->status() === 200 ? ['reason' => 'invalid_acknowledgement'] : [])];
      } catch (Throwable $exception) {
        if (isset($stream, $sequence)) {
          DB::table('wbcms_installation_deliveries')->where('stream', $stream)->where('sequence', $sequence)->update(['state' => 'unconfirmed']);
        }
        throw $exception;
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
