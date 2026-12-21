<?php

namespace WebBlocks\Cms\Support\Installation;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

final class AutomaticInstallationContinuity
{
  public function claim(): ?array
  {
    if (! DB::table('wbcms_installation_aliases')->where('state', 'pending')->exists()) {
      return null;
    }
    // Forks retain inherited evidence for audit, never for claiming the source's history.
    $aliases = DB::table('wbcms_installation_aliases')->whereIn('state', ['pending', 'matched', 'retired'])->get();
    $production = $aliases->where('kind', 'production_v2')->pluck('value')->unique()->values();
    if ($production->isEmpty()) {
      return null;
    }
    if ($production->count() !== 1 || ! preg_match('/\A[a-f0-9]{64}\z/', $production[0])) {
      throw new RuntimeException('continuity_source_invalid');
    }
    $uuids = $aliases->whereIn('kind', ['legacy_panel_uuid', 'legacy_client_uuid'])->pluck('value')->unique()->values()->all();
    if (count($uuids) > 2 || collect($uuids)->contains(fn ($uuid) => ! Str::isUuid($uuid))) {
      throw new RuntimeException('continuity_source_invalid');
    }

    return ['production_id' => $production[0], 'legacy_uuids' => $uuids];
  }

  /** Null means an invalid acknowledgement; an empty list means no source matched. */
  public function verifiedDigests(array $claim, mixed $receipt): ?array
  {
    if (! is_array($receipt) || ! in_array($receipt['state'] ?? null, ['linked', 'unmatched'], true)
      || ! is_int($receipt['production_id'] ?? null) || $receipt['production_id'] < 1
      || ! is_array($receipt['matched_alias_digests'] ?? null) || ! array_is_list($receipt['matched_alias_digests'])) {
      return null;
    }
    $allowed = [hash('sha256', 'production_v2|'.$claim['production_id']),
      ...array_map(fn ($uuid) => hash('sha256', 'legacy_uuid|'.$uuid), $claim['legacy_uuids'])];
    $digests = $receipt['matched_alias_digests'];
    if (count($digests) > 3 || collect($digests)->contains(fn ($digest) => ! is_string($digest) || ! in_array($digest, $allowed, true))
      || count(array_unique($digests)) !== count($digests)
      || ($receipt['state'] === 'linked' && ! in_array($allowed[0], $digests, true))
      || ($receipt['state'] === 'unmatched' && $digests !== [])) {
      return null;
    }

    return $digests;
  }

  public function acknowledge(array $digests): void
  {
    foreach (DB::table('wbcms_installation_aliases')->where('state', 'pending')->get() as $alias) {
      $digest = hash('sha256', ($alias->kind === 'production_v2' ? 'production_v2' : 'legacy_uuid').'|'.$alias->value);
      if (in_array($digest, $digests, true)) {
        DB::table('wbcms_installation_aliases')->where('id', $alias->id)->update(['state' => 'matched']);
      }
    }
    if ($digests !== []) {
      DB::table('wbcms_installation_deliveries')->updateOrInsert(['stream' => 'history-migration'],
        ['state' => 'accepted', 'accepted_at' => now('UTC')]);
    }
  }
}
