<?php

namespace WebBlocks\Cms\Actions\Installation;

use Illuminate\Support\Facades\DB;
use RuntimeException;
use WebBlocks\Cms\Support\Installation\InstallationIdentityRepository;
use WebBlocks\Cms\Support\Installation\InstallationRestoreContext;

/** Retire only exact, acknowledged legacy sources. Never scans a directory. */
final class CleanupInstallationIdentitySources
{
  public function execute(): array
  {
    $identity = app(InstallationIdentityRepository::class);
    if (! $identity->mayReport()) {
      throw new RuntimeException(__('webblocks-cms::installation.conflict'));
    }
    app(InstallationRestoreContext::class)->pruneCompleted();
    $base = realpath(storage_path());
    $root = realpath(storage_path(trim((string) config('webblocks-updates.installer.workspace_root', 'app/system-updates'), '/')));
    $removed = 0;
    foreach (DB::table('wbcms_installation_aliases')->where('state', 'matched')->get() as $alias) {
      if ($alias->kind === 'legacy_panel_uuid') {
        $removed += DB::table('wbcms_system_settings')->where('key', 'telemetry.installation_id')->where('value', $alias->value)->delete();
        DB::table('wbcms_installation_aliases')->where('id', $alias->id)->update(['state' => 'retired']);

        continue;
      }
      if ($base === false || $root === false || ! str_starts_with($root.DIRECTORY_SEPARATOR, $base.DIRECTORY_SEPARATOR)) {
        continue;
      }
      $name = match ($alias->kind) {
        'legacy_client_uuid' => 'installation-id',
        'production_v2' => 'production-identity-'.hash('sha256', 'webblocks-cms'),
        default => null,
      };
      if ($name === null) {
      continue;
      }
      $path = $root.DIRECTORY_SEPARATOR.$name;
      if (! file_exists($path) && ! is_link($path)) {
        DB::table('wbcms_installation_aliases')->where('id', $alias->id)->update(['state' => 'retired']);

        continue;
      }
      if (is_link($path) || ! is_file($path) || filesize($path) > 1024 || trim((string) @file_get_contents($path)) !== $alias->value) {
        continue;
      }
      if (@unlink($path)) {
        $removed++;
        DB::table('wbcms_installation_aliases')->where('id', $alias->id)->update(['state' => 'retired']);
      }
    }

    return ['retired_sources' => $removed];
  }
}
