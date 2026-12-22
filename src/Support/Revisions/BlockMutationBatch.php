<?php

namespace WebBlocks\Cms\Support\Revisions;

use Closure;
use Illuminate\Database\Connection;
use WeakMap;
use WebBlocks\Cms\Models\Page;

/** Suppress intermediate captures only inside one owner's atomic block batch. */
final class BlockMutationBatch
{
  /** @var WeakMap<Connection, array<int, true>> */
  private WeakMap $owners;

  public function __construct()
  {
    $this->owners = new WeakMap;
  }

  public function active(Page $page): bool
  {
    return isset($this->owners[$page->getConnection()][(int) $page->id]);
  }

  public function during(Page $page, Closure $write): mixed
  {
    $connection = $page->getConnection();
    if ($connection->transactionLevel() === 0) {
      throw new \LogicException('A block mutation batch requires an owning transaction.');
    }
    $previous = $this->owners[$connection] ?? [];
    $this->owners[$connection] = $previous + [(int) $page->id => true];
    try {
      return $write();
    } finally {
      if ($previous === []) {
        unset($this->owners[$connection]);
      } else {
        $this->owners[$connection] = $previous;
      }
    }
  }
}
