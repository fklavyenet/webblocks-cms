<?php

namespace WebBlocks\Cms\Actions\SharedSlots;

use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use WebBlocks\Cms\Models\SharedSlot;
use WebBlocks\Cms\Support\SharedSlots\SharedSlotMetadata;
use WebBlocks\Cms\Support\SharedSlots\SharedSlotRevisionManager;
use WebBlocks\Cms\Support\SharedSlots\SharedSlotSourcePageManager;

final class SaveSharedSlot
{
  /** Adapters supply canonical full-form or PATCH fields and authorize site transfers. */
  public function execute(array $data, ?SharedSlot $existing = null, ?User $actor = null, string $source = 'admin', ?Closure $blocks = null): SharedSlot
  {
    return DB::transaction(function () use ($data, $existing, $actor, $source, $blocks): SharedSlot {
      $slot = $existing ? SharedSlot::query()->lockForUpdate()->findOrFail($existing->id) : new SharedSlot;
      $before = $existing ? clone $slot : null;
      if (array_key_exists('public_shell', $data)) {
        $metadata = app(SharedSlotMetadata::class);
        $data['public_shell'] = $metadata->layoutValidator($data['public_shell'], $slot)->validate()['public_shell'];
      }
      $slot->fill($data);
      if (! $existing) {
        $slot->created_by_user_id = $actor?->id;
      }
      $slot->updated_by_user_id = $actor?->id;
      $slot->save();
      $sources = app(SharedSlotSourcePageManager::class);
      if ($before) {
        $sources->syncAfterEdit($before, $slot);
      } else {
        $sources->ensureFor($slot);
      }
      if ($blocks) {
        $blocks($slot);
        $sources->rebuildAssignments($slot);
      }
      $revisions = app(SharedSlotRevisionManager::class);
      if ($revisions->revisionsTableExists()) {
        if (! $before) {
          $revisions->capture($slot->fresh(), $actor, $source === 'admin' ? 'created' : 'shared_slot_created', 'Shared Slot created', force: true, source: $source);
        } else {
          if (collect(['name', 'handle', 'slot_name', 'public_shell'])->contains(fn ($key) => $before->{$key} !== $slot->{$key})) {
            $revisions->capture($slot->fresh(), $actor, 'metadata_updated', 'Shared Slot updated', source: $source);
          }
          if ($before->is_active !== $slot->is_active) {
            $revisions->capture($slot->fresh(), $actor, 'status_updated', 'Shared Slot status updated', source: $source);
          }
        }
      }

      return $slot->fresh();
    });
  }
}
