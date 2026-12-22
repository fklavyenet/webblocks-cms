<?php

namespace WebBlocks\Cms\Actions\Installation;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;
use WebBlocks\Cms\Support\Installation\InstallationIdentityRepository;

final class ResolveInstallationEnvironment
{
  public function execute(string $mode, string $expected, string $operation, ?int $actor = null, ?string $selected = null): string
  {
    if (! in_array($mode, ['relocate', 'fork'], true) || ! Str::isUuid($expected) || ! Str::isUuid($operation)
      || ($selected !== null && ! Str::isUuid($selected)) || app()->isDownForMaintenance()
      || ($mode === 'fork' && config('webblocks-updates.test.installation_key'))) {
      $this->conflict();
    }
    // Stable operation-derived result supports retries without a local event ledger.
    $id = $mode === 'fork' ? ($selected ?? Uuid::uuid5($operation, $expected)->toString()) : $expected;

    return DB::transaction(function () use ($mode, $expected, $id): string {
      $row = DB::table('wbcms_system_settings')->where('key', InstallationIdentityRepository::KEY)->lockForUpdate()->first();
      if (! $row || ! in_array($row->value, [$expected, $id], true)) {
        $this->conflict();
      }
      if ($row->value !== $id) {
        DB::table('wbcms_system_settings')->where('id', $row->id)->update(['value' => $id]);
        if ($mode === 'fork') {
          DB::table('wbcms_system_settings')->updateOrInsert(['key' => 'private_catalog.status'], ['value' => 'installation_mismatch']);
        }
      }

      return $id;
    }, 3);
  }

  private function conflict(): never
  {
    throw ValidationException::withMessages(['installation' => __('webblocks-cms::installation.conflict')]);
  }
}
