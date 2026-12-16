<?php

namespace WebBlocks\Cms\Actions\Sites;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use WebBlocks\Cms\Models\AntispamSite;
use WebBlocks\Cms\Models\Site;
use WebBlocks\Cms\Support\Antispam\AntispamApi;
use WebBlocks\Cms\Support\Antispam\AntispamUnavailable;

final class SaveAntispamSettings
{
  public function execute(Site $site, array $data): void
  {
    DB::transaction(function () use ($site, $data): void {
      // A stable parent lock also serializes first-time configuration.
      Site::whereKey($site->id)->lockForUpdate()->firstOrFail();
      $settings = AntispamSite::find($site->id) ?? new AntispamSite(['site_id' => $site->id]);
      $key = $data['password'] ?? '';
      if ($key !== '') {
      $settings->api_key = $key;
      }
      if ($data['enabled'] && ! $settings->api_key) {
      throw ValidationException::withMessages(['password' => __('webblocks-cms::antispam.key_required')]);
      }
      if ($data['enabled']) {
        try {
        app(AntispamApi::class)->url();
        } catch (AntispamUnavailable) {
          throw ValidationException::withMessages(['enabled' => __('webblocks-cms::antispam.endpoint_help')]);
        }
      }
      // Local-only operation does not require provisioning a remote account or key.
      if (! $settings->exists && ! $data['enabled'] && ! $settings->api_key) {
        return;
      }
      $settings->fill(['enabled' => $data['enabled'], 'origin' => rtrim($data['origin'] ?? $settings->origin ?? '', '/')])->save();
    });
  }
}
