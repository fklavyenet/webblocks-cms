<?php

declare(strict_types=1);

namespace WebBlocks\Cms\Support\Pages;

use Illuminate\Support\Collection;
use WebBlocks\Cms\Models\SlotType;
use WebBlocks\Cms\Support\PublicRendering\RequestMemo;

/** Reuse definitions across public page, block and layout graphs. */
final class SlotTypeLookup
{
  public function prime(Collection $types): void
  {
    foreach ($types as $type) {
      if ($type instanceof SlotType && $type->exists && ! $type->isDirty()) {
        app(RequestMemo::class)->put('slot-type.id', $this->identity($type, $type->getKey()), clone $type);
      }
    }
  }

  public function hydrate(Collection $owners): void
  {
    $groups = $owners->filter(fn ($owner) => ! $owner->relationLoaded('slotType'))
      ->groupBy(fn ($owner) => $owner->getConnection()->getName());
    $memo = app(RequestMemo::class);
    foreach ($groups as $connection => $models) {
      $type = (new SlotType)->setConnection($connection);
      $ids = $models->pluck('slot_type_id')->filter()->unique()->values();
      $missing = $ids->reject(fn ($id) => $memo->has('slot-type.id', $this->identity($type, $id)));
      if ($missing->isNotEmpty()) {
        $loaded = $type->newQuery()->whereKey($missing->all())->get()->keyBy('id');
        foreach ($missing as $id) {
          $memo->put('slot-type.id', $this->identity($type, $id), $loaded->has($id) ? clone $loaded->get($id) : null);
        }
      }
      foreach ($models as $owner) {
        $value = $memo->remember('slot-type.id', $this->identity($type, $owner->slot_type_id), fn () => null);
        $owner->setRelation('slotType', $value === null ? null : clone $value);
      }
    }
  }

  private function identity(SlotType $type, mixed $id): array
  {
    $connection = $type->getConnection();

    return [$connection->getName(), $connection->getDatabaseName(), $connection->getTablePrefix(), (int) $id];
  }
}
