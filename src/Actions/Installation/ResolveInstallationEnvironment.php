<?php

namespace WebBlocks\Cms\Actions\Installation;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use WebBlocks\Cms\Support\Installation\InstallationEnvironmentProbe;

final class ResolveInstallationEnvironment
{
  public function execute(string $mode, string $expected, string $operation, ?int $actor = null, ?string $selected = null): string
  {
    if (! in_array($mode, ['relocate', 'fork'], true) || ! Str::isUuid($expected) || ! Str::isUuid($operation) || ($selected !== null && ! Str::isUuid($selected))) {
      $this->conflict();
    }

    return DB::transaction(function () use ($mode, $expected, $operation, $actor, $selected): string {
      $row = DB::table('wbcms_installations')->where('id', 1)->lockForUpdate()->first();
      $event = DB::table('wbcms_installation_events')->where('operation_id', $operation)->first();
      if ($event) {
        if ($event->kind !== $mode || $event->previous_uuid !== $expected) {
          $this->conflict();
        }

        return $event->result_uuid;
      }
      if (! $row || $row->installation_id !== $expected) {
        $this->conflict();
      }
      $signals = app(InstallationEnvironmentProbe::class)->signals();
      if ($signals['root_digest'] === null) {
        $this->conflict();
      }
      $id = $mode === 'fork' ? ($selected ?? (string) Str::uuid()) : $expected;
      DB::table('wbcms_installations')->where('id', 1)->update(['installation_id' => $id, 'state' => 'bound', 'revision' => $row->revision + 1]);
      DB::table('wbcms_installation_bindings')->updateOrInsert(['id' => 1], [...$signals, 'bound_at' => now('UTC')]);
      if ($mode === 'fork') {
        DB::table('wbcms_installation_aliases')->update(['state' => 'inherited']);
        DB::table('wbcms_installation_connections')->update(['state' => 'quarantined']);
        DB::table('wbcms_installation_deliveries')->delete();
      }
      DB::table('wbcms_installation_events')->insert(['operation_id' => $operation, 'kind' => $mode,
        'previous_uuid' => $expected, 'result_uuid' => $id, 'actor_id' => $actor, 'occurred_at' => now('UTC')]);

      return $id;
    }, 3);
  }

  private function conflict(): never
  {
    throw ValidationException::withMessages(['installation' => __('webblocks-cms::installation.conflict')]);
  }
}
