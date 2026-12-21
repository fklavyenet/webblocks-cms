<?php

namespace WebBlocks\Cms\Support\System\Updates;

use WebBlocks\Cms\Support\Installation\InstallationIdentityRepository;
use WebBlocks\Cms\Support\Updates\Client\Contracts\TelemetryProvider;

/** CMS owns identity. Update queries carry no persistent identity. */
final class InstallationTelemetry implements TelemetryProvider
{
  public const SETTING_KEY = 'telemetry.installation_id';

  public function enabled(): bool
  {
    return filter_var(config('webblocks-updates.telemetry.enabled', true), FILTER_VALIDATE_BOOL)
      && filter_var(config('publisher-client.telemetry.enabled', true), FILTER_VALIDATE_BOOL)
      && app(InstallationIdentityRepository::class)->role() === 'production' && ! app()->runningUnitTests();
  }

  public function installationId(): ?string
  {
    return app(InstallationIdentityRepository::class)->id();
  }

  public function updateCheckPayload(string $productKey, string $installedVersion, string $channel): array
  {
    return [];
  }
}
