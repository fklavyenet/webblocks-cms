<?php

namespace WebBlocks\Cms\Support\Antispam;

use Throwable;
use WebBlocks\Cms\Models\SystemSetting;

final class AntispamInstallationSettings
{
  public const CENTRAL = 'system.antispam.central_enabled';

  public const FEEDBACK = 'system.antispam.feedback_enabled';

  public function values(): array
  {
    try {
      $values = SystemSetting::whereIn('key', [self::CENTRAL, self::FEEDBACK])->pluck('value', 'key');

      return ['central_enabled' => $values->get(self::CENTRAL) === '1', 'feedback_enabled' => $values->get(self::FEEDBACK) === '1'];
    } catch (Throwable) {
      // Missing installation settings never authorize external processing.
      return ['central_enabled' => false, 'feedback_enabled' => false];
    }
  }

  public function centralEnabled(): bool
  {
    return $this->values()['central_enabled'];
  }

  public function feedbackEnabled(): bool
  {
    $values = $this->values();

    return $values['central_enabled'] && $values['feedback_enabled'];
  }
}
