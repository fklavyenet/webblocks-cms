<?php

namespace WebBlocks\Cms\Actions\System;

use Illuminate\Support\Facades\DB;
use WebBlocks\Cms\Models\SystemSetting;
use WebBlocks\Cms\Support\Antispam\AntispamInstallationSettings;

final class SaveAntispamInstallationSettings
{
  public function execute(array $data): void
  {
    DB::transaction(function () use ($data): void {
      foreach (['central_enabled' => AntispamInstallationSettings::CENTRAL, 'feedback_enabled' => AntispamInstallationSettings::FEEDBACK] as $field => $key) {
        SystemSetting::updateOrCreate(['key' => $key], ['value' => ($data[$field] && ($field !== 'feedback_enabled' || $data['central_enabled'])) ? '1' : '0']);
      }
    });
  }
}
